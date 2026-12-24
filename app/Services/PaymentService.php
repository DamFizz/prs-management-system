<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PaymentCategory;
use App\Models\PaymentCheckout;
use App\Models\PaymentRosterEntry;
use App\Models\PaymentSubmission;
use App\Models\Setting;
use App\Models\StoredFile;
use App\Models\User;
use App\Notifications\PaymentReviewed;
use App\Notifications\PaymentStatusChanged;
use App\Notifications\PaymentSubmitted;
use App\Services\Payments\Gateways;
use App\Support\Notifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    /** Until when (timestamp) unfinished online bills may exist; lets the cron tick skip the database. */
    public const OPEN_CHECKOUTS_KEY = 'prs.checkouts-open-until';

    public function __construct(
        private readonly PaymentRosterService $roster,
        private readonly Gateways $gateways,
    ) {}

    /**
     * What this person still has to pay for a fixed-amount category, taking into account what the
     * finance team recorded on the payment list (e.g. RM10 of RM20 paid in cash). Null = order-style.
     */
    public function outstanding(User $user, PaymentCategory $category): ?float
    {
        if ($category->isOrder()) {
            return null;
        }

        $entry = $this->roster->entryFor($user, $category);

        if ($entry?->status === 'paid') {
            return 0.0;
        }

        return max(0, round((float) $category->amount - (float) ($entry?->amount_paid ?? 0), 2));
    }

    /**
     * Latest submission per category for one user, so each category shows one clear status.
     *
     * @return Collection<int, PaymentSubmission> keyed by category id
     */
    /**
     * The person's open payment items with where each stands, the ones that need them first
     * (rejected, then unpaid, then being checked, then paid). "due" is what is left to pay.
     *
     * @return Collection<int, array{category: PaymentCategory, submission: ?PaymentSubmission, status: string, outstanding: ?float, recorded: bool, due: float}>
     */
    public function overview(User $user): Collection
    {
        $latest = $this->latestSubmissions($user);
        $rank = [PaymentSubmission::REJECTED => 0, PaymentSubmission::UNPAID => 1, PaymentSubmission::PENDING => 2, PaymentSubmission::APPROVED => 3];

        return PaymentCategory::active()->orderBy('name')->get()->map(function (PaymentCategory $c) use ($latest, $user) {
            $submission = $latest->get($c->id);
            $outstanding = $this->outstanding($user, $c);
            $status = self::statusOf($submission, $outstanding);
            $recorded = $outstanding !== null && (float) $c->amount > $outstanding;

            return [
                'category' => $c,
                'submission' => $submission,
                'status' => $status,
                'outstanding' => $outstanding,
                'recorded' => $recorded,
                'due' => in_array($status, [PaymentSubmission::UNPAID, PaymentSubmission::REJECTED], true)
                    ? ($recorded ? (float) $outstanding : $c->startingPrice()) : 0.0,
            ];
        })->sortBy(fn (array $row) => $rank[$row['status']] ?? 9)->values();
    }

    /** Paid in full on the payment list counts as paid, unless a receipt is still being checked. */
    public static function statusOf(?PaymentSubmission $latest, ?float $outstanding): string
    {
        $status = $latest?->status ?? PaymentSubmission::UNPAID;

        if ($outstanding !== null && $outstanding <= 0 && $status !== PaymentSubmission::PENDING) {
            return PaymentSubmission::APPROVED;
        }

        return $status;
    }

    public function latestSubmissions(User $user): Collection
    {
        return $user->paymentSubmissions()->with('category')->orderByDesc('submitted_at')->orderByDesc('id')->get()->unique('category_id')->keyBy('category_id');
    }

    public function statusFor(User $user, PaymentCategory $category): string
    {
        return $this->latestSubmissions($user)->get($category->id)?->status ?? PaymentSubmission::UNPAID;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items  what was picked, for order-style categories
     */
    /**
     * Checks shared by receipt uploads and online payments, then the amount to pay.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{amount: float, items: ?array}
     */
    public function quote(User $user, PaymentCategory $category, array $items = [], string $field = 'receipt'): array
    {
        if (! $category->is_active) {
            throw ValidationException::withMessages([$field => 'This payment category is closed.']);
        }

        $status = $this->statusFor($user, $category);

        if (in_array($status, [PaymentSubmission::PENDING, PaymentSubmission::APPROVED], true)) {
            throw ValidationException::withMessages([$field => $status === PaymentSubmission::APPROVED
                ? 'This payment has already been approved.'
                : 'You already have a submission waiting for verification.']);
        }

        $order = $category->isOrder() ? $category->priceItems($items) : null;
        $outstanding = $this->outstanding($user, $category);

        if ($outstanding !== null && $outstanding <= 0) {
            throw ValidationException::withMessages([$field => 'The finance team already has you as paid for this. No need to pay again.']);
        }

        return ['amount' => (float) ($order['total'] ?? $outstanding), 'items' => $order['items'] ?? null];
    }

    public function submit(User $user, PaymentCategory $category, UploadedFile $receipt, ?string $reference, array $items = []): PaymentSubmission
    {
        $quote = $this->quote($user, $category, $items);

        $submission = DB::transaction(function () use ($user, $category, $receipt, $reference, $quote) {
            $file = StoredFile::storeUpload($receipt, 'receipt');

            return PaymentSubmission::create([
                'user_id' => $user->id,
                'category_id' => $category->id,
                'amount' => $quote['amount'],
                'items' => $quote['items'],
                'reference' => $reference ? trim($reference) : null,
                'receipt_file_id' => $file->id,
                'submitted_at' => now(),
                'status' => PaymentSubmission::PENDING,
            ]);
        });

        AuditLog::record('payment_submitted', 'finance', "{$user->name} submitted RM {$submission->amount} for {$category->name}");
        Notifier::send($this->financeTeam(), new PaymentSubmitted($submission->load('user', 'category')));

        return $submission;
    }

    /**
     * Start an online payment (ToyyibPay or Billplz) for exactly what is owed and return where to
     * send the payer. An unfinished bill for the same amount is reused, so pressing the button twice doesn't
     * create two bills.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function startOnline(User $user, PaymentCategory $category, array $items = []): string
    {
        $quote = $this->quote($user, $category, $items, 'online');
        $gateway = $this->gateways->active();

        if (! $gateway) {
            throw ValidationException::withMessages(['online' => 'Online payment is not set up.']);
        }

        // Reuse a recent unfinished bill (pressing the button twice), but never one made before the
        // payment settings last changed — it would not show new options such as DuitNow QR.
        $settingsChanged = Setting::query()->whereLike('key', 'int.'.$gateway->key().'.%')->max('updated_at');
        $open = PaymentCheckout::where('user_id', $user->id)->where('category_id', $category->id)->where('gateway', $gateway->key())
            ->where('status', PaymentCheckout::OPEN)->where('amount', $quote['amount'])
            ->where('created_at', '>', now()->subMinutes(30))
            ->when($settingsChanged, fn ($q) => $q->where('created_at', '>', $settingsChanged))
            ->whereNotNull('bill_url')->latest()->first();

        if ($open && $open->items == $quote['items']) {
            return $open->bill_url;
        }

        $checkout = PaymentCheckout::create([
            'user_id' => $user->id, 'category_id' => $category->id,
            'amount' => $quote['amount'], 'items' => $quote['items'], 'gateway' => $gateway->key(),
        ]);
        // The cron tick re-checks unfinished bills only while there may be some (see MaintenanceService).
        Cache::forever(self::OPEN_CHECKOUTS_KEY, now()->addDays(3)->getTimestamp());

        $summary = $quote['items'] ? collect($quote['items'])->map(fn ($i) => $i['label'].((int) $i['qty'] > 1 ? ' x'.$i['qty'] : ''))->implode(', ') : null;

        try {
            $bill = $gateway->openBill(
                (int) round($quote['amount'] * 100),
                $user,
                'PRS '.$category->name,
                'PRS: '.$category->name.($summary ? ' ('.$summary.')' : ''),
                'C'.$checkout->id,
            );
        } catch (\RuntimeException $e) {
            $checkout->delete();

            throw ValidationException::withMessages(['online' => $e->getMessage()]);
        }

        $checkout->update(['bill_id' => $bill['id'], 'bill_url' => $bill['url']]);
        AuditLog::record('online_payment_started', 'finance', "{$user->name} started an online payment of RM {$checkout->amount} for {$category->name} ({$gateway->label()} {$bill['id']})");

        return $bill['url'];
    }

    /**
     * The provider says a bill changed. Look the bill up with the provider itself and, if it is
     * really paid in full, record the payment as Approved — once, however often we are told.
     */
    public function confirmOnline(string $billId, ?string $gatewayKey = null): ?PaymentCheckout
    {
        $checkout = PaymentCheckout::where('bill_id', $billId)
            ->when($gatewayKey, fn ($q) => $q->where('gateway', $gatewayKey))
            ->first();

        if (! $checkout) {
            return null;
        }

        if ($checkout->status === PaymentCheckout::PAID) {
            return $checkout;
        }

        $gateway = $this->gateways->for($checkout->gateway);
        $bill = $gateway?->fetchBill($billId);

        // Paid, and for at least the amount owed (a bank fee paid by the payer may be added on top).
        if (! $bill || ! $bill['paid'] || $bill['amount'] < (int) round((float) $checkout->amount * 100)) {
            return $checkout;
        }

        $label = $gateway->label();

        $submission = DB::transaction(function () use ($checkout, $bill, $label) {
            $locked = PaymentCheckout::whereKey($checkout->id)->lockForUpdate()->first();

            if ($locked->status === PaymentCheckout::PAID) {
                return null;
            }

            $submission = PaymentSubmission::create([
                'user_id' => $locked->user_id,
                'category_id' => $locked->category_id,
                'amount' => $locked->amount,
                'items' => $locked->items,
                'reference' => $label.' '.$bill['id'],
                'method' => $locked->gateway,
                'submitted_at' => now(),
                'status' => PaymentSubmission::APPROVED,
                'verified_at' => now(),
                // Confirmed by the bank through the provider: only an admin can overturn it.
                'verifier_level' => 100,
                'internal_remarks' => 'Paid online through '.$label.' (bill '.$bill['id'].').',
            ]);

            $locked->update(['status' => PaymentCheckout::PAID, 'submission_id' => $submission->id, 'paid_at' => now()]);

            return $submission;
        });

        $checkout->refresh();

        if ($submission) {
            $submission->load('user', 'category');
            $this->roster->recordApproved($submission);
            AuditLog::record('payment_online_paid', 'finance', "{$submission->user->name} paid RM {$submission->amount} online for {$submission->category->name} ({$label} {$bill['id']})", null, $submission->user_id);
            Notifier::send($submission->user, new PaymentStatusChanged($submission));
            Notifier::send($this->financeTeam(), new PaymentReviewed($submission));
        }

        return $checkout;
    }

    /**
     * Ask the provider again about unfinished online payments: the payer may have paid (e.g. by
     * DuitNow QR in their banking app) without coming back, while the free server was asleep for
     * the callback. Returns true when something was approved.
     */
    public function recheckOpen(?User $user = null, ?PaymentCategory $category = null, int $limit = 10, int $withinMinutes = 3 * 24 * 60): bool
    {
        $approved = false;

        PaymentCheckout::where('status', PaymentCheckout::OPEN)->whereNotNull('bill_id')
            ->where('created_at', '>', now()->subMinutes($withinMinutes))
            ->when($user, fn ($q) => $q->where('user_id', $user->id))
            ->when($category, fn ($q) => $q->where('category_id', $category->id))
            ->when(! $user, fn ($q) => $q->where('created_at', '<', now()->subMinutes(2)))
            ->latest()->limit($limit)->get()
            ->each(function (PaymentCheckout $checkout) use (&$approved) {
                $after = $this->confirmOnline($checkout->bill_id, $checkout->gateway);
                $approved = $approved || $after?->status === PaymentCheckout::PAID;
            });

        return $approved;
    }

    /**
     * When the last unfinished online bill stops being worth re-checking (3 days after it was made),
     * or null when there is none.
     */
    public function openCheckoutsUntil(): ?int
    {
        $latest = PaymentCheckout::where('status', PaymentCheckout::OPEN)->whereNotNull('bill_id')->max('created_at');

        return $latest ? Carbon::parse($latest)->addDays(3)->getTimestamp() : null;
    }

    /**
     * Approve or reject. Only verification changes a payment to Approved — uploading never does.
     * A decision can only be changed by someone of equal or higher rank than whoever made it.
     */
    public function review(PaymentSubmission $submission, User $reviewer, string $decision, ?string $reason = null, ?string $remarks = null): PaymentSubmission
    {
        if (! in_array($decision, [PaymentSubmission::APPROVED, PaymentSubmission::REJECTED], true)) {
            throw ValidationException::withMessages(['decision' => 'Invalid decision.']);
        }

        if ($submission->status !== PaymentSubmission::PENDING && (int) $submission->verifier_level > $reviewer->level()) {
            throw ValidationException::withMessages([
                'decision' => 'This payment was verified by '.($submission->verifier?->name ?? 'a higher-level user').'. Only someone of the same or higher level can change that decision.',
            ]);
        }

        if ($decision === PaymentSubmission::REJECTED && blank($reason)) {
            throw ValidationException::withMessages(['rejection_reason' => 'Please give a reason so the facilitator knows what to fix.']);
        }

        $previous = $submission->status;

        $submission->update([
            'status' => $decision,
            'verified_by' => $reviewer->id,
            'verifier_level' => $reviewer->level(),
            'verified_at' => now(),
            'rejection_reason' => $decision === PaymentSubmission::REJECTED ? trim((string) $reason) : null,
            'internal_remarks' => $remarks !== null ? trim($remarks) ?: null : $submission->internal_remarks,
        ]);

        $submission->load('user', 'category', 'verifier');

        AuditLog::record('payment_'.$decision, 'finance', "{$reviewer->name} {$decision} {$submission->user->name}'s payment for {$submission->category->name} (RM {$submission->amount})", ['from' => $previous, 'to' => $decision]);

        if ($decision === PaymentSubmission::APPROVED) {
            $this->roster->recordApproved($submission);
        }

        Notifier::send($submission->user, new PaymentStatusChanged($submission));
        Notifier::send($this->financeTeam()->reject(fn (User $u) => $u->id === $reviewer->id), new PaymentReviewed($submission));

        return $submission;
    }

    public function updateRemarks(PaymentSubmission $submission, User $by, ?string $remarks): void
    {
        $submission->update(['internal_remarks' => $remarks ? trim($remarks) : null]);
        AuditLog::record('payment_remarks', 'finance', "{$by->name} updated internal remarks on payment #{$submission->id}");
    }

    /**
     * Everyone who verifies payments (teachers, admin and the MT finance team).
     *
     * @return Collection<int, User>
     */
    public function financeTeam(): Collection
    {
        return User::permission('payments.verify')->where('status', User::STATUS_ACTIVE)->get();
    }

    /**
     * Everyone expected to pay: active accounts with the payments.submit permission.
     *
     * @return Collection<int, User>
     */
    public function payers(): Collection
    {
        return User::permission('payments.submit')->where('status', User::STATUS_ACTIVE)->get(['id', 'name']);
    }

    /**
     * How many of each variant were ordered (approved and still pending), for buying stock.
     *
     * @return Collection<string, array{label: string, approved: int, pending: int}>
     */
    public function variantCounts(PaymentCategory $category): Collection
    {
        $counts = [];

        $category->submissions()->whereIn('status', [PaymentSubmission::APPROVED, PaymentSubmission::PENDING])->get(['id', 'user_id', 'status', 'items', 'submitted_at'])
            ->sortByDesc('submitted_at')->unique('user_id')
            ->each(function (PaymentSubmission $s) use (&$counts) {
                foreach ($s->items ?? [] as $item) {
                    $counts[$item['label']] ??= ['label' => $item['label'], 'approved' => 0, 'pending' => 0];
                    $counts[$item['label']][$s->status === PaymentSubmission::APPROVED ? 'approved' : 'pending'] += (int) $item['qty'];
                }
            });

        return collect($counts)->sortKeys(SORT_NATURAL);
    }

    /**
     * Money collected so far, per payment category. Home, Finance and Reports all read this, so
     * they always show the same total.
     *
     * Approved payments are copied onto the category's payment list (with cash and what was
     * recorded from imported WhatsApp lists), so the list total is the real figure. Payments
     * approved before a list existed are only in submissions, hence the larger of the two.
     *
     * @return Collection<int, array{category: PaymentCategory, collected: float, expected: float|null, paid: int, listCount: int}>
     */
    public function collected(): Collection
    {
        $approved = PaymentSubmission::where('status', PaymentSubmission::APPROVED)
            ->selectRaw('category_id, SUM(amount) as total, COUNT(*) as n')->groupBy('category_id')->get()->keyBy('category_id');
        $listed = PaymentRosterEntry::query()
            ->selectRaw('category_id, SUM(amount_paid) as total, COUNT(*) as n')->groupBy('category_id')->get()->keyBy('category_id');
        $paidPeople = PaymentRosterEntry::where('status', PaymentRosterEntry::PAID)
            ->selectRaw('category_id, COUNT(*) as n')->groupBy('category_id')->pluck('n', 'category_id');

        return PaymentCategory::query()->orderByDesc('is_active')->orderBy('name')->get()
            ->map(function (PaymentCategory $c) use ($approved, $listed, $paidPeople) {
                $listCount = (int) ($listed[$c->id]->n ?? 0);
                $due = (float) $c->amount;

                return [
                    'category' => $c,
                    'collected' => max((float) ($approved[$c->id]->total ?? 0), (float) ($listed[$c->id]->total ?? 0)),
                    // A target only when there is a list of who should pay and a fixed price.
                    'expected' => $listCount > 0 && $due > 0 && ! $c->isOrder() ? $due * $listCount : null,
                    'paid' => max((int) ($paidPeople[$c->id] ?? 0), (int) ($approved[$c->id]->n ?? 0)),
                    'listCount' => $listCount,
                ];
            });
    }

    /**
     * The same totals, plus how many are being checked and how many still have to pay: people on
     * the payment list when there is one, otherwise every facilitator.
     *
     * @return Collection<int, array{category: PaymentCategory, approved: int, pending: int, unpaid: int, collected: float, expected: float|null}>
     */
    public function categorySummary(): Collection
    {
        $payers = $this->payers()->count();
        $pending = PaymentSubmission::where('status', PaymentSubmission::PENDING)
            ->selectRaw('category_id, COUNT(DISTINCT user_id) as n')->groupBy('category_id')->pluck('n', 'category_id');

        return $this->collected()->map(function (array $row) use ($payers, $pending) {
            $waiting = (int) ($pending[$row['category']->id] ?? 0);

            return [
                'category' => $row['category'],
                'approved' => $row['paid'],
                'pending' => $waiting,
                'unpaid' => max(0, ($row['listCount'] ?: $payers) - $row['paid'] - $waiting),
                'collected' => $row['collected'],
                'expected' => $row['expected'],
            ];
        });
    }
}
