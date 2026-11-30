<x-layouts.app title="Reports">
    <x-page-header title="Reports" subtitle="Attendance and finance summaries." />

    @if ($attendance !== null)
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-base font-semibold text-ink">Attendance by facilitator <span class="text-sm font-normal text-muted">({{ $sessionCount }} sessions)</span></h2>
            <a href="{{ route('reports.attendance-csv') }}" class="btn-secondary btn-sm"><x-icon name="download" class="size-4" /> CSV</a>
        </div>
        <div class="mb-3 flex flex-wrap gap-2">
            @foreach (\App\Models\AttendanceIncident::TYPES as $key => $label)
                <x-badge tone="gray">{{ $label }}: {{ $incidentsByType[$key] ?? 0 }}</x-badge>
            @endforeach
        </div>
        <div class="card mb-8">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Facilitator</th><th>Attended</th><th>Missed</th><th>Minutes outside</th><th>Suspected ponteng</th><th>Confirmed</th></tr></thead>
                    <tbody>
                        @forelse ($attendance as $row)
                            <tr>
                                <td class="font-medium text-ink">{{ $row['user']->name }}</td>
                                <td>{{ $row['attended'] }}</td>
                                <td class="{{ $row['missed'] ? 'text-amber-600' : '' }}">{{ $row['missed'] }}</td>
                                <td>{{ $row['outside_min'] }}</td>
                                <td class="{{ $row['ponteng'] ? 'font-medium text-red-600' : '' }}">{{ $row['ponteng'] }}</td>
                                <td>{{ $row['confirmed'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty icon="users" title="No facilitators yet" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($finance !== null)
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-base font-semibold text-ink">Finance summary</h2>
            @can('payments.manage')
                <a href="{{ route('finance.export', ['status' => 'all']) }}" class="btn-secondary btn-sm"><x-icon name="download" class="size-4" /> All payments CSV</a>
            @endcan
        </div>
        <div class="card">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Category</th><th>Amount</th><th>Approved</th><th>Pending</th><th>Not paid</th><th>Collected</th></tr></thead>
                    <tbody>
                        @forelse ($finance as $row)
                            <tr>
                                <td class="font-medium text-ink">{{ $row['category']->name }}</td>
                                <td class="whitespace-nowrap">{{ $row['category']->priceLabel() }}</td>
                                <td>{{ $row['approved'] }}</td>
                                <td>{{ $row['pending'] }}</td>
                                <td>{{ $row['unpaid'] }}</td>
                                <td class="font-medium">RM {{ number_format($row['collected'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-empty icon="wallet" title="No payment categories" /></td></tr>
                        @endforelse
                    </tbody>
                    @if ($finance->isNotEmpty())
                        <tfoot><tr><td colspan="5" class="px-4 py-3 text-right text-sm font-medium">Total verified collection</td><td class="px-4 py-3 font-semibold text-brand-900">RM {{ number_format($finance->sum('collected'), 2) }}</td></tr></tfoot>
                    @endif
                </table>
            </div>
        </div>
    @endif
</x-layouts.app>
