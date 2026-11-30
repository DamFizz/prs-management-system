<x-layouts.app :title="'Orders — '.$category->name">
    <x-page-header :title="'Orders — '.$category->name" subtitle="How many of each option people paid for. Use this to place the order with the supplier." :back="route('finance.categories.index')" />

    <div class="card max-w-2xl">
        @if ($counts->isEmpty())
            <x-empty icon="tag" title="No orders yet" text="Orders appear here once people submit their payment." />
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Option</th><th class="text-right">Approved</th><th class="text-right">Pending</th><th class="text-right">Total</th></tr></thead>
                    <tbody>
                        @foreach ($counts as $row)
                            <tr>
                                <td class="font-medium text-ink">{{ $row['label'] }}</td>
                                <td class="text-right">{{ $row['approved'] }}</td>
                                <td class="text-right text-amber-700">{{ $row['pending'] ?: '' }}</td>
                                <td class="text-right font-semibold">{{ $row['approved'] + $row['pending'] }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td class="font-semibold">All</td>
                            <td class="text-right font-semibold">{{ $counts->sum('approved') }}</td>
                            <td class="text-right font-semibold text-amber-700">{{ $counts->sum('pending') ?: '' }}</td>
                            <td class="text-right font-semibold">{{ $counts->sum('approved') + $counts->sum('pending') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    <p class="mt-3 text-xs text-muted">Rejected submissions are not counted. If someone paid more than once, only their latest submission counts.</p>
</x-layouts.app>
