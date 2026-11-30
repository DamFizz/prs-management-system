<?php

namespace Tests\Feature;

use App\Models\AttendanceIncident;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Notifications\SuspectedPontengDetected;
use App\Services\Attendance\AttendanceService;
use App\Services\MaintenanceService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    private Carbon $t0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t0 = Carbon::parse('2026-12-01 08:00:00');
        Carbon::setTestNow($this->t0);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(int $minutes): void
    {
        Carbon::setTestNow($this->t0->copy()->addMinutes($minutes));
    }

    private function sweep(): void
    {
        app(MaintenanceService::class)->tick();
    }

    private function record(): AttendanceRecord
    {
        return AttendanceRecord::firstOrFail()->fresh();
    }

    public function test_punch_card_is_inactive_until_enabled(): void
    {
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($facilitator)->postJson(route('attendance.begin'), ['action' => 'in'])
            ->assertStatus(422)->assertJsonPath('errors.attendance.0', 'The punch card is not active right now.');
        $this->actingAs($facilitator)->getJson(route('attendance.status'))->assertJsonPath('session', null);
    }

    public function test_clock_in_inside_the_geofence(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');

        $this->clockIn($facilitator, meters: 20, accuracy: 15)->assertOk();

        $record = $this->record();
        $this->assertSame(AttendanceRecord::PRESENT, $record->state);
        $this->assertEqualsWithDelta(20, $record->clock_in_distance_m, 1);
        $this->assertSame(1, $record->pings()->count());
    }

    public function test_clock_in_outside_the_geofence_is_refused(): void
    {
        $this->activeSession();

        $this->clockIn($this->makeUser('facilitator'), meters: 300)
            ->assertStatus(422)->assertJsonPath('errors.attendance.0', fn (string $m) => str_contains($m, 'about 300 m from Dewan Test') && str_contains($m, 'within 50 m'));
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_clock_in_just_outside_the_edge_is_allowed_with_gps_slack(): void
    {
        $this->activeSession();

        // 75 m from a 50 m geofence with ±30 m GPS: indoors this is normal drift, not "too far".
        $this->clockIn($this->makeUser('facilitator'), meters: 75, accuracy: 30)->assertOk();
        $this->clockIn($this->makeUser('facilitator'), meters: 120, accuracy: 30)->assertStatus(422);
    }

    public function test_clock_in_with_poor_gps_accuracy_is_refused(): void
    {
        $this->activeSession();

        $this->clockIn($this->makeUser('facilitator'), meters: 5, accuracy: 120)->assertStatus(422);
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_clock_in_requires_location_and_a_valid_challenge(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($facilitator)->postJson(route('attendance.clock-in'), [
            'challenge' => str_repeat('a', 64), 'latitude' => self::HALL_LAT, 'longitude' => self::HALL_LNG, 'accuracy' => 5,
        ])->assertStatus(422)->assertJsonValidationErrors('attendance');

        $challenge = $this->actingAs($facilitator)->postJson(route('attendance.begin'), ['action' => 'in'])->json('challenge');
        $this->actingAs($facilitator)->postJson(route('attendance.clock-in'), ['challenge' => $challenge])
            ->assertStatus(422)->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    public function test_scenario_1_absence_over_threshold_is_suspected_ponteng_and_notifies_staff(): void
    {
        Notification::fake();
        $teacher = $this->makeUser('teacher');
        $mt = $this->makeUser('mt');
        $this->activeSession($teacher);
        $facilitator = $this->makeUser('facilitator');

        $this->clockIn($facilitator)->assertOk();
        $this->at(5);
        $this->ping($facilitator, 300)->assertOk(); // leaves the hall

        $this->assertSame(AttendanceRecord::OUTSIDE, $this->record()->state);
        Notification::assertNothingSent(); // leaving alone never notifies

        $this->at(30); // 25 minutes outside, phone asleep
        $this->sweep();

        $record = $this->record();
        $this->assertSame(AttendanceRecord::SUSPECTED_PONTENG, $record->state);
        $this->assertNotNull($record->ponteng_flagged_at);
        $this->assertDatabaseHas('attendance_incidents', ['record_id' => $record->id, 'type' => AttendanceIncident::SUSPECTED_PONTENG]);
        Notification::assertSentTo([$teacher, $mt], SuspectedPontengDetected::class);
        Notification::assertNotSentTo($facilitator, SuspectedPontengDetected::class);
    }

    public function test_scenario_2_short_absence_does_not_trigger_a_violation(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);

        $this->at(5);
        $this->ping($facilitator, 300);
        $this->at(15);
        $this->ping($facilitator, 10); // back after 10 minutes

        $this->assertSame(AttendanceRecord::RETURNED, $this->record()->state);
        $this->at(60);
        $this->ping($facilitator, 10);

        $record = $this->record();
        $this->assertSame(AttendanceRecord::PRESENT, $record->state);
        $this->assertSame(600, $record->outside_seconds);
        $this->assertNull($record->ponteng_flagged_at);
        $this->assertSame(0, AttendanceIncident::count());
    }

    public function test_scenario_3_repeated_short_absences_accumulate(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);

        $this->at(5);
        $this->ping($facilitator, 300);
        $this->at(20);
        $this->ping($facilitator, 10); // 15 min out
        $this->at(25);
        $this->ping($facilitator, 10);
        $this->assertNull($this->record()->ponteng_flagged_at);

        $this->at(30);
        $this->ping($facilitator, 300);
        $this->at(40);
        $this->ping($facilitator, 10); // +10 min = 25 min total

        $record = $this->record();
        $this->assertSame(25 * 60, $record->outside_seconds);
        $this->assertNotNull($record->ponteng_flagged_at);
        $this->assertSame(2, $record->absences()->where('kind', 'outside')->count());
        $this->assertSame(1, AttendanceIncident::where('type', AttendanceIncident::SUSPECTED_PONTENG)->count());
    }

    public function test_gps_signal_loss_is_never_labelled_ponteng(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);

        $this->at(45); // phone locked for 45 minutes
        $this->sweep();

        $record = $this->record();
        $this->assertSame(AttendanceRecord::SIGNAL_LOST, $record->state);
        $this->assertNull($record->ponteng_flagged_at);
        $this->assertFalse(AttendanceIncident::where('type', AttendanceIncident::SUSPECTED_PONTENG)->exists());
        // ...but a long gap is surfaced for review, without accusing anyone.
        $this->assertTrue(AttendanceIncident::where('type', AttendanceIncident::LONG_SIGNAL_LOSS)->exists());

        $this->ping($facilitator, 10); // phone wakes up inside
        $record = $this->record();
        $this->assertSame(AttendanceRecord::PRESENT, $record->state);
        $this->assertSame(45 * 60, $record->unverified_seconds);
    }

    public function test_single_gps_jitter_reading_does_not_open_an_absence(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);

        $this->at(2);
        $this->ping($facilitator, 70, accuracy: 40); // 70 m but ±40 m: maybe outside
        $this->at(3);
        $this->ping($facilitator, 15);

        $this->assertSame(0, $this->record()->absences()->where('kind', 'outside')->count());

        // Two probable-outside readings in a row do count, from the first one.
        $this->at(4);
        $this->ping($facilitator, 100, accuracy: 40);
        $this->at(5);
        $this->ping($facilitator, 105, accuracy: 40);
        $period = $this->record()->absences()->where('kind', 'outside')->first();
        $this->assertNotNull($period);
        $this->assertTrue($period->started_at->equalTo($this->t0->copy()->addMinutes(4)));
    }

    public function test_one_bad_reading_just_outside_needs_confirmation_before_counting(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);

        // One confident reading a little outside, then back inside: a glitch, nothing counted.
        $this->at(2);
        $this->ping($facilitator, 140, accuracy: 10);
        $this->assertSame(0, $this->record()->absences()->where('kind', 'outside')->count());
        $this->at(3);
        $this->ping($facilitator, 15);
        $this->assertSame(0, $this->record()->absences()->where('kind', 'outside')->count());

        // One reading a little outside and then the phone sleeps: never turns into ponteng.
        $this->at(4);
        $this->ping($facilitator, 140, accuracy: 10);
        $this->at(40);
        $this->sweep();
        $this->assertNull($this->record()->ponteng_flagged_at);
        $this->assertSame(AttendanceRecord::SIGNAL_LOST, $this->record()->state);

        // A second reading outside confirms it, counted from the first one.
        $this->ping($facilitator, 150, accuracy: 10);
        $period = $this->record()->absences()->where('kind', 'outside')->first();
        $this->assertNotNull($period);
        $this->assertTrue($period->started_at->equalTo($this->t0->copy()->addMinutes(4)));
    }

    public function test_a_teleporting_reading_never_moves_anyone(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);

        Carbon::setTestNow($this->t0->copy()->addSeconds(30));
        $this->ping($facilitator, 5000); // 5 km in 30 s
        $this->assertSame(0, $this->record()->absences()->where('kind', 'outside')->count());
        $this->assertNotSame(AttendanceRecord::OUTSIDE, $this->record()->state);
    }

    public function test_very_inaccurate_readings_are_ignored_for_tracking(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);

        $this->at(2);
        $this->ping($facilitator, 900, accuracy: 1500);
        $this->at(3);
        $this->ping($facilitator, 900, accuracy: 1500);

        $this->assertSame(0, $this->record()->absences()->where('kind', 'outside')->count());
    }

    public function test_impossible_jumps_are_flagged_as_suspicious(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);

        Carbon::setTestNow($this->t0->copy()->addSeconds(30));
        $this->ping($facilitator, 5000); // 5 km in 30 s

        $this->assertTrue(AttendanceIncident::where('type', AttendanceIncident::SUSPICIOUS_GPS)->exists());
        $this->assertContains('impossible_speed', $this->record()->flag_reasons);
    }

    public function test_offline_readings_are_accepted_in_order_when_the_phone_reconnects(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);

        $this->at(12);
        $readings = collect([3, 6, 9])->map(fn ($m) => [
            'latitude' => $this->north(300), 'longitude' => self::HALL_LNG, 'accuracy' => 10,
            'recorded_at' => $this->t0->copy()->addMinutes($m)->getTimestampMs(), 'queued' => true,
        ])->all();

        $this->actingAs($facilitator)->postJson(route('attendance.ping'), ['readings' => $readings])->assertOk();

        $period = $this->record()->absences()->where('kind', 'outside')->first();
        $this->assertTrue($period->started_at->equalTo($this->t0->copy()->addMinutes(3)));
    }

    public function test_clock_out_and_session_end(): void
    {
        $teacher = $this->makeUser('teacher');
        $session = $this->activeSession($teacher);
        [$a, $b] = [$this->makeUser('facilitator'), $this->makeUser('facilitator')];
        $this->clockIn($a);
        $this->clockIn($b);

        $this->at(60);
        $challenge = $this->actingAs($a)->postJson(route('attendance.begin'), ['action' => 'out'])->json('challenge');
        $this->actingAs($a)->postJson(route('attendance.clock-out'), [
            'challenge' => $challenge, 'latitude' => $this->north(10), 'longitude' => self::HALL_LNG, 'accuracy' => 10,
        ])->assertOk();

        $this->actingAs($teacher)->post(route('attendance.sessions.end', $session))->assertRedirect();

        $this->assertSame(AttendanceSession::STATUS_ENDED, $session->fresh()->status);
        $this->assertFalse($a->attendanceRecords()->first()->auto_clocked_out);
        $this->assertTrue($b->attendanceRecords()->first()->auto_clocked_out);
        $this->assertSame(0, AttendanceRecord::whereNull('clock_out_at')->count());

        // Once ended, nobody can clock in.
        $this->clockIn($this->makeUser('facilitator'))->assertStatus(422);
    }

    public function test_roll_call_records_answers_and_missed_responses(): void
    {
        $teacher = $this->makeUser('teacher');
        $session = $this->activeSession($teacher);
        [$answers, $ignores] = [$this->makeUser('facilitator'), $this->makeUser('facilitator')];
        $this->clockIn($answers);
        $this->clockIn($ignores);

        $this->at(10);
        $this->actingAs($teacher)->post(route('attendance.sessions.roll-call', $session))->assertRedirect();
        $rollCall = $session->rollCalls()->firstOrFail();

        $this->actingAs($answers)->getJson(route('attendance.status'))->assertJsonPath('roll_call.id', $rollCall->id);
        $this->ping($answers, 10, rollCallId: $rollCall->id);

        $this->at(20);
        $this->sweep();

        $this->assertDatabaseHas('roll_call_responses', ['roll_call_id' => $rollCall->id, 'result' => 'inside']);
        $this->assertTrue(AttendanceIncident::where('type', AttendanceIncident::ROLL_CALL_MISSED)->where('user_id', $ignores->id)->exists());
        $this->assertFalse(AttendanceIncident::where('type', AttendanceIncident::ROLL_CALL_MISSED)->where('user_id', $answers->id)->exists());
    }

    public function test_only_one_session_can_be_active(): void
    {
        $this->activeSession();

        $this->expectException(ValidationException::class);
        app(AttendanceService::class)->startSession($this->makeUser('mt'), $this->hall(), 'Second');
    }

    public function test_incident_review_respects_rank(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator);
        $this->at(2);
        $this->ping($facilitator, 300);
        $this->at(30);
        $this->sweep();
        $incident = AttendanceIncident::firstOrFail();

        $admin = $this->makeUser('admin');
        $teacher = $this->makeUser('teacher');
        $mt = $this->makeUser('mt');

        $this->actingAs($admin)->post(route('attendance.incidents.review', $incident), ['decision' => 'confirmed'])->assertRedirect();
        $this->actingAs($teacher)->post(route('attendance.incidents.review', $incident), ['decision' => 'dismissed'])->assertSessionHas('error');
        $this->actingAs($mt)->post(route('attendance.incidents.review', $incident), ['decision' => 'dismissed'])->assertSessionHas('error');

        $this->assertSame('confirmed', $incident->fresh()->status);
    }

    public function test_live_monitor_data_for_staff(): void
    {
        $teacher = $this->makeUser('teacher');
        $this->activeSession($teacher);
        $facilitator = $this->makeUser('facilitator', [], ['name' => 'Aminah']);
        $this->makeUser('facilitator', [], ['name' => 'Belum Masuk']);
        $this->clockIn($facilitator);

        $this->actingAs($teacher)->getJson(route('attendance.monitor.data'))
            ->assertOk()
            ->assertJsonPath('counts.present', 1)
            ->assertJsonPath('records.0.name', 'Aminah')
            ->assertJsonPath('not_in.0', 'Belum Masuk');
    }
}
