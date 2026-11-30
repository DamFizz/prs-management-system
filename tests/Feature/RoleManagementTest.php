<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\Access;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    public function test_bendahari_and_media_have_leader_access(): void
    {
        $bendahari = $this->makeUser('bendahari');
        $media = $this->makeUser('media');

        $this->assertSame('Bendahari', $bendahari->roleLabel());
        $this->actingAs($bendahari)->get(route('finance.categories.index'))->assertOk();
        $this->actingAs($bendahari)->get(route('telegram.show'))->assertOk();
        $this->assertTrue($bendahari->can('payments.verify'));
        $this->assertTrue($media->can('announcements.manage'));
        $this->assertFalse($media->can('settings.manage'));
    }

    public function test_existing_roles_receive_widened_defaults_once_on_deploy(): void
    {
        $mt = Role::findByName('mt');
        $mt->syncPermissions(['users.view']);
        Setting::put(RolesAndPermissionsSeeder::VERSION_KEY, 1);

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->assertTrue($mt->fresh()->hasPermissionTo('payments.verify'));

        // After the upgrade, a permission the admin switches off stays off on later deploys.
        $mt->revokePermissionTo('payments.verify');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->assertFalse($mt->fresh()->hasPermissionTo('payments.verify'));
    }

    public function test_only_admin_can_add_and_delete_roles(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($this->makeUser('teacher'))->post(route('admin.roles.store'), ['label' => 'Setiausaha', 'level' => 50])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.roles.store'), ['label' => 'Setiausaha', 'level' => 50, 'copy_from' => 'mt'])->assertRedirect();
        $role = Role::findByName('setiausaha');
        $this->assertSame('Setiausaha', Access::roleLabel('setiausaha'));
        $this->assertTrue($role->hasPermissionTo('attendance.toggle'));

        // The new role can be given to people.
        $member = $this->makeUser('facilitator');
        $this->actingAs($admin)->put(route('members.update', $member), [
            'name' => $member->name, 'email' => $member->email, 'role' => 'setiausaha', 'status' => 'active',
        ])->assertRedirect();
        $this->assertTrue($member->fresh()->hasRole('setiausaha'));

        // Can't delete while people have it; built-in roles can never be deleted.
        $this->actingAs($admin)->delete(route('admin.roles.destroy', $role))->assertSessionHas('error');
        $this->actingAs($admin)->delete(route('admin.roles.destroy', Role::findByName('mt')))->assertSessionHas('error');

        $member->syncRoles(['facilitator']);
        $this->actingAs($admin)->delete(route('admin.roles.destroy', $role))->assertSessionHas('success');
        $this->assertNull(Role::where('name', 'setiausaha')->first());
    }

    public function test_a_person_can_hold_several_roles(): void
    {
        $admin = $this->makeUser('admin');
        $member = $this->makeUser('mt', [], ['name' => 'Afrina']);

        $this->actingAs($admin)->put(route('members.update', $member), [
            'name' => 'Afrina', 'email' => $member->email, 'roles' => ['mt', 'bendahari'], 'status' => 'active',
        ])->assertRedirect(route('members.show', $member));

        $member->refresh();
        $this->assertTrue($member->hasRole('mt') && $member->hasRole('bendahari'));
        $this->assertSame('Majlis Tertinggi · Bendahari', $member->roleLabel());
        $this->actingAs($admin)->get(route('members.index', ['role' => 'bendahari']))->assertSee('Afrina');

        // Rank is judged by the highest role ticked.
        $this->actingAs($this->makeUser('mt'))->put(route('members.update', $this->makeUser('facilitator')), [
            'name' => 'X', 'email' => 'x@example.com', 'roles' => ['facilitator', 'teacher'], 'status' => 'active',
        ])->assertForbidden();

        // At least one role is required.
        $this->actingAs($admin)->put(route('members.update', $member), [
            'name' => 'Afrina', 'email' => $member->email, 'roles' => [], 'status' => 'active',
        ])->assertSessionHasErrors('roles');
    }
}
