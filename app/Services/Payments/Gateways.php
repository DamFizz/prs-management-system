<?php

namespace App\Services\Payments;

use App\Services\BillplzService;

/**
 * Which online payment provider is in use. ToyyibPay comes first (no SSM needed); Billplz is used
 * only when ToyyibPay is not set up. Old checkouts are always confirmed with the provider that
 * created them.
 */
class Gateways
{
    public function __construct(
        private readonly ToyyibPayService $toyyibpay,
        private readonly BillplzService $billplz,
    ) {}

    public function active(): ?PaymentGateway
    {
        foreach ([$this->toyyibpay, $this->billplz] as $gateway) {
            if ($gateway->isConfigured()) {
                return $gateway;
            }
        }

        return null;
    }

    public function for(string $key): ?PaymentGateway
    {
        return match ($key) {
            'toyyibpay' => $this->toyyibpay,
            'billplz' => $this->billplz,
            default => null,
        };
    }

    public static function label(?string $key): string
    {
        return match ($key) {
            'toyyibpay' => 'ToyyibPay',
            'billplz' => 'Billplz',
            default => 'online banking',
        };
    }
}
