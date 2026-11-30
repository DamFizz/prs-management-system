<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'session_id', 'record_id', 'user_id', 'type', 'details', 'detected_at', 'absence_seconds',
    'status', 'reviewed_by', 'reviewer_level', 'reviewed_at', 'review_note',
])]
class AttendanceIncident extends Model
{
    public const SUSPECTED_PONTENG = 'suspected_ponteng';

    public const SUSPICIOUS_GPS = 'suspicious_gps';

    public const LONG_SIGNAL_LOSS = 'long_signal_loss';

    public const ROLL_CALL_MISSED = 'roll_call_missed';

    public const TYPES = [
        self::SUSPECTED_PONTENG => 'Suspected ponteng',
        self::SUSPICIOUS_GPS => 'Suspicious GPS data',
        self::LONG_SIGNAL_LOSS => 'Long signal loss',
        self::ROLL_CALL_MISSED => 'Roll call missed / outside',
    ];

    public const STATUS_OPEN = 'open';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_DISMISSED = 'dismissed';

    /**
     * Cleared away by staff because it isn't needed. The row is kept (hidden everywhere) so the
     * same incident isn't raised again for the same record while the session is still running.
     */
    public const STATUS_CLEARED = 'cleared';

    protected function casts(): array
    {
        return ['detected_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'session_id');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
