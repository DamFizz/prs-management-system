<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable([
    'session_id', 'user_id', 'state', 'clock_in_at', 'clock_in_lat', 'clock_in_lng', 'clock_in_accuracy_m', 'clock_in_distance_m',
    'clock_out_at', 'clock_out_lat', 'clock_out_lng', 'clock_out_accuracy_m', 'clock_out_distance_m', 'auto_clocked_out',
    'last_ping_at', 'last_inside_at', 'last_distance_m', 'last_accuracy_m', 'last_lat', 'last_lng', 'selfie_file_id', 'pending_outside_since',
    'outside_seconds', 'unverified_seconds', 'ponteng_flagged_at', 'device_hash', 'location_permission_lost',
    'is_flagged', 'flag_reasons',
])]
class AttendanceRecord extends Model
{
    public const PRESENT = 'present';

    public const OUTSIDE = 'outside';

    public const TEMPORARY_ABSENCE = 'temporary_absence';

    public const SUSPECTED_PONTENG = 'suspected_ponteng';

    public const RETURNED = 'returned';

    public const SIGNAL_LOST = 'signal_lost';

    public const CLOCKED_OUT = 'clocked_out';

    /** @var array<string, array{label: string, tone: string}> */
    public const STATES = [
        self::PRESENT => ['label' => 'Present', 'tone' => 'green'],
        self::RETURNED => ['label' => 'Returned to location', 'tone' => 'green'],
        self::OUTSIDE => ['label' => 'Outside location', 'tone' => 'amber'],
        self::TEMPORARY_ABSENCE => ['label' => 'Temporary absence', 'tone' => 'amber'],
        self::SUSPECTED_PONTENG => ['label' => 'Suspected ponteng', 'tone' => 'red'],
        self::SIGNAL_LOST => ['label' => 'Signal lost', 'tone' => 'gray'],
        self::CLOCKED_OUT => ['label' => 'Clocked out', 'tone' => 'slate'],
    ];

    protected function casts(): array
    {
        return [
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'last_ping_at' => 'datetime',
            'last_inside_at' => 'datetime',
            'pending_outside_since' => 'datetime',
            'ponteng_flagged_at' => 'datetime',
            'clock_in_lat' => 'float',
            'clock_in_lng' => 'float',
            'clock_out_lat' => 'float',
            'clock_out_lng' => 'float',
            'auto_clocked_out' => 'boolean',
            'location_permission_lost' => 'boolean',
            'is_flagged' => 'boolean',
            'flag_reasons' => 'array',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'session_id');
    }

    public function selfie(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'selfie_file_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pings(): HasMany
    {
        return $this->hasMany(LocationPing::class, 'record_id');
    }

    public function absences(): HasMany
    {
        return $this->hasMany(AbsencePeriod::class, 'record_id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(AttendanceIncident::class, 'record_id')->where('status', '!=', AttendanceIncident::STATUS_CLEARED);
    }

    public function isOpen(): bool
    {
        return $this->clock_out_at === null;
    }

    public function openAbsence(string $kind): ?AbsencePeriod
    {
        return $this->absences()->where('kind', $kind)->whereNull('ended_at')->latest('id')->first();
    }

    /**
     * Total confirmed time outside, including a period that is still open.
     */
    public function outsideSecondsAt(Carbon $now): int
    {
        $open = $this->openAbsence(AbsencePeriod::OUTSIDE);

        return $this->outside_seconds + ($open ? max(0, (int) $open->started_at->diffInSeconds($now)) : 0);
    }

    public function unverifiedSecondsAt(Carbon $now): int
    {
        $open = $this->openAbsence(AbsencePeriod::SIGNAL_LOST);

        return $this->unverified_seconds + ($open ? max(0, (int) $open->started_at->diffInSeconds($now)) : 0);
    }

    public function addFlags(string ...$flags): void
    {
        if ($flags === []) {
            return;
        }

        $this->flag_reasons = array_values(array_unique([...($this->flag_reasons ?? []), ...$flags]));
        $this->is_flagged = true;
    }

    public function stateLabel(): string
    {
        return self::STATES[$this->state]['label'] ?? ucfirst(str_replace('_', ' ', $this->state));
    }

    public function stateTone(): string
    {
        return self::STATES[$this->state]['tone'] ?? 'gray';
    }

    public function workedMinutes(): int
    {
        return (int) $this->clock_in_at->diffInMinutes($this->clock_out_at ?? now());
    }
}
