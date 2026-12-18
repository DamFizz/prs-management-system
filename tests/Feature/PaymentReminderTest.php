<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Models\TelegramLink;
use App\Notifications\PaymentReviewReminder;
use App\Support\Access;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PaymentReminderTest extends TestCase
{
    private function waiting(int $n = 2): void
    {
        $category = PaymentCategory::create(['name' => 'Yuran', 'amount' => 20, 'is_active' => true]);
        foreach (range(1, $n) as $i) {
            PaymentSubmission::create(['user_id' => $this->makeUser('facilitator')->id, 'category_id' => $category->id, 'amount' => 20, 'status' => 'pending', 'submitted_at' => now()->subDays($i)]);
        }
    }

    public function test_a_teacher_reminds_the_reviewers_about_waiting_payments(): void
    {
        Notification::fake();
        $this->waiting(2);
        $reviewer = $this->makeUser('mt', Access::FINANCE_TEAM, ['name' => 'Sarah Aminah']);
        $teacher = $this->makeUser('teacher', [], ['name' => 'Cikgu Kamal']);

        $this->actingAs($teacher)->get(route('finance.index'))->assertOk()->assertSee('Remind the reviewers')->assertSee('Sarah Aminah');

        $this->actingAs($teacher)->post(route('finance.remind'), ['recipients' => [$reviewer->id], 'note' => 'Sebelum mesyuarat esok'])
            ->assertSessionHas('success');

        Notification::assertSentTo($reviewer, PaymentReviewReminder::class, function (PaymentReviewReminder $n) use ($reviewer) {
            $text = $n->toTelegram($reviewer);

            return $n->count === 2 && $n->total === 40.0 && $n->sender === 'Cikgu Kamal'
                && str_contains($text, 'Hai Sarah') && str_contains($text, '2 bayaran') && str_contains($text, 'Sebelum mesyuarat esok');
        });
        Notification::assertNotSentTo($teacher, PaymentReviewReminder::class);

        // Pressing again straight away doesn't send twice.
        $this->actingAs($teacher)->post(route('finance.remind'), ['recipients' => [$reviewer->id]])->assertSessionHas('error');
        Notification::assertSentToTimes($reviewer, PaymentReviewReminder::class, 1);
    }

    public function test_it_goes_to_telegram_when_linked(): void
    {
        $this->waiting(1);
        $reviewer = $this->makeUser('mt', Access::FINANCE_TEAM);
        TelegramLink::create(['user_id' => $reviewer->id, 'chat_id' => '777', 'linked_at' => now()]);

        $channels = (new PaymentReviewReminder(1, 20, now(), 'Admin'))->via($reviewer->fresh());
        $this->assertContains('database', $channels);
    }

    public function test_only_admins_and_teachers_can_send_reminders(): void
    {
        $this->waiting(1);
        $this->makeUser('mt', Access::FINANCE_TEAM);

        $this->actingAs($this->makeUser('mt', Access::FINANCE_TEAM))->post(route('finance.remind'))->assertForbidden();
        $this->actingAs($this->makeUser('mt', Access::FINANCE_TEAM))->get(route('finance.index'))->assertOk()->assertDontSee('Remind the reviewers');
        $this->actingAs($this->makeUser('facilitator'))->post(route('finance.remind'))->assertForbidden();
        $this->assertTrue($this->makeUser('admin')->can('payments.remind'));
        $this->assertTrue($this->makeUser('teacher')->can('payments.remind'));
    }

    public function test_nothing_waiting_means_no_reminder(): void
    {
        Notification::fake();
        $this->makeUser('mt', Access::FINANCE_TEAM);
        $this->actingAs($this->makeUser('admin'))->post(route('finance.remind'))->assertSessionHas('error');
        Notification::assertNothingSent();
    }
}
