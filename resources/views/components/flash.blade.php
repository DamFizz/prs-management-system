@php
    $messages = array_filter([
        'success' => session('success'),
        'status' => session('status'),
        'error' => session('error'),
    ]);
@endphp
@if ($messages || $errors->any())
    <div class="mb-5 space-y-2" x-data="{ show: true }" x-show="show">
        @foreach ($messages as $type => $message)
            <div class="flex items-start gap-3 rounded-[18px] px-4 py-3 text-sm {{ $type === 'error' ? 'bg-red-50 text-red-800' : 'bg-emerald-50 text-emerald-800' }}" role="status">
                <x-icon :name="$type === 'error' ? 'alert' : 'check'" class="mt-0.5 size-4 shrink-0" />
                <p class="flex-1 break-words">{{ $message }}</p>
                <button type="button" @click="show = false" class="opacity-60 hover:opacity-100" aria-label="Dismiss"><x-icon name="x" class="size-4" /></button>
            </div>
        @endforeach
        @if ($errors->any() && ! $messages)
            <div class="flex items-start gap-3 rounded-[18px] bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                <div class="flex-1">
                    @if ($errors->count() === 1)
                        {{ $errors->first() }}
                    @else
                        <p class="font-medium">Please check the form:</p>
                        <ul class="mt-1 list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endif
