<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Models\PaymentCheckout;
use App\Models\PaymentRosterEntry;
use App\Models\PaymentSubmission;
use App\Notifications\PaymentStatusChanged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BillplzTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.billplz.key' => 'test-key',
            'services.billplz.collection_id' => 'col123',
            'services.billplz.x_signature' => 'sig-secret',
            'services.billplz.sandbox' => true,
        ]);
    }

    private function fakeBillplz(bool $paid, int $cents): void
    {
        Http::fake([
            'www.billplz-sandbox.com/api/v3/bills' => Http::response(['id' => 'bill_abc', 'url' => 'https://www.billplz-sandbox.com/bills/bill_abc'], 200),
            'www.billplz-sandbox.com/api/v3/bills/bill_abc' => Http::response(['id' => 'bill_abc', 'paid' => $paid, 'amount' => $cents, 'state' => $paid ? 'paid' : 'due', 'paid_at' => $paid ? now()->toIso8601String() : null], 200),
        ]);
    }

    private function sign(array $data): string
    {
        $parts = collect($data)->map(fn ($v, $k) => $k.$v)->values()->all();
        sort($parts, SORT_STRING | SORT_FLAG_CASE);

        return hash_hmac('sha256', implode('|', $parts), 'sig-secret');
    }

    public function test_online_shirt_order_is_created_with_the_server_computed_amount(): void
    {
        $this->fakeBillplz(false, 9000);
        $category = PaymentCategory::create(['name' => 'Baju', 'amount' => 0, 'options' => PaymentCategory::shirtTemplate(), 'allow_quantity' => true, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($facilitator)->get(route('payments.show', $category))->assertSee('Pay online')->assertSee('Test mode');

        $this->actingAs($facilitator)->post(route('payments.online', $category), ['items' => [['options' => [0, 7], 'qty' => 2]], 'amount' => 1])
            ->assertRedirect('https://www.billplz-sandbox.com/bills/bill_abc');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/bills') && (int) $r['amount'] === 9000 && $r['collection_id'] === 'col123' && str_contains($r['description'], 'Long sleeve · 4XL x2'));
        $this->assertSame('90.00', PaymentCheckout::firstOrFail()->amount);
        $this->assertSame(0, PaymentSubmission::count()); // nothing approved until Billplz says paid
    }

    public function test_paid_callback_approves_automatically_once(): void
    {
        Notification::fake();
        $this->fakeBillplz(true, 2000);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator');
        $this->actingAs($facilitator)->post(route('payments.online', $category));
        auth()->logout();

        $data = ['id' => 'bill_abc', 'collection_id' => 'col123', 'paid' => 'true', 'state' => 'paid', 'amount' => '2000', 'paid_amount' => '2000', 'email' => $facilitator->email, 'name' => $facilitator->name];
        $this->post(route('payments.billplz.callback'), $data + ['x_signature' => $this->sign($data)])->assertOk();
        $this->post(route('payments.billplz.callback'), $data + ['x_signature' => $this->sign($data)])->assertOk();

        $submission = PaymentSubmission::sole();
        $this->assertSame('approved', $submission->status);
        $this->assertTrue($submission->isOnline());
        $this->assertNull($submission->receipt_file_id);
        $this->assertSame('paid', PaymentCheckout::firstOrFail()->status);
        Notification::assertSentToTimes($facilitator, PaymentStatusChanged::class, 1);

        // Their line on the payment list is updated too.
        $this->assertSame('paid', PaymentRosterEntry::where('user_id', $facilitator->id)->value('status'));

        $this->actingAs($facilitator)->get(route('payments.index'))->assertSee('Paid online');
        $this->actingAs($this->makeUser('teacher'))->get(route('finance.submissions.show', $submission))->assertOk()->assertSee('Paid online through Billplz');
    }

    public function test_forged_or_unpaid_notices_never_approve(): void
    {
        $this->fakeBillplz(false, 2000);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator');
        $this->actingAs($facilitator)->post(route('payments.online', $category));

        // Wrong signature.
        $this->post(route('payments.billplz.callback'), ['id' => 'bill_abc', 'paid' => 'true', 'x_signature' => 'nope'])->assertOk();
        // Correctly signed "paid" notice, but Billplz itself says the bill is not paid.
        $data = ['id' => 'bill_abc', 'paid' => 'true', 'amount' => '2000'];
        $this->post(route('payments.billplz.callback'), $data + ['x_signature' => $this->sign($data)])->assertOk();

        $this->assertSame(0, PaymentSubmission::count());

        // The payer coming back after cancelling sees a clear message.
        $back = ['billplzid' => 'bill_abc', 'billplzpaid' => 'false', 'billplzpaid_at' => ''];
        $this->actingAs($facilitator)->get(route('payments.billplz.return', ['billplz' => ['id' => 'bill_abc', 'paid' => 'false', 'paid_at' => '', 'x_signature' => $this->sign($back)]]))
            ->assertRedirect(route('payments.show', $category))->assertSessionHas('error');
    }

    public function test_amount_mismatch_is_not_approved(): void
    {
        $this->fakeBillplz(true, 100); // Billplz reports RM1 paid for a RM20 bill
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $this->actingAs($this->makeUser('facilitator'))->post(route('payments.online', $category));

        $data = ['id' => 'bill_abc', 'paid' => 'true'];
        $this->post(route('payments.billplz.callback'), $data + ['x_signature' => $this->sign($data)]);

        $this->assertSame(0, PaymentSubmission::count());
    }

    public function test_return_after_paying_shows_success(): void
    {
        $this->fakeBillplz(true, 2000);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator');
        $this->actingAs($facilitator)->post(route('payments.online', $category));

        $signed = ['billplzid' => 'bill_abc', 'billplzpaid' => 'true', 'billplzpaid_at' => '2026-11-30 10:00:00 +0800'];
        $this->actingAs($facilitator)->get(route('payments.billplz.return', ['billplz' => ['id' => 'bill_abc', 'paid' => 'true', 'paid_at' => '2026-11-30 10:00:00 +0800', 'x_signature' => $this->sign($signed)]]))
            ->assertRedirect(route('payments.show', $category))->assertSessionHas('success');

        $this->assertSame('approved', PaymentSubmission::sole()->status);
    }

    public function test_button_is_hidden_when_billplz_is_not_set_up(): void
    {
        config(['services.billplz.key' => null]);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($facilitator)->get(route('payments.show', $category))->assertDontSee('Pay online');
        $this->actingAs($facilitator)->post(route('payments.online', $category))->assertNotFound();
    }
}
