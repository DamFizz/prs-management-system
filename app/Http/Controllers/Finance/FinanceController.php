<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PaymentReviewReminder;
use App\Services\DataEraser;
use App\Services\PaymentService;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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
            'reviewers' => $reviewers = $request->user()->can('payments.remind') ? $this->reviewers($request->user()) : collect(),
            'usualReviewers' => $reviewers->isNotEmpty() ? $this->usualReviewers($reviewers) : [],
            'lastReminder' => json_decode((string) Setting::get('payments.last_reminder'), true),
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

        $label = $submission->user?->name.' · '.$submission->category?->name.' (RM '.number_format((float) $submission->amount, 2).', '.$submission->status.')';
        app(DataEraser::class)->deleteSubmission($submission);
        AuditLog::record('payment_deleted', 'finance', 'Permanently deleted payment '.$label);

        return redirect()->route('finance.index')->with('success', 'Payment deleted permanently.');
    }

    /**
     * Admins and teachers nudge the people who check payments (in-app, Telegram, WhatsApp, push).
     */
    public function remind(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'recipients' => ['nullable', 'array'],
            'recipients.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $pending = PaymentSubmission::where('status', PaymentSubmission::PENDING);
        $count = (clone $pending)->count();
        if ($count === 0) {
            return back()->with('error', 'Nothing is waiting to be checked, so no reminder was sent.');
        }

        $people = $this->reviewers($request->user());
        if (! empty($data['recipients'])) {
            $people = $people->whereIn('id', $data['recipients']);
        }
        if ($people->isEmpty()) {
            return back()->with('error', 'Choose at least one person to remind.');
        }

        // One reminder at a time: pressing twice shouldn't send twice.
        if (! Cache::add('prs.payment-remind.'.$request->user()->id, true, now()->addMinutes(2))) {
            return back()->with('error', 'You sent a reminder a moment ago. Give them a little time.');
        }

        Notifier::send($people, new PaymentReviewReminder(
            $count,
            (float) (clone $pending)->sum('amount'),
            ($oldest = (clone $pending)->min('submitted_at')) ? Carbon::parse($oldest) : null,
            $request->user()->name,
            filled($data['note'] ?? null) ? trim($data['note']) : null,
        ));

        Setting::put('payments.last_reminder', json_encode(['by' => $request->user()->name, 'at' => now()->toIso8601String(), 'people' => $people->count()]));
        AuditLog::record('payments_reminded', 'finance', 'Reminded '.$people->pluck('name')->implode(', ')." about {$count} waiting payment(s)");

        $tg = $people->filter(fn ($u) => $u->telegramLink)->count();
        $wa = $people->filter(fn ($u) => $u->whatsappLink)->count();

        return back()->with('success', 'Reminder sent to '.$people->count().' '.str('person')->plural($people->count())
            .($tg || $wa ? " ({$tg} on Telegram, {$wa} on WhatsApp)." : '. None of them has Telegram or WhatsApp linked, so they will see it in PRS and as a phone alert.'));
    }

    /**
     * Who to tick by default: the finance team (given the permission to themselves) and anyone who
     * checked a payment in the last 90 days. If nobody fits, everyone.
     *
     * @param  Collection<int, User>  $reviewers
     * @return list<int>
     */
    private function usualReviewers(Collection $reviewers): array
    {
        $recent = PaymentSubmission::where('verified_at', '>', now()->subDays(90))->whereNotNull('verified_by')->distinct()->pluck('verified_by')->all();
        $usual = $reviewers->filter(fn ($u) => in_array($u->id, $recent) || $u->getDirectPermissions()->contains('name', 'payments.verify'))->pluck('id')->all();

        return $usual ?: $reviewers->pluck('id')->all();
    }

    /**
     * Everyone who can check payments, except the person sending the reminder.
     *
     * @return Collection<int, User>
     */
    private function reviewers(User $sender): Collection
    {
        return User::permission('payments.verify')
            ->where('status', User::STATUS_ACTIVE)
            ->whereKeyNot($sender->id)
            ->with('telegramLink', 'whatsappLink')
            ->orderBy('name')->get();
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
