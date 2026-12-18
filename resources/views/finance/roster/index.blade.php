<x-layouts.app :title="'Who paid — '.$category->name">
    <x-page-header :title="$category->name" :subtitle="'Who paid · '.($due !== null ? 'RM '.number_format($due, 2).' per person' : 'amount depends on the order')" :back="route('finance.categories.index')">
        <x-slot:actions>
            <button type="button" class="btn-primary btn-sm" @click="$dispatch('add-person')"><x-icon name="plus" class="size-4" /> Add person</button>
            <a href="{{ route('finance.roster.import', ['category' => $category->id]) }}" class="btn-secondary btn-sm"><x-icon name="upload" class="size-4" /> Import / update</a>
        </x-slot:actions>
    </x-page-header>

    {{-- Add one person by hand: paid in cash, not on the list or in PRS yet --}}
    <form method="POST" action="{{ route('finance.roster.add', $category) }}" class="card mb-5"
          x-data="{ open: @js($errors->any() || session('error') ? (bool) old('name') || (bool) old('user_id') : false) }" @add-person.window="open = true; $nextTick(() => $refs.name.focus())" x-show="open" x-collapse x-cloak>
        @csrf
        <div class="space-y-3 p-4 sm:p-5">
            <div class="flex items-center justify-between gap-3">
                <p class="card-title">Add someone who paid</p>
                <button type="button" class="grid size-8 place-items-center rounded-full bg-fill text-muted" @click="open = false" aria-label="Close"><x-icon name="x" class="size-4" /></button>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="add-name">Name</label>
                    <input id="add-name" name="name" x-ref="name" class="input" maxlength="120" value="{{ old('name') }}" placeholder="Ahmad Faizal bin Zakri" autocomplete="off">
                    @error('name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="add-amount">Amount paid (RM)</label>
                    <input id="add-amount" name="amount_paid" type="number" step="0.01" min="0" inputmode="decimal" class="input" value="{{ old('amount_paid', $due !== null ? number_format($due, 2, '.', '') : '') }}" @if ($due === null) required @endif>
                    @error('amount_paid') <p class="error">{{ $message }}</p> @else <p class="hint">{{ $due !== null ? 'Full amount is RM '.number_format($due, 2).'. Less than that shows as partly paid.' : 'What they paid in total.' }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="add-group">Group / class (optional)</label>
                    <input id="add-group" name="group_name" class="input" maxlength="60" list="roster-groups" value="{{ old('group_name') }}" placeholder="Tahun 1 SVM">
                    <datalist id="roster-groups">@foreach ($groups as $g) <option value="{{ $g }}"> @endforeach</datalist>
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="add-account">Their PRS account (optional)</label>
                    <select id="add-account" name="user_id" class="input">
                        <option value="">Not in PRS yet — link later</option>
                        @foreach ($accounts as $u) <option value="{{ $u->id }}" @selected((string) old('user_id') === (string) $u->id)>{{ $u->name }}</option> @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="add-note">Note (optional)</label>
                    <input id="add-note" name="note" class="input" maxlength="200" value="{{ old('note') }}" placeholder="Paid in cash to the treasurer, 18 Dec">
                </div>
            </div>
            <button class="btn-primary w-full sm:w-auto"><x-icon name="plus" class="size-4" /> Add to the list</button>
        </div>
    </form>

    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Paid" :value="$summary['paid']" :hint="'of '.$summary['total'].' people'" :href="route('finance.roster.index', [$category, 'status' => 'paid'])" />
        <x-stat label="Partly paid" :value="$summary['partial']" hint="still owe a balance" :tone="$summary['partial'] ? 'accent' : null" :href="route('finance.roster.index', [$category, 'status' => 'partial'])" />
        <x-stat label="Not paid" :value="$summary['unpaid']" hint="nothing yet" :tone="$summary['unpaid'] ? 'red' : null" :href="route('finance.roster.index', [$category, 'status' => 'unpaid'])" />
        <x-stat label="Collected" :value="'RM '.number_format($summary['collected'], 0)" :hint="$summary['expected'] !== null ? 'of RM '.number_format($summary['expected'], 0) : 'recorded'" />
    </div>

    <div class="card">
        <form class="flex flex-col gap-3 border-b border-line p-4 lg:flex-row lg:items-center">
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('finance.roster.index', [$category] + request()->except('status')) }}" class="tab {{ ! $status ? 'tab-active' : '' }}">All</a>
                @foreach (\App\Models\PaymentRosterEntry::STATUSES as $key => $s)
                    <a href="{{ route('finance.roster.index', [$category] + array_merge(request()->except('status'), ['status' => $key])) }}" class="tab {{ $status === $key ? 'tab-active' : '' }}">{{ $s['label'] }}</a>
                @endforeach
                @if ($unlinked)
                    <a href="{{ route('finance.roster.index', [$category] + (request('account') === 'none' ? request()->except('account') : array_merge(request()->all(), ['account' => 'none']))) }}" class="tab {{ request('account') === 'none' ? 'tab-active' : '' }}">No account <span class="text-xs">{{ $unlinked }}</span></a>
                @endif
            </div>
            @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
            @if (request('account')) <input type="hidden" name="account" value="{{ request('account') }}"> @endif
            <div class="grid flex-1 grid-cols-2 gap-2 sm:flex sm:justify-end">
                <select name="group" class="input py-1.5 sm:w-auto" onchange="this.form.submit()">
                    <option value="">All groups</option>
                    @foreach ($groups as $g) <option @selected(request('group') === $g)>{{ $g }}</option> @endforeach
                </select>
                <input name="q" value="{{ request('q') }}" placeholder="Search name" class="input py-1.5 sm:w-48">
            </div>
        </form>

        @if ($entries->isEmpty())
            <x-empty icon="users" title="Nobody on this list yet" text="Import the list you keep in WhatsApp to see who has paid." />
        @else
            <ul class="divide-y divide-line">
                @foreach ($entries as $e)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3" x-data="{ edit: false }">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium leading-snug text-ink">{{ $e->name }}</p>
                            <p class="truncate text-xs text-muted">{{ $e->group_name ?? 'No group' }} · @if ($e->user)<span class="text-emerald-700">account: {{ $e->user->name }}</span>@else<span>no account</span>@endif</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-ink">{{ (float) $e->amount_paid > 0 ? 'RM '.number_format((float) $e->amount_paid, 2) : '' }}</span>
                            <x-badge :tone="$e->statusTone()">{{ $e->statusLabel() }}</x-badge>
                            @if ($e->status !== 'paid' && \App\Support\WhatsApp::normalize($e->user?->phone))
                                @php($owe = $due !== null ? max(0, $due - (float) $e->amount_paid) : null)
                                <a href="{{ \App\Support\WhatsApp::chatUrl($e->user->phone, 'Assalamualaikum '.$e->user->name.'. Peringatan mesra: bayaran '.$category->name.($owe ? ' (baki RM '.number_format($owe, 2).')' : '').' belum diterima. Boleh bayar di PRS: '.route('payments.show', $category)) }}"
                                   target="_blank" rel="noopener" class="btn-ghost btn-sm !px-2 text-emerald-600" title="Remind on WhatsApp" aria-label="Remind {{ $e->user->name }} on WhatsApp"><x-icon name="chat" class="size-4" /></a>
                            @endif
                            <button type="button" class="btn-ghost btn-sm !px-2" @click="edit = !edit" title="Change"><x-icon name="edit" class="size-4" /></button>
                        </div>
                        <div x-show="edit" x-cloak class="flex w-full flex-wrap items-center gap-2 rounded-lg bg-surface p-2">
                            @if ($e->status !== 'paid')
                                <form method="POST" action="{{ route('finance.roster.update', $e) }}">@csrf @method('PUT') <input type="hidden" name="status" value="paid"><button class="btn-primary btn-sm">Mark paid{{ $due !== null ? ' (RM '.number_format($due, 0).')' : '' }}</button></form>
                            @endif
                            <form method="POST" action="{{ route('finance.roster.update', $e) }}" class="flex items-center gap-1">
                                @csrf @method('PUT')
                                <input name="amount_paid" type="number" step="0.01" min="0" value="{{ (float) $e->amount_paid }}" class="input w-24 py-1 text-right" aria-label="Amount paid">
                                <button class="btn-secondary btn-sm">Save RM</button>
                            </form>
                            @if ($e->status !== 'unpaid')
                                <form method="POST" action="{{ route('finance.roster.update', $e) }}">@csrf @method('PUT') <input type="hidden" name="status" value="unpaid"><button class="btn-ghost btn-sm">Not paid</button></form>
                            @endif
                            <div class="order-last w-full border-t border-line pt-2">
                                @if ($e->user)
                                    <form method="POST" action="{{ route('finance.roster.link', $e) }}" class="flex flex-wrap items-center gap-2 text-sm">
                                        @csrf @method('PUT')
                                        <span class="text-muted">Linked to <b class="text-ink">{{ $e->user->name }}</b></span>
                                        <button class="btn-ghost btn-sm">Unlink</button>
                                    </form>
                                @else
                                    @php($suggested = $e->suggestedAccounts($accounts))
                                    <form method="POST" action="{{ route('finance.roster.link', $e) }}" class="flex items-center gap-2">
                                        @csrf @method('PUT')
                                        <select name="user_id" class="input min-w-0 flex-1 py-1 text-sm" required aria-label="PRS account for {{ $e->name }}"
                                                x-effect="if (edit && !$el.dataset.filled) { $el.querySelector('[data-all]').append(document.getElementById('all-accounts').content.cloneNode(true)); $el.dataset.filled = 1 }">
                                            <option value="">Link to a PRS account…</option>
                                            @if ($suggested->isNotEmpty())
                                                <optgroup label="Looks similar">
                                                    @foreach ($suggested as $u) <option value="{{ $u->id }}">{{ $u->name }}</option> @endforeach
                                                </optgroup>
                                            @endif
                                            <optgroup label="All accounts" data-all></optgroup>
                                        </select>
                                        <button class="btn-secondary btn-sm shrink-0">Link</button>
                                    </form>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('finance.roster.destroy', $e) }}" class="ml-auto" data-confirm="Remove {{ $e->name }} from this list?">@csrf @method('DELETE') <button class="btn-ghost btn-sm !px-2 text-red-600" title="Remove"><x-icon name="trash" class="size-4" /></button></form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
    {{-- One copy of the account list, copied into a picker when its row is opened. --}}
    <template id="all-accounts">
        @foreach ($accounts as $u) <option value="{{ $u->id }}">{{ $u->name }}</option> @endforeach
    </template>
</x-layouts.app>
