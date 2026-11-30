<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Models\StoredFile;
use App\Notifications\PaymentStatusChanged;
use App\Notifications\PaymentSubmitted;
use App\Support\Access;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    private function category(array $attributes = []): PaymentCategory
    {
        $qr = StoredFile::create(['original_name' => 'qr.png', 'mime' => 'image/png', 'size' => 3, 'data' => base64_encode('png')]);

        return PaymentCategory::create($attributes + ['name' => 'Yuran Orientasi', 'amount' => 50, 'is_active' => true, 'qr_file_id' => $qr->id]);
    }

    private function receipt(): UploadedFile
    {
        return UploadedFile::fake()->image('receipt.jpg', 600, 900);
    }

    public function test_facilitator_submits_a_receipt_and_it_stays_pending(): void
    {
        Notification::fake();
        $financeMt = $this->makeUser('mt', Access::FINANCE_TEAM);
        $otherFacilitator = $this->makeUser('facilitator');
        $facilitator = $this->makeUser('facilitator');
        $category = $this->category();

        $this->actingAs($facilitator)->post(route('payments.submit', $category), [
            'receipt' => $this->receipt(), 'reference' => 'TXN123',
        ])->assertRedirect(route('payments.index'));

        $submission = PaymentSubmission::firstOrFail();
        $this->assertSame(PaymentSubmission::PENDING, $submission->status);
        $this->assertSame('50.00', $submission->amount);
        $this->assertSame('TXN123', $submission->reference);
        $this->assertSame('image/jpeg', $submission->receipt->mime);

        Notification::assertSentTo($financeMt, PaymentSubmitted::class);
        Notification::assertNotSentTo($otherFacilitator, PaymentSubmitted::class);

        // Cannot submit again while pending
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => $this->receipt()])->assertSessionHasErrors('receipt');
        $this->assertSame(1, PaymentSubmission::count());
    }

    public function test_only_jpg_png_and_pdf_are_accepted(): void
    {
        $category = $this->category();
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($facilitator)->post(route('payments.submit', $category), [
            'receipt' => UploadedFile::fake()->create('evil.html', 10, 'text/html'),
        ])->assertSessionHasErrors('receipt');

        $pdf = UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n%test\n");
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => $pdf])->assertSessionHasNoErrors();
        $this->assertSame('application/pdf', PaymentSubmission::firstOrFail()->receipt->mime);
    }

    public function test_finance_mt_approves_and_facilitator_is_updated(): void
    {
        Notification::fake();
        $facilitator = $this->makeUser('facilitator');
        $adam = $this->makeUser('mt', Access::FINANCE_TEAM, ['name' => 'Adam']);
        $category = $this->category();
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => $this->receipt()]);
        $submission = PaymentSubmission::firstOrFail();

        // Facilitators cannot verify
        $this->actingAs($facilitator)->post(route('finance.submissions.review', $submission), ['decision' => 'approved'])->assertForbidden();

        $this->actingAs($adam)->post(route('finance.submissions.review', $submission), ['decision' => 'approved', 'internal_remarks' => 'Checked bank statement'])
            ->assertRedirect();

        $submission->refresh();
        $this->assertSame(PaymentSubmission::APPROVED, $submission->status);
        $this->assertSame($adam->id, $submission->verified_by);
        $this->assertSame('Checked bank statement', $submission->internal_remarks);
        Notification::assertSentTo($facilitator, PaymentStatusChanged::class);

        $this->actingAs($facilitator)->get(route('payments.index'))->assertSee('Approved');
    }

    public function test_rejection_requires_a_reason_and_allows_resubmission(): void
    {
        $facilitator = $this->makeUser('facilitator');
        $teacher = $this->makeUser('teacher');
        $category = $this->category();
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => $this->receipt()]);
        $submission = PaymentSubmission::firstOrFail();

        $this->actingAs($teacher)->post(route('finance.submissions.review', $submission), ['decision' => 'rejected'])->assertSessionHasErrors('rejection_reason');
        $this->actingAs($teacher)->post(route('finance.submissions.review', $submission), ['decision' => 'rejected', 'rejection_reason' => 'Amount wrong'])->assertRedirect();
        $this->assertSame(PaymentSubmission::REJECTED, $submission->fresh()->status);

        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => $this->receipt()])->assertSessionHasNoErrors();
        $this->assertSame(2, PaymentSubmission::count());
    }

    public function test_mt_cannot_override_a_teacher_decision(): void
    {
        $facilitator = $this->makeUser('facilitator');
        $teacher = $this->makeUser('teacher');
        $financeMt = $this->makeUser('mt', Access::FINANCE_TEAM);
        $category = $this->category();
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => $this->receipt()]);
        $submission = PaymentSubmission::firstOrFail();

        $this->actingAs($teacher)->post(route('finance.submissions.review', $submission), ['decision' => 'rejected', 'rejection_reason' => 'Blurry']);
        $this->actingAs($financeMt)->post(route('finance.submissions.review', $submission), ['decision' => 'approved'])->assertSessionHasErrors('decision');

        $this->assertSame(PaymentSubmission::REJECTED, $submission->fresh()->status);
    }

    public function test_receipts_are_private(): void
    {
        $owner = $this->makeUser('facilitator');
        $category = $this->category();
        $this->actingAs($owner)->post(route('payments.submit', $category), ['receipt' => $this->receipt()]);
        $submission = PaymentSubmission::firstOrFail();

        $this->actingAs($owner)->get(route('payments.receipt', $submission))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->makeUser('facilitator'))->get(route('payments.receipt', $submission))->assertForbidden();
        $this->actingAs($this->makeUser('mt'))->get(route('payments.receipt', $submission))->assertOk();
    }

    public function test_the_qr_can_be_switched_off_so_only_online_payment_shows(): void
    {
        $teacher = $this->makeUser('teacher');
        $facilitator = $this->makeUser('facilitator');
        $category = $this->category();

        $this->actingAs($teacher)->put(route('finance.categories.update', $category), [
            'name' => $category->name, 'amount' => 50, 'is_active' => '1', 'qr_enabled' => '0',
        ])->assertRedirect(route('finance.categories.index'));
        $category->refresh();
        $this->assertFalse($category->qr_enabled);
        $this->assertNotNull($category->qr_file_id, 'the image is kept for switching back on');

        $this->actingAs($facilitator)->get(route('payments.show', $category))
            ->assertDontSee('Scan the QR with your banking app')->assertDontSee('Upload your receipt')
            ->assertSee("Payment isn't open yet", false);
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => $this->receipt()])
            ->assertSessionHasErrors('online');
        $this->assertSame(0, PaymentSubmission::count());

        $this->actingAs($teacher)->put(route('finance.categories.update', $category), [
            'name' => $category->name, 'amount' => 50, 'is_active' => '1', 'qr_enabled' => '1',
        ]);
        $this->actingAs($facilitator)->get(route('payments.show', $category))->assertSee('Scan the QR with your banking app');
    }

    public function test_finance_team_deletes_a_payment_and_its_receipt_for_good(): void
    {
        $facilitator = $this->makeUser('facilitator');
        $category = $this->category();
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => $this->receipt()]);
        $submission = PaymentSubmission::firstOrFail();
        $receiptId = $submission->receipt_file_id;

        $this->actingAs($facilitator)->delete(route('finance.submissions.destroy', $submission))->assertForbidden();

        $this->actingAs($this->makeUser('teacher'))->get(route('finance.submissions.show', $submission))->assertSee('Delete this payment');
        $this->actingAs($this->makeUser('teacher'))->delete(route('finance.submissions.destroy', $submission))
            ->assertRedirect(route('finance.index'));

        $this->assertSame(0, PaymentSubmission::count());
        $this->assertNull(StoredFile::find($receiptId));
    }

    public function test_qr_can_be_saved_to_the_device(): void
    {
        $category = $this->category();

        $this->actingAs($this->makeUser('facilitator'))->get(route('payments.qr', [$category, 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="PRS-QR-yuran-orientasi.png"');
    }

    public function test_finance_team_manages_categories_and_exports(): void
    {
        $nizarif = $this->makeUser('mt', Access::FINANCE_TEAM);

        $this->actingAs($nizarif)->post(route('finance.categories.store'), [
            'name' => 'Baju T', 'amount' => '35.00', 'is_active' => '1',
            'qr' => UploadedFile::fake()->image('qr.png', 300, 300),
        ])->assertRedirect(route('finance.categories.index'));

        $category = PaymentCategory::where('name', 'Baju T')->firstOrFail();
        $this->assertNotNull($category->qr_file_id);

        $this->actingAs($nizarif)->get(route('finance.export', ['status' => 'all']))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8');
    }

    public function test_shirt_order_with_variants_and_big_size_add_on(): void
    {
        $category = $this->category(['name' => 'Baju PRS', 'amount' => 0, 'options' => PaymentCategory::shirtTemplate(), 'allow_quantity' => true]);
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($facilitator)->get(route('payments.show', $category))->assertOk()->assertSee('Choose your order')->assertSee('From RM 35.00');

        // Long sleeve 4XL ×2 = (40 + 5) × 2 = 90, plus Short sleeve M = 35 → RM 125. The browser's
        // own total is ignored; prices come from the category.
        $this->actingAs($facilitator)->post(route('payments.submit', $category), [
            'receipt' => $this->receipt(),
            'amount' => '1.00',
            'items' => [
                ['options' => [0, 7], 'qty' => 2],
                ['options' => [1, 2], 'qty' => 1],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('payments.index'));

        $submission = PaymentSubmission::firstOrFail();
        $this->assertSame('125.00', $submission->amount);
        $this->assertSame('Long sleeve · 4XL ×2, Short sleeve · M', $submission->itemsSummary());

        $this->actingAs($this->makeUser('teacher'))->get(route('finance.categories.orders', $category))
            ->assertOk()->assertSee('Long sleeve · 4XL')->assertSee('Short sleeve · M');
    }

    public function test_order_needs_every_option_picked(): void
    {
        $category = $this->category(['amount' => 0, 'options' => PaymentCategory::shirtTemplate()]);
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($facilitator)->post(route('payments.submit', $category), [
            'receipt' => $this->receipt(), 'items' => [['options' => [0]]],
        ])->assertSessionHasErrors('items');

        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => $this->receipt()])->assertSessionHasErrors('items');
        $this->assertSame(0, PaymentSubmission::count());
    }

    public function test_finance_team_creates_a_category_with_options(): void
    {
        $this->actingAs($this->makeUser('teacher'))->post(route('finance.categories.store'), [
            'name' => 'Baju', 'amount' => '0', 'is_active' => '1', 'allow_quantity' => '1',
            'options' => [
                ['name' => 'Type', 'choices' => [['label' => 'Long sleeve', 'price' => '40'], ['label' => 'Short sleeve', 'price' => '35'], ['label' => '', 'price' => '']]],
                ['name' => '', 'choices' => [['label' => 'ignored', 'price' => '1']]],
            ],
        ])->assertRedirect(route('finance.categories.index'));

        $category = PaymentCategory::where('name', 'Baju')->firstOrFail();
        $this->assertCount(1, $category->optionGroups());
        $this->assertCount(2, $category->optionGroups()[0]['choices']);
        $this->assertTrue($category->allow_quantity);

        // Without options, an amount of zero makes no sense.
        $this->actingAs($this->makeUser('teacher'))->post(route('finance.categories.store'), ['name' => 'Free', 'amount' => '0'])->assertSessionHasErrors('amount');
    }
}
