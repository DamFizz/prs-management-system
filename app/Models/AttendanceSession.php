<?php

namespace App\Models;

use App\Support\Geo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

#[Fillable([
    'title', 'location_id', 'program_id', 'status', 'latitude', 'longitude', 'radius_m', 'boundary', 'max_accuracy_m',
    'absence_threshold_min', 'heartbeat_interval_s', 'signal_grace_min', 'long_signal_loss_min',
    'started_by', 'started_at', 'ended_by', 'ended_at', 'last_swept_at',
])]
class AttendanceSession extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_m' => 'integer',
            'boundary' => 'array',
            'max_accuracy_m' => 'integer',
            'absence_threshold_min' => 'integer',
            'heartbeat_interval_s' => 'integer',
            'signal_grace_min' => 'integer',
            'long_signal_loss_min' => 'integer',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'last_swept_at' => 'datetime',
        ];
    }

    /** Cache key for "is a session running?" so the cron tick needn't ask the database. */
    public const RUNNING_CACHE_KEY = 'prs.active-session-id';

    protected static function booted(): void
    {
        $forget = fn () => Cache::forget(self::RUNNING_CACHE_KEY);
        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * The running session's id, or 0 — remembered for 30 minutes (cleared whenever a session
     * changes), so the cron tick lets the database sleep when nothing is running.
     */
    public static function runningId(): int
    {
        return (int) Cache::remember(self::RUNNING_CACHE_KEY, now()->addMinutes(30), fn () => static::current()?->id ?? 0);
    }

    public static function current(): ?self
    {
        return static::query()->where('status', self::STATUS_ACTIVE)->latest('started_at')->first();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /** The people on duty, when the session was limited to some people. */
    public function duty(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'attendance_session_duty', 'session_id', 'user_id')->withTimestamps();
    }

    public function hasDutyList(): bool
    {
        return $this->duty()->exists();
    }

    /** Everyone may clock in unless a duty list was set for this session. */
    public function isOnDuty(User $user): bool
    {
        return ! $this->hasDutyList() || $this->duty()->whereKey($user->id)->exists();
    }

    /**
     * People expected to clock in: the duty list, or every active facilitator.
     *
     * @return Builder<User>
     */
    public function expectedPeople(): Builder
    {
        return $this->hasDutyList()
            ? User::query()->whereIn('id', $this->duty()->pluck('users.id'))->where('status', User::STATUS_ACTIVE)
            : User::facilitators();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(AttendanceLocation::class, 'location_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'session_id');
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(AttendanceIncident::class, 'session_id')->where('status', '!=', AttendanceIncident::STATUS_CLEARED);
    }

    public function rollCalls(): HasMany
    {
        return $this->hasMany(RollCall::class, 'session_id');
    }

    /**
     * Distance used by every geofence check, compared with radius_m. For a circle it is the distance
     * to the centre; for a drawn hall outline it is how far outside the outline the point is (0
     * inside), and radius_m is the extra margin around the outline.
     */
    public function distanceTo(float $lat, float $lng): float
    {
        return $this->boundary ? Geo::outside($this->boundary, $lat, $lng) : Geo::distance($this->latitude, $this->longitude, $lat, $lng);
    }

    public function thresholdSeconds(): int
    {
        return $this->absence_threshold_min * 60;
    }
}
