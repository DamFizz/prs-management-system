<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\PaymentCategory;
use App\Models\PaymentRosterEntry;
use App\Models\StoredFile;
use App\Models\WhatsAppLink;
use App\Support\Access;
use App\Support\WhatsApp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    public function test_numbers_are_written_the_way_whatsapp_wants(): void
    {
        $this->assertSame('60123456789', WhatsApp::normalize('012-345 6789'));
        $this->assertSame('60123456789', WhatsApp::normalize('+60 12 345 6789'));
        $this->assertNull(WhatsApp::normalize('123'));
        $this->assertSame('https://wa.me/60123456789?text=Hi%20there', WhatsApp::chatUrl('0123456789', 'Hi there'));
        $this->assertStringStartsWith('https://wa.me/?text=', WhatsApp::chatUrl(null, 'Hi'));
    }

    public function test_connecting_sends_a_test_and_keeps_the_key_encrypted(): void
    {
        Http::fake(['api.callmebot.com/*' => Http::response('Message queued. You will receive it in a few seconds.')]);
        $user = $this->makeUser('mt', Access::FINANCE_TEAM);

        $this->actingAs($user)->post(route('whatsapp.store'), ['phone' => '012-345 6789', 'apikey' => '1234567'])
            ->assertRedirect(route('whatsapp.show'));

        $link = $user->fresh()->whatsappLink;
        $this->assertSame('60123456789', $link->phone);
        $this->assertSame('1234567', $link->apikey);
        $this->assertNotSame('1234567', DB::table('whatsapp_links')->value('apikey'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'apikey=1234567') && str_contains($r->url(), 'phone=%2B60123456789'));
    }

    public function test_a_wrong_key_is_explained_and_nothing_is_saved(): void
    {
        Http::fake(['api.callmebot.com/*' => Http::response('APIKey is invalid. Please check it.')]);
        $user = $this->makeUser('facilitator');

        $this->actingAs($user)->from(route('whatsapp.show'))->post(route('whatsapp.store'), ['phone' => '0123456789', 'apikey' => '999'])
            ->assertSessionHasErrors('apikey');
        $this->assertNull($user->fresh()->whatsappLink);
    }

    public function test_alerts_go_to_whatsapp_like_telegram(): void
    {
        Http::fake(['api.callmebot.com/*' => Http::response('Message queued.')]);
        $finance = $this->makeUser('mt', Access::FINANCE_TEAM);
        WhatsAppLink::create(['user_id' => $finance->id, 'phone' => '60123456789', 'apikey' => 'abc123', 'linked_at' => now()]);
        $qr = StoredFile::create(['original_name' => 'qr.png', 'mime' => 'image/png', 'size' => 3, 'data' => base64_encode('png')]);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true, 'qr_file_id' => $qr->id]);

        $this->actingAs($this->makeUser('facilitator'))->post(route('payments.submit', $category), ['receipt' => UploadedFile::fake()->image('r.jpg')]);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'apikey=abc123') && str_contains(urldecode($r->url()), '*NEW PAYMENT SUBMISSION*'));
    }

    public function test_reminder_and_share_buttons(): void
    {
        $teacher = $this->makeUser('teacher');
        $payer = $this->makeUser('facilitator', [], ['name' => 'Ali', 'phone' => '0123456789']);
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        PaymentRosterEntry::create(['category_id' => $category->id, 'name' => 'Ali', 'name_key' => 'ALI', 'status' => 'unpaid', 'user_id' => $payer->id]);
        Announcement::create(['title' => 'Mesyuarat', 'body' => 'Jam 8 malam', 'created_by' => $teacher->id]);

        $this->actingAs($teacher)->get(route('finance.roster.index', $category))->assertSee('https://wa.me/60123456789?text=', false);
        $this->actingAs($teacher)->get(route('announcements.index'))->assertSee('Share to WhatsApp');
    }
}
