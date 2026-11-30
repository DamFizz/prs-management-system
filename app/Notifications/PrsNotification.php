<?php

namespace App\Notifications;

use App\Models\NotificationSetting;
use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\Channels\WebPushChannel;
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
     * @return array{title: string, body: string, url: string|null, tag: string}
     */
    public function toWebPush(object $notifiable): array
    {
        return ['title' => $this->title(), 'body' => $this->message(), 'url' => $this->url(), 'tag' => $this->event()];
    }
}
