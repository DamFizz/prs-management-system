<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * A thing people pay for. Optionally Shopee-style: option groups (e.g. "Type": Long sleeve /
 * Short sleeve, "Size": S … 5XL) whose choices add to the base amount, plus a quantity, and a
 * person can order several items in one payment.
 */
#[Fillable(['name', 'description', 'amount', 'options', 'allow_quantity', 'qr_file_id', 'qr_enabled', 'online_enabled', 'is_active', 'due_date', 'created_by'])]
class PaymentCategory extends Model
{
    public const MAX_ITEMS = 10;

    public const MAX_QTY = 20;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2', 'is_active' => 'boolean', 'due_date' => 'date',
            'options' => 'array', 'allow_quantity' => 'boolean', 'qr_enabled' => 'boolean', 'online_enabled' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function qrFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'qr_file_id');
    }

    /**
     * Paying by QR and uploading a receipt is offered (not switched off for this category).
     */
    public function qrOn(): bool
    {
        return $this->qr_enabled !== false;
    }

    /**
     * Online payment (ToyyibPay / Billplz) is offered for this category, when a gateway is connected.
     */
    public function onlineOn(): bool
    {
        return $this->online_enabled !== false;
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(PaymentSubmission::class, 'category_id');
    }

    /**
     * @return list<array{name: string, choices: list<array{label: string, price: float}>}>
     */
    public function optionGroups(): array
    {
        return array_values(array_filter($this->options ?? [], fn ($g) => ! empty($g['choices'])));
    }

    /** Whether people choose options / quantity (otherwise it's one fixed amount). */
    public function isOrder(): bool
    {
        return $this->optionGroups() !== [] || $this->allow_quantity;
    }

    /** "RM 35.00", or "From RM 35.00" when the price depends on the options picked. */
    public function priceLabel(): string
    {
        $price = 'RM '.number_format($this->startingPrice(), 2);

        return $this->optionGroups() !== [] ? 'From '.$price : $price;
    }

    /** The lowest possible price for one item, for "from RM…" labels. */
    public function startingPrice(): float
    {
        $min = (float) $this->amount;

        foreach ($this->optionGroups() as $group) {
            $min += min(array_map(fn ($c) => (float) $c['price'], $group['choices']));
        }

        return $min;
    }

    /**
     * Turn what the payer picked into priced line items. Prices always come from the category,
     * never from the browser.
     *
     * @param  array<int, array{options?: array<int, int|string>, qty?: int|string}>  $input
     * @return array{items: list<array<string, mixed>>, total: float}
     */
    public function priceItems(array $input): array
    {
        $groups = $this->optionGroups();
        $items = [];

        foreach (array_values($input) as $i => $row) {
            $qty = $this->allow_quantity ? (int) ($row['qty'] ?? 1) : 1;

            if ($qty < 1 || $qty > self::MAX_QTY) {
                throw ValidationException::withMessages(['items' => 'Quantity must be between 1 and '.self::MAX_QTY.'.']);
            }

            $unit = (float) $this->amount;
            $picked = [];

            foreach ($groups as $g => $group) {
                $choice = $row['options'][$g] ?? null;

                if ($choice === null || $choice === '' || ! isset($group['choices'][(int) $choice])) {
                    throw ValidationException::withMessages(['items' => 'Item '.($i + 1).': please choose a '.mb_strtolower($group['name']).'.']);
                }

                $c = $group['choices'][(int) $choice];
                $unit += (float) $c['price'];
                $picked[] = ['group' => $group['name'], 'choice' => $c['label'], 'price' => (float) $c['price']];
            }

            $items[] = [
                'label' => implode(' · ', array_column($picked, 'choice')) ?: $this->name,
                'options' => $picked,
                'qty' => $qty,
                'unit' => round($unit, 2),
                'subtotal' => round($unit * $qty, 2),
            ];
        }

        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Choose at least one item.']);
        }

        $total = round(array_sum(array_column($items, 'subtotal')), 2);

        if ($total <= 0) {
            throw ValidationException::withMessages(['items' => 'The total must be more than RM 0.']);
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Ready-made option set for program shirts.
     *
     * @return list<array{name: string, choices: list<array{label: string, price: float}>}>
     */
    public static function shirtTemplate(): array
    {
        $sizes = array_map(fn ($s) => ['label' => $s, 'price' => 0], ['XS', 'S', 'M', 'L', 'XL', '2XL', '3XL']);

        return [
            ['name' => 'Type', 'choices' => [['label' => 'Long sleeve', 'price' => 40], ['label' => 'Short sleeve', 'price' => 35]]],
            ['name' => 'Size', 'choices' => [...$sizes, ['label' => '4XL', 'price' => 5], ['label' => '5XL', 'price' => 5]]],
        ];
    }
}
