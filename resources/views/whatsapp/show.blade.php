<x-layouts.app title="WhatsApp">
    <x-page-header title="WhatsApp alerts" subtitle="Get your PRS alerts in WhatsApp — free. You get the same alerts as Telegram." />

    <div class="max-w-2xl space-y-5">
        @if ($link)
            <div class="card card-body flex items-center gap-4">
                <span class="grid size-8 place-items-center text-emerald-600"><x-icon name="check" /></span>
                <div class="flex-1">
                    <p class="font-semibold text-ink">Connected</p>
                    <p class="text-sm text-muted">+{{ $link->phone }} · since {{ $link->linked_at->format('j M Y') }}</p>
                </div>
                <form method="POST" action="{{ route('whatsapp.destroy') }}" onsubmit="return confirm('Disconnect WhatsApp alerts?')">
                    @csrf @method('DELETE')
                    <button class="btn-secondary btn-sm">Disconnect</button>
                </form>
            </div>
            @if ($topics)
                <form method="POST" action="{{ route('whatsapp.topics') }}" class="card">
                    @csrf @method('PUT')
                    <div class="border-b border-line px-4 py-3 sm:px-5">
                        <p class="card-title">What should WhatsApp send you?</p>
                        <p class="text-xs text-muted">Untick anything you don't handle.</p>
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
        @else
            <div class="card card-body space-y-4">
                <ol class="list-decimal space-y-2 pl-5 text-sm text-ink">
                    <li>Open <a href="{{ $setupUrl }}" target="_blank" rel="noopener" class="font-medium text-brand-700 underline">CallMeBot's WhatsApp page</a> and save their WhatsApp number in your contacts.</li>
                    <li>In WhatsApp, send that contact this message:<br><span class="mt-1 inline-block select-all rounded-lg bg-fill px-2 py-1 font-mono text-[13px]">I allow callmebot to send me messages</span></li>
                    <li>CallMeBot replies with your <b>API key</b> (a short code). Enter it below with your number.</li>
                </ol>
                <form method="POST" action="{{ route('whatsapp.store') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="label" for="phone">Your WhatsApp number</label>
                        <input id="phone" name="phone" type="tel" inputmode="tel" class="input" value="{{ old('phone', auth()->user()->phone) }}" placeholder="012-345 6789" required>
                        @error('phone') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="apikey">API key from CallMeBot</label>
                        <input id="apikey" name="apikey" class="input font-mono" value="{{ old('apikey') }}" placeholder="e.g. 1234567" autocomplete="off" required>
                        @error('apikey') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <button class="btn-primary w-full sm:w-auto">Connect &amp; send a test</button>
                </form>
                <p class="text-xs text-muted">Free service for personal alerts: text only, sometimes a few seconds late. If the key doesn't arrive within 2 minutes, CallMeBot asks you to try again after 24 hours.</p>
            </div>
        @endif
    </div>
</x-layouts.app>
