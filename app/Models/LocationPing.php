<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['record_id', 'recorded_at', 'received_at', 'latitude', 'longitude', 'accuracy_m', 'distance_m', 'zone', 'source', 'flags'])]
class LocationPing extends Model
{
    public $timestamps = false;

    public const INSIDE = 'inside';

    public const OUTSIDE = 'outside';

    public const UNCERTAIN = 'uncertain';

    public const NO_FIX = 'no_fix';

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'received_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'flags' => 'array',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }
}
