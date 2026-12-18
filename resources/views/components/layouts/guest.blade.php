@props(['title' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.partials.head', ['title' => $title])
</head>
<body class="min-h-screen bg-surface">
    <x-theme-toggle class="fixed right-3 top-3" />
    <div class="flex min-h-screen flex-col px-5 py-10">
        <div class="flex flex-1 flex-col items-center justify-center">
            <a href="{{ url('/') }}" class="mb-6 flex items-center gap-2.5">
                <img src="/icons/prs-crest.png" alt="" width="133" height="160" class="h-12 w-auto">
                <span class="text-base font-semibold tracking-tight text-brand-900">PRS Management System</span>
            </a>

            <div class="w-full max-w-sm rounded-2xl border border-line bg-card p-6 sm:p-8">
                <x-flash />
                {{ $slot }}
            </div>
        </div>

        <p class="mt-8 text-center text-xs text-muted">&copy; {{ date('Y') }} PRS</p>
    </div>
</body>
</html>
