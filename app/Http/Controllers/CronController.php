<?php

namespace App\Http\Controllers;

use App\Services\MaintenanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Called every 1–2 minutes by a free external cron service (cron-job.org) because free hosting
 * has no scheduler. Protected by CRON_TOKEN.
 */
class CronController extends Controller
{
    public function __invoke(Request $request, MaintenanceService $maintenance): JsonResponse
    {
        $expected = (string) config('services.cron.token');
        $given = (string) ($request->header('X-Cron-Token') ?? $request->query('token', ''));

        abort_if($expected === '' || ! hash_equals($expected, $given), 403);

        return response()->json(['ok' => true] + $maintenance->tick());
    }
}
