<?php

namespace App\Models;

use App\Support\Geo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'latitude', 'longitude', 'radius_m', 'max_accuracy_m', 'created_by'])]
class AttendanceLocation extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'radius_m' => 'integer', 'max_accuracy_m' => 'integer'];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(AttendanceSession::class, 'location_id');
    }

    public function distanceTo(float $lat, float $lng): float
    {
        return Geo::distance($this->latitude, $this->longitude, $lat, $lng);
    }
}
