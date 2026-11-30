<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PaymentCategory;
use App\Models\PaymentRosterEntry;
use App\Models\PaymentSubmission;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Payment lists per category: importing the finance team's lists, and keeping them in step with
 * payments made inside PRS.
 */
class PaymentRosterService
{
    /** What is due per person, or null when it depends on what they order (e.g. shirts). */
    public function due(PaymentCategory $category): ?float
    {
        return $category->isOrder() || (float) $category->amount <= 0 ? null : (float) $category->amount;
    }

    /**
     * Work out amount and status for each parsed row.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function evaluate(PaymentCategory $category, array $rows): array
    {
        $due = $this->due($category);
        $users = User::query()->get(['id', 'name']);

        return array_map(function (array $row) use ($due, $users) {
            $paid = $row['paid'];

            if ($paid === null && $row['marked']) {
                $paid = $row['half'] && $due !== null ? $due / 2 : ($due ?? 0);
            }

            $paid = (float) ($paid ?? 0);
            $row['amount'] = $paid;
            $row['status'] = PaymentRosterEntry::statusFor($paid, $due, $row['full'] || ($row['marked'] && $due === null));
            $row['user'] = PaymentRosterEntry::matchUser($row['key'], $users);

            return $row;
        }, $rows);
    }

    /**
     * Save the rows. A person already on the list is updated, but never downgraded: someone the
     * system already has as paid stays paid even if an older list says otherwise.
     *
     * @param  list<array<string, mixed>>  $rows  output of evaluate()
     * @return array<string, int> counts per status
     */
    public function import(PaymentCategory $category, array $rows, User $by): array
    {
        $counts = [PaymentRosterEntry::PAID => 0, PaymentRosterEntry::PARTIAL => 0, PaymentRosterEntry::UNPAID => 0];
        $due = $this->due($category);

        DB::transaction(function () use ($category, $rows, $by, $due, &$counts) {
            foreach ($rows as $row) {
                $entry = PaymentRosterEntry::firstOrNew(['category_id' => $category->id, 'name_key' => $row['key']]);
                $amount = max((float) $row['amount'], (float) ($entry->amount_paid ?? 0));
                $status = $entry->status === PaymentRosterEntry::PAID ? PaymentRosterEntry::PAID
                    : PaymentRosterEntry::statusFor($amount, $due, $row['status'] === PaymentRosterEntry::PAID);

                $entry->fill([
                    'name' => $row['name'],
                    'group_name' => $row['group'] ?: $entry->group_name,
                    'amount_paid' => $amount,
                    'status' => $status,
                    'user_id' => $entry->user_id ?? $row['user']?->id,
                    'updated_by' => $by->id,
                ])->save();

                $counts[$status]++;
            }
        });

        AuditLog::record('roster_imported', 'finance', "{$by->name} imported a payment list for {$category->name} (".array_sum($counts).' people)', $counts);

        return $counts;
    }

    /**
     * This person's line on the category's list, linking it to their account the first time
     * their name clearly matches.
     */
    public function entryFor(User $user, PaymentCategory $category): ?PaymentRosterEntry
    {
        $entry = PaymentRosterEntry::where('category_id', $category->id)->where('user_id', $user->id)->first();

        if ($entry) {
            return $entry;
        }

        $key = PaymentRosterEntry::keyFor($user->name);
        $candidates = PaymentRosterEntry::where('category_id', $category->id)->whereNull('user_id')->get();
        $matches = $candidates->filter(fn (PaymentRosterEntry $e) => PaymentRosterEntry::matchUser($e->name_key, collect([$user])) !== null);

        if ($matches->count() !== 1 || $key === '') {
            return null;
        }

        $entry = $matches->first();
        $entry->update(['user_id' => $user->id]);

        return $entry;
    }

    /**
     * Entries per category for one user (for their payments page).
     *
     * @param  Collection<int, PaymentCategory>  $categories
     * @return Collection<int, PaymentRosterEntry> keyed by category id
     */
    public function entriesFor(User $user, Collection $categories): Collection
    {
        return $categories->mapWithKeys(fn (PaymentCategory $c) => [$c->id => $this->entryFor($user, $c)])->filter();
    }

    /** A payment approved in PRS updates the person's line on the list. */
    public function recordApproved(PaymentSubmission $submission): void
    {
        $category = $submission->category;
        $entry = $this->entryFor($submission->user, $category)
            ?? new PaymentRosterEntry(['category_id' => $category->id, 'name' => $submission->user->name, 'name_key' => PaymentRosterEntry::keyFor($submission->user->name), 'user_id' => $submission->user_id]);

        if ($entry->status === PaymentRosterEntry::PAID && $entry->exists) {
            return;
        }

        $amount = (float) ($entry->amount_paid ?? 0) + (float) $submission->amount;
        $entry->fill([
            'amount_paid' => $amount,
            'status' => PaymentRosterEntry::statusFor($amount, $this->due($category), true),
            'updated_by' => $submission->verified_by,
        ])->save();
    }

    /**
     * Totals for a category's list.
     *
     * @return array<string, mixed>
     */
    public function summary(PaymentCategory $category): array
    {
        $rows = PaymentRosterEntry::where('category_id', $category->id)->get(['status', 'amount_paid']);
        $due = $this->due($category);

        return [
            'total' => $rows->count(),
            'paid' => $rows->where('status', PaymentRosterEntry::PAID)->count(),
            'partial' => $rows->where('status', PaymentRosterEntry::PARTIAL)->count(),
            'unpaid' => $rows->where('status', PaymentRosterEntry::UNPAID)->count(),
            'collected' => (float) $rows->sum('amount_paid'),
            'expected' => $due === null ? null : $due * $rows->count(),
        ];
    }
}
