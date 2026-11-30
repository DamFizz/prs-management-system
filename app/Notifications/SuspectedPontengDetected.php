<?php

namespace App\Notifications;

use App\Models\AttendanceIncident;

class SuspectedPontengDetected extends PrsNotification
{
    public function __construct(public AttendanceIncident $incident) {}

    public function event(): string
    {
        return 'attendance.ponteng';
    }

    public function title(): string
    {
        return 'Suspected ponteng';
    }

    public function message(): string
    {
        return sprintf('%s has been outside the attendance location for %d min in total (%s).',
            $this->incident->user->name, intdiv($this->incident->absence_seconds, 60), $this->incident->session->title);
    }

    public function url(): ?string
    {
        return route('attendance.incidents.index');
    }
}
