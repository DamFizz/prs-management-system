<x-layouts.app title="Payment categories">
    <x-page-header title="Payment categories" subtitle="What people pay for, how much, and the QR they scan." :back="route('finance.index')">
        <x-slot:actions>
            <a href="{{ route('finance.roster.import') }}" class="btn-secondary btn-sm"><x-icon name="upload" class="size-4" /> Import list</a>
            <a href="{{ route('finance.categories.create') }}" class="btn-primary btn-sm"><x-icon name="plus" class="size-4" /> New category</a>
        </x-slot:actions>
    </x-page-header>

    @if ($categories->isEmpty())
        <div class="card"><x-empty icon="tag" title="No payment categories" text="Create one, e.g. Orientation fee or T-shirt payment." /></div>
    @endif

    <div class="grid gap-3 sm:grid-cols-2 sm:gap-4">
        @foreach ($categories as $c)
            @php($groups = collect($c->optionGroups())->pluck('name')->implode(', '))
            <article class="card flex flex-col p-4 sm:p-5">
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <h2 class="card-title leading-snug">{{ $c->name }}</h2>
                        <p class="mt-0.5 text-[15px] text-ink tabular-nums">{{ $c->priceLabel() }}</p>
                    </div>
                    <x-badge :tone="$c->is_active ? 'green' : 'slate'" class="shrink-0">{{ $c->is_active ? 'Open' : 'Closed' }}</x-badge>
                </div>
                <p class="mt-2 text-[13px] leading-relaxed text-muted">
                    {{ $c->submissions_count }} {{ \Illuminate\Support\Str::plural('payment', $c->submissions_count) }} sent in{{ $c->due_date ? ' · due '.$c->due_date->format('j M Y') : '' }}{{ $groups !== '' ? ' · choose '.mb_strtolower($groups) : '' }}{{ $c->online_enabled ? '' : ' · online payment off' }}
                </p>
                @if ($c->pending_count)
                    <a href="{{ route('finance.index', ['status' => 'pending', 'category' => $c->id]) }}" class="mt-1 text-[13px] font-semibold text-brand-700 hover:underline">{{ $c->pending_count }} waiting to be checked</a>
                @endif
                @if ($c->is_active && ! $c->qr_file_id)
                    <p class="mt-2 flex items-center gap-1.5 text-[13px] font-medium text-red-600"><x-icon name="qr" class="size-4 shrink-0" /> No QR yet. <a href="{{ route('finance.categories.edit', $c) }}" class="underline">Add one</a></p>
                @elseif ($c->qr_file_id)
                    <p class="mt-2 flex items-center gap-1.5 text-[13px] text-muted"><x-icon name="qr" class="size-4 shrink-0" /> {{ $c->qr_enabled ? 'QR ready.' : 'QR switched off.' }} <a href="{{ route('payments.qr', $c) }}" target="_blank" class="font-medium text-brand-700 hover:underline">See it</a></p>
                @endif
                <div class="mt-auto flex gap-2 pt-4">
                    <a href="{{ route('finance.roster.index', $c) }}" class="btn-secondary btn-sm min-h-10! flex-1">Who paid</a>
                    @if ($c->isOrder()) <a href="{{ route('finance.categories.orders', $c) }}" class="btn-secondary btn-sm min-h-10! flex-1">Orders</a> @endif
                    <a href="{{ route('finance.categories.edit', $c) }}" class="btn-secondary btn-sm min-h-10! flex-1">Edit</a>
                </div>
            </article>
        @endforeach
    </div>
</x-layouts.app>
