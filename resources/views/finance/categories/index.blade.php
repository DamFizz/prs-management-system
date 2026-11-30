<x-layouts.app title="Payment categories">
    <x-page-header title="Payment categories" subtitle="What facilitators need to pay, how much, and the QR they scan." :back="route('finance.index')">
        <x-slot:actions>
            <a href="{{ route('finance.roster.import') }}" class="btn-secondary btn-sm"><x-icon name="upload" class="size-4" /> Import list</a>
            <a href="{{ route('finance.categories.create') }}" class="btn-primary btn-sm"><x-icon name="plus" class="size-4" /> New category</a>
        </x-slot:actions>
    </x-page-header>

    <div class="card">
        @if ($categories->isEmpty())
            <x-empty icon="tag" title="No payment categories" text="Create one, e.g. Orientation fee or T-shirt payment." />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Category</th><th>Amount</th><th>QR</th><th>Submissions</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($categories as $c)
                            <tr>
                                <td><p class="font-medium text-ink">{{ $c->name }}</p><p class="text-xs text-muted">{{ $c->due_date ? 'Due '.$c->due_date->format('j M Y') : '' }}</p></td>
                                <td class="whitespace-nowrap">{{ $c->priceLabel() }}@if ($c->optionGroups())<p class="text-xs text-muted">{{ collect($c->optionGroups())->pluck('name')->implode(' · ') }}</p>@endif</td>
                                <td>
                                    @if ($c->qr_file_id && ! $c->qr_enabled)
                                        <x-badge tone="slate">Off</x-badge>
                                    @elseif ($c->qr_file_id)
                                        <a href="{{ route('payments.qr', $c) }}" target="_blank" class="text-brand-700 hover:underline">View</a>
                                    @else
                                        <x-badge tone="amber">Missing</x-badge>
                                    @endif
                                </td>
                                <td>{{ $c->submissions_count }} @if ($c->pending_count) <span class="text-xs text-amber-600">({{ $c->pending_count }} pending)</span> @endif</td>
                                <td>@if ($c->is_active) <x-badge tone="green">Open</x-badge> @else <x-badge tone="slate">Closed</x-badge> @endif @unless ($c->online_enabled) <x-badge tone="slate">Online off</x-badge> @endunless</td>
                                <td class="whitespace-nowrap text-right">
                                    <a href="{{ route('finance.roster.index', $c) }}" class="btn-ghost btn-sm">Who paid</a>
                                    @if ($c->isOrder()) <a href="{{ route('finance.categories.orders', $c) }}" class="btn-ghost btn-sm">Orders</a> @endif
                                    <a href="{{ route('finance.categories.edit', $c) }}" class="btn-ghost btn-sm">Edit</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-layouts.app>
