@if ($session)
    <div class="card mb-5 flex flex-col gap-3 border-emerald-200 bg-emerald-50/60 p-4 sm:flex-row sm:items-center">
        <span class="relative flex size-3 shrink-0">
            <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-60"></span>
            <span class="relative inline-flex size-3 rounded-full bg-emerald-500"></span>
        </span>
        <div class="flex-1">
            <p class="text-sm font-semibold text-emerald-900">Punch card active — monitoring attendance</p>
            <p class="text-xs text-emerald-800/80">{{ $session->title }} · {{ $session->location->name }} · since {{ $session->started_at->format('g:i A') }}</p>
        </div>
        @if (auth()->user()->can('attendance.monitor'))
            <a href="{{ route('attendance.monitor') }}" class="btn-secondary btn-sm">Open live monitor</a>
        @endif
    </div>
@endif
