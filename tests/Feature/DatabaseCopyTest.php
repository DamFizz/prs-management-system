<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Models\StoredFile;
use App\Services\DatabaseCopier;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DatabaseCopyTest extends TestCase
{
    public function test_everything_moves_to_an_empty_new_database_once(): void
    {
        // Old database = the test database, with some real-looking data.
        $teacher = $this->makeUser('teacher');
        $facilitator = $this->makeUser('facilitator');
        $qr = StoredFile::create(['original_name' => 'qr.png', 'mime' => 'image/png', 'size' => 3, 'data' => base64_encode('png')]);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true, 'qr_file_id' => $qr->id, 'created_by' => $teacher->id]);
        PaymentSubmission::create(['user_id' => $facilitator->id, 'category_id' => $category->id, 'amount' => 20, 'status' => 'pending', 'submitted_at' => now()]);

        // New database: empty, tables made by the migrations.
        $file = tempnam(sys_get_temp_dir(), 'prs').'.sqlite';
        touch($file);
        config(['database.connections.newdb' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Artisan::call('migrate', ['--database' => 'newdb', '--force' => true]);
        $new = DB::connection('newdb');

        $copied = app(DatabaseCopier::class)->copy(DB::connection(), $new);

        $this->assertSame(2, $copied['users']);
        $this->assertSame(2, $new->table('users')->count());
        $this->assertSame($teacher->email, $new->table('users')->where('id', $teacher->id)->value('email'));
        $this->assertSame($qr->id, (int) $new->table('payment_categories')->value('qr_file_id'));
        $this->assertSame(1, $new->table('payment_submissions')->count());
        $this->assertSame(DB::table('model_has_roles')->count(), $new->table('model_has_roles')->count());
        $this->assertArrayNotHasKey('sessions', $copied);

        // Never twice: a database with accounts is left alone.
        $this->expectException(RuntimeException::class);
        try {
            app(DatabaseCopier::class)->copy(DB::connection(), $new);
        } finally {
            DB::disconnect('newdb');
            @unlink($file);
        }
    }
}
