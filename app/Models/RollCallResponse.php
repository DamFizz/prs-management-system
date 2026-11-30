<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['roll_call_id', 'record_id', 'responded_at', 'result', 'distance_m'])]
class RollCallResponse extends Model
{
    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }

    public function rollCall(): BelongsTo
    {
        return $this->belongsTo(RollCall::class);
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }
}
