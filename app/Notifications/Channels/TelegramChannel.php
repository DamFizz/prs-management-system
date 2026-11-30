<?php

namespace App\Notifications\Channels;

use App\Notifications\PrsNotification;
use App\Services\TelegramService;

class TelegramChannel
{
    public function __construct(private readonly TelegramService $telegram) {}

    public function send(object $notifiable, PrsNotification $notification): void
    {
        $chatId = $notifiable->routeNotificationForTelegram();

        if ($chatId) {
            $this->telegram->sendMessage($chatId, $notification->toTelegram($notifiable));
        }
    }
}
