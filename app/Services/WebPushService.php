<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Integrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Phone/desktop push notifications for the installed web app (PWA). Works on Android and on
 * iPhone (iOS 16.4+) when PRS has been added to the Home Screen.
 */
class WebPushService
{
    public function isConfigured(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    /**
     * The public key phones subscribe with. The key pair is created (once) the first time it is
     * needed, so phone notifications work without anyone setting anything up.
     */
    public function publicKey(): ?string
    {
        if (! $this->isConfigured()) {
            if (Cache::has('prs.push-keygen-failed')) {
                return null;
            }

            try {
                $keys = VAPID::createVapidKeys();
                Integrations::put('webpush.public_key', $keys['publicKey']);
                Integrations::put('webpush.private_key', $keys['privateKey']);
            } catch (Throwable $e) {
                Log::warning('Could not create push keys: '.$e->getMessage());
                Cache::put('prs.push-keygen-failed', true, 3600); // don't retry on every page

                return null;
            }
        }

        return (string) config('services.webpush.public_key');
    }

    /**
     * @param  array{title: string, body: string, url: string|null, tag: string}  $payload
     */
    public function sendToUser(User $user, array $payload): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $subscriptions = $user->pushSubscriptions()->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        try {
            $webPush = new WebPush(['VAPID' => [
                'subject' => config('services.webpush.subject'),
                'publicKey' => config('services.webpush.public_key'),
                'privateKey' => config('services.webpush.private_key'),
            ]], ['TTL' => 3600, 'urgency' => 'high']);

            foreach ($subscriptions as $subscription) {
                $webPush->queueNotification(Subscription::create([
                    'endpoint' => $subscription->endpoint,
                    'publicKey' => $subscription->public_key,
                    'authToken' => $subscription->auth_token,
                ]), json_encode($payload));
            }

            foreach ($webPush->flush() as $report) {
                if ($report->isSubscriptionExpired()) {
                    PushSubscription::where('endpoint', $report->getEndpoint())->delete();
                }
            }
        } catch (Throwable $e) {
            Log::warning('Web push failed: '.$e->getMessage());
        }
    }
}
