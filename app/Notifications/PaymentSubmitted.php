<?php

namespace App\Notifications;

use App\Models\PaymentSubmission;

class PaymentSubmitted extends PrsNotification
{
    public function __construct(public PaymentSubmission $submission) {}

    public function event(): string
    {
        return 'payment.submitted';
    }

    public function title(): string
    {
        return 'New payment submission';
    }

    public function message(): string
    {
        return "{$this->submission->user->name} submitted RM ".number_format((float) $this->submission->amount, 2)." for {$this->submission->category->name}.";
    }

    public function url(): ?string
    {
        return route('finance.submissions.show', $this->submission);
    }

    public function toTelegram(object $notifiable): string
    {
        return "<b>NEW PAYMENT SUBMISSION</b>\n"
            .'Name: '.e($this->submission->user->name)."\n"
            .'Category: '.e($this->submission->category->name)."\n"
            .'Amount: RM '.number_format((float) $this->submission->amount, 2)."\n"
            .($this->submission->items ? 'Order: '.e($this->submission->itemsSummary())."\n" : '')
            .($this->submission->reference ? 'Reference: '.e($this->submission->reference)."\n" : '')
            ."Status: Pending Verification\n\n"
            .'Please review this payment in the <a href="'.e($this->url()).'">PRS Management System</a>.';
    }
}
