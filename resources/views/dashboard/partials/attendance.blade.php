@php($a = $attendance)
@php($compact = $compact ?? false)
<div class="grid gap-3 {{ $compact ? 'grid-cols-3' : 'grid-cols-2 lg:grid-cols-4' }}">
    @unless ($compact)
        <x-stat :label="($session?->hasDutyList() ? 'On duty' : 'Facilitators')" :value="$a['facilitators']" :hint="$session?->hasDutyList() ? 'for this session' : 'active accounts'" :href="auth()->user()->can('users.view') ? route('members.index', ['role' => 'facilitator']) : null" />
    @endunless
    <x-stat label="Clocked in" :value="$a['clockedIn']" :hint="$a['notIn'].' not yet'" tone="green" :href="route('attendance.monitor')" />
    <x-stat label="Outside" :value="$a['byState']['away'] ?? 0" hint="temporary" tone="amber" :href="route('attendance.monitor')" />
    <x-stat label="Ponteng" :value="$a['byState']['ponteng'] ?? 0" hint="suspected" tone="red" :href="route('attendance.incidents.index')" />
</div>
