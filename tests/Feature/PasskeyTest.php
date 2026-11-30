<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('auth.require_passkey', true);
        $this->withHeader('User-Agent', self::PHONE);
    }

    private const PHONE = 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

    private const PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    public function test_pcs_and_laptops_are_never_asked_to_set_up_fingerprint(): void
    {
        $user = $this->makeUser('teacher');

        $this->withHeader('User-Agent', self::PC)->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->withHeader('User-Agent', self::PC)->get(route('profile.edit'))->assertOk()->assertDontSee('Add this device');

        auth()->logout();
        $this->withHeader('User-Agent', self::PC)->get(route('login'))->assertOk()->assertDontSee('Log in with fingerprint / Face ID');
    }

    public function test_iphones_are_detected_as_phones(): void
    {
        $user = $this->makeUser('facilitator');

        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1')
            ->actingAs($user)->get(route('dashboard'))->assertRedirect(route('passkeys.setup'));
    }

    private function giveDeviceKey(User $user): void
    {
        $user->makeWebAuthnCredential([
            'id' => 'cred-'.$user->id,
            'user_id' => '00000000-0000-4000-8000-'.str_pad((string) $user->id, 12, '0', STR_PAD_LEFT),
            'alias' => 'Android phone',
            'counter' => 0,
            'rp_id' => 'localhost',
            'origin' => 'http://localhost',
            'aaguid' => null,
            'public_key' => 'test-public-key',
            'attestation_format' => 'none',
        ])->save();
    }

    public function test_after_login_everyone_must_set_up_fingerprint_or_face_first(): void
    {
        $user = $this->makeUser('facilitator');

        $this->actingAs($user)->get(route('payments.index'))->assertRedirect(route('passkeys.setup'));
        $this->actingAs($user)->get(route('passkeys.setup'))->assertOk()->assertSee('Set up fingerprint / Face ID');
        $this->actingAs($user)->getJson(route('attendance.status'))->assertForbidden();
    }

    public function test_devices_without_biometrics_can_continue_with_password(): void
    {
        $user = $this->makeUser('teacher');
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('passkeys.setup'));

        $this->actingAs($user)->post(route('passkeys.skip'))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_users_with_a_registered_device_go_straight_in(): void
    {
        $user = $this->makeUser('mt');
        $this->giveDeviceKey($user);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('passkeys.setup'))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Android phone');
    }

    public function test_password_change_comes_before_passkey_setup(): void
    {
        $user = $this->makeUser('teacher', [], ['must_change_password' => true]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('password.change'));
    }

    public function test_admin_can_turn_the_requirement_off(): void
    {
        Setting::put('auth.require_passkey', false);

        $this->actingAs($this->makeUser('facilitator'))->get(route('dashboard'))->assertOk();
    }

    public function test_ceremony_endpoints_answer_with_challenges(): void
    {
        $user = $this->makeUser('facilitator');

        $this->actingAs($user)->postJson(route('webauthn.register.options'))
            ->assertOk()
            ->assertJsonStructure(['challenge', 'rp', 'user', 'pubKeyCredParams'])
            ->assertJsonPath('authenticatorSelection.residentKey', 'required')
            ->assertJsonPath('authenticatorSelection.userVerification', 'required');

        auth()->logout();
        $this->postJson(route('webauthn.login.options'))->assertOk()->assertJsonStructure(['challenge']);
    }

    public function test_a_user_can_remove_a_device(): void
    {
        $user = $this->makeUser('facilitator');
        $this->giveDeviceKey($user);

        $this->actingAs($user)->delete(route('passkeys.destroy', 'cred-'.$user->id))->assertRedirect();
        $this->assertFalse($user->fresh()->hasPasskey());
    }

    public function test_login_page_offers_fingerprint_login(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Log in with fingerprint / Face ID');
    }

    public function test_logging_out_does_not_immediately_reprompt_for_fingerprint(): void
    {
        $user = $this->makeUser('facilitator');
        $this->giveDeviceKey($user);

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'))->assertSessionHas('logged_out', true);
    }

    public function test_login_with_remembered_email_names_the_key_so_android_can_find_it(): void
    {
        $user = $this->makeUser('facilitator', [], ['email' => 'ali@example.com']);
        $this->giveDeviceKey($user);

        $this->postJson(route('webauthn.login.options'), ['email' => 'ALI@example.com'])
            ->assertOk()
            ->assertJsonPath('allowCredentials.0.id', 'cred-'.$user->id);

        $this->postJson(route('webauthn.login.options'), ['email' => 'nobody@example.com'])
            ->assertOk()
            ->assertJsonMissingPath('allowCredentials.0');
    }
}
