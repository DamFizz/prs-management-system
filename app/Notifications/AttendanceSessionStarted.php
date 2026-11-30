<?php

namespace App\Notifications;

use App\Models\AttendanceSession;

class AttendanceSessionStarted extends PrsNotification
{
    public function __construct(public AttendanceSession $session) {}

    public function event(): string
    {
        return 'attendance.session_started';
    }

    public function title(): string
    {
        return 'Punch card is active';
    }

    public function message(): string
    {
        return "\"{$this->session->title}\" has started at {$this->session->location->name}. Please clock in.";
    }

    public function url(): ?string
    {
        return route('attendance.index');
    }
}
