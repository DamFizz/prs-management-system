<?php

namespace App\Notifications;

class PaymentsPendingReminder extends PrsNotification
{
    public function __construct(public int $count, public float $total) {}

    public function event(): string
    {
        return 'payment.pending_reminder';
    }

    public function title(): string
    {
        return 'Payments waiting for verification';
    }

    public function message(): string
    {
        return "{$this->count} payment(s) totalling RM ".number_format($this->total, 2).' are still waiting for verification.';
    }

    public function url(): ?string
    {
        return route('finance.index', ['status' => 'pending']);
    }
}
