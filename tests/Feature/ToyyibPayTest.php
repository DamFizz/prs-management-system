<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Models\PaymentCheckout;
use App\Models\PaymentRosterEntry;
use App\Models\PaymentSubmission;
use App\Notifications\PaymentStatusChanged;
use App\Support\Integrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ToyyibPayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.billplz.key' => null,
            'services.toyyibpay.secret' => 'tp-secret',
            'services.toyyibpay.category' => 'cat123',
            'services.toyyibpay.sandbox' => true,
            'services.toyyibpay.payer_fee' => true,
        ]);
    }

    private function fakeToyyib(string $status, string $amount): void
    {
        Http::fake([
            'dev.toyyibpay.com/index.php/api/createBill' => Http::response([['BillCode' => 'abc123xy']], 200),
            'dev.toyyibpay.com/index.php/api/getBillTransactions' => Http::response([
                ['billpaymentStatus' => $status, 'billpaymentAmount' => $amount, 'billExternalReferenceNo' => 'C1', 'billpaymentInvoiceNo' => 'TP123'],
            ], 200),
        ]);
    }

    private function hash(array $d): string
    {
        return md5('tp-secret'.$d['status'].$d['order_id'].$d['refno'].'ok');
    }

    public function test_payer_without_a_phone_is_asked_once_then_sent_to_toyyibpay(): void
    {
        $this->fakeToyyib('2', '0.00');
        $category = PaymentCategory::create(['name' => 'Yuran PRS 2026', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => null]);

        $this->actingAs($facilitator)->get(route('payments.show', $category))->assertSee('Pay online')->assertSee('Your phone number')->assertSee('ToyyibPay');

        $this->actingAs($facilitator)->post(route('payments.online', $category))->assertSessionHasErrors('phone');

        $this->actingAs($facilitator)->post(route('payments.online', $category), ['phone' => '012-345 6789'])
            ->assertRedirect('https://dev.toyyibpay.com/abc123xy');

        $this->assertSame('0123456789', $facilitator->fresh()->phone);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/createBill')
            && (int) $r['billAmount'] === 2000 && $r['categoryCode'] === 'cat123' && $r['billPhone'] === '0123456789'
            && $r['billChargeToCustomer'] === '0' && $r['billName'] === 'PRS Yuran PRS 2026'
            && ! preg_match('/[^A-Za-z0-9 _]/', $r['billDescription']));
        $this->assertSame('toyyibpay', PaymentCheckout::sole()->gateway);
        $this->assertSame(0, PaymentSubmission::count());
    }

    public function test_paid_bill_is_approved_once_from_the_callback(): void
    {
        Notification::fake();
        $this->fakeToyyib('1', '21.00'); // RM20 + RM1 fee paid by the payer
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => '0123456789']);
        $this->actingAs($facilitator)->post(route('payments.online', $category));
        auth()->logout();

        $data = ['refno' => 'TP123', 'status' => '1', 'reason' => 'Approved', 'billcode' => 'abc123xy', 'order_id' => 'C1', 'amount' => '21.00'];
        $this->post(route('payments.toyyibpay.callback'), $data + ['hash' => $this->hash($data)])->assertOk();
        $this->post(route('payments.toyyibpay.callback'), $data + ['hash' => $this->hash($data)])->assertOk();

        $submission = PaymentSubmission::sole();
        $this->assertSame('approved', $submission->status);
        $this->assertSame('toyyibpay', $submission->method);
        $this->assertSame('20.00', $submission->amount);
        $this->assertSame('ToyyibPay', $submission->gatewayLabel());
        Notification::assertSentToTimes($facilitator, PaymentStatusChanged::class, 1);
        $this->assertSame('paid', PaymentRosterEntry::where('user_id', $facilitator->id)->value('status'));

        $this->actingAs($this->makeUser('teacher'))->get(route('finance.submissions.show', $submission))->assertSee('Paid online through ToyyibPay');
    }

    public function test_forged_unpaid_or_short_payments_are_never_approved(): void
    {
        // What ToyyibPay itself reports for the bill, changed step by step below.
        $state = ['status' => '1', 'amount' => '20.00'];
        Http::fake([
            'dev.toyyibpay.com/index.php/api/createBill' => Http::response([['BillCode' => 'abc123xy']], 200),
            'dev.toyyibpay.com/index.php/api/getBillTransactions' => function () use (&$state) {
                return Http::response([['billpaymentStatus' => $state['status'], 'billpaymentAmount' => $state['amount']]], 200);
            },
        ]);

        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => '0123456789']);
        $this->actingAs($facilitator)->post(route('payments.online', $category));
        $data = ['refno' => 'X', 'status' => '1', 'billcode' => 'abc123xy', 'order_id' => 'C1'];

        // A notice with a made-up hash while ToyyibPay says the bill is unpaid: nothing happens.
        $state = ['status' => '2', 'amount' => '0.00'];
        $this->post(route('payments.toyyibpay.callback'), $data + ['hash' => 'nope'])->assertOk();
        $this->assertSame(0, PaymentSubmission::count());

        // Correct hash, but ToyyibPay itself says the payment failed.
        $state = ['status' => '3', 'amount' => '20.00'];
        $this->post(route('payments.toyyibpay.callback'), $data + ['hash' => $this->hash($data)]);
        $this->assertSame(0, PaymentSubmission::count());

        // Paid, but less than what is owed.
        $state = ['status' => '1', 'amount' => '1.00'];
        $this->post(route('payments.toyyibpay.callback'), $data + ['hash' => $this->hash($data)]);
        $this->assertSame(0, PaymentSubmission::count());

        // Coming back with ?status_id=1 in the link proves nothing either.
        $this->actingAs($facilitator)->get(route('payments.toyyibpay.return', ['status_id' => 1, 'billcode' => 'abc123xy', 'order_id' => 'C1']))
            ->assertRedirect(route('payments.show', $category))->assertSessionHas('error');
        $this->assertSame(0, PaymentSubmission::count());
    }

    public function test_duitnow_qr_is_offered_when_switched_on(): void
    {
        config(['services.toyyibpay.secret' => null, 'services.toyyibpay.category' => null]);
        Http::fake([
            'dev.toyyibpay.com/index.php/api/createCategory' => Http::response([['CategoryCode' => 'cat9']], 200),
            'dev.toyyibpay.com/index.php/api/createBill' => Http::response([['BillCode' => 'qrbill01']], 200),
        ]);

        $this->actingAs($this->makeUser('teacher'))->put(route('admin.settings.toyyibpay'), ['secret_key' => 'abc-123-def', 'payer_fee' => '1', 'duitnow' => '1'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'DuitNow QR will be offered'));
        $this->assertTrue(Integrations::get('toyyibpay.duitnow'));

        $category = PaymentCategory::create(['name' => 'Baju', 'amount' => 35, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => '0123456789']);
        $this->actingAs($facilitator)->get(route('payments.show', $category))->assertSee('DuitNow QR');
        $this->actingAs($facilitator)->post(route('payments.online', $category))->assertRedirect('https://dev.toyyibpay.com/qrbill01');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/createBill') && $r['enableDuitNowQR'] === '1' && $r['chargeDuitNowQR'] === '1');
    }

    public function test_when_toyyibpay_refuses_qr_online_banking_still_works_and_the_reason_is_shown(): void
    {
        config(['services.toyyibpay.duitnow' => true]);
        Integrations::put('toyyibpay.duitnow', true);
        Http::fake([
            'dev.toyyibpay.com/index.php/api/createBill' => function ($request) {
                return isset($request['enableDuitNowQR'])
                    ? Http::response(['status' => 'error', 'msg' => 'DuitNow QR is not activated'], 200)
                    : Http::response([['BillCode' => 'fpxonly1']], 200);
            },
        ]);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => '0123456789']);

        $this->actingAs($facilitator)->post(route('payments.online', $category))->assertRedirect('https://dev.toyyibpay.com/fpxonly1');

        $this->assertFalse(Integrations::get('toyyibpay.duitnow'));
        $this->actingAs($this->makeUser('admin'))->get(route('admin.settings.index'))
            ->assertSee('ToyyibPay refused DuitNow QR')->assertSee('DuitNow QR is not activated');
    }

    public function test_paid_by_qr_without_coming_back_is_picked_up_later(): void
    {
        $state = ['status' => '2', 'amount' => '0.00'];
        Http::fake([
            'dev.toyyibpay.com/index.php/api/createBill' => Http::response([['BillCode' => 'abc123xy']], 200),
            'dev.toyyibpay.com/index.php/api/getBillTransactions' => function () use (&$state) {
                return Http::response([['billpaymentStatus' => $state['status'], 'billpaymentAmount' => $state['amount']]], 200);
            },
        ]);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => '0123456789']);
        $this->actingAs($facilitator)->post(route('payments.online', $category));

        // Paid in the banking app; no callback ever arrived and they never came back.
        $state = ['status' => '1', 'amount' => '20.00'];

        // The auto-check (cron) finds it.
        $this->travel(5)->minutes();
        $this->get(route('cron.tick', ['token' => Integrations::cronToken()]))->assertOk();
        $this->assertSame('approved', PaymentSubmission::sole()->status);
    }

    public function test_opening_the_payment_page_picks_up_a_finished_payment(): void
    {
        $this->fakeToyyib('1', '20.00');
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => '0123456789']);
        $this->actingAs($facilitator)->post(route('payments.online', $category));

        $this->actingAs($facilitator)->get(route('payments.show', $category))->assertOk()->assertSee('already approved');
        $this->assertSame('approved', PaymentSubmission::sole()->status);
    }

    public function test_a_bill_made_before_qr_was_turned_on_is_not_reused(): void
    {
        Http::fake([
            'dev.toyyibpay.com/index.php/api/createBill' => Http::sequence()
                ->push([['BillCode' => 'oldbill1']])
                ->push([['BillCode' => 'newbill2']]),
        ]);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => '0123456789']);

        $this->actingAs($facilitator)->post(route('payments.online', $category))->assertRedirect('https://dev.toyyibpay.com/oldbill1');
        // Pressing again straight away reuses the same bill.
        $this->actingAs($facilitator)->post(route('payments.online', $category))->assertRedirect('https://dev.toyyibpay.com/oldbill1');

        $this->travel(1)->minutes();
        Integrations::put('toyyibpay.duitnow', true); // QR switched on in Settings
        $this->travel(1)->minutes();

        $this->actingAs($facilitator)->post(route('payments.online', $category))->assertRedirect('https://dev.toyyibpay.com/newbill2');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/createBill') && ($r['enableDuitNowQR'] ?? null) === '1');
    }

    public function test_online_payment_can_be_switched_off_for_one_category(): void
    {
        Http::fake();
        $category = PaymentCategory::create(['name' => 'Tunai', 'amount' => 10, 'is_active' => true, 'online_enabled' => false]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => '0123456789']);

        $this->actingAs($facilitator)->get(route('payments.show', $category))
            ->assertDontSee('online')->assertSee('Upload your receipt');
        $this->actingAs($facilitator)->post(route('payments.online', $category))->assertSessionHasErrors('online');
        Http::assertNothingSent();

        $this->actingAs($this->makeUser('teacher'))->put(route('finance.categories.update', $category), [
            'name' => 'Tunai', 'amount' => 10, 'is_active' => '1', 'online_enabled' => '1',
        ]);
        $this->assertTrue($category->fresh()->online_enabled);
        $this->actingAs($facilitator)->get(route('payments.show', $category))->assertSee('Pay RM 10.00 online');
    }

    public function test_coming_back_after_paying_shows_success(): void
    {
        $this->fakeToyyib('1', '20.00');
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator', [], ['phone' => '0123456789']);
        $this->actingAs($facilitator)->post(route('payments.online', $category));

        $this->actingAs($facilitator)->get(route('payments.toyyibpay.return', ['status_id' => 1, 'billcode' => 'abc123xy', 'order_id' => 'C1']))
            ->assertRedirect(route('payments.show', $category))->assertSessionHas('success');
        $this->assertSame('approved', PaymentSubmission::sole()->status);
    }

    public function test_teacher_connects_toyyibpay_with_only_the_secret_key(): void
    {
        config(['services.toyyibpay.secret' => null, 'services.toyyibpay.category' => null]);
        Http::fake(['dev.toyyibpay.com/index.php/api/createCategory' => Http::response([['CategoryCode' => 'newcat99']], 200)]);

        $this->actingAs($this->makeUser('teacher'))->put(route('admin.settings.toyyibpay'), [
            'secret_key' => 'w5x7srq7-pdpk-0m4y-bpkm-5ijb6pl7c0ah', 'live' => '0', 'payer_fee' => '1',
        ])->assertRedirect(route('admin.settings.index', ['tab' => 'connections']))->assertSessionHas('success');

        $this->assertSame('w5x7srq7-pdpk-0m4y-bpkm-5ijb6pl7c0ah', Integrations::get('toyyibpay.secret'));
        $this->assertSame('newcat99', Integrations::get('toyyibpay.category'));
        $this->assertTrue(Integrations::get('toyyibpay.sandbox'));
    }

    public function test_a_wrong_toyyibpay_key_is_not_saved(): void
    {
        config(['services.toyyibpay.secret' => null, 'services.toyyibpay.category' => null]);
        Http::fake(['dev.toyyibpay.com/*' => Http::response('[KEY-DID-NOT-EXIST]', 200)]);

        $this->actingAs($this->makeUser('admin'))->put(route('admin.settings.toyyibpay'), ['secret_key' => 'wrong-key'])
            ->assertSessionHasErrors('secret_key', null, 'toyyibpay');

        $this->assertNull(Integrations::get('toyyibpay.secret'));
    }

    public function test_dashboard_shows_money_collected_to_teachers_but_not_facilitators(): void
    {
        $fee = PaymentCategory::create(['name' => 'Yuran PRS', 'amount' => 20, 'is_active' => true]);
        $shirt = PaymentCategory::create(['name' => 'Baju', 'amount' => 35, 'is_active' => true]);
        $payer = $this->makeUser('facilitator');

        PaymentSubmission::create(['user_id' => $payer->id, 'category_id' => $shirt->id, 'amount' => 40, 'method' => 'toyyibpay', 'submitted_at' => now(), 'status' => 'approved', 'verified_at' => now()]);
        PaymentSubmission::create(['user_id' => $payer->id, 'category_id' => $fee->id, 'amount' => 20, 'method' => 'receipt', 'submitted_at' => now(), 'status' => 'pending']);
        // Money recorded from an imported list (paid in cash before PRS).
        PaymentRosterEntry::create(['category_id' => $fee->id, 'name' => 'Ali', 'name_key' => 'ALI', 'amount_paid' => 20, 'status' => 'paid']);
        PaymentRosterEntry::create(['category_id' => $fee->id, 'name' => 'Abu', 'name_key' => 'ABU', 'amount_paid' => 10, 'status' => 'partial']);

        $this->actingAs($this->makeUser('teacher'))->get(route('dashboard'))->assertOk()
            ->assertSee('Money collected')
            ->assertSee('RM 70.00')          // 40 (shirt) + 30 (fee list)
            ->assertSee('RM 20.00 waiting to be checked', false)
            ->assertSee('/ 40', false);       // 2 people on the fee list x RM20

        // Finance and Reports show the very same total.
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('finance.index'))->assertOk()->assertSee('RM 70.00');
        $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertSee('RM 70.00');

        $this->actingAs($payer)->get(route('dashboard'))->assertOk()->assertDontSee('Money collected');
    }
}
