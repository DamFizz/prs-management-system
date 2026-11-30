<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'chat_id', 'telegram_username', 'muted_topics', 'linked_at'])]
class TelegramLink extends Model
{
    protected function casts(): array
    {
        return ['linked_at' => 'datetime', 'muted_topics' => 'array'];
    }

    public function wants(?string $topic): bool
    {
        return $topic === null || ! in_array($topic, $this->muted_topics ?? [], true);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
