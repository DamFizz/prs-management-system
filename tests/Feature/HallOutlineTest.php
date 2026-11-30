<?php

namespace Tests\Feature;

use App\Models\AttendanceLocation;
use App\Models\AttendanceRecord;
use App\Support\Geo;
use Tests\TestCase;

class HallOutlineTest extends TestCase
{
    /** A long hall: 20 m wide (east–west) and 120 m long (north–south), centred on the test hall. */
    private function longHall(): array
    {
        $dLat = 60 / 111_195;  // 60 m north / south
        $dLng = 10 / (111_320 * cos(deg2rad(self::HALL_LAT))); // 10 m east / west

        return [
            [self::HALL_LAT + $dLat, self::HALL_LNG - $dLng],
            [self::HALL_LAT + $dLat, self::HALL_LNG + $dLng],
            [self::HALL_LAT - $dLat, self::HALL_LNG + $dLng],
            [self::HALL_LAT - $dLat, self::HALL_LNG - $dLng],
        ];
    }

    public function test_distance_outside_an_outline(): void
    {
        $hall = $this->longHall();

        $this->assertSame(0.0, Geo::outside($hall, self::HALL_LAT, self::HALL_LNG));
        $this->assertSame(0.0, Geo::outside($hall, $this->north(55), self::HALL_LNG), 'far end of the long hall is inside');
        $this->assertEqualsWithDelta(20, Geo::outside($hall, $this->north(80), self::HALL_LNG), 1.5);
        $eastOf = self::HALL_LNG + 40 / (111_320 * cos(deg2rad(self::HALL_LAT)));
        $this->assertEqualsWithDelta(30, Geo::outside($hall, self::HALL_LAT, $eastOf), 1.5);
    }

    public function test_teacher_saves_a_hall_outline(): void
    {
        $this->actingAs($this->makeUser('teacher'))->post(route('attendance.locations.store'), [
            'name' => 'Dewan Panjang', 'latitude' => 0, 'longitude' => 0, 'radius_m' => 10, 'max_accuracy_m' => 60,
            'shape' => 'outline', 'boundary' => json_encode($this->longHall()),
        ])->assertSessionHasNoErrors();

        $location = AttendanceLocation::where('name', 'Dewan Panjang')->firstOrFail();
        $this->assertTrue($location->isOutline());
        $this->assertEqualsWithDelta(self::HALL_LAT, $location->latitude, 0.0001, 'centre is worked out from the corners');

        // Fewer than 3 corners is refused.
        $this->actingAs($this->makeUser('teacher'))->post(route('attendance.locations.store'), [
            'name' => 'Bad', 'latitude' => 1, 'longitude' => 1, 'radius_m' => 10, 'max_accuracy_m' => 60,
            'shape' => 'outline', 'boundary' => json_encode(array_slice($this->longHall(), 0, 2)),
        ])->assertSessionHasErrors('boundary');
    }

    public function test_long_hall_counts_the_whole_hall_but_not_far_outside(): void
    {
        $this->hall()->update(['boundary' => $this->longHall(), 'radius_m' => 5]);
        $this->activeSession();
        $facilitator = $this->makeUser('facilitator');

        // 55 m from the centre, but still inside the long hall: allowed (a 50 m circle would refuse it).
        $this->clockIn($facilitator, 55)->assertOk();

        // Stays at the far end of the hall: never outside.
        $this->ping($facilitator, 58);
        $this->ping($facilitator, 50);
        $this->assertSame(0, $this->record()->absences()->where('kind', 'outside')->count());

        // Clearly gone, 300 m past the hall, a few minutes later.
        $this->travel(5)->minutes();
        $this->ping($facilitator, 360);
        $this->assertSame(AttendanceRecord::OUTSIDE, $this->record()->state);
    }

    public function test_clock_in_beside_the_long_hall_is_refused(): void
    {
        $this->hall()->update(['boundary' => $this->longHall(), 'radius_m' => 5]);
        $this->activeSession();

        $this->clockIn($this->makeUser('facilitator'), 140)->assertStatus(422); // 80 m beyond the hall's end
    }

    private function record(): AttendanceRecord
    {
        return AttendanceRecord::latest('id')->firstOrFail();
    }
}
