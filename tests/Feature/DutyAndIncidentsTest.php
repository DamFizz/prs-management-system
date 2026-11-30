<?php

namespace Tests\Feature;

use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Notifications\AttendanceSessionStarted;
use App\Services\MaintenanceService;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DutyAndIncidentsTest extends TestCase
{
    public function test_only_people_on_duty_see_the_punch_card_and_can_clock_in(): void
    {
        Notification::fake();
        $onDuty = $this->makeUser('facilitator', [], ['name' => 'Bertugas']);
        $offDuty = $this->makeUser('facilitator', [], ['name' => 'Cuti']);
        $mt = $this->makeUser('mt');

        $this->actingAs($mt)->post(route('attendance.sessions.start'), [
            'title' => 'Hari 1', 'location_id' => $this->hall()->id, 'duty_mode' => 'some', 'duty' => [$onDuty->id],
        ])->assertRedirect(route('attendance.monitor'));

        Notification::assertSentTo($onDuty, AttendanceSessionStarted::class);
        Notification::assertNotSentTo($offDuty, AttendanceSessionStarted::class);

        $this->actingAs($offDuty)->get(route('dashboard'))->assertDontSee(route('attendance.index'));
        $this->actingAs($offDuty)->get(route('attendance.index'))->assertRedirect(route('dashboard'));
        $this->clockIn($offDuty)->assertStatus(422);

        $this->actingAs($onDuty)->get(route('dashboard'))->assertSee(route('attendance.index'));
        $this->clockIn($onDuty)->assertOk();

        // The live board only counts people on duty as "not clocked in".
        $this->actingAs($mt)->getJson(route('attendance.monitor.data'))->assertJsonPath('counts.not_in', 0);
        $this->assertSame(1, AttendanceRecord::count());
    }

    public function test_duty_list_can_change_during_the_session(): void
    {
        Notification::fake();
        $a = $this->makeUser('facilitator');
        $b = $this->makeUser('facilitator');
        $teacher = $this->makeUser('teacher');
        $this->actingAs($teacher)->post(route('attendance.sessions.start'), ['title' => 'x', 'location_id' => $this->hall()->id, 'duty_mode' => 'some', 'duty' => [$a->id]]);
        $session = AttendanceSession::current();

        $this->actingAs($teacher)->put(route('attendance.sessions.duty', $session), ['duty_mode' => 'some', 'duty' => [$a->id, $b->id]])->assertSessionHas('success');
        Notification::assertSentTo($b, AttendanceSessionStarted::class);
        $this->assertTrue($session->isOnDuty($b));

        $this->actingAs($teacher)->put(route('attendance.sessions.duty', $session), ['duty_mode' => 'some', 'duty' => []])->assertSessionHas('error');
        $this->actingAs($teacher)->put(route('attendance.sessions.duty', $session), ['duty_mode' => 'all'])->assertSessionHas('success');
        $this->assertFalse($session->hasDutyList());
        $this->assertTrue($session->isOnDuty($this->makeUser('facilitator')));
    }

    public function test_everyone_mode_still_works_as_before(): void
    {
        $this->actingAs($this->makeUser('mt'))->post(route('attendance.sessions.start'), ['title' => 'x', 'location_id' => $this->hall()->id, 'duty_mode' => 'all']);
        $this->clockIn($this->makeUser('facilitator'))->assertOk();
    }

    public function test_incidents_can_be_cleared_one_by_one_or_all_at_once(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);
        $record = AttendanceRecord::firstOrFail();
        $make = fn (string $type, string $status = 'open') => AttendanceIncident::create(['record_id' => $record->id, 'session_id' => $record->session_id, 'user_id' => $facilitator->id, 'type' => $type, 'status' => $status, 'detected_at' => now(), 'details' => 'x']);
        $one = $make(AttendanceIncident::SUSPECTED_PONTENG);
        $make(AttendanceIncident::LONG_SIGNAL_LOSS);
        $make(AttendanceIncident::SUSPICIOUS_GPS, 'dismissed');
        $teacher = $this->makeUser('teacher');

        $this->actingAs($this->makeUser('facilitator'))->post(route('attendance.incidents.clear', $one))->assertForbidden();
        $this->actingAs($teacher)->post(route('attendance.incidents.clear', $one))->assertSessionHas('success');
        $this->assertSame('cleared', $one->fresh()->status);
        $this->actingAs($teacher)->get(route('attendance.incidents.index', ['status' => 'all']))->assertDontSee('Suspected ponteng</span>', false);

        $this->actingAs($teacher)->post(route('attendance.incidents.clear-all'), ['status' => 'open'])->assertSessionHas('success', '1 incident(s) cleared.');
        $this->assertSame(1, AttendanceIncident::where('status', '!=', 'cleared')->count()); // the dismissed one stays

        // A cleared incident is not raised again for the same record.
        app(MaintenanceService::class)->tick();
        $this->assertSame(0, AttendanceIncident::where('status', 'open')->count());
    }

    public function test_lower_rank_cannot_clear_what_a_higher_rank_decided(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);
        $record = AttendanceRecord::firstOrFail();
        $incident = AttendanceIncident::create(['record_id' => $record->id, 'session_id' => $record->session_id, 'user_id' => $facilitator->id, 'type' => 'suspected_ponteng', 'status' => 'confirmed', 'reviewer_level' => 80, 'detected_at' => now(), 'details' => 'x']);

        $this->actingAs($this->makeUser('mt'))->post(route('attendance.incidents.clear', $incident))->assertSessionHas('error');
        $this->assertSame('confirmed', $incident->fresh()->status);
    }
}
