<?php

namespace App\Notifications;

use App\Models\PaymentSubmission;

/**
 * Tells the finance team that a payment was approved or rejected (and by whom).
 */
class PaymentReviewed extends PrsNotification
{
    public function __construct(public PaymentSubmission $submission) {}

    public function event(): string
    {
        return 'payment.reviewed';
    }

    public function title(): string
    {
        return 'Payment '.strtolower($this->submission->statusLabel());
    }

    public function message(): string
    {
        return "{$this->submission->user->name} — {$this->submission->category->name} (RM ".number_format((float) $this->submission->amount, 2).') was '
            .strtolower($this->submission->statusLabel()).' by '.($this->submission->isOnline() ? 'online payment ('.$this->submission->gatewayLabel().')' : ($this->submission->verifier?->name ?? 'the system')).'.';
    }

    public function url(): ?string
    {
        return route('finance.submissions.show', $this->submission);
    }

    public function toTelegram(object $notifiable): string
    {
        $text = '<b>PAYMENT '.e(mb_strtoupper($this->submission->statusLabel()))."</b>\n"
            .'Name: '.e($this->submission->user->name)."\n"
            .'Category: '.e($this->submission->category->name)."\n"
            .'Amount: RM '.number_format((float) $this->submission->amount, 2)."\n"
            .($this->submission->items ? 'Order: '.e($this->submission->itemsSummary())."\n" : '')
            .'Verified by: '.e($this->submission->isOnline() ? $this->submission->gatewayLabel().' (paid online)' : ($this->submission->verifier?->name ?? '-'));

        if ($this->submission->rejection_reason) {
            $text .= "\nReason: ".e($this->submission->rejection_reason);
        }

        return $text;
    }
}
