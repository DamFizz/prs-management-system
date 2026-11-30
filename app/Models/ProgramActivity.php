<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['program_id', 'date', 'start_time', 'end_time', 'name', 'description', 'venue', 'person_in_charge', 'notes', 'sort_order'])]
class ProgramActivity extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->date->toDateString().' '.$this->start_time);
    }

    public function endsAt(): Carbon
    {
        return Carbon::parse($this->date->toDateString().' '.$this->end_time);
    }

    public function timeRange(): string
    {
        return Carbon::parse($this->start_time)->format('g:i A').' – '.Carbon::parse($this->end_time)->format('g:i A');
    }

    public function isNow(): bool
    {
        return now()->between($this->startsAt(), $this->endsAt());
    }

    public function isPast(): bool
    {
        return now()->greaterThan($this->endsAt());
    }
}
