<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'category_id', 'amount', 'items', 'gateway', 'bill_id', 'bill_url', 'status', 'submission_id', 'paid_at'])]
class PaymentCheckout extends Model
{
    public const OPEN = 'open';

    public const PAID = 'paid';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'items' => 'array', 'paid_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PaymentCategory::class, 'category_id')->withTrashed();
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(PaymentSubmission::class, 'submission_id');
    }
}
