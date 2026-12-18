<?php

namespace App\Http\Middleware;

use App\Support\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the maintenance page for a part of PRS that an admin closed in Settings. Admins still
 * get through (with a notice on the page) so they can check their work.
 */
class CheckMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        $closed = Maintenance::forRoute($request->route()?->getName());

        if ($closed === null) {
            return $next($request);
        }

        if ($request->user()?->can('settings.manage')) {
            View::share('maintenanceBypass', $closed);

            return $next($request);
        }

        $retryAfter = $closed['until'] && $closed['until']->isFuture()
            ? (int) max(60, now()->diffInSeconds($closed['until']))
            : 300;

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $closed['label'].' is under maintenance.',
                'until' => $closed['until']?->toIso8601String(),
                'alternative' => $closed['alternative'],
            ], 503, ['Retry-After' => $retryAfter]);
        }

        return response()->view('maintenance', ['area' => $closed], 503)->header('Retry-After', (string) $retryAfter);
    }
}
