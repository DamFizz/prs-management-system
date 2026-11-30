<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\PrsNotification;
use App\Services\WebPushService;

class WebPushChannel
{
    public function __construct(private readonly WebPushService $push) {}

    public function send(object $notifiable, PrsNotification $notification): void
    {
        if ($notifiable instanceof User) {
            $this->push->sendToUser($notifiable, $notification->toWebPush($notifiable));
        }
    }
}
