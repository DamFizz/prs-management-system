<x-layouts.app :title="$program->title">
    <x-page-header :title="$program->title" :back="route('tentative.index')"
        :subtitle="$program->start_date->format('j M Y').($program->start_date->ne($program->end_date) ? ' – '.$program->end_date->format('j M Y') : '').($program->venue ? ' · '.$program->venue : '')">
        @if ($canManage)
            <x-slot:actions>
                @if ($program->status === 'draft') <x-badge tone="gray">Draft, only staff can see this</x-badge> @endif
                <a href="{{ route('tentative.edit', $program) }}" class="btn-secondary btn-sm"><x-icon name="edit" class="size-4" /> Edit program</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($program->description)
        <p class="-mt-3 mb-6 max-w-3xl text-sm text-muted">{{ $program->description }}</p>
    @endif

    @php
        $activityFields = function ($a = null) use ($program) {
            return [
                'date' => $a?->date?->toDateString() ?? ($program->isRunning() ? today()->toDateString() : $program->start_date->toDateString()),
                'start' => $a ? substr($a->start_time, 0, 5) : '',
                'end' => $a ? substr($a->end_time, 0, 5) : '',
            ];
        };
    @endphp

    @if ($canManage)
        <details class="card group mb-6 px-4 sm:px-5" @if ($errors->any()) open @endif>
            <summary class="flex min-h-14 cursor-pointer list-none items-center gap-3 text-[15px] font-semibold text-brand-900"><x-icon name="plus" class="size-4" /><span class="flex-1">Add activity</span><x-icon name="chevron-right" class="size-4 shrink-0 text-muted transition-transform duration-150 group-open:rotate-90" /></summary>
            <form method="POST" action="{{ route('tentative.activities.store', $program) }}" class="pb-5 pt-1">
                @csrf
                @include('tentative.partials.activity-fields', ['activity' => null, 'f' => $activityFields()])
                <button class="btn-primary mt-4">Add activity</button>
            </form>
        </details>
    @endif

    @forelse ($days as $date => $activities)
        @php($day = \Illuminate\Support\Carbon::parse($date))
        <section class="mb-8" @if ($canManage) x-data="dayOrder(@js(route('tentative.reorder', $program)))" @endif>
            <div class="mb-3 flex items-center gap-3">
                <h2 class="text-base font-semibold text-ink">{{ $day->format('l, j F') }}</h2>
                @if ($day->isToday()) <x-badge tone="pink">Today</x-badge> @endif
                @if ($canManage)
                    <span class="ml-auto text-xs text-muted" x-show="saving">Saving…</span>
                    <span class="ml-auto text-xs text-emerald-600" x-show="saved">Order saved</span>
                    <span class="ml-auto text-xs text-red-600" x-text="error"></span>
                @endif
            </div>

            <ol class="relative space-y-3 border-l-2 border-brand-100 pl-5" x-ref="list" @if ($canManage) x-sort="save()" @endif>
                @foreach ($activities as $activity)
                    <li class="relative" data-activity-id="{{ $activity->id }}" @if ($canManage) x-sort:item="{{ $activity->id }}" @endif x-data="{ edit: false }">
                        <span class="absolute -left-[27px] top-4 size-3 rounded-full border-2 border-card {{ $activity->isNow() ? 'bg-accent-600 ring-4 ring-accent-200' : ($activity->isPast() ? 'bg-gray-300' : 'bg-brand-700') }}"></span>
                        <div class="card card-body {{ $activity->isNow() ? 'border-accent-600/50 bg-accent-50/40' : '' }} {{ $activity->isPast() ? 'opacity-70' : '' }}">
                            <div class="flex items-start gap-3">
                                @if ($canManage)
                                    <span x-sort:handle class="mt-0.5 hidden cursor-grab text-muted sm:block" title="Drag to reorder"><x-icon name="grip" class="size-4" /></span>
                                @endif
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-xs font-semibold text-brand-700">{{ $activity->timeRange() }}</span>
                                        @if ($activity->isNow()) <x-badge tone="pink">Now</x-badge> @endif
                                    </div>
                                    <p class="mt-0.5 font-medium text-ink">{{ $activity->name }}</p>
                                    @if ($activity->description) <p class="mt-1 text-sm text-muted">{{ $activity->description }}</p> @endif
                                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                                        @if ($activity->venue) <span class="inline-flex items-center gap-1"><x-icon name="pin" class="size-3.5" />{{ $activity->venue }}</span> @endif
                                        @if ($activity->person_in_charge) <span class="inline-flex items-center gap-1"><x-icon name="user" class="size-3.5" />{{ $activity->person_in_charge }}</span> @endif
                                    </div>
                                    @if ($activity->notes) <p class="mt-2 rounded-md bg-surface px-3 py-2 text-xs text-muted">{{ $activity->notes }}</p> @endif
                                </div>
                                @if ($canManage)
                                    <div class="flex shrink-0 flex-col gap-1">
                                        <button type="button" class="rounded p-1 text-muted hover:bg-surface hover:text-ink" title="Move up" @click="move($el, -1)"><x-icon name="up" class="size-4" /></button>
                                        <button type="button" class="rounded p-1 text-muted hover:bg-surface hover:text-ink" title="Move down" @click="move($el, 1)"><x-icon name="down" class="size-4" /></button>
                                        <button type="button" class="rounded p-1 text-muted hover:bg-surface hover:text-ink" title="Edit" @click="edit = !edit"><x-icon name="edit" class="size-4" /></button>
                                    </div>
                                @endif
                            </div>
                            @if ($canManage)
                                <div x-cloak x-show="edit" class="mt-4 border-t border-line pt-4">
                                    <form method="POST" action="{{ route('tentative.activities.update', [$program, $activity]) }}">
                                        @csrf @method('PUT')
                                        @include('tentative.partials.activity-fields', ['activity' => $activity, 'f' => $activityFields($activity)])
                                        <div class="mt-4 flex items-center gap-2">
                                            <button class="btn-primary btn-sm">Save</button>
                                            <button type="button" class="btn-ghost btn-sm" @click="edit = false">Cancel</button>
                                        </div>
                                    </form>
                                    <form method="POST" action="{{ route('tentative.activities.destroy', [$program, $activity]) }}" class="mt-2" data-confirm="Delete this activity permanently?">
                                        @csrf @method('DELETE')
                                        <button class="btn-ghost btn-sm text-red-600"><x-icon name="trash" class="size-4" /> Delete activity</button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @empty
        <div class="card"><x-empty icon="calendar" title="No activities yet" :text="$canManage ? 'Use “Add activity” above to build the schedule.' : 'Activities will appear here soon.'" /></div>
    @endforelse
</x-layouts.app>
