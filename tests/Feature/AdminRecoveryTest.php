<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AdminRecoveryTest extends TestCase
{
    public function test_recovery_does_nothing_unless_enabled(): void
    {
        $admin = $this->makeUser('admin', [], ['email' => 'boss@example.com', 'must_change_password' => true]);
        config(['prs.admin_recovery' => ['enabled' => false, 'email' => 'boss@example.com', 'password' => 'recovered123', 'name' => 'Boss']]);

        $this->artisan('prs:recover-admin')->assertSuccessful();

        $this->assertTrue($admin->fresh()->must_change_password);
    }

    public function test_recovery_resets_the_admin_password_and_unlocks_the_account(): void
    {
        $admin = $this->makeUser('admin', [], ['email' => 'boss@example.com', 'must_change_password' => true]);
        config(['prs.admin_recovery' => ['enabled' => true, 'email' => 'boss@example.com', 'password' => 'recovered123', 'name' => 'Boss']]);

        $this->artisan('prs:recover-admin')->assertSuccessful();

        $this->assertFalse($admin->fresh()->must_change_password);
        $this->post(route('login'), ['email' => 'boss@example.com', 'password' => 'recovered123'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_admin_cannot_reset_their_own_password_from_members(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post(route('members.reset-password', $admin))->assertSessionHas('error');
        $this->assertFalse($admin->fresh()->must_change_password);
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->assertTrue(User::find($admin->id)->is($admin));
    }
}
