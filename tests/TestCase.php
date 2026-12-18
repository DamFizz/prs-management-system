<?php

namespace Tests;

use App\Models\AttendanceLocation;
use App\Models\AttendanceSession;
use App\Models\Setting;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Support\Access;
use Database\Seeders\NotificationSettingsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Test hall: radius 50 m. 0.0001° latitude ≈ 11 m. */
    protected const HALL_LAT = 3.1390;

    protected const HALL_LNG = 101.6869;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Access::flush();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(NotificationSettingsSeeder::class);

        // Most tests exercise features behind login; PasskeyTest switches this back on.
        Setting::put('auth.require_passkey', false);
        // Most tests clock in without a camera; SelfieAndLiveMapTest switches this back on.
        Setting::put('attendance.require_selfie', false);
    }

    /**
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $attributes
     */
    protected function makeUser(string $role, array $permissions = [], array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['status' => User::STATUS_ACTIVE]);
        $user->assignRole($role);

        if ($permissions) {
            $user->givePermissionTo($permissions);
        }

        return $user->fresh();
    }

    protected function hall(): AttendanceLocation
    {
        return AttendanceLocation::firstOrCreate(['name' => 'Dewan Test'], [
            'latitude' => self::HALL_LAT, 'longitude' => self::HALL_LNG, 'radius_m' => 50, 'max_accuracy_m' => 50,
        ]);
    }

    protected function activeSession(?User $by = null, int $threshold = 20): AttendanceSession
    {
        return app(AttendanceService::class)->startSession($by ?? $this->makeUser('teacher'), $this->hall(), 'Orientasi Test', null, $threshold);
    }

    /** Latitude a given number of meters north of the hall. */
    protected function north(float $meters): float
    {
        return self::HALL_LAT + $meters / 111_195;
    }

    protected function clockIn(User $user, float $meters = 10, float $accuracy = 10): TestResponse
    {
        $challenge = $this->actingAs($user)->postJson(route('attendance.begin'), ['action' => 'in'])->json('challenge');

        return $this->actingAs($user)->postJson(route('attendance.clock-in'), [
            'challenge' => (string) $challenge,
            'latitude' => $this->north($meters),
            'longitude' => self::HALL_LNG,
            'accuracy' => $accuracy,
        ]);
    }

    protected function ping(User $user, float $meters, float $accuracy = 10, ?int $rollCallId = null): TestResponse
    {
        return $this->actingAs($user)->postJson(route('attendance.ping'), [
            'readings' => [['latitude' => $this->north($meters), 'longitude' => self::HALL_LNG, 'accuracy' => $accuracy]],
            'roll_call_id' => $rollCallId,
        ]);
    }
}
