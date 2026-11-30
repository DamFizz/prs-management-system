<?php

namespace App\Services\Payments;

use App\Models\Setting;
use App\Models\User;
use App\Support\Integrations;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * ToyyibPay (FPX online banking). Individuals can register, so it works for a club without SSM.
 *
 * Only the User Secret Key is needed: PRS creates its own bill category. Whether a bill is paid is
 * always read back from ToyyibPay (getBillTransactions) with the secret key; the callback hash is
 * checked too, but a callback alone never approves anything.
 */
class ToyyibPayService implements PaymentGateway
{
    /** Where ToyyibPay's reply is kept when it refuses DuitNow QR on a bill (shown in Settings). */
    public const QR_REFUSED_KEY = 'toyyibpay.qr_refused';

    public function key(): string
    {
        return 'toyyibpay';
    }

    public function label(): string
    {
        return 'ToyyibPay';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.toyyibpay.secret')) && filled(config('services.toyyibpay.category'));
    }

    public function isSandbox(): bool
    {
        return (bool) config('services.toyyibpay.sandbox', true);
    }

    public static function host(bool $sandbox): string
    {
        return $sandbox ? 'https://dev.toyyibpay.com' : 'https://toyyibpay.com';
    }

    private function api(string $endpoint, array $fields, ?bool $sandbox = null): mixed
    {
        $response = Http::asForm()->acceptJson()->timeout(20)
            ->post(self::host($sandbox ?? $this->isSandbox()).'/index.php/api/'.$endpoint, $fields);

        return $response->json() ?? trim($response->body());
    }

    /**
     * Check a secret key by creating PRS's bill category with it. Returns the category code, or
     * 'key' (refused) / 'offline' (ToyyibPay could not be reached).
     *
     * @return array{ok: bool, code?: string, error?: string}
     */
    public function connect(string $secret, bool $sandbox): array
    {
        try {
            $result = $this->api('createCategory', [
                'catname' => 'PRS payments',
                'catdescription' => 'PRS KVBP program payments',
                'userSecretKey' => $secret,
            ], $sandbox);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'offline'];
        }

        $code = is_array($result) ? ($result[0]['CategoryCode'] ?? null) : null;

        return $code ? ['ok' => true, 'code' => (string) $code] : ['ok' => false, 'error' => 'key'];
    }

    /**
     * Whether DuitNow QR is switched on for this ToyyibPay account (Payment Channel → DuitNow QR).
     * Null when ToyyibPay could not be asked.
     */
    public function duitNowActive(string $secret, bool $sandbox): ?bool
    {
        try {
            $result = $this->api('checkDuitNowQRStatus', ['userSecretKey' => $secret], $sandbox);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($result) || ! array_key_exists('duitnowqr_activated', $result)) {
            return null;
        }

        return filter_var($result['duitnowqr_activated'], FILTER_VALIDATE_BOOL);
    }

    public function duitNowOn(): bool
    {
        return (bool) config('services.toyyibpay.duitnow', false);
    }

    public function openBill(int $cents, User $payer, string $title, string $description, string $reference): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Online payment is not set up.');
        }

        // ToyyibPay only accepts letters, numbers, spaces and underscores in these two fields.
        $clean = fn (string $text, int $max) => mb_substr(trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 _]/', ' ', $text))), 0, $max) ?: 'PRS payment';

        $fields = [
            'userSecretKey' => config('services.toyyibpay.secret'),
            'categoryCode' => config('services.toyyibpay.category'),
            'billName' => $clean($title, 30),
            'billDescription' => $clean($description, 100),
            'billPriceSetting' => 1,          // fixed amount: the payer cannot change it
            'billPayorInfo' => 1,
            'billAmount' => $cents,           // in sen
            'billReturnUrl' => route('payments.toyyibpay.return'),
            'billCallbackUrl' => route('payments.toyyibpay.callback'),
            'billExternalReferenceNo' => $reference,
            'billTo' => mb_substr($payer->name, 0, 100),
            'billEmail' => $payer->email,
            'billPhone' => preg_replace('/\D/', '', (string) $payer->phone),
            'billPaymentChannel' => '0',      // FPX online banking
            'billExpiryDays' => 3,
        ];

        $payerFee = (bool) config('services.toyyibpay.payer_fee', true);

        // Blank = the club pays the FPX fee; 0 = the payer pays it.
        if ($payerFee) {
            $fields['billChargeToCustomer'] = '0';
        }

        // DuitNow QR next to online banking: scan with any banking or e-wallet app.
        $qr = $this->duitNowOn() ? ['enableDuitNowQR' => '1', 'chargeDuitNowQR' => $payerFee ? '1' : '0'] : [];

        try {
            $result = $this->api('createBill', $fields + $qr);

            // If ToyyibPay refuses the QR option (not activated after all), still offer online banking
            // and switch QR off so Settings shows the real state.
            if ($qr && ! (is_array($result) && isset($result[0]['BillCode']))) {
                $reply = mb_substr(is_string($result) ? $result : (string) json_encode($result), 0, 300);
                report(new RuntimeException('ToyyibPay refused DuitNow QR: '.$reply));
                Integrations::put('toyyibpay.duitnow', false);
                Setting::put(self::QR_REFUSED_KEY, $reply ?: 'no reason given');
                $result = $this->api('createBill', $fields);
            }
        } catch (Throwable $e) {
            report($e);

            throw new RuntimeException('Could not reach ToyyibPay. Please try again in a moment, or upload a receipt instead.');
        }

        $code = is_array($result) ? ($result[0]['BillCode'] ?? null) : null;

        if (! $code) {
            report(new RuntimeException('ToyyibPay createBill refused: '.(is_string($result) ? $result : json_encode($result))));

            throw new RuntimeException('ToyyibPay could not start the payment. Please try again, or upload a receipt instead.');
        }

        return ['id' => (string) $code, 'url' => self::host($this->isSandbox()).'/'.$code];
    }

    public function fetchBill(string $id): ?array
    {
        if (! $this->isConfigured() || ! preg_match('/^[A-Za-z0-9]{4,40}$/', $id)) {
            return null;
        }

        try {
            $result = $this->api('getBillTransactions', ['billCode' => $id, 'userSecretKey' => config('services.toyyibpay.secret')]);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($result)) {
            return null;
        }

        // Paid when ToyyibPay lists a successful transaction (status 1) for this bill.
        $paid = collect($result)->first(fn ($tx) => is_array($tx) && (string) ($tx['billpaymentStatus'] ?? '') === '1');

        return [
            'id' => $id,
            'paid' => $paid !== null,
            'amount' => $paid ? (int) round((float) str_replace(',', '', (string) ($paid['billpaymentAmount'] ?? 0)) * 100) : 0,
        ];
    }

    /**
     * Callback hash: md5(secret + status + order_id + refno + "ok").
     *
     * @param  array<string, mixed>  $data
     */
    public function callbackValid(array $data): bool
    {
        $hash = (string) ($data['hash'] ?? '');

        if ($hash === '') {
            return false;
        }

        $expected = md5(config('services.toyyibpay.secret').($data['status'] ?? '').($data['order_id'] ?? '').($data['refno'] ?? '').'ok');

        return hash_equals($expected, strtolower($hash));
    }
}
