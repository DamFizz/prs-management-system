<?php

namespace Tests\Feature;

use App\Models\AttendanceLocation;
use App\Models\AttendanceSession;
use App\Models\Setting;
use App\Services\Attendance\AttendanceService;
use App\Services\MaintenanceService;
use App\Support\Integrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The free database (Neon) sleeps when nobody uses it and has a monthly compute limit. The cron
 * tick runs every minute all day, so a quiet tick must not touch the database at all.
 */
class DatabaseIdleTest extends TestCase
{
    private function queriesDuring(callable $callback): int
    {
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $callback();

        return $count;
    }

    public function test_a_quiet_tick_does_not_touch_the_database(): void
    {
        $maintenance = app(MaintenanceService::class);
        $maintenance->tick(); // first tick after a restart looks once

        $this->travel(2)->minutes();
        $this->assertSame(0, $this->queriesDuring(fn () => $maintenance->tick()));

        // Settings are read from the cache too, never the database, once loaded.
        Setting::get('attendance.ping_retention_days');
        $this->assertSame(0, $this->queriesDuring(fn () => Setting::get('attendance.ping_retention_days')));
    }

    public function test_a_running_session_is_still_swept_every_tick(): void
    {
        $maintenance = app(MaintenanceService::class);
        $maintenance->tick();
        $this->assertSame(0, AttendanceSession::runningId());

        $location = AttendanceLocation::create(['name' => 'Dewan', 'latitude' => 5.35, 'longitude' => 100.23, 'radius_m' => 50, 'max_accuracy_m' => 50]);
        $session = app(AttendanceService::class)->startSession($this->makeUser('teacher'), $location, 'Hari 1');

        $this->assertSame($session->id, AttendanceSession::runningId(), 'starting a session is noticed at once');
        $this->assertTrue($maintenance->tick()['swept']);

        app(AttendanceService::class)->endSession($session->fresh());
        $this->assertSame(0, AttendanceSession::runningId());
        $this->assertFalse($maintenance->tick()['swept']);
    }

    public function test_a_database_that_is_down_shows_a_calm_page(): void
    {
        Route::get('/_db-down', fn () => throw new \PDOException('SQLSTATE[08006] connection failed: ERROR: Your account or project has exceeded the quota.'));

        $this->get('/_db-down')->assertStatus(503)->assertSee('PRS is resting');
    }

    public function test_cron_pings_get_a_tiny_reply_without_cookies(): void
    {
        $token = Integrations::cronToken();

        foreach ([route('ping'), route('cron.tick', ['token' => $token]), route('cron.tick')] as $url) {
            $response = $this->get($url);
            $this->assertLessThan(100, strlen((string) $response->getContent()), $url);
            $this->assertSame([], $response->headers->getCookies(), $url);
        }
        $this->get(route('ping'))->assertOk()->assertSee('ok');
        $this->get(route('cron.tick'))->assertForbidden();
    }
}
