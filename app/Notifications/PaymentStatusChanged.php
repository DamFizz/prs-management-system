<?php

namespace App\Notifications;

use App\Models\PaymentSubmission;

/**
 * Tells the facilitator who paid that their payment was approved or rejected.
 */
class PaymentStatusChanged extends PrsNotification
{
    public function __construct(public PaymentSubmission $submission) {}

    public function event(): string
    {
        return 'payment.status_for_payer';
    }

    public function title(): string
    {
        return $this->submission->status === PaymentSubmission::APPROVED ? 'Payment approved' : 'Payment rejected';
    }

    public function message(): string
    {
        $base = "Your payment for {$this->submission->category->name} (RM ".number_format((float) $this->submission->amount, 2).') was '.strtolower($this->submission->statusLabel()).'.';

        return $this->submission->rejection_reason ? $base.' Reason: '.$this->submission->rejection_reason : $base;
    }

    public function url(): ?string
    {
        return route('payments.index');
    }
}
