<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Access;
use App\Support\NameMatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $showDeleted = $status === 'deleted' && $request->user()->can('users.manage');

        $members = User::query()
            ->with('roles')
            ->when($showDeleted, fn ($q) => $q->onlyTrashed())
            ->when($request->query('role'), fn ($q, $role) => $q->role($role))
            ->when($status && $status !== 'deleted', fn ($q) => $q->where('status', $status))
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w->whereLike('name', "%{$term}%")->orWhereLike('email', "%{$term}%")))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('members.index', [
            'members' => $members,
            'canManage' => $request->user()->can('users.manage'),
            'counts' => collect(Access::roles())->mapWithKeys(fn ($r, $role) => [$role => User::role($role)->count()]),
            'pendingCount' => User::where('status', User::STATUS_PENDING)->count(),
            'deletedCount' => User::onlyTrashed()->count(),
            'showDeleted' => $showDeleted,
            'duplicateCount' => $request->user()->can('users.manage') ? NameMatch::duplicateGroups()->count() : 0,
        ]);
    }

    public function show(Request $request, User $member): View
    {
        $canSeeFinance = $request->user()->can('payments.view');

        return view('members.show', [
            'member' => $member->load('roles', 'telegramLink'),
            'attendance' => $request->user()->can('attendance.monitor')
                ? $member->attendanceRecords()->with('session')->withCount('incidents')->latest('clock_in_at')->limit(10)->get()
                : collect(),
            'payments' => $canSeeFinance ? $member->paymentSubmissions()->with('category')->latest('submitted_at')->get() : collect(),
            'canManage' => $request->user()->can('users.manage'),
        ]);
    }

    /**
     * Accounts that look like the same person registered more than once, oldest first.
     */
    public function duplicates(): View
    {
        return view('members.duplicates', ['groups' => NameMatch::duplicateGroups()]);
    }

    public function create(): View
    {
        return view('members.form', ['member' => new User(['status' => User::STATUS_ACTIVE]), 'roles' => [Access::FACILITATOR], 'direct' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->guardSelf($request, new User, $data);
        $temporary = $data['new_password'] ?? Str::password(12, symbols: false);

        $member = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'status' => $data['status'],
            'password' => $temporary,
            'must_change_password' => $request->boolean('must_change_password', true),
        ]);
        $member->syncRoles($data['roles']);
        $member->syncPermissions($data['permissions'] ?? []);

        AuditLog::record('user_created', 'members', "Created {$member->roleLabel()} account for {$member->name}");

        return redirect()->route('members.show', $member)
            ->with('success', "Account created. Temporary password for {$member->email}: {$temporary} — share it privately; they must change it at first login.");
    }

    public function edit(Request $request, User $member): View
    {
        abort_if($member->level() > $request->user()->level(), 403, 'You cannot manage an account ranked above yours.');

        return view('members.form', [
            'member' => $member,
            'roles' => $member->roleKeys(),
            'direct' => $member->getDirectPermissions()->pluck('name')->all(),
        ]);
    }

    public function update(Request $request, User $member): RedirectResponse
    {
        abort_if($member->level() > $request->user()->level(), 403, 'You cannot manage an account ranked above yours.');
        $data = $this->validated($request, $member);
        $this->guardSelf($request, $member, $data);

        if ($member->is($request->user()) && filled($data['new_password'] ?? null)) {
            return back()->withInput()->with('error', 'To change your own password, use “Change password” in the menu at the top right.');
        }

        $before = ['roles' => $member->roleKeys(), 'status' => $member->status, 'permissions' => $member->getDirectPermissions()->pluck('name')->all()];

        $member->update(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'status' => $data['status']]);
        $member->syncRoles($data['roles']);
        $member->syncPermissions($data['permissions'] ?? []);

        $passwordSet = filled($data['new_password'] ?? null);

        if ($passwordSet) {
            $member->forceFill([
                'password' => $data['new_password'],
                'must_change_password' => $request->boolean('must_change_password', true),
            ])->save();
        }

        AuditLog::record('user_updated', 'members', "Updated account of {$member->name}".($passwordSet ? ' (password set by admin)' : ''), [
            'before' => $before,
            'after' => ['roles' => $data['roles'], 'status' => $data['status'], 'permissions' => $data['permissions'] ?? []],
        ]);

        return redirect()->route('members.show', $member)->with('success', $passwordSet
            ? "Account updated. New password for {$member->email}: {$data['new_password']}"
            : 'Account updated.');
    }

    public function status(Request $request, User $member): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(User::STATUSES))]]);
        $this->guardSelf($request, $member, ['status' => $data['status'], 'roles' => $member->roleKeys() ?: [Access::FACILITATOR]]);

        $old = $member->status;
        $member->update(['status' => $data['status']]);
        AuditLog::record('user_status', 'members', "Changed {$member->name} from {$old} to {$data['status']}");

        return back()->with('success', "{$member->name} is now ".strtolower(User::STATUSES[$data['status']]).'.');
    }

    public function resetPassword(Request $request, User $member): RedirectResponse
    {
        abort_if($member->level() > $request->user()->level(), 403, 'You cannot manage an account ranked above yours.');

        if ($member->is($request->user())) {
            return back()->with('error', 'To change your own password, use “Change password” in the menu at the top right.');
        }

        $temporary = Str::password(12, symbols: false);
        $member->forceFill(['password' => $temporary, 'must_change_password' => true])->save();
        AuditLog::record('password_reset_by_admin', 'members', "{$request->user()->name} reset the password of {$member->name}");

        return back()->with('success', "Temporary password for {$member->email}: {$temporary} — share it privately; they must change it at first login.");
    }

    /**
     * Deletes the account but keeps its attendance and payment history (soft delete).
     * The email is released so the person can register again, and it can be restored later.
     */
    public function destroy(Request $request, User $member): RedirectResponse
    {
        $error = $this->deleteMember($member, $request->user());

        if ($error) {
            return $error === 'rank' ? abort(403, 'You cannot delete an account ranked above yours.') : back()->with('error', $error);
        }

        // Stay on the same list page (filters, search, page number) unless we came from the
        // deleted person's own page.
        $previous = url()->previous();
        $fromOwnPage = (bool) preg_match('#/members/'.$member->id.'(?:[/?\#]|$)#', (string) $previous);
        $fromList = str_contains((string) parse_url((string) $previous, PHP_URL_PATH), '/members');
        $target = $fromList && ! $fromOwnPage ? back() : redirect()->route('members.index');

        return $target->with('success', "{$member->name}'s account was deleted. Their attendance and payment history is kept, and the account can be restored from the Deleted filter.");
    }

    /**
     * Delete several accounts at once (ticked on the members list).
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']]);
        $deleted = [];
        $skipped = 0;

        foreach (User::whereIn('id', $data['ids'])->get() as $member) {
            if ($this->deleteMember($member, $request->user())) {
                $skipped++;
            } else {
                $deleted[] = $member->name;
            }
        }

        $message = count($deleted).' account(s) deleted.'.($skipped ? " {$skipped} skipped (your own account, a higher rank or the last admin)." : '');

        return back()->with($deleted ? 'success' : 'error', $message);
    }

    /**
     * Soft-delete one account. Returns why it wasn't deleted, or null when it was.
     */
    private function deleteMember(User $member, User $editor): ?string
    {
        if ($member->is($editor)) {
            return 'You cannot delete your own account.';
        }

        if ($member->level() > $editor->level()) {
            return 'rank';
        }

        if ($member->hasRole(Access::ADMIN) && User::role(Access::ADMIN)->count() <= 1) {
            return 'The last admin account cannot be deleted.';
        }

        $name = $member->name;
        $email = $member->email;

        $member->telegramLink()?->delete();
        $member->pushSubscriptions()->delete();
        $member->forceFill([
            'email' => self::DELETED_PREFIX.$member->id.'-'.now()->timestamp.'__'.$email,
            'remember_token' => null,
        ])->save();
        $member->delete();

        AuditLog::record('user_deleted', 'members', "{$editor->name} deleted the account of {$name} ({$email})");

        return null;
    }

    public function restore(Request $request, User $member): RedirectResponse
    {
        abort_unless($member->trashed(), 404);
        abort_if($member->level() > $request->user()->level(), 403, 'You cannot restore an account ranked above yours.');

        $original = str_contains($member->email, '__') ? substr($member->email, strpos($member->email, '__') + 2) : $member->email;

        if (User::where('email', $original)->exists()) {
            return back()->with('error', "Cannot restore: someone has registered again with {$original}. Change or delete that account first.");
        }

        $member->restore();
        $member->forceFill(['email' => $original])->save();

        AuditLog::record('user_restored', 'members', "{$request->user()->name} restored the account of {$member->name}");

        return redirect()->route('members.show', $member)->with('success', "{$member->name}'s account was restored.");
    }

    public const DELETED_PREFIX = 'deleted-';

    /**
     * Nobody can act on an account ranked above them, hand out a role above their own, grant a
     * permission they don't hold, or lock themselves out by demoting/suspending their own account.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardSelf(Request $request, User $member, array $data): void
    {
        $editor = $request->user();

        abort_if($member->exists && $member->level() > $editor->level(), 403, 'You cannot manage an account ranked above yours.');
        $highest = max(array_map(fn (string $r) => Access::roles()[$r]['level'] ?? 0, $data['roles']));
        abort_if($highest > $editor->level(), 403, 'You cannot assign a role ranked above yours.');

        $notHeld = array_filter($data['permissions'] ?? [], fn (string $p) => ! $editor->can($p) && ! in_array($p, Access::PARTICIPANT_ONLY, true));
        abort_if($notHeld !== [], 403, 'You cannot grant permissions you do not have.');

        $sameRoles = collect($data['roles'])->sort()->values()->all() === collect($editor->roleKeys())->sort()->values()->all();

        if ($member->is($editor) && (! $sameRoles || $data['status'] !== User::STATUS_ACTIVE)) {
            abort(back()->with('error', 'You cannot change your own role or deactivate your own account.'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?User $member = null): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        // A person can hold several roles (e.g. MT + Bendahari). A single "role" is still accepted.
        if (! $request->has('roles') && $request->filled('role')) {
            $request->merge(['roles' => [$request->input('role')]]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($member?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['distinct', Rule::in(array_keys(Access::roles()))],
            'status' => ['required', Rule::in(array_keys(User::STATUSES))],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(Access::allPermissions())],
            'new_password' => ['nullable', 'string', 'max:100', Password::min(8)->letters()->numbers()],
        ]);
    }
}
