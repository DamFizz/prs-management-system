<?php

namespace App\Notifications;

use App\Models\RollCall;

class RollCallIssued extends PrsNotification
{
    public function __construct(public RollCall $rollCall) {}

    public function event(): string
    {
        return 'attendance.roll_call';
    }

    public function title(): string
    {
        return 'Roll call — confirm your location';
    }

    public function message(): string
    {
        return 'Open PRS and tap "Confirm location" before '.$this->rollCall->deadline_at->format('g:i A').'.';
    }

    public function url(): ?string
    {
        return route('attendance.index');
    }
}
