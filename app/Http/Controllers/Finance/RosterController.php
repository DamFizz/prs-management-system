<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PaymentCategory;
use App\Models\PaymentRosterEntry;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Services\PaymentRosterService;
use App\Support\PaymentListParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Payment lists: import a pasted list (WhatsApp style), see who paid / partly paid / hasn't paid,
 * and correct individual lines.
 */
class RosterController extends Controller
{
    public function __construct(private readonly PaymentRosterService $roster) {}

    public function create(Request $request): View
    {
        return view('finance.roster.import', [
            'categories' => PaymentCategory::orderByDesc('is_active')->orderBy('name')->get(),
            'selected' => $request->integer('category') ?: null,
        ]);
    }

    public function preview(Request $request): View
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:50000'],
            'category_id' => ['nullable', 'integer', 'exists:payment_categories,id'],
        ]);

        $parsed = PaymentListParser::parse($data['text']);

        if ($parsed['rows'] === []) {
            throw ValidationException::withMessages(['text' => 'No names found. Each person should be on a numbered line, e.g. "1. AHMAD ALI : RM20 ✅".']);
        }

        $category = isset($data['category_id']) ? PaymentCategory::find($data['category_id']) : null;
        $preview = $category ? $this->roster->evaluate($category, $parsed['rows']) : $this->evaluateNew($parsed);

        return view('finance.roster.preview', [
            'text' => $data['text'],
            'parsed' => $parsed,
            'rows' => $preview,
            'category' => $category,
            'categories' => PaymentCategory::orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:50000'],
            'category_id' => ['nullable', 'integer', 'exists:payment_categories,id'],
            'new_name' => ['required_without:category_id', 'nullable', 'string', 'max:120'],
            'new_amount' => ['required_without:category_id', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'skip' => ['nullable', 'array'],
        ], ['new_name.required_without' => 'Choose a category or type a name for a new one.']);

        $category = isset($data['category_id'])
            ? PaymentCategory::findOrFail($data['category_id'])
            : PaymentCategory::create([
                'name' => $data['new_name'], 'amount' => $data['new_amount'] ?? 0,
                'is_active' => false, 'created_by' => $request->user()->id,
            ]);

        $skip = array_flip((array) ($data['skip'] ?? []));
        $rows = array_values(array_filter(PaymentListParser::parse($data['text'])['rows'], fn (array $r) => ! isset($skip[$r['key']])));
        $counts = $this->roster->import($category, $this->roster->evaluate($category, $rows), $request->user());

        return redirect()->route('finance.roster.index', $category)->with('success', sprintf(
            'Imported %d people: %d paid, %d partly paid, %d not paid.',
            array_sum($counts), $counts['paid'], $counts['partial'], $counts['unpaid'],
        ));
    }

    public function index(Request $request, PaymentCategory $category): View
    {
        $status = $request->query('status');

        $entries = PaymentRosterEntry::with('user:id,name,phone')
            ->where('category_id', $category->id)
            ->when(isset(PaymentRosterEntry::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when($request->query('group'), fn ($q, $g) => $q->where('group_name', $g))
            ->when($request->query('q'), fn ($q, $term) => $q->whereLike('name', "%{$term}%"))
            ->when($request->query('account') === 'none', fn ($q) => $q->whereNull('user_id'))
            ->orderBy('group_name')->orderBy('name')
            ->get();

        // Accounts that can be linked: active people, minus those already linked on this list.
        $linked = PaymentRosterEntry::where('category_id', $category->id)->whereNotNull('user_id')->pluck('user_id')->all();
        $accounts = User::query()->where('status', User::STATUS_ACTIVE)->orderBy('name')->get(['id', 'name', 'email'])
            ->reject(fn (User $u) => in_array($u->id, $linked, true))->values();

        return view('finance.roster.index', [
            'category' => $category,
            'entries' => $entries,
            'summary' => $this->roster->summary($category),
            'groups' => PaymentRosterEntry::where('category_id', $category->id)->whereNotNull('group_name')->distinct()->orderBy('group_name')->pluck('group_name'),
            'due' => $this->roster->due($category),
            'status' => $status,
            'accounts' => $accounts,
            'unlinked' => PaymentRosterEntry::where('category_id', $category->id)->whereNull('user_id')->count(),
        ]);
    }

    /**
     * Link a line on the list to a PRS account by hand (when the names are spelled differently),
     * or unlink it.
     */
    public function link(Request $request, PaymentRosterEntry $entry): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['nullable', 'integer', 'exists:users,id']]);
        $user = isset($data['user_id']) ? User::findOrFail($data['user_id']) : null;

        if ($user) {
            $taken = PaymentRosterEntry::where('category_id', $entry->category_id)->where('user_id', $user->id)->whereKeyNot($entry->id)->first();

            if ($taken) {
                return back()->with('error', "{$user->name}'s account is already linked to \"{$taken->name}\" on this list. Unlink that line first.");
            }
        }

        $entry->update(['user_id' => $user?->id, 'updated_by' => $request->user()->id]);

        // A payment they already had approved in PRS counts towards this line.
        if ($user && $entry->status !== PaymentRosterEntry::PAID) {
            $approved = PaymentSubmission::where('user_id', $user->id)->where('category_id', $entry->category_id)
                ->where('status', PaymentSubmission::APPROVED)->latest('verified_at')->first();

            if ($approved) {
                $this->roster->recordApproved($approved);
            }
        }

        AuditLog::record('roster_linked', 'finance', $user
            ? "{$request->user()->name} linked \"{$entry->name}\" on the {$entry->category->name} list to {$user->name}'s account"
            : "{$request->user()->name} unlinked \"{$entry->name}\" on the {$entry->category->name} list from its account");

        return back()->with('success', $user ? "{$entry->name} is now linked to {$user->name}'s account." : "{$entry->name} is no longer linked to an account.");
    }

    /**
     * Add one person by hand — someone who paid in cash and isn't on the list (or in PRS) yet.
     */
    public function add(Request $request, PaymentCategory $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required_without:user_id', 'nullable', 'string', 'max:120'],
            'group_name' => ['nullable', 'string', 'max:60'],
            'amount_paid' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['name.required_without' => 'Type their name (or pick their PRS account).']);

        $user = isset($data['user_id']) ? User::find($data['user_id']) : null;
        $name = trim((string) ($data['name'] ?? '')) ?: (string) $user?->name;
        $key = PaymentRosterEntry::keyFor($name);

        if ($existing = PaymentRosterEntry::where('category_id', $category->id)->where('name_key', $key)->first()) {
            return back()->withInput()->with('error', "{$existing->name} is already on this list. Tap ✎ on their line to update what they paid.");
        }
        if ($user && ($taken = PaymentRosterEntry::where('category_id', $category->id)->where('user_id', $user->id)->first())) {
            return back()->withInput()->with('error', "{$user->name}'s account is already on this list as \"{$taken->name}\".");
        }

        $due = $this->roster->due($category);
        if (! isset($data['amount_paid']) && $due === null) {
            return back()->withInput()->withErrors(['amount_paid' => 'Type how much they paid.']);
        }
        $amount = isset($data['amount_paid']) ? (float) $data['amount_paid'] : (float) $due;

        $entry = PaymentRosterEntry::create([
            'category_id' => $category->id,
            'user_id' => $user?->id,
            'name' => $name,
            'name_key' => $key,
            'group_name' => filled($data['group_name'] ?? null) ? trim($data['group_name']) : null,
            'amount_paid' => $amount,
            'status' => PaymentRosterEntry::statusFor($amount, $due, $due === null && $amount > 0),
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : 'Paid in cash',
            'updated_by' => $request->user()->id,
        ]);

        AuditLog::record('roster_added', 'finance', "{$request->user()->name} added {$entry->name} to the {$category->name} list ({$entry->statusLabel()}, RM ".number_format($amount, 2).')');

        return back()->with('success', "{$entry->name} added: {$entry->statusLabel()} (RM ".number_format($amount, 2).').'.($user ? '' : ' Link their PRS account later with ✎ when they sign up.'));
    }

    public function update(Request $request, PaymentRosterEntry $entry): RedirectResponse
    {
        $data = $request->validate([
            'amount_paid' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'status' => ['nullable', Rule::in(array_keys(PaymentRosterEntry::STATUSES))],
        ]);

        $due = $this->roster->due($entry->category);
        $amount = isset($data['amount_paid']) ? (float) $data['amount_paid'] : (float) $entry->amount_paid;

        if (($data['status'] ?? null) === PaymentRosterEntry::PAID && $due !== null && $amount < $due) {
            $amount = $due;
        } elseif (($data['status'] ?? null) === PaymentRosterEntry::UNPAID) {
            $amount = 0;
        }

        $status = $data['status'] ?? PaymentRosterEntry::statusFor($amount, $due);
        $before = ['amount' => $entry->amount_paid, 'status' => $entry->status];
        $entry->update(['amount_paid' => $amount, 'status' => $status, 'updated_by' => $request->user()->id]);

        AuditLog::record('roster_updated', 'finance', "{$request->user()->name} set {$entry->name} to {$entry->statusLabel()} (RM ".number_format($amount, 2).") for {$entry->category->name}", ['before' => $before]);

        return back()->with('success', "{$entry->name}: {$entry->statusLabel()}.");
    }

    public function destroy(Request $request, PaymentRosterEntry $entry): RedirectResponse
    {
        $entry->delete();
        AuditLog::record('roster_removed', 'finance', "{$request->user()->name} removed {$entry->name} from the {$entry->category->name} list");

        return back()->with('success', "{$entry->name} removed from the list.");
    }

    /**
     * Preview before a category is chosen: use the title / amount found in the list.
     *
     * @param  array{title: ?string, amount: ?float, rows: list<array<string, mixed>>}  $parsed
     * @return list<array<string, mixed>>
     */
    private function evaluateNew(array $parsed): array
    {
        $draft = new PaymentCategory(['name' => $parsed['title'] ?? 'New list', 'amount' => $parsed['amount'] ?? 0]);

        return $this->roster->evaluate($draft, $parsed['rows']);
    }
}
