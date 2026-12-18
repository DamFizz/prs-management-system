<?php

namespace App\Notifications;

use App\Models\NotificationSetting;
use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\Channels\WebPushChannel;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\TelegramService;
use App\Services\WebPushService;
use Illuminate\Notifications\Notification;

/**
 * Base for every PRS notification. The channels come from the admin-configurable
 * notification settings, so adding a channel to an event needs no code change.
 */
abstract class PrsNotification extends Notification
{
    abstract public function event(): string;

    abstract public function title(): string;

    abstract public function message(): string;

    public function url(): ?string
    {
        return null;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = [];

        foreach (NotificationSetting::channelsFor($this->event()) as $channel) {
            $resolved = match ($channel) {
                'database' => 'database',
                'telegram' => $notifiable instanceof User
                    && app(TelegramService::class)->isConfigured()
                    && $notifiable->can('telegram.link')
                    && $notifiable->routeNotificationForTelegram()
                    && $notifiable->telegramLink->wants(NotificationSetting::topicFor($this->event())) ? TelegramChannel::class : null,
                'push' => $notifiable instanceof User
                    && app(WebPushService::class)->isConfigured()
                    && $notifiable->pushSubscriptions()->exists() ? WebPushChannel::class : null,
                default => null,
            };

            if ($resolved) {
                $channels[] = $resolved;
            }

            // WhatsApp (CallMeBot) follows the Telegram switch: same alerts, for whoever connected it.
            if ($channel === 'telegram' && $notifiable instanceof User && $notifiable->can('telegram.link')
                && $notifiable->whatsappLink?->wants(NotificationSetting::topicFor($this->event()))) {
                $channels[] = WhatsAppChannel::class;
            }
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['event' => $this->event(), 'title' => $this->title(), 'message' => $this->message(), 'url' => $this->url()];
    }

    /**
     * HTML message for Telegram (only <b>, <i>, <a> tags are used).
     */
    public function toTelegram(object $notifiable): string
    {
        $text = '<b>'.e(mb_strtoupper($this->title())).'</b>'."\n".e($this->message());

        if ($url = $this->url()) {
            $text .= "\n\n".'<a href="'.e($url).'">Open in PRS Management System</a>';
        }

        return $text;
    }

    /**
     * Plain WhatsApp text, made from the Telegram message: *bold*, _italic_, links written out.
     */
    public function toWhatsApp(object $notifiable): string
    {
        $text = $this->toTelegram($notifiable);
        $text = preg_replace('#<a\s+href="([^"]+)"[^>]*>(.*?)</a>#is', '$2: $1', $text);
        $text = preg_replace(['#</?b>#i', '#</?i>#i'], ['*', '_'], $text);

        return html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @return array{title: string, body: string, url: string|null, tag: string}
     */
    public function toWebPush(object $notifiable): array
    {
        return ['title' => $this->title(), 'body' => $this->message(), 'url' => $this->url(), 'tag' => $this->event()];
    }
}
