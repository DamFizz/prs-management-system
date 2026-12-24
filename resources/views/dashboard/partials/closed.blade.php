{{-- Parts of PRS that are closed for maintenance right now --}}
@php($closedParts = \App\Support\Maintenance::active())
@if ($closedParts)
    <div class="mb-4 space-y-2">
        @foreach ($closedParts as $part)
            <div class="flex items-start gap-3 rounded-[14px] bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
                <x-icon name="clock" class="mt-0.5 size-4 shrink-0" />
                <p class="flex-1"><b>{{ $part['key'] === 'everything' ? 'PRS' : $part['label'] }}</b> is under maintenance{{ $part['until'] && $part['until']->isFuture() ? ' until about '.$part['until']->format($part['until']->isToday() ? 'g:i A' : 'D j M, g:i A') : '' }}.@if ($part['alternative']) <span class="block text-amber-800">{{ $part['alternative'] }}</span>@endif</p>
            </div>
        @endforeach
    </div>
@endif
