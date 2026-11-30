<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Models\Program;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Every page each role can open renders without errors, with realistic data present.
 */
class PagesRenderTest extends TestCase
{
    public function test_every_page_renders_for_every_role(): void
    {
        $this->seed(DemoSeeder::class);
        $teacher = $this->makeUser('teacher');
        $session = $this->activeSession($teacher);
        $facilitator = User::where('email', 'facilitator1@prs.local')->firstOrFail();
        $this->clockIn($facilitator)->assertOk();
        $category = PaymentCategory::firstOrFail();
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => UploadedFile::fake()->image('r.png')]);

        $program = Program::firstOrFail();
        $record = AttendanceRecord::firstOrFail();
        $submission = PaymentSubmission::firstOrFail();

        $pages = [
            'facilitator' => ['dashboard', 'attendance.index', 'attendance.history', 'tentative.index', ['tentative.show', $program], 'payments.index', ['payments.show', $category], 'announcements.index', 'notifications.index', 'profile.edit', 'password.change'],
            'mt' => ['dashboard', 'attendance.monitor', 'attendance.sessions.index', ['attendance.sessions.show', $session], ['attendance.records.show', $record], 'attendance.incidents.index', 'tentative.index', ['tentative.show', $program], 'finance.index', ['finance.submissions.show', $submission], 'members.index', ['members.show', $facilitator], 'reports.index'],
            'teacher' => ['dashboard', 'attendance.monitor', 'attendance.locations.index', 'tentative.create', ['tentative.edit', $program], 'finance.index', 'finance.categories.index', 'finance.categories.create', ['finance.categories.edit', $category], 'reports.index', 'admin.settings.index'],
            'admin' => ['dashboard', 'members.index', 'members.create', ['members.edit', $facilitator], 'admin.roles.index', 'admin.settings.index', 'admin.audit-logs.index', 'telegram.show', 'reports.index'],
        ];

        foreach ($pages as $role => $routes) {
            $user = $role === 'teacher' ? $teacher : $this->makeUser($role, $role === 'mt' ? Access::FINANCE_TEAM : []);

            foreach ($routes as $route) {
                [$name, $param] = is_array($route) ? $route : [$route, null];
                $this->actingAs($user)->get(route($name, $param))->assertOk();
            }
        }

        $this->actingAs($teacher)->get(route('attendance.sessions.export', $session))->assertOk();
        $this->actingAs($teacher)->get(route('reports.attendance-csv'))->assertOk();
    }

    public function test_staff_are_sent_from_the_punch_card_to_the_monitor(): void
    {
        $this->actingAs($this->makeUser('teacher'))->get(route('attendance.index'))->assertRedirect(route('attendance.monitor'));
    }
}
