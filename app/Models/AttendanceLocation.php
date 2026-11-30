<?php

namespace App\Models;

use App\Support\Geo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'latitude', 'longitude', 'radius_m', 'boundary', 'max_accuracy_m', 'created_by'])]
class AttendanceLocation extends Model
{
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'radius_m' => 'integer', 'boundary' => 'array', 'max_accuracy_m' => 'integer'];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(AttendanceSession::class, 'location_id');
    }

    public function distanceTo(float $lat, float $lng): float
    {
        return $this->boundary ? Geo::outside($this->boundary, $lat, $lng) : Geo::distance($this->latitude, $this->longitude, $lat, $lng);
    }

    public function isOutline(): bool
    {
        return is_array($this->boundary) && count($this->boundary) >= 3;
    }
}
