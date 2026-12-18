<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Support\Maintenance;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    public function test_admin_closes_payments_and_payers_see_when_it_is_back_and_what_to_do(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->put(route('admin.settings.maintenance', 'payments'), [
            'on' => '1',
            'until' => now()->addHours(2)->format('Y-m-d\TH:i'),
            'message' => 'Adding new shirt sizes',
            'alternative' => 'Pay the treasurer in cash and keep your receipt.',
        ])->assertRedirect(route('admin.settings.index', ['tab' => 'maintenance']));

        $facilitator = $this->makeUser('facilitator');
        $this->actingAs($facilitator)->get(route('payments.index'))
            ->assertStatus(503)->assertHeader('Retry-After')
            ->assertSee('Payments is under maintenance')->assertSee('Adding new shirt sizes')
            ->assertSee('Expected back')->assertSee('Pay the treasurer in cash and keep your receipt.');

        // Other parts still work, and the dashboard says what's closed.
        $this->actingAs($facilitator)->get(route('dashboard'))->assertOk()->assertSee('is under maintenance');
        $this->actingAs($facilitator)->get(route('tentative.index'))->assertOk();

        // Admins still get in, with a notice.
        Maintenance::close('tentative', ['until' => null, 'message' => null, 'alternative' => null]);
        $this->actingAs($facilitator)->get(route('tentative.index'))->assertStatus(503);
        $this->actingAs($admin)->get(route('tentative.index'))->assertOk()->assertSee('closed for maintenance');
        Maintenance::open('tentative');

        // Apps asking for JSON get a clear answer.
        $this->actingAs($facilitator)->getJson(route('payments.index'))->assertStatus(503)->assertJsonPath('alternative', 'Pay the treasurer in cash and keep your receipt.');

        // Reopen.
        $this->actingAs($admin)->put(route('admin.settings.maintenance', 'payments'), ['on' => '0']);
        $this->actingAs($facilitator)->get(route('payments.index'))->assertOk();
    }

    public function test_payment_callbacks_and_sign_in_are_never_closed(): void
    {
        Maintenance::close('everything', ['until' => null, 'message' => null, 'alternative' => null]);

        $this->get(route('login'))->assertOk();
        $this->get(route('ping'))->assertOk();
        $this->post(route('payments.toyyibpay.callback'), [])->assertStatus(200);
        $this->actingAs($this->makeUser('facilitator'))->get(route('dashboard'))->assertStatus(503)->assertSee('PRS is under maintenance');
        $this->actingAs($this->makeUser('admin'))->get(route('admin.settings.index'))->assertOk();
    }

    public function test_the_offline_page_is_there_for_the_service_worker(): void
    {
        $this->assertFileExists(public_path('offline.html'));
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("'/offline.html'", $sw);
        $this->assertStringContainsString("request.mode === 'navigate'", $sw);
        $this->assertTrue(PaymentCategory::query()->count() >= 0);
    }
}
