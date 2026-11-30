<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Models\StoredFile;
use App\Models\TelegramLink;
use App\Services\TelegramService;
use App\Support\Access;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TelegramTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.telegram.bot_token' => '123:TEST',
            'services.telegram.bot_username' => 'prs_test_bot',
            'services.telegram.webhook_secret' => 'webhook-secret',
        ]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    }

    private function update(string $text, int $chatId = 555): array
    {
        return ['update_id' => 1, 'message' => ['chat' => ['id' => $chatId, 'type' => 'private'], 'from' => ['username' => 'iqbal_prs'], 'text' => $text]];
    }

    public function test_finance_member_links_telegram_with_a_one_time_code(): void
    {
        $iqbal = $this->makeUser('mt', Access::FINANCE_TEAM);
        $code = app(TelegramService::class)->createLinkCode($iqbal);

        $this->postJson(route('telegram.webhook'), $this->update("/start {$code}"), ['X-Telegram-Bot-Api-Secret-Token' => 'webhook-secret'])->assertOk();

        $this->assertDatabaseHas('telegram_links', ['user_id' => $iqbal->id, 'chat_id' => '555', 'telegram_username' => 'iqbal_prs']);

        // The code is single use
        $this->postJson(route('telegram.webhook'), $this->update($code, 777), ['X-Telegram-Bot-Api-Secret-Token' => 'webhook-secret']);
        $this->assertFalse(TelegramLink::where('chat_id', '777')->exists());
    }

    public function test_webhook_rejects_requests_without_the_secret(): void
    {
        $this->postJson(route('telegram.webhook'), $this->update('/start X'))->assertForbidden();
        $this->postJson(route('telegram.webhook'), $this->update('/start X'), ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])->assertForbidden();
    }

    public function test_users_without_telegram_permission_cannot_link(): void
    {
        $mt = $this->makeUser('mt');
        Role::findByName('mt')->revokePermissionTo('telegram.link');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $code = app(TelegramService::class)->createLinkCode($mt);

        $this->postJson(route('telegram.webhook'), $this->update($code), ['X-Telegram-Bot-Api-Secret-Token' => 'webhook-secret']);
        $this->assertSame(0, TelegramLink::count());
    }

    public function test_new_payment_is_sent_to_linked_finance_team_only(): void
    {
        $sarah = $this->makeUser('mt', Access::FINANCE_TEAM, ['name' => 'Sarah']);
        TelegramLink::create(['user_id' => $sarah->id, 'chat_id' => '1001', 'linked_at' => now()]);
        $notLinked = $this->makeUser('mt', Access::FINANCE_TEAM, ['name' => 'Azri']);
        $chairman = $this->makeUser('mt', [], ['name' => 'Pengerusi']);
        // The chairman doesn't handle money, so they switched payment verification off.
        TelegramLink::create(['user_id' => $chairman->id, 'chat_id' => '2002', 'linked_at' => now(), 'muted_topics' => ['finance']]);
        $otherFacilitator = $this->makeUser('facilitator');
        TelegramLink::create(['user_id' => $otherFacilitator->id, 'chat_id' => '3003', 'linked_at' => now()]);

        $facilitator = $this->makeUser('facilitator', [], ['name' => 'Siti Aminah']);
        $qr = StoredFile::create(['original_name' => 'qr.png', 'mime' => 'image/png', 'size' => 1, 'data' => base64_encode('x')]);
        $category = PaymentCategory::create(['name' => 'Yuran Orientasi', 'amount' => 50, 'is_active' => true, 'qr_file_id' => $qr->id]);

        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => UploadedFile::fake()->image('r.jpg')]);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === '1001'
            && str_contains($request['text'], 'NEW PAYMENT SUBMISSION')
            && str_contains($request['text'], 'Siti Aminah')
            && str_contains($request['text'], 'RM 50.00')
            && str_contains($request['text'], 'Pending Verification'));
        Http::assertNotSent(fn ($request) => in_array($request['chat_id'] ?? null, ['2002', '3003'], true));
        Http::assertSentCount(1);
    }

    public function test_the_payer_gets_their_own_approval_or_rejection_in_telegram(): void
    {
        $facilitator = $this->makeUser('facilitator', [], ['name' => 'Siti Aminah']);
        TelegramLink::create(['user_id' => $facilitator->id, 'chat_id' => '4004', 'linked_at' => now()]);
        $teacher = $this->makeUser('teacher');
        $category = PaymentCategory::create(['name' => 'Baju', 'amount' => 35, 'is_active' => true]);
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => UploadedFile::fake()->image('r.jpg')]);

        $this->actingAs($teacher)->post(route('finance.submissions.review', PaymentSubmission::firstOrFail()), ['decision' => 'rejected', 'rejection_reason' => 'Wrong amount'])->assertRedirect();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === '4004'
            && str_contains($request['text'], 'PAYMENT REJECTED')
            && str_contains($request['text'], 'Wrong amount'));
    }

    public function test_people_choose_which_topics_reach_their_telegram(): void
    {
        $mt = $this->makeUser('mt');
        $link = TelegramLink::create(['user_id' => $mt->id, 'chat_id' => '5005', 'linked_at' => now()]);

        $this->actingAs($mt)->get(route('telegram.show'))->assertSee('Payment verification')->assertSee('Attendance alerts');
        $this->actingAs($mt)->put(route('telegram.topics'), ['topics' => ['attendance', 'my_payments']])->assertRedirect();

        $this->assertEqualsCanonicalizing(['finance'], $link->fresh()->muted_topics);
        $this->assertFalse($link->fresh()->wants('finance'));
        $this->assertTrue($link->fresh()->wants('attendance'));
    }

    public function test_bot_token_is_never_rendered_to_the_browser(): void
    {
        $iqbal = $this->makeUser('mt', Access::FINANCE_TEAM);

        $this->actingAs($iqbal)->post(route('telegram.code'))->assertRedirect(route('telegram.show'));
        $this->actingAs($iqbal)->get(route('telegram.show'))->assertOk()->assertSee('t.me/prs_test_bot?start=')->assertDontSee('123:TEST');
    }
}
