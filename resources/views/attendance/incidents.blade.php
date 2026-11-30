<x-layouts.app title="Incidents">
    <x-page-header title="Attendance incidents" subtitle="Suspected ponteng and suspicious data recorded by the system. Review each one before taking action." />

    <div class="mb-4 flex flex-wrap items-center gap-2">
        @foreach (['open' => 'Open', 'confirmed' => 'Confirmed', 'dismissed' => 'Dismissed', 'all' => 'All'] as $key => $label)
            <a href="{{ route('attendance.incidents.index', ['status' => $key, 'type' => $type]) }}" class="tab {{ $status === $key ? 'tab-active' : '' }}">
                {{ $label }} @if ($key !== 'all') <span class="text-xs">{{ $counts[$key] ?? 0 }}</span> @endif
            </a>
        @endforeach
        @can('attendance.incidents.review')
            @if ($incidents->total())
                <form method="POST" action="{{ route('attendance.incidents.clear-all') }}" onsubmit="return confirm('Clear all {{ $incidents->total() }} incident(s) shown here? They will disappear from every list.')">
                    @csrf
                    <input type="hidden" name="status" value="{{ $status }}">
                    <input type="hidden" name="type" value="{{ $type }}">
                    <button class="btn-ghost btn-sm text-red-600"><x-icon name="trash" class="size-4" /> Clear all shown</button>
                </form>
            @endif
        @endcan
        <form class="ml-auto">
            <input type="hidden" name="status" value="{{ $status }}">
            <select name="type" class="input py-1.5" onchange="this.form.submit()">
                <option value="">All types</option>
                @foreach (\App\Models\AttendanceIncident::TYPES as $key => $label)
                    <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="space-y-3">
        @forelse ($incidents as $incident)
            <div class="card card-body" x-data="{ open: false }">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full {{ $incident->type === 'suspected_ponteng' ? 'bg-red-50 text-red-600' : 'bg-amber-50 text-amber-600' }}"><x-icon name="alert" class="size-4" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-medium text-ink">{{ $incident->user->name }}</p>
                            <x-badge :tone="$incident->type === 'suspected_ponteng' ? 'red' : 'amber'">{{ $incident->typeLabel() }}</x-badge>
                            <x-badge :tone="['open' => 'gray', 'confirmed' => 'red', 'dismissed' => 'slate'][$incident->status]">{{ ucfirst($incident->status) }}</x-badge>
                        </div>
                        <p class="mt-1 text-sm text-muted">{{ $incident->details }}</p>
                        <p class="mt-1 text-xs text-muted">{{ $incident->session->title }} · detected {{ $incident->detected_at->format('j M, g:i A') }}
                            @if ($incident->reviewer) · reviewed by {{ $incident->reviewer->name }}{{ $incident->review_note ? ' — “'.$incident->review_note.'”' : '' }} @endif
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('attendance.records.show', $incident->record_id) }}" class="btn-secondary btn-sm">Timeline</a>
                        @can('attendance.incidents.review')
                            <button type="button" class="btn-primary btn-sm" @click="open = !open">Review</button>
                        @endcan
                    </div>
                </div>
                @can('attendance.incidents.review')
                    <form x-cloak x-show="open" method="POST" action="{{ route('attendance.incidents.review', $incident) }}" class="mt-4 space-y-3 border-t border-line pt-4">
                        @csrf
                        <textarea name="review_note" rows="2" class="input" placeholder="Note (e.g. went to the toilet with permission, confirmed with facilitator…)">{{ $incident->review_note }}</textarea>
                        <div class="flex flex-wrap gap-2">
                            <button name="decision" value="confirmed" class="btn-danger btn-sm">Confirm violation</button>
                            <button name="decision" value="dismissed" class="btn-secondary btn-sm">Dismiss</button>
                            <button formaction="{{ route('attendance.incidents.clear', $incident) }}" class="btn-ghost btn-sm text-red-600" onclick="return confirm('Clear this incident? It will disappear from every list.')"><x-icon name="trash" class="size-4" /> Clear</button>
                            @if ($incident->status !== 'open')
                                <button name="decision" value="open" class="btn-ghost btn-sm">Re-open</button>
                            @endif
                        </div>
                    </form>
                @endcan
            </div>
        @empty
            <div class="card"><x-empty icon="check" title="Nothing to review" text="Incidents appear when the system detects suspected ponteng or unusual data." /></div>
        @endforelse
    </div>
    <div class="mt-4">{{ $incidents->links() }}</div>
</x-layouts.app>
