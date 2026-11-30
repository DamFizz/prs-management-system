<?php

namespace Tests\Feature;

use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

class LiveNotificationsTest extends TestCase
{
    private function notify($user, string $title, $at): void
    {
        $n = DatabaseNotification::create([
            'id' => (string) Str::uuid(), 'type' => 'test', 'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
            'data' => ['title' => $title, 'message' => 'Hello', 'url' => url('/payments')],
        ]);
        DatabaseNotification::whereKey($n->id)->update(['created_at' => $at, 'updated_at' => $at]);
    }

    public function test_pages_get_new_notifications_since_the_last_check(): void
    {
        $user = $this->makeUser('facilitator');
        $this->notify($user, 'Old one', now()->subMinutes(5));
        $since = now()->subMinute()->getTimestampMs();
        $this->notify($user, 'Payment approved', now());

        $json = $this->actingAs($user)->getJson(route('notifications.live', ['since' => $since]))->assertOk()->json();

        $this->assertSame(2, $json['unread']);
        $this->assertCount(1, $json['items']);
        $this->assertSame('Payment approved', $json['items'][0]['title']);
        $this->assertStringContainsString('/notifications/', $json['items'][0]['url']);
        $this->assertIsInt($json['now']);

        // Someone else's notifications never show up.
        $this->actingAs($this->makeUser('facilitator'))->getJson(route('notifications.live', ['since' => $since]))->assertJson(['unread' => 0, 'items' => []]);
    }

    public function test_the_layout_starts_live_updates(): void
    {
        $this->actingAs($this->makeUser('teacher'))->get(route('dashboard'))->assertOk()->assertSee('liveNotifications(', false);
    }
}
