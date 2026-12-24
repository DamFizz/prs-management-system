<x-layouts.app title="Ponteng Alerts">
    <x-page-header title="Ponteng alerts" subtitle="Check each one before taking action. The system can be wrong." />

    <div class="segmented mb-3 sm:max-w-lg" role="tablist" aria-label="Show alerts">
        @foreach (['open' => 'To review', 'confirmed' => 'Confirmed', 'dismissed' => 'Dismissed', 'all' => 'All'] as $key => $label)
            <a href="{{ route('attendance.incidents.index', ['status' => $key, 'type' => $type]) }}" role="tab" aria-selected="{{ $status === $key ? 'true' : 'false' }}" class="segmented-item {{ $status === $key ? 'is-active' : '' }}">
                {{ $label }} <span class="segmented-count {{ $key === 'open' && ($counts['open'] ?? 0) ? 'is-alert' : '' }}">{{ $key === 'all' ? collect($counts)->sum() : ($counts[$key] ?? 0) }}</span>
            </a>
        @endforeach
    </div>
    <div class="mb-4 flex items-center justify-between gap-2">
        <form class="min-w-0 flex-1 sm:max-w-60">
            <input type="hidden" name="status" value="{{ $status }}">
            <select name="type" class="input" aria-label="Kind of alert" onchange="this.form.submit()">
                <option value="">All kinds</option>
                @foreach (\App\Models\AttendanceIncident::TYPES as $key => $label)
                    <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
        @can('attendance.incidents.review')
            @if ($incidents->total())
                <form method="POST" action="{{ route('attendance.incidents.clear-all') }}" data-confirm="Remove all {{ $incidents->total() }} {{ \Illuminate\Support\Str::plural('alert', $incidents->total()) }} shown here? They will disappear from every list.">
                    @csrf
                    <input type="hidden" name="status" value="{{ $status }}">
                    <input type="hidden" name="type" value="{{ $type }}">
                    <button class="btn-ghost btn-sm text-red-600 hover:bg-red-50"><x-icon name="trash" class="size-4" /> Remove all</button>
                </form>
            @endif
        @endcan
    </div>

    <div class="space-y-3">
        @forelse ($incidents as $incident)
            <div class="card overflow-hidden p-4 sm:p-5" x-data="{ open: false }">
                <div class="flex items-start gap-3">
                    <x-avatar :name="$incident->user->name" />
                    <div class="min-w-0 flex-1">
                        <p class="row-title">{{ $incident->user->name }}</p>
                        <p class="text-[13px] font-medium {{ $incident->type === 'suspected_ponteng' ? 'text-red-600' : 'text-ink' }}">{{ $incident->typeLabel() }}{{ $incident->status !== 'open' ? ' · '.$incident->status : '' }}</p>
                    </div>
                    <time class="shrink-0 pt-0.5 text-[13px] text-muted">{{ $incident->detected_at->format('j M, g:i A') }}</time>
                </div>
                <p class="mt-3 text-[15px] leading-snug text-ink">{{ $incident->details }}</p>
                <p class="mt-1 text-[13px] text-muted">{{ $incident->session->title }}@if ($incident->reviewer) · checked by {{ $incident->reviewer->name }}{{ $incident->review_note ? ': “'.$incident->review_note.'”' : '' }}@endif</p>
                <div class="mt-4 flex gap-2">
                    @can('attendance.incidents.review')
                        <button type="button" class="btn-sm min-h-10! flex-1 sm:flex-none sm:px-6 {{ $incident->status === 'open' ? 'btn-primary' : 'btn-secondary' }}" :class="open ? 'btn-secondary' : '{{ $incident->status === 'open' ? 'btn-primary' : 'btn-secondary' }}'" @click="open = !open" :aria-expanded="open" x-text="open ? 'Close' : '{{ $incident->status === 'open' ? 'Review' : 'Change' }}'">{{ $incident->status === 'open' ? 'Review' : 'Change' }}</button>
                    @endcan
                    <a href="{{ route('attendance.records.show', $incident->record_id) }}" class="btn-secondary btn-sm min-h-10! flex-1 sm:flex-none sm:px-6">See timeline</a>
                </div>
                @can('attendance.incidents.review')
                    <form x-cloak x-show="open" x-collapse method="POST" action="{{ route('attendance.incidents.review', $incident) }}">
                        @csrf
                        <div class="space-y-3 pt-4">
                            <div>
                                <label class="label" for="note-{{ $incident->id }}">Note (optional)</label>
                                <textarea id="note-{{ $incident->id }}" name="review_note" rows="2" class="input" placeholder="e.g. went to the toilet with permission">{{ $incident->review_note }}</textarea>
                            </div>
                            <div class="grid grid-cols-2 gap-2 sm:flex">
                                <button name="decision" value="dismissed" class="btn-secondary btn-sm min-h-10!">Dismiss alert</button>
                                <button name="decision" value="confirmed" class="btn-danger btn-sm min-h-10!">{{ $incident->type === 'suspected_ponteng' ? 'Confirm ponteng' : 'Confirm problem' }}</button>
                                @if ($incident->status !== 'open')
                                    <button name="decision" value="open" class="btn-ghost btn-sm min-h-10!">Review again later</button>
                                @endif
                                <button formaction="{{ route('attendance.incidents.clear', $incident) }}" class="btn-ghost btn-sm min-h-10! last:odd:col-span-2 text-red-600 hover:bg-red-50" data-confirm="Remove this alert? It will disappear from every list."><x-icon name="trash" class="size-4" /> Remove alert</button>
                            </div>
                        </div>
                    </form>
                @endcan
            </div>
        @empty
            <div class="card"><x-empty icon="check" title="Nothing to review" text="Alerts appear when the system spots suspected ponteng or unusual data." /></div>
        @endforelse
    </div>
    <div class="mt-4">{{ $incidents->links() }}</div>
</x-layouts.app>
