<?php

namespace App\Services\Payments;

use App\Models\User;

/**
 * An online banking provider (ToyyibPay, Billplz). PRS creates a bill for the exact amount, sends
 * the payer to the provider, and later asks the provider itself whether the bill was paid —
 * callbacks and return links are only ever treated as hints.
 */
interface PaymentGateway
{
    /** Short key stored on checkouts and submissions, e.g. "toyyibpay". */
    public function key(): string;

    public function label(): string;

    public function isConfigured(): bool;

    public function isSandbox(): bool;

    /**
     * @return array{id: string, url: string}
     *
     * @throws \RuntimeException when the provider refuses or cannot be reached
     */
    public function openBill(int $cents, User $payer, string $title, string $description, string $reference): array;

    /**
     * The bill as the provider knows it.
     *
     * @return array{id: string, paid: bool, amount: int}|null amount in sen
     */
    public function fetchBill(string $id): ?array;
}
