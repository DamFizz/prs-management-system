<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Services\DataEraser;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', 'pending');

        return view('finance.index', [
            'submissions' => $this->filtered($request)->with('user', 'category', 'verifier')->paginate(20)->withQueryString(),
            'status' => $status,
            'categories' => PaymentCategory::orderBy('name')->get(),
            'totals' => [
                'all' => PaymentSubmission::count(),
                'pending' => PaymentSubmission::where('status', PaymentSubmission::PENDING)->count(),
                'approved' => PaymentSubmission::where('status', PaymentSubmission::APPROVED)->count(),
                'rejected' => PaymentSubmission::where('status', PaymentSubmission::REJECTED)->count(),
                'collected' => (float) PaymentSubmission::where('status', PaymentSubmission::APPROVED)->sum('amount'),
            ],
            'summary' => $request->user()->can('reports.finance') ? $this->payments->categorySummary() : collect(),
        ]);
    }

    public function show(PaymentSubmission $submission): View
    {
        return view('finance.show', [
            'submission' => $submission->load('user', 'category', 'verifier', 'receipt'),
            'history' => PaymentSubmission::with('verifier')
                ->where('user_id', $submission->user_id)->where('category_id', $submission->category_id)
                ->whereKeyNot($submission->id)->latest('submitted_at')->get(),
        ]);
    }

    public function review(Request $request, PaymentSubmission $submission): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
            'internal_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->payments->review($submission, $request->user(), $data['decision'], $data['rejection_reason'] ?? null, $data['internal_remarks'] ?? null);

        return redirect()->route('finance.index', ['status' => 'pending'])->with('success', 'Payment '.$data['decision'].'.');
    }

    /**
     * Delete a submission for good (wrong upload, test, duplicate). Its receipt goes too.
     */
    public function destroy(Request $request, PaymentSubmission $submission): RedirectResponse
    {
        $user = $request->user();
        if ($submission->status !== PaymentSubmission::PENDING && (int) $submission->verifier_level > $user->level()) {
            return back()->withErrors(['delete' => 'This payment was verified by '.($submission->verifier?->name ?? 'a higher-level user').'. Only someone of the same or higher level can delete it.']);
        }

        $label = $submission->user?->name.' — '.$submission->category?->name.' (RM '.number_format((float) $submission->amount, 2).', '.$submission->status.')';
        app(DataEraser::class)->deleteSubmission($submission);
        AuditLog::record('payment_deleted', 'finance', 'Permanently deleted payment '.$label);

        return redirect()->route('finance.index')->with('success', 'Payment deleted permanently.');
    }

    public function remarks(Request $request, PaymentSubmission $submission): RedirectResponse
    {
        $data = $request->validate(['internal_remarks' => ['nullable', 'string', 'max:1000']]);
        $this->payments->updateRemarks($submission, $request->user(), $data['internal_remarks'] ?? null);

        return back()->with('success', 'Remarks saved.');
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->filtered($request)->with('user', 'category', 'verifier')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Name', 'Email', 'Category', 'Items', 'Amount (RM)', 'Method', 'Reference', 'Submitted', 'Status', 'Verified by', 'Verified at', 'Rejection reason', 'Internal remarks']);

            foreach ($rows as $s) {
                fputcsv($out, [
                    $s->id, $s->user->name, $s->user->email, $s->category->name, $s->itemsSummary(), number_format((float) $s->amount, 2, '.', ''), $s->isOnline() ? 'Online (Billplz)' : 'Receipt',
                    $s->reference, $s->submitted_at->format('Y-m-d H:i'), $s->statusLabel(),
                    $s->verifier?->name, $s->verified_at?->format('Y-m-d H:i'), $s->rejection_reason, $s->internal_remarks,
                ]);
            }

            fclose($out);
        }, 'prs-payments-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function filtered(Request $request): Builder
    {
        $status = $request->query('status', 'pending');

        return PaymentSubmission::query()
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->when($request->query('category'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->query('q'), fn ($q, $term) => $q->whereHas('user', fn ($u) => $u->whereLike('name', "%{$term}%")->orWhereLike('email', "%{$term}%")))
            ->latest('submitted_at');
    }
}
