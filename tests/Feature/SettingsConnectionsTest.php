<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\BillplzService;
use App\Support\Integrations;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SettingsConnectionsTest extends TestCase
{
    public function test_teacher_connects_billplz_from_the_website_and_it_is_used_straight_away(): void
    {
        config(['services.billplz.key' => null, 'services.billplz.collection_id' => null]);
        Http::fake(['www.billplz-sandbox.com/api/v3/collections/col_ok' => Http::response(['id' => 'col_ok'], 200)]);
        $teacher = $this->makeUser('teacher');

        $this->actingAs($teacher)->put(route('admin.settings.billplz'), [
            'api_key' => 'secret-key-123', 'collection_id' => 'col_ok', 'x_signature' => 'sig-456', 'live' => '0',
        ])->assertRedirect(route('admin.settings.index', ['tab' => 'connections']))->assertSessionHas('success');

        // Stored encrypted, never in plain text.
        $raw = Setting::query()->where('key', 'int.billplz.key')->value('value');
        $this->assertNotSame('secret-key-123', $raw);
        $this->assertSame('secret-key-123', Integrations::get('billplz.key'));

        // A fresh request picks the saved keys up.
        config(['services.billplz.key' => null, 'services.billplz.collection_id' => null]);
        Integrations::apply();
        $this->assertTrue(app(BillplzService::class)->isConfigured());
        $this->assertTrue(app(BillplzService::class)->isSandbox());

        $this->actingAs($teacher)->get(route('admin.settings.index'))->assertOk()->assertSee('Test mode')->assertDontSee('secret-key-123');
    }

    public function test_wrong_billplz_keys_are_not_saved(): void
    {
        Http::fake(['www.billplz-sandbox.com/*' => Http::response(['error' => ['type' => 'Unauthorized']], 401)]);

        $this->actingAs($this->makeUser('admin'))->put(route('admin.settings.billplz'), [
            'api_key' => 'wrong', 'collection_id' => 'col_x',
        ])->assertSessionHasErrors('api_key', null, 'billplz');

        $this->assertNull(Integrations::get('billplz.key'));
    }

    public function test_telegram_is_connected_with_just_the_bot_token(): void
    {
        config(['services.telegram.webhook_secret' => null]);
        Http::fake([
            'api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'PrsKvbpBot']], 200),
            'api.telegram.org/*/setWebhook' => Http::response(['ok' => true], 200),
        ]);

        $this->actingAs($this->makeUser('teacher'))->put(route('admin.settings.telegram'), [
            'bot_token' => '123456789:ABCdefGhIJKlmNoPQRsTUVwxyz0123456789',
        ])->assertSessionHas('success');

        $this->assertSame('PrsKvbpBot', Integrations::get('telegram.bot_username'));
        $this->assertNotEmpty(Integrations::get('telegram.webhook_secret'), 'the webhook secret is made automatically');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/setWebhook') && $r['secret_token'] === Integrations::get('telegram.webhook_secret'));
    }

    public function test_a_rejected_bot_token_is_not_saved(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);

        $this->actingAs($this->makeUser('admin'))->put(route('admin.settings.telegram'), [
            'bot_token' => '123456789:ABCdefGhIJKlmNoPQRsTUVwxyz0123456789',
        ])->assertSessionHasErrors('bot_token', null, 'telegram');

        $this->assertNull(Integrations::get('telegram.bot_token'));
    }

    public function test_the_auto_check_link_works_with_its_token(): void
    {
        config(['services.cron.token' => null]);
        $this->actingAs($this->makeUser('admin'))->get(route('admin.settings.index'))->assertOk();

        $token = Integrations::get('cron.token');
        $this->assertNotEmpty($token);
        auth()->logout();

        $this->get(route('cron.tick', ['token' => $token]))->assertOk();
        $this->get(route('cron.tick', ['token' => 'nope']))->assertForbidden();
    }

    public function test_only_the_basics_change_when_the_basics_form_is_saved(): void
    {
        Setting::put('attendance.roll_call_min', 9);

        $this->actingAs($this->makeUser('teacher'))->put(route('admin.settings.update'), [
            'attendance__radius_m' => 60, 'registration__require_approval' => '1',
        ])->assertSessionHas('success');

        $this->assertSame(60, Setting::int('attendance.radius_m'));
        $this->assertTrue(Setting::get('registration.require_approval'));
        $this->assertSame(9, Setting::int('attendance.roll_call_min'), 'fields not on the form keep their value');
    }

    public function test_mt_and_facilitators_cannot_open_settings(): void
    {
        $this->actingAs($this->makeUser('mt'))->get(route('admin.settings.index'))->assertForbidden();
        $this->actingAs($this->makeUser('facilitator'))->put(route('admin.settings.billplz'), ['collection_id' => 'x'])->assertForbidden();
    }

    public function test_admin_sets_a_roles_permissions_and_can_reset_them(): void
    {
        $admin = $this->makeUser('admin');
        $teacher = $this->makeUser('teacher');
        $this->assertTrue($teacher->can('settings.manage'));
        $this->assertFalse($teacher->can('roles.manage'), 'changing permissions stays with the admin');

        $this->actingAs($admin)->get(route('admin.roles.index', ['role' => 'teacher']))->assertOk()->assertSee('Powerful');

        $this->actingAs($admin)->put(route('admin.roles.update'), ['role' => 'teacher', 'permissions' => ['tentative.view', 'users.view']])
            ->assertRedirect(route('admin.roles.index', ['role' => 'teacher']));
        $this->assertSame(['tentative.view', 'users.view'], Role::findByName('teacher')->permissions->pluck('name')->sort()->values()->all());
        $this->assertFalse($teacher->fresh()->can('settings.manage'));

        // Other roles are untouched by saving one role.
        $this->assertTrue(Role::findByName('mt')->hasPermissionTo('payments.verify'));

        $this->actingAs($admin)->put(route('admin.roles.update'), ['role' => 'teacher', 'reset' => '1']);
        $this->assertTrue($teacher->fresh()->can('settings.manage'));

        // The admin role itself can never be edited.
        $this->actingAs($admin)->put(route('admin.roles.update'), ['role' => 'admin', 'permissions' => []])->assertSessionHasErrors('role');
        $this->actingAs($teacher->fresh())->put(route('admin.roles.update'), ['role' => 'mt', 'permissions' => []])->assertForbidden();
    }
}
