<x-layouts.app :title="$member->name">
    <x-page-header :title="$member->name" :subtitle="$member->email" :back="route('members.index')">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('members.edit', $member) }}" class="btn-secondary btn-sm"><x-icon name="edit" class="size-4" /> Edit</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5">
            <div class="card card-body">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ count($member->roleKeys()) > 1 ? 'Roles' : 'Role' }}</dt><dd class="flex flex-wrap justify-end gap-1">@forelse ($member->roleKeys() as $r)<x-badge tone="purple">{{ \App\Support\Access::roleLabel($r) }}</x-badge>@empty<x-badge tone="gray">No role</x-badge>@endforelse</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">Status</dt><dd>{{ \App\Models\User::STATUSES[$member->status] ?? $member->status }}</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">Phone</dt><dd>{{ $member->phone ?: '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">Registered</dt><dd>{{ $member->created_at->format('j M Y') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">Last login</dt><dd>{{ $member->last_login_at?->format('j M Y, g:i A') ?? 'Never' }}</dd></div>
                    @if ($member->telegramLink)
                        <div class="flex justify-between"><dt class="text-muted">Telegram</dt><dd>Connected{{ $member->telegramLink->telegram_username ? ' (@'.$member->telegramLink->telegram_username.')' : '' }}</dd></div>
                    @endif
                </dl>
                @php($direct = $member->getDirectPermissions())
                @if ($direct->isNotEmpty())
                    <div class="mt-4 border-t border-line pt-3">
                        <p class="stat-label mb-2">Extra permissions</p>
                        <div class="flex flex-wrap gap-1">
                            @foreach ($direct as $permission) <x-badge tone="pink">{{ $permission->name }}</x-badge> @endforeach
                        </div>
                    </div>
                @endif
            </div>

            @if ($canManage)
                <div class="card card-body space-y-3">
                    <p class="card-title">Account actions</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['active' => 'Activate', 'suspended' => 'Suspend', 'deactivated' => 'Deactivate'] as $status => $label)
                            @if ($member->status !== $status)
                                <form method="POST" action="{{ route('members.status', $member) }}">
                                    @csrf <input type="hidden" name="status" value="{{ $status }}">
                                    <button class="{{ $status === 'active' ? 'btn-primary' : 'btn-secondary' }} btn-sm" @if ($status !== 'active') onclick="return confirm('{{ $label }} {{ addslashes($member->name) }}? They will be signed out.')" @endif>{{ $label }}</button>
                                </form>
                            @endif
                        @endforeach
                    </div>
                    @if ($member->is(auth()->user()))
                        <a href="{{ route('password.change') }}" class="btn-ghost btn-sm"><x-icon name="lock" class="size-4" /> Change my password</a>
                    @else
                    <form method="POST" action="{{ route('members.reset-password', $member) }}" onsubmit="return confirm('Generate a new temporary password for {{ addslashes($member->name) }}?')">
                        @csrf
                        <button class="btn-ghost btn-sm"><x-icon name="lock" class="size-4" /> Reset password</button>
                    </form>
                    @endif
                    @unless ($member->is(auth()->user()))
                        <form method="POST" action="{{ route('members.destroy', $member) }}" class="border-t border-line pt-3" onsubmit="return confirm('Delete {{ addslashes($member->name) }}\'s account? Their attendance and payment history will be kept, and you can restore the account later.')">
                            @csrf @method('DELETE')
                            <button class="btn-ghost btn-sm text-red-600 hover:bg-red-50"><x-icon name="trash" class="size-4" /> Delete account</button>
                        </form>
                    @endunless
                </div>
            @endif
        </div>

        <div class="space-y-5 lg:col-span-2">
            @if ($attendance->isNotEmpty())
                <div class="card">
                    <div class="border-b border-line px-5 py-3"><p class="card-title">Recent attendance</p></div>
                    <div class="table-wrap">
                        <table class="table">
                            <tbody>
                                @foreach ($attendance as $r)
                                    <tr>
                                        <td><a href="{{ route('attendance.records.show', $r) }}" class="font-medium text-ink hover:text-brand-700">{{ $r->session->title }}</a></td>
                                        <td class="whitespace-nowrap">{{ $r->clock_in_at->format('j M, g:i A') }}</td>
                                        <td>{{ intdiv($r->outside_seconds, 60) }} min outside</td>
                                        <td>@if ($r->ponteng_flagged_at) <x-badge tone="red">Ponteng</x-badge> @elseif ($r->incidents_count) <x-badge tone="amber">{{ $r->incidents_count }} incident(s)</x-badge> @else <x-badge tone="green">OK</x-badge> @endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
            @if ($payments->isNotEmpty())
                <div class="card">
                    <div class="border-b border-line px-5 py-3"><p class="card-title">Payments</p></div>
                    <div class="table-wrap">
                        <table class="table">
                            <tbody>
                                @foreach ($payments as $p)
                                    <tr>
                                        <td class="font-medium text-ink">{{ $p->category->name }}</td>
                                        <td>RM {{ number_format((float) $p->amount, 2) }}</td>
                                        <td class="whitespace-nowrap">{{ $p->submitted_at->format('j M Y') }}</td>
                                        <td><x-badge :tone="$p->statusTone()">{{ $p->statusLabel() }}</x-badge></td>
                                        <td class="text-right"><a href="{{ route('finance.submissions.show', $p) }}" class="btn-ghost btn-sm">View</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
            @if ($attendance->isEmpty() && $payments->isEmpty())
                <div class="card"><x-empty icon="info" title="No activity recorded yet" /></div>
            @endif
        </div>
    </div>
</x-layouts.app>
