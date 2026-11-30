<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_registration_always_creates_a_facilitator_even_if_a_role_is_injected(): void
    {
        $this->post(route('register'), [
            'name' => 'Ali Bin Abu',
            'email' => 'ALI@Example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'admin',
            'status' => 'active',
            'permissions' => ['users.manage'],
        ])->assertRedirect(route('dashboard'));

        $user = User::where('email', 'ali@example.com')->firstOrFail();
        $this->assertSame(['facilitator'], $user->getRoleNames()->all());
        $this->assertTrue($user->getDirectPermissions()->isEmpty());
        $this->assertNotSame('secret123', $user->password, 'password must be hashed');
        $this->assertAuthenticatedAs($user);
    }

    public function test_duplicate_email_is_rejected_case_insensitively(): void
    {
        $this->makeUser('facilitator', [], ['email' => 'siti@example.com']);

        $this->post(route('register'), [
            'name' => 'Siti Again', 'email' => 'Siti@Example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, User::where('email', 'siti@example.com')->count());
    }

    public function test_registration_can_require_admin_approval(): void
    {
        Setting::put('registration.require_approval', true);

        $this->post(route('register'), [
            'name' => 'New Person', 'email' => 'new@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertRedirect(route('account.pending'));

        $this->get(route('dashboard'))->assertRedirect(route('account.pending'));
    }

    public function test_suspended_accounts_cannot_log_in(): void
    {
        $user = $this->makeUser('facilitator', [], ['status' => User::STATUS_SUSPENDED]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_suspended_while_logged_in_is_signed_out(): void
    {
        $user = $this->makeUser('facilitator');
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->update(['status' => User::STATUS_SUSPENDED]);
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_temporary_password_must_be_changed_first(): void
    {
        $user = $this->makeUser('mt', [], ['must_change_password' => true]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('password.change'));

        $this->actingAs($user)->put(route('password.change.update'), [
            'current_password' => 'password', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertRedirect(route('dashboard'));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_login_and_logout(): void
    {
        $user = $this->makeUser('teacher');

        $this->post(route('login'), ['email' => strtoupper($user->email), 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_reset_link_does_not_reveal_whether_an_email_exists(): void
    {
        $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertSessionHas('status');
    }
}
