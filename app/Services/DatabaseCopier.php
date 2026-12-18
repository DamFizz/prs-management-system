<?php

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Moves everything from one database to another (e.g. Neon → Supabase) without pg_dump: the
 * target already has the tables (migrations ran), this copies the rows.
 *
 * Safety: it only ever fills an EMPTY target (no users yet), so it can never overwrite real data
 * and running it twice does nothing the second time.
 */
class DatabaseCopier
{
    /** Not worth copying: rebuilt by themselves. */
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'];

    /**
     * @return array<string, int> rows copied per table
     */
    public function copy(Connection $from, Connection $to): array
    {
        $schema = $to->getSchemaBuilder();

        if (! $schema->hasTable('users')) {
            throw new RuntimeException('The new database has no tables yet — run the migrations first.');
        }
        if ($to->table('users')->exists()) {
            throw new RuntimeException('The new database already has accounts in it, so nothing was copied (it only fills an empty one).');
        }

        $tables = array_values(array_filter(
            // Only PRS's own tables (Supabase keeps its own in other schemas, e.g. auth.users).
            array_map(fn ($t) => $t['name'], $schema->getTables($schema->getCurrentSchemaName())),
            fn ($t) => ! in_array($t, self::SKIP, true) && $from->getSchemaBuilder()->hasTable($t),
        ));

        [$order, $deferred] = $this->order($to, $tables);

        // Rows some migrations add (default settings, permissions) are replaced by the old ones.
        foreach (array_reverse($order) as $table) {
            $to->table($table)->delete();
        }

        $copied = [];
        foreach ($order as $table) {
            $copied[$table] = $this->copyTable($from, $to, $table, $deferred[$table] ?? []);
        }

        // Fill in the links that had to wait until the rows they point to existed.
        foreach ($deferred as $table => $columns) {
            if ($columns === [] || ! $schema->hasColumn($table, 'id')) {
                continue;
            }
            $from->table($table)->select(array_merge(['id'], $columns))->orderBy('id')
                ->chunk(200, function ($rows) use ($to, $table, $columns) {
                    foreach ($rows as $row) {
                        $values = array_filter(array_intersect_key((array) $row, array_flip($columns)), fn ($v) => $v !== null);
                        if ($values) {
                            $to->table($table)->where('id', $row->id)->update($values);
                        }
                    }
                });
        }

        if ($to->getDriverName() === 'pgsql') {
            $this->resetSequences($to, $order);
        }

        return $copied;
    }

    /**
     * Parents before children. Links inside one table, or in a loop of tables, are filled in later.
     *
     * @param  list<string>  $tables
     * @return array{0: list<string>, 1: array<string, list<string>>}
     */
    private function order(Connection $to, array $tables): array
    {
        $schema = $to->getSchemaBuilder();
        $needs = [];   // table => [column => parent table]
        foreach ($tables as $table) {
            $needs[$table] = [];
            foreach ($schema->getForeignKeys($table) as $fk) {
                if (in_array($fk['foreign_table'], $tables, true) && count($fk['columns']) === 1) {
                    $needs[$table][$fk['columns'][0]] = $fk['foreign_table'];
                }
            }
        }

        $order = [];
        $deferred = [];
        $left = $tables;
        while ($left) {
            $ready = array_values(array_filter($left, function ($t) use ($needs, $left) {
                foreach ($needs[$t] as $parent) {
                    if ($parent !== $t && in_array($parent, $left, true)) {
                        return false;
                    }
                }

                return true;
            }));

            if ($ready === []) {
                // A loop: take one table and fill its links to the others later.
                $t = $left[0];
                foreach ($needs[$t] as $column => $parent) {
                    if (in_array($parent, $left, true)) {
                        $deferred[$t][] = $column;
                        unset($needs[$t][$column]);
                    }
                }
                $ready = [$t];
            }

            foreach ($ready as $t) {
                foreach ($needs[$t] as $column => $parent) {
                    if ($parent === $t) {
                        $deferred[$t][] = $column; // points into its own table
                    }
                }
                $order[] = $t;
            }
            $left = array_values(array_diff($left, $ready));
        }

        return [$order, $deferred];
    }

    /**
     * @param  list<string>  $later  columns written as empty now and filled in afterwards
     */
    private function copyTable(Connection $from, Connection $to, string $table, array $later): int
    {
        $columns = $to->getSchemaBuilder()->getColumnListing($table);
        $columns = array_values(array_intersect($columns, $from->getSchemaBuilder()->getColumnListing($table)));
        $size = $table === 'stored_files' ? 5 : 200; // files are big: a few at a time keeps memory low
        $count = 0;

        $write = function ($rows) use ($to, $table, $later, &$count) {
            $batch = [];
            foreach ($rows as $row) {
                $row = (array) $row;
                foreach ($later as $column) {
                    $row[$column] = null;
                }
                $batch[] = $row;
            }
            if ($batch) {
                $to->table($table)->insert($batch);
                $count += count($batch);
            }
        };

        $query = $from->table($table)->select($columns);
        if (in_array('id', $columns, true)) {
            $query->orderBy('id')->chunkById($size, $write);
        } else {
            $query->orderBy($columns[0])->chunk($size, $write);
        }

        return $count;
    }

    /**
     * @param  list<string>  $tables
     */
    private function resetSequences(Connection $to, array $tables): void
    {
        foreach ($tables as $table) {
            if (! $to->getSchemaBuilder()->hasColumn($table, 'id')) {
                continue;
            }
            $sequence = $to->selectOne('select pg_get_serial_sequence(?, ?) as s', [$table, 'id'])?->s;
            if ($sequence) {
                $to->statement("select setval(?, coalesce((select max(id) from \"{$table}\"), 0) + 1, false)", [$sequence]);
            }
        }
    }

    /** A connection to the old database from its link (postgresql://…), for the copy only. */
    public static function connectionFromUrl(string $url, string $name = 'copy_from'): Connection
    {
        config(["database.connections.{$name}" => [
            'driver' => 'pgsql', 'url' => $url, 'charset' => 'utf8', 'prefix' => '', 'prefix_indexes' => true,
            'search_path' => 'public', 'sslmode' => 'require',
        ]]);
        DB::purge($name);

        return DB::connection($name);
    }
}
