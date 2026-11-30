{{-- Who is on duty: everyone, or only the people ticked. Expects $people and $selected (ids). --}}
@php($selected = array_map('intval', old('duty', $selected ?? [])))
<div x-data="{ mode: '{{ old('duty_mode', $selected ? 'some' : 'all') }}', q: '', count: {{ count($selected) }} }" class="space-y-3">
    <p class="label !mb-0">Who is on duty?</p>
    <div class="grid grid-cols-2 gap-2">
        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm has-[:checked]:border-primary has-[:checked]:bg-brand-100 has-[:checked]:text-brand-900 has-[:checked]:ring-1 has-[:checked]:ring-primary">
            <input type="radio" name="duty_mode" value="all" x-model="mode" class="text-primary"> Everyone
        </label>
        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm has-[:checked]:border-primary has-[:checked]:bg-brand-100 has-[:checked]:text-brand-900 has-[:checked]:ring-1 has-[:checked]:ring-primary">
            <input type="radio" name="duty_mode" value="some" x-model="mode" class="text-primary"> Choose people
        </label>
    </div>

    <div x-show="mode === 'some'" x-cloak class="rounded-lg border border-line">
        <div class="flex items-center gap-2 border-b border-line p-2">
            <input type="search" x-model="q" placeholder="Search name" class="input min-w-0 flex-1 py-1.5">
            <span class="shrink-0 text-xs text-muted"><span x-text="count"></span> ticked</span>
        </div>
        <div class="flex gap-3 border-b border-line px-3 py-1.5 text-xs">
            <button type="button" class="font-medium text-brand-700" @click="$root.querySelectorAll('[data-person]').forEach(c => { if (c.closest('label').style.display !== 'none') c.checked = true }); count = $root.querySelectorAll('[data-person]:checked').length">Tick all shown</button>
            <button type="button" class="font-medium text-muted" @click="$root.querySelectorAll('[data-person]').forEach(c => c.checked = false); count = 0">Clear</button>
        </div>
        <div class="max-h-72 divide-y divide-line overflow-y-auto">
            @forelse ($people as $person)
                <label class="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm" x-show="!q || @js(mb_strtolower($person->name)).includes(q.toLowerCase())">
                    <input type="checkbox" name="duty[]" value="{{ $person->id }}" data-person class="checkbox" @checked(in_array($person->id, $selected, true))
                           @change="count = $root.querySelectorAll('[data-person]:checked').length">
                    <span class="text-ink">{{ $person->name }}</span>
                </label>
            @empty
                <p class="px-3 py-4 text-sm text-muted">No facilitator accounts yet.</p>
            @endforelse
        </div>
    </div>
    <p class="text-xs text-muted" x-show="mode === 'some'" x-cloak>Only the people ticked see the punch card, get the notification and are counted as "not clocked in".</p>
</div>
