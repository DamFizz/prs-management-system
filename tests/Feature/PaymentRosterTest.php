<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Models\PaymentRosterEntry;
use App\Models\PaymentSubmission;
use App\Models\StoredFile;
use App\Support\PaymentListParser;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PaymentRosterTest extends TestCase
{
    /** Same shape as the finance team's WhatsApp list (names are made up). */
    private const FEE_LIST = <<<'TXT'
YURAN PRS 2026 ( RM 20 )
- Januari - Jun : RM 10
- July - Desember : RM 10


TAHUN 2 SVM

1. AHMAD FAIZAL ZAKRI : *RM 20 full✅*
2. MUHAMMAD HAFIZ HAKIM
3. NUR ALIA BINTI
4. HARIZ DANIAL : *RM10✅half*
5. ABDUL RAHIM : *RM 20✅*
6. SITI MARIAM
*RM 20✅full*
1. ARVIN KUMAR RM20 ✅ full
2. IRFAN HAKIMI BIN SYAFIQ: RM10✅ half

TAHUN 1 DVM

1. AINA SOFEA :
*RM10✅half*
2. ZARA AMANI
TXT;

    public function test_parser_separates_paid_half_and_unpaid_with_groups(): void
    {
        $parsed = PaymentListParser::parse(self::FEE_LIST);

        $this->assertSame('Yuran PRS 2026', $parsed['title']);
        $this->assertSame(20.0, $parsed['amount']);
        $this->assertCount(10, $parsed['rows']);

        $rows = collect($parsed['rows'])->keyBy('key');
        $this->assertSame(20.0, $rows['AHMAD FAIZAL ZAKRI']['paid']);
        $this->assertTrue($rows['AHMAD FAIZAL ZAKRI']['full']);
        $this->assertSame('TAHUN 2 SVM', $rows['AHMAD FAIZAL ZAKRI']['group']);
        $this->assertFalse($rows['MUHAMMAD HAFIZ HAKIM']['marked']);
        $this->assertSame('Nur Alia', $rows['NUR ALIA']['name']); // dangling "BINTI" dropped
        $this->assertTrue($rows['HARIZ DANIAL']['half']);
        $this->assertSame(20.0, $rows['SITI MARIAM']['paid']); // amount on the next line
        $this->assertSame(20.0, $rows['ARVIN KUMAR']['paid']);
        $this->assertSame(10.0, $rows['IRFAN HAKIMI SYAFIQ']['paid']);
        $this->assertSame(10.0, $rows['AINA SOFEA']['paid']);
        $this->assertSame('TAHUN 1 DVM', $rows['AINA SOFEA']['group']);
        $this->assertFalse($rows['ZARA AMANI']['marked']);
    }

    public function test_finance_imports_a_list_into_a_new_category(): void
    {
        $teacher = $this->makeUser('teacher');

        $this->actingAs($teacher)->post(route('finance.roster.preview'), ['text' => self::FEE_LIST])
            ->assertOk()->assertSee('Yuran PRS 2026')->assertSee('Hariz Danial');

        $this->actingAs($teacher)->post(route('finance.roster.store'), [
            'text' => self::FEE_LIST, 'new_name' => 'Yuran PRS 2026', 'new_amount' => '20',
            'skip' => ['ZARA AMANI'],
        ])->assertRedirect()->assertSessionHas('success', 'Imported 9 people: 4 paid, 3 partly paid, 2 not paid.');

        $category = PaymentCategory::where('name', 'Yuran PRS 2026')->firstOrFail();
        $this->assertFalse($category->is_active);
        $this->assertSame('partial', PaymentRosterEntry::where('name_key', 'HARIZ DANIAL')->value('status'));
        $this->assertNull(PaymentRosterEntry::where('name_key', 'ZARA AMANI')->first());

        $this->actingAs($teacher)->get(route('finance.roster.index', [$category, 'status' => 'unpaid']))
            ->assertOk()->assertSee('Muhammad Hafiz Hakim')->assertDontSee('Ahmad Faizal Zakri');

        // Importing an older list again never downgrades someone already paid.
        $this->actingAs($teacher)->post(route('finance.roster.store'), [
            'text' => "TAHUN 2 SVM\n1. AHMAD FAIZAL ZAKRI", 'category_id' => $category->id,
        ]);
        $this->assertSame('paid', PaymentRosterEntry::where('name_key', 'AHMAD FAIZAL ZAKRI')->value('status'));
        $this->assertSame(9, PaymentRosterEntry::count());
    }

    public function test_shirt_list_with_programs_imports_as_not_paid(): void
    {
        $shirt = PaymentCategory::create(['name' => 'Baju PRS', 'amount' => 0, 'options' => PaymentCategory::shirtTemplate(), 'is_active' => true]);
        $text = "1. NUR QISTINA BINTI RAMLI (1S KPD)\n2. AMIR HAMZAH BIN ISMAIL (1S ETN 2)\n3. DANIA SOFEA BT ZAKI 2S KRG";

        $this->actingAs($this->makeUser('mt'))->post(route('finance.roster.store'), ['text' => $text, 'category_id' => $shirt->id])->assertRedirect();

        $this->assertSame(3, PaymentRosterEntry::where('category_id', $shirt->id)->where('status', 'unpaid')->count());
        $this->assertSame('1S ETN 2', PaymentRosterEntry::where('name_key', 'AMIR HAMZAH ISMAIL')->value('group_name'));
        $this->assertSame('2S KRG', PaymentRosterEntry::where('name_key', 'DANIA SOFEA ZAKI')->value('group_name'));
    }

    public function test_recorded_payments_carry_over_to_the_persons_account(): void
    {
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $half = $this->makeUser('facilitator', [], ['name' => 'Hariz Danial bin Ahmad']);
        $full = $this->makeUser('facilitator', [], ['name' => 'Ahmad Faizal Zakri']);
        $this->actingAs($this->makeUser('teacher'))->post(route('finance.roster.store'), [
            'text' => "1. HARIZ DANIAL : RM10 ✅ half\n2. AHMAD FAIZAL ZAKRI : RM20 ✅ full", 'category_id' => $category->id,
        ]);

        // Fully paid in the list: shown as paid, can't pay twice.
        $this->actingAs($full)->get(route('payments.index'))->assertSee('Recorded as paid by the finance team');
        $this->actingAs($full)->post(route('payments.submit', $category), ['receipt' => UploadedFile::fake()->image('r.jpg')])->assertSessionHasErrors('receipt');

        // Half paid: only the balance is asked for, and approval completes the list entry.
        $this->actingAs($half)->get(route('payments.show', $category))->assertSee('Balance to pay')->assertSee('RM 10.00');
        $this->actingAs($half)->post(route('payments.submit', $category), ['receipt' => UploadedFile::fake()->image('r.jpg')])->assertSessionHasNoErrors();
        $submission = PaymentSubmission::firstOrFail();
        $this->assertSame('10.00', $submission->amount);

        $this->actingAs($this->makeUser('teacher'))->post(route('finance.submissions.review', $submission), ['decision' => 'approved']);
        $entry = PaymentRosterEntry::where('name_key', 'HARIZ DANIAL')->firstOrFail();
        $this->assertSame('paid', $entry->status);
        $this->assertSame('20.00', $entry->amount_paid);
        $this->assertSame($half->id, $entry->user_id);
    }

    public function test_finance_corrects_one_line_and_facilitators_cannot(): void
    {
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $entry = PaymentRosterEntry::create(['category_id' => $category->id, 'name' => 'Zara', 'name_key' => 'ZARA', 'status' => 'unpaid']);

        $this->actingAs($this->makeUser('facilitator'))->put(route('finance.roster.update', $entry), ['status' => 'paid'])->assertForbidden();
        $this->actingAs($this->makeUser('mt'))->put(route('finance.roster.update', $entry), ['amount_paid' => 10])->assertRedirect();
        $this->assertSame('partial', $entry->fresh()->status);
        $this->actingAs($this->makeUser('mt'))->put(route('finance.roster.update', $entry), ['status' => 'paid'])->assertRedirect();
        $this->assertSame('20.00', $entry->fresh()->amount_paid);
    }

    public function test_finance_links_a_differently_spelled_name_to_an_account(): void
    {
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $entry = PaymentRosterEntry::create(['category_id' => $category->id, 'name' => 'Adam Nizariff', 'name_key' => 'ADAM NIZARIFF', 'status' => 'unpaid']);
        $account = $this->makeUser('mt', [], ['name' => 'Nizarif Adam']);
        $other = $this->makeUser('facilitator', [], ['name' => 'Siti Aminah']);
        $mt = $this->makeUser('mt');

        // The picker suggests the look-alike account first.
        $this->assertSame($account->id, $entry->suggestedAccounts(collect([$other, $account]))->first()?->id);
        $this->actingAs($mt)->get(route('finance.roster.index', [$category, 'account' => 'none']))->assertOk()->assertSee('Adam Nizariff')->assertSee('Looks similar');

        // An approved payment they already made counts once linked.
        $file = StoredFile::create(['original_name' => 'r.png', 'mime' => 'image/png', 'size' => 1, 'data' => base64_encode('x')]);
        PaymentSubmission::create(['user_id' => $account->id, 'category_id' => $category->id, 'amount' => 20, 'receipt_file_id' => $file->id, 'submitted_at' => now(), 'status' => 'approved', 'verified_at' => now(), 'verified_by' => $mt->id]);
        $this->actingAs($mt)->put(route('finance.roster.link', $entry), ['user_id' => $account->id])->assertSessionHas('success');
        $this->assertSame($account->id, $entry->fresh()->user_id);
        $this->assertSame('paid', $entry->fresh()->status);

        // One account can't be linked to two lines on the same list.
        $second = PaymentRosterEntry::create(['category_id' => $category->id, 'name' => 'Nizarif', 'name_key' => 'NIZARIF', 'status' => 'unpaid']);
        $this->actingAs($mt)->put(route('finance.roster.link', $second), ['user_id' => $account->id])->assertSessionHas('error');

        $this->actingAs($mt)->put(route('finance.roster.link', $entry), ['user_id' => null])->assertSessionHas('success');
        $this->assertNull($entry->fresh()->user_id);
        $this->actingAs($other)->put(route('finance.roster.link', $entry), ['user_id' => $other->id])->assertForbidden();
    }
}
