<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Models\PaymentRosterEntry;
use App\Support\Access;
use Tests\TestCase;

class RosterAddPersonTest extends TestCase
{
    public function test_someone_who_paid_cash_is_added_by_hand(): void
    {
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 50, 'is_active' => true]);
        $finance = $this->makeUser('mt', Access::FINANCE_TEAM);

        $this->actingAs($finance)->get(route('finance.roster.index', $category))->assertOk()->assertSee('Add person')->assertSee('Add someone who paid');

        // Full payment by default.
        $this->actingAs($finance)->post(route('finance.roster.add', $category), ['name' => 'Ahmad Faizal bin Zakri', 'group_name' => 'Tahun 1 SVM'])
            ->assertSessionHas('success');
        $entry = PaymentRosterEntry::where('name', 'Ahmad Faizal bin Zakri')->firstOrFail();
        $this->assertSame(PaymentRosterEntry::PAID, $entry->status);
        $this->assertSame('50.00', (string) $entry->amount_paid);
        $this->assertSame('Paid in cash', $entry->note);

        // Part payment.
        $this->actingAs($finance)->post(route('finance.roster.add', $category), ['name' => 'Siti Aminah', 'amount_paid' => 20]);
        $this->assertSame(PaymentRosterEntry::PARTIAL, PaymentRosterEntry::where('name', 'Siti Aminah')->value('status'));

        // Same name twice: no duplicate.
        $this->actingAs($finance)->post(route('finance.roster.add', $category), ['name' => 'AHMAD FAIZAL BIN ZAKRI'])->assertSessionHas('error');
        $this->assertSame(2, PaymentRosterEntry::count());
    }

    public function test_linking_an_account_counts_it_for_that_person(): void
    {
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 50, 'is_active' => true]);
        $payer = $this->makeUser('facilitator', [], ['name' => 'Nur Hana']);

        $this->actingAs($this->makeUser('teacher'))->post(route('finance.roster.add', $category), ['user_id' => $payer->id])->assertSessionHas('success');

        $this->actingAs($payer)->get(route('payments.index'))->assertSee('Recorded as paid by the finance team');
    }

    public function test_facilitators_cannot_add_people(): void
    {
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 50, 'is_active' => true]);
        $this->actingAs($this->makeUser('facilitator'))->post(route('finance.roster.add', $category), ['name' => 'X Y'])->assertForbidden();
    }
}
