<?php

namespace App\Http\Controllers;

use App\Services\MaintenanceService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Called every 1–2 minutes by a free external cron service (cron-job.org) because free hosting
 * has no scheduler. Protected by CRON_TOKEN.
 */
class CronController extends Controller
{
    public function __invoke(Request $request, MaintenanceService $maintenance): Response
    {
        $expected = (string) config('services.cron.token');
        $given = (string) ($request->header('X-Cron-Token') ?? $request->query('token', ''));

        if ($expected === '' || ! hash_equals($expected, $given)) {
            return response('forbidden', 403, ['Content-Type' => 'text/plain']);
        }

        // A few bytes only: cron-job.org's free plan fails a job whose reply is too big.
        $done = array_keys(array_filter($maintenance->tick()));

        return response('ok'.($done ? ' '.implode(',', $done) : ''), 200, ['Content-Type' => 'text/plain']);
    }
}
