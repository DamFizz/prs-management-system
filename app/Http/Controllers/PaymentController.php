<?php

namespace App\Http\Controllers;

use App\Models\PaymentCategory;
use App\Models\PaymentCheckout;
use App\Models\PaymentSubmission;
use App\Services\BillplzService;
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
        $latest = $this->payments->latestSubmissions($request->user())->get($category->id);
        $outstanding = $this->payments->outstanding($request->user(), $category);

        return view('payments.show', [
            'category' => $category,
            'submission' => $latest,
            'status' => $this->effectiveStatus($latest, $outstanding),
            'online' => $this->billplz->isConfigured(),
            'sandbox' => $this->billplz->isSandbox(),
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
     * "Pay online": create a Billplz bill for exactly what is owed and send the payer there.
     */
    public function payOnline(Request $request, PaymentCategory $category): RedirectResponse
    {
        abort_unless($this->billplz->isConfigured(), 404);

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
