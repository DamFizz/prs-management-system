<?php

namespace App\Models;

use App\Services\Payments\Gateways;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'category_id', 'amount', 'items', 'reference', 'method', 'receipt_file_id', 'submitted_at', 'status',
    'verified_by', 'verifier_level', 'verified_at', 'rejection_reason', 'internal_remarks',
])]
class PaymentSubmission extends Model
{
    public const UNPAID = 'unpaid';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** @var array<string, array{label: string, tone: string}> */
    public const STATUSES = [
        self::UNPAID => ['label' => 'Unpaid', 'tone' => 'gray'],
        self::PENDING => ['label' => 'Pending Verification', 'tone' => 'amber'],
        self::APPROVED => ['label' => 'Approved', 'tone' => 'green'],
        self::REJECTED => ['label' => 'Rejected', 'tone' => 'red'],
    ];

    /** The same statuses in the payer's own words (what they need to do next). */
    public const FOR_PAYER = [
        self::UNPAID => ['label' => 'To pay', 'tone' => 'gray'],
        self::PENDING => ['label' => 'Being checked', 'tone' => 'amber'],
        self::APPROVED => ['label' => 'Paid', 'tone' => 'green'],
        self::REJECTED => ['label' => 'Needs new receipt', 'tone' => 'red'],
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'items' => 'array', 'submitted_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PaymentCategory::class, 'category_id');
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'receipt_file_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** One line describing what was ordered, e.g. "Long sleeve · L ×2, Short sleeve · XL". */
    public function itemsSummary(): ?string
    {
        if (! $this->items) {
            return null;
        }

        return collect($this->items)->map(fn (array $i) => $i['label'].((int) $i['qty'] > 1 ? ' ×'.$i['qty'] : ''))->implode(', ');
    }

    public const METHOD_RECEIPT = 'receipt';

    public const METHOD_ONLINE = 'billplz';

    /** Every online provider a payment can come from. */
    public const ONLINE_METHODS = ['toyyibpay', 'billplz'];

    public function isOnline(): bool
    {
        return in_array($this->method, self::ONLINE_METHODS, true);
    }

    public function gatewayLabel(): string
    {
        return Gateways::label($this->method);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function statusTone(): string
    {
        return self::STATUSES[$this->status]['tone'] ?? 'gray';
    }
}
