<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['record_id', 'kind', 'started_at', 'ended_at', 'seconds'])]
class AbsencePeriod extends Model
{
    public const OUTSIDE = 'outside';

    public const SIGNAL_LOST = 'signal_lost';

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }
}
