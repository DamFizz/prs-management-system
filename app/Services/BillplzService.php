<?php

namespace App\Services;

use App\Models\User;
use App\Services\Payments\PaymentGateway;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Billplz (FPX / DuitNow online banking) — API v3.
 *
 * A bill is created for the exact amount, the payer is sent to Billplz to pay, and Billplz calls
 * us back. The callback and the return redirect are only treated as hints: the bill is always
 * fetched again from Billplz with our secret API key before anything is marked as paid, so a
 * forged request can never approve a payment.
 */
class BillplzService implements PaymentGateway
{
    public function key(): string
    {
        return 'billplz';
    }

    public function label(): string
    {
        return 'Billplz';
    }

    public function openBill(int $cents, User $payer, string $title, string $description, string $reference): array
    {
        return $this->createBill($cents, $payer->name, $payer->email, $description, route('payments.billplz.callback'), route('payments.billplz.return'), $reference);
    }

    public function fetchBill(string $id): ?array
    {
        $bill = $this->getBill($id);

        return $bill ? ['id' => $bill['id'], 'paid' => $bill['paid'], 'amount' => $bill['amount']] : null;
    }

    public function isConfigured(): bool
    {
        return filled(config('services.billplz.key')) && filled(config('services.billplz.collection_id'));
    }

    public function isSandbox(): bool
    {
        return (bool) config('services.billplz.sandbox');
    }

    private function baseUrl(): string
    {
        return $this->isSandbox() ? 'https://www.billplz-sandbox.com/api/v3' : 'https://www.billplz.com/api/v3';
    }

    /**
     * @param  int  $cents  amount in sen
     * @return array{id: string, url: string}
     */
    public function createBill(int $cents, string $name, string $email, string $description, string $callbackUrl, string $redirectUrl, string $reference): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Billplz is not configured.');
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout(20)
                ->withBasicAuth((string) config('services.billplz.key'), '')
                ->post($this->baseUrl().'/bills', [
                    'collection_id' => config('services.billplz.collection_id'),
                    'email' => $email,
                    'name' => mb_substr($name, 0, 255),
                    'amount' => $cents,
                    'description' => mb_substr($description, 0, 200),
                    'callback_url' => $callbackUrl,
                    'redirect_url' => $redirectUrl,
                    'reference_1_label' => 'PRS ref',
                    'reference_1' => mb_substr($reference, 0, 120),
                    'deliver' => 'false',
                ])->throw();
        } catch (RequestException $e) {
            report($e);

            throw new RuntimeException('Could not start the online payment. Please try again in a moment or upload a receipt instead.');
        }

        return ['id' => (string) $response->json('id'), 'url' => (string) $response->json('url')];
    }

    /**
     * Check keys before saving them: 'ok', 'key' (wrong API key), 'collection' (wrong collection
     * ID) or 'offline' (Billplz could not be reached).
     */
    public function check(string $key, string $collectionId, bool $sandbox): string
    {
        $base = $sandbox ? 'https://www.billplz-sandbox.com/api/v3' : 'https://www.billplz.com/api/v3';

        try {
            $response = Http::acceptJson()->timeout(15)->withBasicAuth($key, '')
                ->get($base.'/collections/'.rawurlencode($collectionId));
        } catch (\Throwable) {
            return 'offline';
        }

        return match (true) {
            $response->successful() => 'ok',
            $response->status() === 401 => 'key',
            in_array($response->status(), [403, 404, 422], true) => 'collection',
            default => 'offline',
        };
    }

    /**
     * The bill as Billplz knows it (the only source we trust for "paid").
     *
     * @return array{id: string, paid: bool, amount: int, state: string, paid_at: ?string}|null
     */
    public function getBill(string $id): ?array
    {
        if (! $this->isConfigured() || ! preg_match('/^[A-Za-z0-9_-]{4,40}$/', $id)) {
            return null;
        }

        $response = Http::acceptJson()->timeout(20)
            ->withBasicAuth((string) config('services.billplz.key'), '')
            ->get($this->baseUrl().'/bills/'.$id);

        if (! $response->successful()) {
            return null;
        }

        return [
            'id' => (string) $response->json('id'),
            'paid' => filter_var($response->json('paid'), FILTER_VALIDATE_BOOL),
            'amount' => (int) $response->json('amount'),
            'state' => (string) $response->json('state'),
            'paid_at' => $response->json('paid_at'),
        ];
    }

    /**
     * Billplz X-Signature: every key+value (except x_signature), sorted case-insensitively,
     * joined with "|", HMAC-SHA256 with the X-Signature key. Passes when no key is configured
     * (the bill is re-fetched from the API anyway).
     *
     * @param  array<string, mixed>  $data
     */
    public function signatureValid(array $data, ?string $signature): bool
    {
        $key = (string) config('services.billplz.x_signature');

        if ($key === '') {
            return true;
        }

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        $parts = [];
        foreach ($data as $field => $value) {
            if ($field !== 'x_signature') {
                $parts[] = $field.(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
            }
        }
        sort($parts, SORT_STRING | SORT_FLAG_CASE);

        return hash_equals(hash_hmac('sha256', implode('|', $parts), $key), $signature);
    }
}
