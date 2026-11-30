<x-layouts.app title="Dashboard">
    <x-page-header :title="'Selamat datang, '.$user->name" subtitle="Organization overview">
        <x-slot:actions>
            <a href="{{ route('tentative.index') }}" class="btn-secondary btn-sm"><x-icon name="calendar" class="size-4" /> Tentative</a>
            <a href="{{ route('reports.index') }}" class="btn-secondary btn-sm"><x-icon name="chart" class="size-4" /> Reports</a>
        </x-slot:actions>
    </x-page-header>

    @include('dashboard.partials.session-banner')
    @if ($session && isset($attendance))
        @include('dashboard.partials.attendance')
    @endif

    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        @isset($finance)
            <div class="lg:col-span-2">@include('dashboard.partials.finance')</div>
        @endisset
        @isset($incidents)
            @include('dashboard.partials.incidents')
        @endisset
        @include('dashboard.partials.agenda')
        <div class="card card-body">
            <p class="card-title mb-3">Organization</p>
            <dl class="grid grid-cols-3 gap-3 text-center">
                <div class="rounded-lg bg-surface p-3"><dt class="stat-label">Facilitators</dt><dd class="stat-value">{{ $people['facilitators'] }}</dd></div>
                <div class="rounded-lg bg-surface p-3"><dt class="stat-label">MT</dt><dd class="stat-value">{{ $people['mt'] }}</dd></div>
                <div class="rounded-lg bg-surface p-3"><dt class="stat-label">Teachers</dt><dd class="stat-value">{{ $people['teachers'] }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-muted">{{ $people['newThisWeek'] }} new facilitator(s) registered this week.</p>
        </div>
        @include('dashboard.partials.announcements')
    </div>
</x-layouts.app>
