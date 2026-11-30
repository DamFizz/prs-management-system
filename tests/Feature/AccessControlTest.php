<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\PaymentCategory;
use App\Models\Program;
use App\Models\User;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    public function test_facilitators_cannot_reach_staff_functions(): void
    {
        $facilitator = $this->makeUser('facilitator');
        $this->actingAs($facilitator);

        $this->get(route('attendance.monitor'))->assertForbidden();
        $this->post(route('attendance.sessions.start'), ['title' => 'x', 'location_id' => $this->hall()->id])->assertForbidden();
        $this->get(route('finance.index'))->assertForbidden();
        $this->get(route('members.index'))->assertForbidden();
        $this->get(route('admin.settings.index'))->assertForbidden();
        $this->get(route('tentative.create'))->assertForbidden();

        // Anyone may connect Telegram for their own notifications.
        $this->get(route('telegram.show'))->assertOk();
    }

    public function test_mt_teachers_and_admin_can_activate_the_punch_card(): void
    {
        foreach (['mt', 'teacher', 'admin'] as $role) {
            $user = $this->makeUser($role);
            $this->actingAs($user)->post(route('attendance.sessions.start'), ['title' => "By {$role}", 'location_id' => $this->hall()->id])
                ->assertRedirect(route('attendance.monitor'));

            $session = AttendanceSession::current();
            $this->assertSame("By {$role}", $session->title);
            $this->actingAs($user)->post(route('attendance.sessions.end', $session))->assertRedirect();
        }
    }

    public function test_teachers_and_mt_lead_with_full_access_except_role_permissions(): void
    {
        foreach (['teacher', 'mt', 'bendahari', 'media'] as $role) {
            $leader = $this->makeUser($role);
            $this->actingAs($leader);

            foreach (['finance.index', 'finance.categories.index', 'telegram.show', 'members.index', 'members.create',
                'attendance.monitor', 'attendance.locations.index', 'attendance.incidents.index', 'tentative.create',
                'reports.index', 'admin.audit-logs.index'] as $route) {
                $this->get(route($route))->assertOk();
            }

            $this->assertTrue($leader->can('payments.verify'), "{$role} can approve payments");
            $this->get(route('admin.roles.index'))->assertForbidden();

            // Teachers also run the settings (Billplz, Telegram...); MT and the other student roles don't.
            $role === 'teacher'
                ? $this->get(route('admin.settings.index'))->assertOk()
                : $this->get(route('admin.settings.index'))->assertForbidden();
        }

        // MT are students too, so they can pay; teachers don't.
        $this->assertTrue($this->makeUser('mt')->can('payments.submit'));
        $this->assertFalse($this->makeUser('teacher')->can('payments.submit'));
    }

    public function test_mt_cannot_manage_higher_ranked_accounts(): void
    {
        $mt = $this->makeUser('mt');
        $teacher = $this->makeUser('teacher');

        $this->actingAs($mt)->get(route('members.index'))->assertOk();
        $this->actingAs($mt)->get(route('members.edit', $teacher))->assertForbidden();
        $this->actingAs($mt)->put(route('members.update', $teacher), ['name' => 'x'])->assertForbidden();
        $this->actingAs($mt)->get(route('members.edit', $this->makeUser('facilitator')))->assertOk();
    }

    public function test_teachers_and_mt_manage_the_tentative(): void
    {
        $teacher = $this->makeUser('teacher');
        $mt = $this->makeUser('mt');

        $this->actingAs($teacher)->post(route('tentative.store'), [
            'title' => 'Orientasi', 'start_date' => today()->toDateString(), 'end_date' => today()->addDay()->toDateString(), 'status' => 'published',
        ])->assertRedirect();
        $program = Program::firstOrFail();

        $this->actingAs($mt)->get(route('tentative.show', $program))->assertOk();
        $this->actingAs($this->makeUser('facilitator'))->delete(route('tentative.destroy', $program))->assertForbidden();
    }

    public function test_draft_programs_are_hidden_from_facilitators(): void
    {
        $program = Program::create(['title' => 'Secret', 'start_date' => today(), 'end_date' => today(), 'status' => 'draft']);

        $this->actingAs($this->makeUser('facilitator'))->get(route('tentative.show', $program))->assertNotFound();
        $this->actingAs($this->makeUser('teacher'))->get(route('tentative.show', $program))->assertOk();
    }

    public function test_admin_cannot_demote_themselves_and_rank_is_enforced(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->put(route('members.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'mt', 'status' => 'active',
        ])->assertRedirect();
        $this->assertTrue($admin->fresh()->hasRole('admin'));

        // A teacher who was given users.manage still can't create an admin or edit one.
        $teacher = $this->makeUser('teacher', ['users.manage']);
        $this->actingAs($teacher)->post(route('members.store'), [
            'name' => 'Sneaky', 'email' => 'sneaky@example.com', 'role' => 'admin', 'status' => 'active',
        ])->assertForbidden();
        $this->actingAs($teacher)->post(route('members.reset-password', $admin))->assertForbidden();
        $this->assertFalse(User::where('email', 'sneaky@example.com')->exists());
    }

    public function test_receipts_and_qr_are_not_public(): void
    {
        $category = PaymentCategory::create(['name' => 'Fee', 'amount' => 10, 'is_active' => true]);

        $this->get(route('payments.qr', $category))->assertRedirect(route('login'));
    }
}
