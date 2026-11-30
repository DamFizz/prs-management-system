<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['session_id', 'issued_by', 'issued_at', 'deadline_at', 'processed_at'])]
class RollCall extends Model
{
    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'deadline_at' => 'datetime', 'processed_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'session_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by')->withTrashed();
    }

    public function responses(): HasMany
    {
        return $this->hasMany(RollCallResponse::class);
    }

    public function isOpen(): bool
    {
        return now()->lessThan($this->deadline_at);
    }
}
