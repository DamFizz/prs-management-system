<x-layouts.app title="Telegram">
    <x-page-header title="Telegram notifications" subtitle="Get your own PRS notifications in Telegram. Connecting is optional." />

    <div class="max-w-2xl space-y-5">
        @if (! $configured)
            <div class="card"><x-empty icon="send" title="Telegram is not set up yet" text="The admin needs to add the bot token to the server settings first." /></div>
        @elseif ($link)
            <div class="card card-body flex items-center gap-4">
                <span class="grid size-11 place-items-center rounded-full bg-emerald-50 text-emerald-600"><x-icon name="check" /></span>
                <div class="flex-1">
                    <p class="font-semibold text-ink">Connected</p>
                    <p class="text-sm text-muted">{{ $link->telegram_username ? '@'.$link->telegram_username.' · ' : '' }}since {{ $link->linked_at->format('j M Y') }}</p>
                </div>
                <form method="POST" action="{{ route('telegram.unlink') }}" onsubmit="return confirm('Disconnect Telegram?')">
                    @csrf @method('DELETE')
                    <button class="btn-secondary btn-sm">Disconnect</button>
                </form>
            </div>
            @if ($topics)
                <form method="POST" action="{{ route('telegram.topics') }}" class="card">
                    @csrf @method('PUT')
                    <div class="border-b border-line px-4 py-3 sm:px-5">
                        <p class="card-title">What should Telegram send you?</p>
                        <p class="text-xs text-muted">Untick anything you don't handle — e.g. untick Payment verification if you don't deal with money.</p>
                    </div>
                    <div class="divide-y divide-line">
                        @foreach ($topics as $key => $topic)
                            <label class="flex items-start gap-3 px-4 py-3 sm:px-5">
                                <input type="checkbox" name="topics[]" value="{{ $key }}" class="checkbox mt-0.5" @checked($link->wants($key))>
                                <span><span class="block text-sm font-medium text-ink">{{ $topic['label'] }}</span><span class="block text-xs text-muted">{{ $topic['hint'] }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <div class="border-t border-line px-4 py-3 sm:px-5"><button class="btn-primary btn-sm">Save</button></div>
                </form>
            @endif
            @can('settings.manage')
                <form method="POST" action="{{ route('admin.settings.telegram-test') }}">@csrf <button class="btn-ghost btn-sm">Send me a test message</button></form>
            @endcan
        @else
            <div class="card card-body space-y-4">
                <ol class="list-decimal space-y-2 pl-5 text-sm text-ink">
                    <li>Tap <b>Generate code</b> below.</li>
                    <li>Open the PRS bot{{ $botUsername ? ' (@'.$botUsername.')' : '' }} in Telegram and send the code — or just tap <b>Open Telegram</b>.</li>
                    <li>The bot confirms, and this page will show “Connected” after you refresh.</li>
                </ol>

                @if ($code)
                    <div class="rounded-xl border-2 border-dashed border-brand-500/40 bg-brand-50 p-5 text-center">
                        <p class="stat-label">Your one-time code (valid {{ $ttl }} minutes)</p>
                        <p class="mt-1 select-all font-mono text-3xl font-semibold tracking-[0.3em] text-brand-900">{{ $code }}</p>
                        @if ($deepLink)
                            <a href="{{ $deepLink }}" target="_blank" rel="noopener" class="btn-primary mt-4"><x-icon name="send" class="size-4" /> Open Telegram</a>
                        @endif
                    </div>
                    <a href="{{ route('telegram.show') }}" class="btn-secondary btn-sm"><x-icon name="refresh" class="size-4" /> I've sent it — refresh</a>
                @else
                    <form method="POST" action="{{ route('telegram.code') }}">@csrf <button class="btn-primary">Generate code</button></form>
                @endif
                <p class="text-xs text-muted">The code proves the Telegram account is yours. Names are never used to match accounts.</p>
            </div>
        @endif
    </div>
</x-layouts.app>
