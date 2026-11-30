<?php

namespace App\Http\Controllers;

use App\Models\PaymentCategory;
use App\Models\PaymentCheckout;
use App\Models\PaymentSubmission;
use App\Services\BillplzService;
use App\Services\Payments\Gateways;
use App\Services\Payments\ToyyibPayService;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly BillplzService $billplz,
        private readonly Gateways $gateways,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $latest = $this->payments->latestSubmissions($user);

        return view('payments.index', [
            'categories' => PaymentCategory::active()->orderBy('name')->get()->map(function (PaymentCategory $c) use ($latest, $user) {
                $outstanding = $this->payments->outstanding($user, $c);
                $status = $this->effectiveStatus($latest->get($c->id), $outstanding);

                return ['category' => $c, 'submission' => $latest->get($c->id), 'status' => $status, 'outstanding' => $outstanding, 'recorded' => $outstanding !== null && (float) $c->amount > $outstanding];
            }),
            'history' => $request->user()->paymentSubmissions()->with('category')->latest('submitted_at')->get(),
        ]);
    }

    public function show(Request $request, PaymentCategory $category): View
    {
        abort_unless($category->is_active, 404);

        // Paid by QR in another app and never came back? Opening the page picks it up.
        if ($this->payments->recheckOpen($request->user(), $category)) {
            session()->now('success', 'Your online payment went through. It is already approved. Thank you!');
        }

        $latest = $this->payments->latestSubmissions($request->user())->get($category->id);
        $outstanding = $this->payments->outstanding($request->user(), $category);

        return view('payments.show', [
            'category' => $category,
            'submission' => $latest,
            'status' => $this->effectiveStatus($latest, $outstanding),
            'online' => $gateway = $category->onlineOn() ? $this->gateways->active() : null,
            'sandbox' => (bool) $gateway?->isSandbox(),
            'needsPhone' => $gateway?->key() === 'toyyibpay' && blank($request->user()->phone),
            'qrOnline' => $gateway instanceof ToyyibPayService && $gateway->duitNowOn(),
            'outstanding' => $outstanding,
            'recordedPaid' => $outstanding !== null ? round((float) $category->amount - $outstanding, 2) : 0,
        ]);
    }

    /**
     * A payment recorded in full on the finance team's list counts as approved, unless there is
     * a submission in progress.
     */
    private function effectiveStatus(?PaymentSubmission $latest, ?float $outstanding): string
    {
        $status = $latest?->status ?? PaymentSubmission::UNPAID;

        if ($outstanding !== null && $outstanding <= 0 && $status !== PaymentSubmission::PENDING) {
            return PaymentSubmission::APPROVED;
        }

        return $status;
    }

    public function submit(Request $request, PaymentCategory $category): RedirectResponse
    {
        if (! $category->qrOn()) {
            return redirect()->route('payments.show', $category)->withErrors(['online' => 'Paying by QR is switched off for this payment. Please pay online.']);
        }

        $request->validate([
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'mimetypes:image/jpeg,image/png,application/pdf', 'max:5120'],
            'reference' => ['nullable', 'string', 'max:100'],
            'items' => [$category->isOrder() ? 'required' : 'nullable', 'array', 'max:'.PaymentCategory::MAX_ITEMS],
            'items.*.qty' => ['nullable', 'integer', 'min:1', 'max:'.PaymentCategory::MAX_QTY],
            'items.*.options' => ['nullable', 'array'],
        ], [
            'items.required' => 'Choose what you are paying for first.',
            'receipt.mimes' => 'Upload a JPG, JPEG, PNG or PDF file.',
            'receipt.max' => 'The file must be 5 MB or smaller.',
        ]);

        $this->payments->submit($request->user(), $category, $request->file('receipt'), $request->input('reference'), (array) $request->input('items', []));

        return redirect()->route('payments.index')->with('success', 'Receipt uploaded. Your payment is now Pending Verification — the finance team will review it.');
    }

    /**
     * "Pay online": create a bill for exactly what is owed and send the payer to the provider.
     */
    public function payOnline(Request $request, PaymentCategory $category): RedirectResponse
    {
        $gateway = $this->gateways->active();
        abort_unless($gateway, 404);
        if (! $category->onlineOn()) {
            return redirect()->route('payments.show', $category)->withErrors(['online' => 'Online payment is switched off for this payment. Please pay by QR and upload the receipt.']);
        }

        // ToyyibPay needs a phone number for the bank's receipt; ask once and keep it.
        if ($gateway->key() === 'toyyibpay' && blank($request->user()->phone)) {
            $phone = preg_replace('/\D/', '', (string) $request->input('phone'));

            if (strlen($phone) < 9 || strlen($phone) > 15) {
                return back()->withInput()->withErrors(['phone' => 'Enter your phone number (e.g. 0123456789) — the bank needs it for the receipt.']);
            }

            $request->user()->forceFill(['phone' => $phone])->save();
        }

        $request->validate([
            'items' => [$category->isOrder() ? 'required' : 'nullable', 'array', 'max:'.PaymentCategory::MAX_ITEMS],
            'items.*.qty' => ['nullable', 'integer', 'min:1', 'max:'.PaymentCategory::MAX_QTY],
            'items.*.options' => ['nullable', 'array'],
        ], ['items.required' => 'Choose what you are paying for first.']);

        return redirect()->away($this->payments->startOnline($request->user(), $category, (array) $request->input('items', [])));
    }

    /**
     * Billplz sends the payer back here after paying (or cancelling).
     */
    public function billplzReturn(Request $request): RedirectResponse
    {
        $data = (array) $request->input('billplz', []);
        $signed = collect($data)->except('x_signature')->mapWithKeys(fn ($v, $k) => ['billplz'.$k => $v])->all();

        if (! isset($data['id']) || ! $this->billplz->signatureValid($signed, $data['x_signature'] ?? null)) {
            return redirect()->route('payments.index')->with('error', 'We could not confirm that payment. If money left your account, tell the finance team.');
        }

        $checkout = $this->payments->confirmOnline((string) $data['id']);

        if (! $checkout || $checkout->user_id !== $request->user()->id) {
            return redirect()->route('payments.index');
        }

        return $checkout->status === PaymentCheckout::PAID
            ? redirect()->route('payments.show', $checkout->category_id)->with('success', 'Payment received — RM '.number_format((float) $checkout->amount, 2).'. It is already approved. Thank you!')
            : redirect()->route('payments.show', $checkout->category_id)->with('error', 'The payment was not completed. You can try again, or upload a receipt instead.');
    }

    /**
     * ToyyibPay sends the payer back here (?status_id=1&billcode=…&order_id=…). Nothing here is
     * trusted: the bill is looked up with ToyyibPay before anything is approved.
     */
    public function toyyibpayReturn(Request $request): RedirectResponse
    {
        $code = (string) $request->query('billcode', '');

        if ($code === '') {
            return redirect()->route('payments.index');
        }

        $checkout = $this->payments->confirmOnline($code, 'toyyibpay');

        if (! $checkout || $checkout->user_id !== $request->user()->id) {
            return redirect()->route('payments.index');
        }

        return $checkout->status === PaymentCheckout::PAID
            ? redirect()->route('payments.show', $checkout->category_id)->with('success', 'Payment received — RM '.number_format((float) $checkout->amount, 2).'. It is already approved. Thank you!')
            : redirect()->route('payments.show', $checkout->category_id)->with('error', (string) $request->query('status_id') === '2'
                ? 'The bank is still processing this payment. It will be approved by itself once it goes through — no need to pay again.'
                : 'The payment was not completed. You can try again, or upload a receipt instead.');
    }

    /**
     * Server-to-server notice from ToyyibPay (online banking or DuitNow QR). It is only a nudge:
     * the bill is looked up with ToyyibPay using the secret key, and only ToyyibPay's own answer
     * can approve a payment, so a forged notice changes nothing. (DuitNow QR notices use a
     * different signature from online banking, so the signature alone can't be relied on.)
     */
    public function toyyibpayCallback(Request $request): Response
    {
        $code = (string) $request->post('billcode', '');

        if ($code !== '' && preg_match('/^[A-Za-z0-9]{4,40}$/', $code)) {
            $this->payments->confirmOnline($code, 'toyyibpay');
        }

        return response('OK');
    }

    /**
     * Server-to-server notice from Billplz. Always answered with 200 so Billplz stops retrying;
     * the bill is re-checked with Billplz before anything is approved.
     */
    public function billplzCallback(Request $request): Response
    {
        $data = $request->post();

        if (isset($data['id']) && $this->billplz->signatureValid($data, $data['x_signature'] ?? null)) {
            $this->payments->confirmOnline((string) $data['id']);
        }

        return response('OK');
    }

    /**
     * The payment QR image. "?download=1" saves it to the device (Save QR button).
     */
    public function qr(Request $request, PaymentCategory $category): Response
    {
        $user = $request->user();
        abort_unless($user->can('payments.submit') || $user->can('payments.view'), 403);
        abort_unless($category->qrFile, 404);

        $extension = $category->qrFile->mime === 'image/png' ? 'png' : 'jpg';

        return $category->qrFile->response($request->boolean('download'), 'PRS-QR-'.str($category->name)->slug().'.'.$extension);
    }

    /**
     * Receipts are private: only the person who paid and authorised finance viewers can open them.
     */
    public function receipt(Request $request, PaymentSubmission $submission): Response
    {
        $user = $request->user();
        abort_unless($submission->user_id === $user->id || $user->can('payments.view'), 403);
        abort_unless($submission->receipt, 404);

        return $submission->receipt->response($request->boolean('download'));
    }
}
