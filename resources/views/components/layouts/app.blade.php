@props(['title' => null])
@php
    $user = auth()->user();
    $groups = \App\Support\Navigation::for($user);
    $mobile = \App\Support\Navigation::mobileBar($user);
    $badges = ['incidents' => $openIncidents ?? 0, 'payments' => $pendingPayments ?? 0];
    $isActive = fn (string $patterns) => request()->routeIs(...explode('|', $patterns));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.partials.head', ['title' => $title])
</head>
<body class="min-h-screen" x-data="{ drawer: false }" @keydown.escape="drawer = false">
    {{-- Desktop sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-line bg-sidebar lg:flex">
        @include('layouts.partials.sidebar')
    </aside>

    {{-- Phone drawer --}}
    <div x-cloak x-show="drawer" class="fixed inset-0 z-40 lg:hidden">
        <div class="absolute inset-0 bg-black/40 backdrop-blur-[2px]" @click="drawer = false" x-show="drawer" x-transition.opacity></div>
        <aside class="absolute inset-y-0 left-0 flex w-72 max-w-[85%] flex-col bg-sidebar" x-show="drawer"
               x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
               x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full">
            @include('layouts.partials.sidebar')
        </aside>
    </div>

    <div class="overflow-x-clip lg:pl-64">
        <header class="sticky top-0 z-20 border-b border-line bg-card/80 backdrop-blur-md">
            <div class="mx-auto flex h-14 max-w-6xl items-center gap-3 px-4 sm:px-6">
                <button type="button" class="-ml-1 rounded-lg p-1.5 text-ink hover:bg-surface lg:hidden" @click="drawer = true" aria-label="Open menu">
                    <x-icon name="menu" />
                </button>
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2 lg:hidden">
                    <img src="/icons/favicon-64.png" alt="" class="size-7 rounded-md">
                    <span class="text-sm font-semibold text-brand-900">PRS</span>
                </a>
                <div class="flex-1"></div>
                <x-theme-toggle />
                <a href="{{ route('notifications.index') }}" class="relative rounded-lg p-2 text-muted hover:bg-surface hover:text-ink" aria-label="Notifications">
                    <x-icon name="bell" />
                    @if (($unreadCount ?? 0) > 0)
                        <span class="absolute right-1 top-1 grid min-w-4 place-items-center rounded-full bg-primary px-1 text-[10px] font-semibold leading-4 text-on-primary">{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>
                    @endif
                </a>
                <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                    <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-lg p-1 hover:bg-surface">
                        <span class="grid size-8 place-items-center rounded-full bg-brand-50 text-xs font-semibold text-brand-700">{{ $user->initials() }}</span>
                        <span class="hidden text-left sm:block">
                            <span class="block text-sm font-medium leading-4 text-ink">{{ $user->name }}</span>
                            <span class="block text-xs text-muted">{{ $user->roleLabel() }}</span>
                        </span>
                    </button>
                    <div x-cloak x-show="open" x-transition.origin.top.right class="absolute right-0 mt-2 w-52 overflow-hidden rounded-2xl border border-line bg-card py-1 shadow-xl shadow-black/5">
                        <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 px-4 py-2 text-sm hover:bg-surface"><x-icon name="user" class="size-4 text-muted" /> My profile</a>
                        <a href="{{ route('password.change') }}" class="flex items-center gap-2 px-4 py-2 text-sm hover:bg-surface"><x-icon name="lock" class="size-4 text-muted" /> Change password</a>
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-line">
                            @csrf
                            <button class="flex w-full items-center gap-2 px-4 py-2 text-sm text-red-600 hover:bg-red-50"><x-icon name="logout" class="size-4" /> Log out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 pb-28 pt-6 sm:px-6 lg:pb-12">
            <x-flash />
            {{ $slot }}
        </main>
    </div>

    {{-- Phone bottom bar --}}
    <nav class="pb-safe fixed inset-x-0 bottom-0 z-20 border-t border-line bg-card/90 backdrop-blur-md lg:hidden">
        <div class="mx-auto grid max-w-md" style="grid-template-columns: repeat({{ count($mobile) + 1 }}, minmax(0, 1fr))">
            @foreach ($mobile as $item)
                <a href="{{ route($item['route']) }}" class="flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium {{ $isActive($item['active']) ? 'text-brand-900' : 'text-muted' }}">
                    <x-icon :name="$item['icon']" class="size-5 {{ $isActive($item['active']) ? 'text-brand-700' : '' }}" />
                    {{ $item['label'] }}
                </a>
            @endforeach
            <button type="button" @click="drawer = true" class="flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium text-muted">
                <x-icon name="menu" class="size-5" /> More
            </button>
        </div>
    </nav>
    @stack('scripts')
</body>
</html>
