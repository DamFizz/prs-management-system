<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Tests\TestCase;

class SelfieAndLiveMapTest extends TestCase
{
    private function selfie(): string
    {
        $img = imagecreatetruecolor(48, 64);
        imagefill($img, 0, 0, imagecolorallocate($img, 120, 90, 200));
        ob_start();
        imagejpeg($img, null, 70);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    private function clockInWith(User $user, ?string $selfie)
    {
        $challenge = $this->actingAs($user)->postJson(route('attendance.begin'), ['action' => 'in'])->json('challenge');

        return $this->actingAs($user)->postJson(route('attendance.clock-in'), array_filter([
            'challenge' => (string) $challenge,
            'latitude' => $this->north(10),
            'longitude' => self::HALL_LNG,
            'accuracy' => 10,
            'selfie' => $selfie,
        ]));
    }

    public function test_a_selfie_is_needed_to_clock_in_and_is_kept_with_the_record(): void
    {
        Setting::put('attendance.require_selfie', true);
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');

        $this->clockInWith($facilitator, null)->assertStatus(422)->assertJsonValidationErrors('selfie');
        $this->clockInWith($facilitator, 'data:image/jpeg;base64,bm90IGFuIGltYWdl')->assertStatus(422);
        $this->assertSame(0, AttendanceRecord::count());

        $this->clockInWith($facilitator, $this->selfie())->assertOk();
        $record = AttendanceRecord::firstOrFail();
        $this->assertNotNull($record->selfie_file_id);

        // Their own, and teachers, can open it; another facilitator can't.
        $this->actingAs($facilitator)->get(route('attendance.records.selfie', $record))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->makeUser('teacher'))->get(route('attendance.records.selfie', $record))->assertOk();
        $this->actingAs($this->makeUser('facilitator'))->get(route('attendance.records.selfie', $record))->assertForbidden();
    }

    public function test_the_live_map_shows_clocked_in_people_to_teachers_and_admins_only(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator', [], ['name' => 'Ali Hassan']);
        $this->clockIn($facilitator)->assertOk();

        $teacherData = $this->actingAs($this->makeUser('teacher'))->getJson(route('attendance.monitor.data'))->assertOk();
        $this->assertNotNull($teacherData->json('map'));
        $this->assertNotNull($teacherData->json('records.0.lat'));
        $this->actingAs($this->makeUser('teacher'))->get(route('attendance.monitor'))->assertSee('Live map');

        // MT watch attendance but don't get the map.
        $mtData = $this->actingAs($this->makeUser('mt'))->getJson(route('attendance.monitor.data'))->assertOk();
        $this->assertNull($mtData->json('map'));
        $this->assertNull($mtData->json('records.0.lat'));
        $this->actingAs($this->makeUser('mt'))->get(route('attendance.monitor'))->assertDontSee('Live map');

        $this->assertTrue($this->makeUser('admin')->can('attendance.map'));
        $this->assertFalse($this->makeUser('mt', Access::FINANCE_TEAM)->can('attendance.map'));
    }

    public function test_no_position_once_clocked_out(): void
    {
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');
        $this->clockIn($facilitator)->assertOk();

        $challenge = $this->actingAs($facilitator)->postJson(route('attendance.begin'), ['action' => 'out'])->json('challenge');
        $this->actingAs($facilitator)->postJson(route('attendance.clock-out'), ['challenge' => (string) $challenge, 'latitude' => $this->north(10), 'longitude' => self::HALL_LNG, 'accuracy' => 10])->assertOk();

        $data = $this->actingAs($this->makeUser('teacher'))->getJson(route('attendance.monitor.data'))->assertOk();
        $this->assertNull($data->json('records.0.lat'));
    }
}
