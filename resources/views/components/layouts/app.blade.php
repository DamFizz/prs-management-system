@props(['title' => null])
@php
    $user = auth()->user();
    $groups = \App\Support\Navigation::for($user);
    $mobile = \App\Support\Navigation::mobileBar($user);
    $badges = ['incidents' => $openIncidents ?? 0, 'payments' => $pendingPayments ?? 0];
    $isActive = fn (string $patterns) => request()->routeIs(...explode('|', $patterns));
    $inBar = collect($mobile)->pluck('route')->all();
    $moreActive = collect($groups)->flatten(1)->contains(fn ($i) => ! in_array($i['route'], $inBar, true) && $isActive($i['active']));
    // iOS-style icon colours for the More sheet (same page, same colour every time).
    $iconTints = ['linear-gradient(160deg,#a78bfa,#7c3aed)', 'linear-gradient(160deg,#5ac8fa,#007aff)', 'linear-gradient(160deg,#4cd964,#28a745)', 'linear-gradient(160deg,#ffb340,#ff8c00)', 'linear-gradient(160deg,#ff6b9a,#ff2d55)', 'linear-gradient(160deg,#5fe0d2,#14b8a6)', 'linear-gradient(160deg,#8e8cf6,#5856d6)', 'linear-gradient(160deg,#a1a1aa,#636366)'];
    $moreBadge = collect($groups)->flatten(1)->reject(fn ($i) => in_array($i['route'], $inBar, true))->sum(fn ($i) => isset($i['badge']) ? ($badges[$i['badge']] ?? 0) : 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.partials.head', ['title' => $title])
</head>
<body class="min-h-screen" x-data="{ sheet: false }" @keydown.escape="sheet = false" :class="sheet && 'overflow-hidden'">
    {{-- Desktop sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-line bg-sidebar lg:flex">
        @include('layouts.partials.sidebar')
    </aside>

    <div class="lg:pl-64">
        <header class="glass-bar sticky top-0 z-20">
            <div class="mx-auto flex h-14 max-w-5xl items-center gap-2 px-4 sm:px-6">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2 transition active:scale-95 lg:hidden">
                    <img src="/icons/favicon-64.png" alt="" class="size-8 rounded-xl">
                    <span class="text-[15px] font-bold text-brand-900">PRS</span>
                </a>
                <div class="flex-1"></div>
                <x-theme-toggle />
                <a href="{{ route('notifications.index') }}" class="relative grid size-10 place-items-center rounded-full text-brand-700 transition hover:bg-fill active:scale-90" aria-label="Notifications">
                    <x-icon name="bell" />
                    <span x-cloak x-show="$store.notif.unread > 0" :key="$store.notif.unread" class="animate-pop absolute right-1 top-1 grid min-w-[18px] place-items-center rounded-full bg-primary px-1 text-[10px] font-bold leading-[18px] text-on-primary" x-text="$store.notif.unread > 9 ? '9+' : $store.notif.unread"></span>
                </a>
                <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                    <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-full p-1 transition hover:bg-fill active:scale-95" aria-label="My account">
                        <span class="grid size-8 place-items-center rounded-full bg-brand-100 text-xs font-bold text-brand-700">{{ $user->initials() }}</span>
                        <span class="hidden text-left sm:block">
                            <span class="block max-w-40 truncate text-sm font-semibold leading-4 text-ink">{{ $user->name }}</span>
                            <span class="block text-xs text-muted">{{ $user->roleLabel() }}</span>
                        </span>
                    </button>
                    <div x-cloak x-show="open"
                         x-transition:enter="transition duration-300 ease-[var(--ease-spring)]" x-transition:enter-start="scale-90 opacity-0" x-transition:enter-end="scale-100 opacity-100"
                         x-transition:leave="transition duration-100" x-transition:leave-end="opacity-0"
                         class="glass-panel absolute right-0 mt-2 w-60 origin-top-right overflow-hidden rounded-[18px] py-1">
                        <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 px-4 py-2.5 text-sm hover:bg-surface"><x-icon name="user" class="size-4 text-muted" /> My profile</a>
                        <a href="{{ route('password.change') }}" class="flex items-center gap-3 px-4 py-2.5 text-sm hover:bg-surface"><x-icon name="lock" class="size-4 text-muted" /> Change password</a>
                        <form method="POST" action="{{ route('logout') }}" class="border-t border-line">
                            @csrf
                            <button class="flex w-full items-center gap-3 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50"><x-icon name="logout" class="size-4" /> Log out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-4 pb-32 pt-5 sm:px-6 sm:pt-7 lg:pb-12">
            @if ($pushKey ?? null)
                <div x-data="pushToggle(@js($pushKey), @js(['store' => route('push.store'), 'destroy' => route('push.destroy')]))">
                    <div x-data="pushPrompt" x-cloak x-show="visible" x-transition:enter="transition duration-500 ease-[cubic-bezier(0.34,1.56,0.64,1)]" x-transition:enter-start="opacity-0 -translate-y-3 scale-95" x-transition:leave="transition duration-200" x-transition:leave-end="opacity-0 scale-95"
                         class="mb-4 flex items-center gap-3 rounded-2xl bg-brand-900 p-3.5 text-white shadow-lg shadow-brand-900/20 dark:bg-brand-100 dark:text-ink">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-white/15"><x-icon name="bell" class="size-5" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold">Get alerts like a real app</p>
                            <p class="text-xs opacity-80" x-show="state === 'off'">Payments, punch card and announcements pop up on this phone, even when PRS is closed.</p>
                            <p class="text-xs opacity-80" x-show="state === 'ios-install'">On iPhone: tap Share → "Add to Home Screen", open PRS from there, then turn alerts on.</p>
                            <p class="text-xs text-red-200" x-show="error" x-text="error"></p>
                        </div>
                        <button type="button" x-show="state === 'off'" class="btn-sm shrink-0 rounded-lg bg-white px-3 font-semibold text-brand-900 transition active:scale-95" @click="enable()" :disabled="busy" x-text="busy ? '…' : 'Turn on'"></button>
                        <button type="button" class="grid size-8 shrink-0 place-items-center rounded-lg opacity-70 hover:opacity-100" @click="dismiss()" aria-label="Not now"><x-icon name="x" class="size-4" /></button>
                    </div>
                </div>
            @endif
            <x-flash />
            {{ $slot }}
        </main>
    </div>

    {{-- Phone bottom bar: a floating glass pill --}}
    <nav class="bottom-float fixed inset-x-3 z-30 mx-auto max-w-md lg:hidden" aria-label="Main">
        <div class="glass-pill grid gap-0.5 p-1" style="grid-template-columns: repeat({{ count($mobile) + 1 }}, minmax(0, 1fr))">
            @foreach ($mobile as $item)
                @php($on = $isActive($item['active']))
                <a href="{{ route($item['route']) }}" class="tab-item {{ $on ? 'is-on' : '' }}" @if ($on) aria-current="page" @endif>
                    <span class="grid h-7 place-items-center">
                        <x-icon :name="$item['icon']" class="size-[22px] {{ $on ? 'animate-hop' : '' }}" />
                    </span>
                    <span class="max-w-full truncate px-0.5">{{ $item['label'] }}</span>
                </a>
            @endforeach
            <button type="button" @click="sheet = true" class="tab-item {{ $moreActive ? 'is-on' : '' }}" :class="sheet && 'is-on'" aria-label="More pages">
                <span class="grid h-7 place-items-center">
                    <x-icon name="menu" class="size-[22px]" />
                </span>
                More
                @if ($moreBadge > 0)
                    <span class="animate-pop absolute right-[calc(50%-24px)] top-0.5 z-10 grid min-w-[18px] place-items-center rounded-full bg-primary px-1 text-[10px] font-bold leading-[18px] text-on-primary">{{ $moreBadge > 9 ? '9+' : $moreBadge }}</span>
                @endif
            </button>
        </div>
    </nav>

    {{-- "More" sheet: slides up from the bottom with a little bounce --}}
    <div x-cloak x-show="sheet" class="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true" aria-label="All pages">
        {{-- Only opacity and transform animate (no blur while moving) so it stays smooth on any phone. --}}
        <div class="sheet-dim absolute inset-0" @click="sheet = false"
             x-show="sheet" x-transition:enter="transition-opacity duration-300 ease-out" x-transition:enter-start="opacity-0" x-transition:leave="transition-opacity duration-250 ease-out" x-transition:leave-end="opacity-0"></div>
        <div class="sheet-panel pb-safe absolute inset-x-2 bottom-2 max-h-[85vh] overflow-y-auto overscroll-contain rounded-[34px]"
             x-show="sheet"
             x-transition:enter="sheet-move" x-transition:enter-start="translate-y-[105%]" x-transition:enter-end="translate-y-0"
             x-transition:leave="sheet-move sheet-move-out" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-[105%]"
             x-data="{ startY: null, dy: 0 }"
             @touchstart.passive="if ($el.scrollTop <= 0) { startY = $event.touches[0].clientY; $el.style.transition = 'none' }"
             @touchmove.passive="if (startY !== null) { const d = $event.touches[0].clientY - startY; dy = d > 0 ? d : d / 6; $el.style.transform = `translateY(${dy}px)` }"
             @touchend="$el.style.transition = ''; if (dy > 100) { sheet = false } $el.style.transform = ''; startY = null; dy = 0">
            <div class="sticky top-0 z-10 px-5 pb-2 pt-3">
                <div class="mx-auto h-[5px] w-9 rounded-full bg-muted/40"></div>
                <div class="mt-3 flex items-center gap-3">
                    <span class="grid size-11 place-items-center rounded-full bg-brand-100 text-sm font-bold text-brand-700">{{ $user->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[15px] font-semibold text-ink">{{ $user->name }}</p>
                        <p class="truncate text-xs text-muted">{{ $user->roleLabel() }}</p>
                    </div>
                    <button type="button" class="grid size-[30px] place-items-center rounded-full bg-fill text-muted transition active:scale-90" @click="sheet = false" aria-label="Close"><x-icon name="x" class="size-4" /></button>
                </div>
            </div>
            <div class="space-y-5 px-4 pb-5 pt-2">
                @php($n = 0)
                @foreach ($groups as $heading => $items)
                    {{-- Pages already on the bottom bar are not repeated here. --}}
                    @php($items = array_values(array_filter($items, fn ($i) => ! in_array($i['route'], $inBar, true))))
                    @continue($items === [])
                    <div>
                        @if ($heading !== '')
                            <p class="mb-2 px-1 text-xs font-semibold text-muted">{{ $heading }}</p>
                        @endif
                        <div class="grid grid-cols-4 gap-x-2 gap-y-4">
                            @foreach ($items as $item)
                                @php($active = $isActive($item['active']))
                                @php($count = isset($item['badge']) ? ($badges[$item['badge']] ?? 0) : 0)
                                @php($tint = $iconTints[crc32($item['icon']) % count($iconTints)])
                                <a href="{{ route($item['route']) }}"
                                   class="sheet-tile relative flex flex-col items-center gap-1.5 text-center text-[11px] font-medium leading-tight transition active:scale-90 {{ $active ? 'text-brand-900 font-semibold' : 'text-ink' }}"
                                   style="animation-delay: {{ 60 + min($n++ * 18, 220) }}ms" @if ($active) aria-current="page" @endif>
                                    <span class="app-icon {{ $active ? 'ring-2 ring-primary ring-offset-2 ring-offset-card' : '' }}" style="background: {{ $tint }}">
                                        <x-icon :name="$item['icon']" class="size-[26px]" />
                                    </span>
                                    <span class="line-clamp-2">{{ $item['label'] }}</span>
                                    @if ($count > 0)
                                        <span class="absolute -top-1 right-[calc(50%-34px)] grid min-w-[20px] place-items-center rounded-full bg-[#ff3b30] px-1 text-[11px] font-bold leading-[20px] text-white">{{ $count > 9 ? '9+' : $count }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <div class="grid grid-cols-2 gap-2.5 border-t border-line pt-4">
                    <a href="{{ route('profile.edit') }}" class="btn-secondary"><x-icon name="user" class="size-4" /> My profile</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn-danger w-full"><x-icon name="logout" class="size-4" /> Log out</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    {{-- New notifications pop up here while PRS is open --}}
    <div x-data="liveNotifications(@js(route('notifications.live')), {{ (int) ($unreadCount ?? 0) }}, {{ now()->getTimestampMs() }})"
         class="pointer-events-none fixed inset-x-0 top-16 z-50 flex flex-col items-center gap-2 px-3 sm:left-auto sm:right-4 sm:items-end">
        <template x-for="t in toasts" :key="t.key">
            <a :href="t.url" class="glass-panel pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-[22px] p-3.5"
               x-transition:enter="transition duration-500 ease-[cubic-bezier(0.34,1.56,0.64,1)]" x-transition:enter-start="opacity-0 -translate-y-6 scale-90"
               x-transition:leave="transition duration-200" x-transition:leave-end="opacity-0 translate-x-6">
                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-brand-100 text-brand-700"><x-icon name="bell" class="size-[18px]" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-ink" x-text="t.title"></span>
                    <span class="line-clamp-2 block text-xs text-muted" x-text="t.message"></span>
                </span>
                <button type="button" class="grid size-7 shrink-0 place-items-center rounded-lg text-muted hover:bg-surface" @click.prevent.stop="close(t.key)" aria-label="Dismiss"><x-icon name="x" class="size-4" /></button>
            </a>
        </template>
    </div>
    @stack('scripts')
</body>
</html>
