<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone's WhatsApp (CallMeBot) connection for PRS alerts. */
#[Fillable(['user_id', 'phone', 'apikey', 'muted_topics', 'linked_at'])]
class WhatsAppLink extends Model
{
    protected $table = 'whatsapp_links';

    protected $hidden = ['apikey'];

    protected function casts(): array
    {
        return ['apikey' => 'encrypted', 'muted_topics' => 'array', 'linked_at' => 'datetime'];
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
