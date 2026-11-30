<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'description', 'start_date', 'end_date', 'venue', 'status', 'created_by'])]
class Program extends Model
{
    use SoftDeletes;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProgramActivity::class)->orderBy('date')->orderBy('sort_order')->orderBy('start_time');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::PUBLISHED);
    }

    /**
     * The published program running today, otherwise the next upcoming one.
     */
    public static function current(): ?self
    {
        $today = today()->toDateString();

        return static::published()->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->orderBy('start_date')->first()
            ?? static::published()->whereDate('start_date', '>', $today)->orderBy('start_date')->first();
    }

    public function isRunning(): bool
    {
        return today()->between($this->start_date, $this->end_date);
    }
}
