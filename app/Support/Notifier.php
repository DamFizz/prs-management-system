<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Sends notifications without slowing the user's request: on the web they go out right after the
 * response is sent (free hosting has no background worker); in the console/tests they go out
 * immediately. A failing channel (e.g. Telegram down) never breaks the action that triggered it.
 */
final class Notifier
{
    /**
     * @param  Collection<int, mixed>|array<int, mixed>|mixed  $notifiables
     */
    public static function send(mixed $notifiables, object $notification): void
    {
        $notifiables = $notifiables instanceof Collection ? $notifiables : collect(is_array($notifiables) ? $notifiables : [$notifiables]);

        if ($notifiables->isEmpty()) {
            return;
        }

        $dispatch = function () use ($notifiables, $notification) {
            foreach ($notifiables as $notifiable) {
                try {
                    Notification::sendNow($notifiable, $notification);
                } catch (Throwable $e) {
                    Log::warning('Notification failed: '.$e->getMessage(), ['notification' => $notification::class]);
                }
            }
        };

        if (app()->runningInConsole()) {
            $dispatch();

            return;
        }

        defer($dispatch);
    }
}
