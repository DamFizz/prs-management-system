<x-layouts.app title="Reports">
    <x-page-header title="Reports" subtitle="Who came, and what was collected." />
    @php($plural = fn (string $word, int $n) => $n.' '.\Illuminate\Support\Str::plural($word, $n))

    @if ($attendance !== null)
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 class="section-title">Attendance <span class="text-sm font-normal text-muted">{{ $plural('session', $sessionCount) }}</span></h2>
            <a href="{{ route('reports.attendance-csv') }}" class="btn-secondary btn-sm"><x-icon name="download" class="size-4" /> Download</a>
        </div>
        <div class="card mb-3 grid grid-cols-2 gap-x-4 gap-y-3 p-4 sm:grid-cols-4 sm:p-5">
            @foreach (\App\Models\AttendanceIncident::TYPES as $key => $label)
                <div>
                    <p class="text-[22px] font-semibold leading-none tracking-tight tabular-nums {{ ($incidentsByType[$key] ?? 0) ? 'text-ink' : 'text-muted/60' }}">{{ $incidentsByType[$key] ?? 0 }}</p>
                    <p class="mt-1.5 text-[13px] leading-tight text-muted">{{ $label }}</p>
                </div>
            @endforeach
        </div>
        <div class="card mb-9 overflow-hidden">
            @if ($attendance->isEmpty())
                <x-empty icon="users" title="No facilitators yet" />
            @else
                <div class="list md:hidden">
                    @foreach ($attendance as $row)
                        @php($notes = array_filter([
                            $row['outside_min'] ? \App\Support\Duration::minutes($row['outside_min']).' outside' : null,
                            $row['ponteng'] ? $row['ponteng'].'× suspected ponteng' : null,
                            $row['confirmed'] ? $row['confirmed'].'× confirmed' : null,
                        ]))
                        <div class="list-row">
                            <a href="{{ route('members.show', $row['user']) }}" class="row-cover" aria-label="Open {{ $row['user']->name }}"></a>
                            <x-avatar :name="$row['user']->name" />
                            <div class="min-w-0 flex-1">
                                <p class="row-title">{{ $row['user']->name }}</p>
                                @if ($notes) <p class="row-sub {{ $row['ponteng'] ? 'text-red-600' : '' }}">{{ implode(' · ', $notes) }}</p> @endif
                            </div>
                            <p class="shrink-0 text-right text-[13px] leading-tight text-muted"><span class="block text-[17px] font-semibold text-ink tabular-nums">{{ $row['attended'] }}<span class="font-normal text-muted">/{{ $row['attended'] + $row['missed'] }}</span></span>came</p>
                        </div>
                    @endforeach
                </div>
                <table class="table hidden md:table" data-keep>
                    <thead><tr><th>Facilitator</th><th class="text-right">Came</th><th class="text-right">Missed</th><th class="text-right">Time outside</th><th class="text-right">Suspected ponteng</th><th class="text-right">Confirmed</th></tr></thead>
                    <tbody>
                        @foreach ($attendance as $row)
                            <tr class="tabular-nums">
                                <td class="font-medium text-ink">{{ $row['user']->name }}</td>
                                <td class="text-right">{{ $row['attended'] }}</td>
                                <td class="text-right {{ $row['missed'] ? 'font-medium text-ink' : 'text-muted' }}">{{ $row['missed'] }}</td>
                                <td class="text-right {{ $row['outside_min'] ? '' : 'text-muted' }}">{{ $row['outside_min'] ? \App\Support\Duration::minutes($row['outside_min']) : '0' }}</td>
                                <td class="text-right {{ $row['ponteng'] ? 'font-semibold text-red-600' : 'text-muted' }}">{{ $row['ponteng'] }}</td>
                                <td class="text-right {{ $row['confirmed'] ? 'font-semibold text-red-600' : 'text-muted' }}">{{ $row['confirmed'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif

    @if ($finance !== null)
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 class="section-title">Money</h2>
            @can('payments.manage')
                <a href="{{ route('finance.export', ['status' => 'all']) }}" class="btn-secondary btn-sm"><x-icon name="download" class="size-4" /> Download</a>
            @endcan
        </div>
        <div class="card overflow-hidden">
            @include('finance.partials.collected', ['rows' => $finance])
        </div>
    @endif
</x-layouts.app>
