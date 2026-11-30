<?php

namespace App\Providers;

use App\Models\AttendanceIncident;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Services\WebPushService;
use App\Support\Integrations;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Keys for Billplz, Telegram, Gmail etc. saved on the Settings page.
        Integrations::apply();

        // Shared with the layout: unread notifications and counters for the sidebar badges.
        View::composer('components.layouts.app', function ($view) {
            /** @var User|null $user */
            $user = auth()->user();

            if (! $user) {
                return;
            }

            $view->with('unreadCount', $user->unreadNotifications()->count());
            $view->with('pushKey', app(WebPushService::class)->publicKey());
            $view->with('openIncidents', $user->can('attendance.monitor') ? AttendanceIncident::where('status', 'open')->count() : 0);
            $view->with('pendingPayments', $user->can('payments.verify') ? PaymentSubmission::where('status', 'pending')->count() : 0);
        });
    }
}
