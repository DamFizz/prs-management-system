<?php

namespace App\Notifications\Channels;

use App\Notifications\PrsNotification;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Log;

class WhatsAppChannel
{
    public function __construct(private readonly WhatsAppService $whatsapp) {}

    public function send(object $notifiable, PrsNotification $notification): void
    {
        $link = $notifiable->whatsappLink ?? null;

        if ($link && ($error = $this->whatsapp->send($link->phone, $link->apikey, $notification->toWhatsApp($notifiable)))) {
            Log::warning('WhatsApp alert not sent: '.$error, ['user' => $notifiable->id ?? null]);
        }
    }
}
