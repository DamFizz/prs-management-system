<x-layouts.app title="Dashboard">
    <x-page-header :title="'Hi, '.$user->name" subtitle="Majlis Tertinggi overview" />

    @include('dashboard.partials.session-banner')
    @if ($session && isset($attendance))
        @include('dashboard.partials.attendance')
    @endif

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        @isset($incidents)
            @include('dashboard.partials.incidents')
        @endisset
        @include('dashboard.partials.agenda')
        @isset($finance)
            <div class="lg:col-span-2">@include('dashboard.partials.finance')</div>
        @endisset
        @include('dashboard.partials.announcements')
    </div>
</x-layouts.app>
