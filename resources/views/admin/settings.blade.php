<x-layouts.app title="Settings">
    <div x-data="{ tab: @js($tab) }" x-init="$watch('tab', t => history.replaceState(null, '', '?tab=' + t))">
        <x-page-header title="Settings" subtitle="Connect outside services and set a few basics. Everything here can be changed later." />

        <div class="mb-5 grid grid-cols-2 gap-1.5 rounded-[16px] bg-card p-1.5 ring-1 ring-line/60 sm:inline-grid sm:grid-flow-col sm:grid-cols-none">
            @foreach (['connections' => 'Connections', 'general' => 'Basics', 'maintenance' => 'Maintenance', 'advanced' => 'Advanced'] as $key => $label)
                <button type="button" class="tab" :class="tab === '{{ $key }}' && 'tab-active'" @click="tab = '{{ $key }}'">{{ $label }}</button>
            @endforeach
        </div>

        {{-- Connections: paste keys here instead of the hosting dashboard --}}
        <div x-show="tab === 'connections'" class="space-y-3">
            @php
                $status = fn (bool $on, string $onText = 'On', string $offText = 'Not set up') => $on
                    ? '<span class="badge-green">'.e($onText).'</span>'
                    : '<span class="badge-gray">'.e($offText).'</span>';
            @endphp

            {{-- Online payment --}}
            @php($payOn = $toyyibpay['on'] || $billplz['on'])
            @php($payTest = $toyyibpay['on'] ? $toyyibpay['sandbox'] : $billplz['sandbox'])
            <div class="card overflow-hidden" x-data="{ open: {{ ($errors->toyyibpay->any() || $errors->billplz->any()) ? 'true' : 'false' }} }">
                <div class="flex items-center gap-3 p-4 sm:p-5">
                    <span class="icon-chip bg-emerald-50 text-emerald-700"><x-icon name="wallet" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="card-title flex flex-wrap items-center gap-x-2.5">Online payment {!! $status($payOn, $payTest ? 'Test mode' : 'On') !!}</p>
                        <p class="text-xs text-muted">Payers pay with FPX online banking and it's approved by itself.{{ $payOn ? ' Using '.($toyyibpay['on'] ? 'ToyyibPay' : 'Billplz').'.' : '' }}</p>
                    </div>
                </div>
                <div class="-mt-1 flex flex-wrap gap-2 pb-4 pl-14 pr-4 sm:-mt-2 sm:pb-5 sm:pl-[3.75rem]">
                    <button type="button" class="btn-secondary btn-sm" @click="open = !open">{{ $payOn ? 'Change' : 'Set up' }}</button>
                    @if ($toyyibpay['on'] && ! $toyyibpay['from_server'])
                        <form method="POST" action="{{ route('admin.settings.toyyibpay-off') }}" data-confirm="Turn off online payment? Receipt upload keeps working.">
                            @csrf @method('DELETE')
                            <button class="btn-ghost btn-sm text-red-600 hover:bg-red-50">Turn off</button>
                        </form>
                    @elseif ($billplz['on'] && ! $billplz['from_server'])
                        <form method="POST" action="{{ route('admin.settings.billplz-off') }}" data-confirm="Turn off online payment? Receipt upload keeps working.">
                            @csrf @method('DELETE')
                            <button class="btn-ghost btn-sm text-red-600 hover:bg-red-50">Turn off</button>
                        </form>
                    @endif
                </div>
                <div x-cloak x-show="open" x-collapse class="border-t border-line bg-surface/50">
                    <form method="POST" action="{{ route('admin.settings.toyyibpay') }}" class="space-y-4 p-4 sm:p-5">
                        @csrf @method('PUT')
                        <p class="text-sm font-semibold text-ink">ToyyibPay <span class="badge-green ml-1">No SSM needed</span></p>
                        <ol class="space-y-1.5 text-sm text-muted">
                            <li><b class="text-ink">1.</b> To test first, sign up at <a class="font-medium text-brand-700 underline" href="https://dev.toyyibpay.com" target="_blank" rel="noopener">dev.toyyibpay.com</a>. For real money, use <a class="font-medium text-brand-700 underline" href="https://toyyibpay.com" target="_blank" rel="noopener">toyyibpay.com</a> (choose an individual account; use the bank account the money should go to).</li>
                            <li><b class="text-ink">2.</b> After logging in, copy your <b class="text-ink">User Secret Key</b> from the dashboard.</li>
                            <li><b class="text-ink">3.</b> Paste it below. PRS sets up the rest.</li>
                        </ol>
                        @if ($toyyibpay['from_server'])
                            <p class="rounded-xl bg-sky-50 px-3 py-2 text-xs text-sky-700">Currently set on the server. Saving here takes over, so you can manage it from this page.</p>
                        @endif
                        <div>
                            <label class="label" for="secret_key">User Secret Key</label>
                            <input id="secret_key" name="secret_key" class="input font-mono" autocomplete="off" spellcheck="false" placeholder="{{ $toyyibpay['key_hint'] ? 'Saved ('.$toyyibpay['key_hint'].'). Leave empty to keep it.' : 'e.g. w5x7srq7-pdpk-0m4y-bpkm-5ijb6pl7c0ah' }}">
                            @error('secret_key', 'toyyibpay') <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <label class="flex items-center justify-between gap-4 rounded-xl bg-card p-3 ring-1 ring-line">
                            <span>
                                <span class="block text-sm font-medium text-ink">Payer pays the bank fee</span>
                                <span class="block text-xs text-muted">ToyyibPay charges about RM1 per FPX payment. On = added to what the payer pays, so the club receives the full amount.</span>
                            </span>
                            <input type="hidden" name="payer_fee" value="0">
                            <input type="checkbox" name="payer_fee" value="1" class="switch" @checked(old('payer_fee', $toyyibpay['payer_fee']))>
                        </label>
                        <label class="flex items-center justify-between gap-4 rounded-xl bg-card p-3 ring-1 ring-line">
                            <span>
                                <span class="block text-sm font-medium text-ink">Real money</span>
                                <span class="block text-xs text-muted">Off = test mode with a dev.toyyibpay.com key. Turn on only with a toyyibpay.com key.</span>
                            </span>
                            <input type="hidden" name="live" value="0">
                            <input type="checkbox" name="live" value="1" class="switch" @checked(old('live', $toyyibpay['on'] && ! $toyyibpay['sandbox']))>
                        </label>
                        <label class="flex items-center justify-between gap-4 rounded-xl bg-card p-3 ring-1 ring-line">
                            <span>
                                <span class="block text-sm font-medium text-ink">Offer DuitNow QR</span>
                                <span class="block text-xs text-muted">Payers can also scan a DuitNow QR with any banking or e-wallet app. Still approved by itself.</span>
                            </span>
                            <input type="hidden" name="duitnow" value="0">
                            <input type="checkbox" name="duitnow" value="1" class="switch" @checked(old('duitnow', $toyyibpay['on'] ? $toyyibpay['duitnow'] : true))>
                        </label>
                        @if ($toyyibpay['on'] && $toyyibpay['qr_refused'])
                            <div class="rounded-xl bg-amber-50 p-3 text-xs text-amber-800">
                                <p class="font-semibold">ToyyibPay refused DuitNow QR, so it was switched off.</p>
                                <p class="mt-1">ToyyibPay replied: <span class="break-all font-mono">{{ $toyyibpay['qr_refused'] }}</span></p>
                                <p class="mt-1">Ask ToyyibPay support to enable DuitNow QR for your account, then switch it on here and press Check &amp; save.</p>
                            </div>
                        @endif
                        <button class="btn-primary w-full sm:w-auto">Check &amp; save</button>
                    </form>

                    <details class="group border-t border-line" @if ($errors->billplz->any() || ($billplz['on'] && ! $toyyibpay['on'])) open @endif>
                        <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-medium text-muted sm:px-5">
                            <x-icon name="chevron-right" class="size-4 transition group-open:rotate-90" /> Have SSM / ROS? Use Billplz instead
                        </summary>
                        <form method="POST" action="{{ route('admin.settings.billplz') }}" class="space-y-4 px-4 pb-5 sm:px-5">
                        @csrf @method('PUT')
                        <ol class="space-y-1.5 text-sm text-muted">
                            <li><b class="text-ink">1.</b> Sign up at <a class="font-medium text-brand-700 underline" href="https://www.billplz-sandbox.com" target="_blank" rel="noopener">billplz-sandbox.com</a> (test) or <a class="font-medium text-brand-700 underline" href="https://www.billplz.com" target="_blank" rel="noopener">billplz.com</a> (real money).</li>
                            <li><b class="text-ink">2.</b> Billing → Collections → create one (e.g. "PRS") and copy its <b class="text-ink">Collection ID</b>.</li>
                            <li><b class="text-ink">3.</b> Settings → Keys &amp; Integration: copy the <b class="text-ink">API Secret Key</b> and <b class="text-ink">X Signature Key</b>.</li>
                        </ol>
                        @if ($billplz['from_server'])
                            <p class="rounded-xl bg-sky-50 px-3 py-2 text-xs text-sky-700">Currently set on the server. Saving here takes over, so you can manage it from this page.</p>
                        @endif
                        <div>
                            <label class="label" for="api_key">API Secret Key</label>
                            <input id="api_key" name="api_key" class="input font-mono" autocomplete="off" spellcheck="false" placeholder="{{ $billplz['key_hint'] ? 'Saved ('.$billplz['key_hint'].'). Leave empty to keep it.' : 'Paste here' }}">
                            @error('api_key', 'billplz') <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label" for="collection_id">Collection ID</label>
                            <input id="collection_id" name="collection_id" class="input font-mono" autocomplete="off" spellcheck="false" value="{{ old('collection_id', $billplz['collection']) }}" placeholder="e.g. inbmmepb" required>
                            @error('collection_id', 'billplz') <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label" for="x_signature">X Signature Key</label>
                            <input id="x_signature" name="x_signature" class="input font-mono" autocomplete="off" spellcheck="false" placeholder="{{ $billplz['on'] ? 'Leave empty to keep the saved one' : 'Paste here' }}">
                            <p class="hint">Turn "X Signature" on in Billplz too.</p>
                        </div>
                        <label class="flex items-center justify-between gap-4 rounded-xl bg-card p-3 ring-1 ring-line">
                            <span>
                                <span class="block text-sm font-medium text-ink">Real money</span>
                                <span class="block text-xs text-muted">Off = test mode with billplz-sandbox.com keys. Turn on only with billplz.com keys.</span>
                            </span>
                            <input type="hidden" name="live" value="0">
                            <input type="checkbox" name="live" value="1" class="switch" @checked(old('live', $billplz['on'] && ! $billplz['sandbox']))>
                        </label>
                        <button class="btn-primary w-full sm:w-auto">Check &amp; save</button>
                    </form>
                    </details>
                </div>
            </div>

            {{-- Telegram --}}
            <div class="card overflow-hidden" x-data="{ open: {{ $errors->telegram->any() ? 'true' : 'false' }} }">
                <div class="flex items-center gap-3 p-4 sm:p-5">
                    <span class="icon-chip bg-sky-50 text-sky-700"><x-icon name="send" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="card-title flex flex-wrap items-center gap-x-2.5">Telegram {!! $status($telegram['on']) !!}</p>
                        <p class="text-xs text-muted">{{ $telegram['bot'] ? 'Bot @'.$telegram['bot'].' sends payment and attendance alerts.' : 'A bot sends payment and attendance alerts to people who link it.' }}</p>
                    </div>
                </div>
                <div class="-mt-1 flex flex-wrap gap-2 pb-4 pl-14 pr-4 sm:-mt-2 sm:pb-5 sm:pl-[3.75rem]">
                    <button type="button" class="btn-secondary btn-sm" @click="open = !open">{{ $telegram['on'] ? 'Change bot' : 'Set up' }}</button>
                    @if ($telegram['on'])
                        <form method="POST" action="{{ route('admin.settings.telegram-test') }}">@csrf <button class="btn-ghost btn-sm">Send me a test</button></form>
                        <form method="POST" action="{{ route('admin.settings.telegram-webhook') }}">@csrf <button class="btn-ghost btn-sm">Reconnect</button></form>
                        @unless ($telegram['from_server'])
                            <form method="POST" action="{{ route('admin.settings.telegram-off') }}" data-confirm="Disconnect the Telegram bot? Nobody will get Telegram alerts.">
                                @csrf @method('DELETE')
                                <button class="btn-ghost btn-sm text-red-600 hover:bg-red-50">Disconnect</button>
                            </form>
                        @endunless
                    @endif
                </div>
                <div x-cloak x-show="open" x-collapse class="border-t border-line bg-surface/50">
                    <form method="POST" action="{{ route('admin.settings.telegram') }}" class="space-y-4 p-4 sm:p-5">
                        @csrf @method('PUT')
                        <ol class="space-y-1.5 text-sm text-muted">
                            <li><b class="text-ink">1.</b> In Telegram, open <a class="font-medium text-brand-700 underline" href="https://t.me/BotFather" target="_blank" rel="noopener">@BotFather</a> and send <span class="font-mono text-ink">/newbot</span>.</li>
                            <li><b class="text-ink">2.</b> Give it a name, then a username ending in <span class="font-mono text-ink">bot</span>.</li>
                            <li><b class="text-ink">3.</b> Copy the token it sends you and paste it below. PRS does the rest.</li>
                        </ol>
                        <div>
                            <label class="label" for="bot_token">Bot token</label>
                            <input id="bot_token" name="bot_token" class="input font-mono" autocomplete="off" spellcheck="false" placeholder="123456789:ABCdefGhIJKlmNoPQRsTUVwxyz" required>
                            @error('bot_token', 'telegram') <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <button class="btn-primary w-full sm:w-auto">Connect bot</button>
                    </form>
                </div>
            </div>

            {{-- Email --}}
            <div class="card overflow-hidden" x-data="{ open: {{ $errors->mail->any() ? 'true' : 'false' }} }">
                <div class="flex items-center gap-3 p-4 sm:p-5">
                    <span class="icon-chip bg-amber-50 text-amber-700"><x-icon name="lock" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="card-title flex flex-wrap items-center gap-x-2.5">Email for "Forgot password" {!! $status($mail['on'], 'On', 'Off') !!}</p>
                        <p class="text-xs text-muted">{{ $mail['on'] ? 'Sent from '.$mail['address'].'.' : 'Optional. Without it, you reset passwords from Members.' }}</p>
                    </div>
                </div>
                <div class="-mt-1 flex flex-wrap gap-2 pb-4 pl-14 pr-4 sm:-mt-2 sm:pb-5 sm:pl-[3.75rem]">
                    <button type="button" class="btn-secondary btn-sm" @click="open = !open">{{ $mail['on'] ? 'Change' : 'Set up' }}</button>
                    @if ($mail['on'] && ! $mail['from_server'])
                        <form method="POST" action="{{ route('admin.settings.mail-off') }}" data-confirm="Turn off email?">
                            @csrf @method('DELETE')
                            <button class="btn-ghost btn-sm text-red-600 hover:bg-red-50">Turn off</button>
                        </form>
                    @endif
                </div>
                <div x-cloak x-show="open" x-collapse class="border-t border-line bg-surface/50">
                    <form method="POST" action="{{ route('admin.settings.mail') }}" class="space-y-4 p-4 sm:p-5">
                        @csrf @method('PUT')
                        <ol class="space-y-1.5 text-sm text-muted">
                            <li><b class="text-ink">1.</b> Use a Gmail account with 2-Step Verification on.</li>
                            <li><b class="text-ink">2.</b> Open <a class="font-medium text-brand-700 underline" href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">Google App Passwords</a>, create one called "PRS".</li>
                            <li><b class="text-ink">3.</b> Paste the 16-letter password below. PRS sends you a test email.</li>
                        </ol>
                        <div>
                            <label class="label" for="address">Gmail address</label>
                            <input id="address" name="address" type="email" class="input" value="{{ old('address', $mail['address']) }}" placeholder="prs.kvbp@gmail.com" required>
                            @error('address', 'mail') <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label" for="app_password">App password</label>
                            <input id="app_password" name="app_password" class="input font-mono" autocomplete="off" spellcheck="false" placeholder="abcd efgh ijkl mnop" required>
                            @error('app_password', 'mail') <p class="error">{{ $message }}</p> @enderror
                        </div>
                        <button class="btn-primary w-full sm:w-auto">Test &amp; save</button>
                    </form>
                </div>
            </div>

            {{-- Phone notifications --}}
            <div class="card flex flex-wrap items-center gap-3 p-4 sm:p-5">
                <span class="icon-chip bg-brand-50 text-brand-700"><x-icon name="bell" /></span>
                <div class="min-w-0 flex-1">
                    <p class="card-title flex flex-wrap items-center gap-x-2.5">Phone notifications {!! $status(true) !!}</p>
                    <p class="text-xs text-muted">Pop-up alerts on phones that installed PRS.</p>
                </div>
                @if ($push['on'])
                @else
                    <form method="POST" action="{{ route('admin.settings.push') }}">@csrf <button class="btn-primary btn-sm">Turn on</button></form>
                @endif
            </div>

            {{-- Auto-check --}}
            <div class="card overflow-hidden" x-data="{ open: false, copied: false }">
                <div class="flex items-center gap-3 p-4 sm:p-5">
                    <span class="icon-chip bg-surface text-muted"><x-icon name="clock" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="card-title">Auto-check while phones sleep</p>
                        <p class="text-xs text-muted">Optional. Keeps ponteng checks running when every phone is locked.</p>
                    </div>
                    <button type="button" class="btn-secondary btn-sm" @click="open = !open">How</button>
                </div>
                <div x-cloak x-show="open" x-collapse class="space-y-3 border-t border-line bg-surface/50 p-4 sm:p-5">
                    <p class="text-sm text-muted">At <a class="font-medium text-brand-700 underline" href="https://cron-job.org" target="_blank" rel="noopener">cron-job.org</a> (free): Create cronjob → paste this link → every 2 minutes, 7 AM – 11 PM.</p>
                    <div class="flex items-stretch gap-2">
                        <input class="input min-w-0 flex-1 font-mono text-xs" value="{{ $cronUrl }}" readonly x-ref="cron" @focus="$el.select()">
                        <button type="button" class="btn-secondary shrink-0" @click="navigator.clipboard?.writeText($refs.cron.value); copied = true; setTimeout(() => copied = false, 1500)">
                            <span x-text="copied ? 'Copied!' : 'Copy'"></span>
                        </button>
                    </div>
                    <form method="POST" action="{{ route('admin.settings.cron') }}" data-confirm="Make a new link? The old one stops working.">
                        @csrf <button class="btn-ghost btn-sm">Make a new link</button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Basics: the four everyday choices --}}
        <form x-show="tab === 'general'" x-cloak method="POST" action="{{ route('admin.settings.update') }}" class="card divide-y divide-line">
            @csrf @method('PUT')
            @foreach ($settings->filter(fn ($s) => $s['simple'] ?? false) as $key => $s)
                @php($field = str_replace('.', '__', $key))
                @if ($s['type'] === 'bool')
                    <label class="flex items-center justify-between gap-4 p-4 sm:px-5">
                        <span class="text-sm font-medium text-ink">{{ $s['label'] }}</span>
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input type="checkbox" name="{{ $field }}" value="1" class="switch" @checked($s['current'])>
                    </label>
                @else
                    <div class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <label class="text-sm font-medium text-ink" for="{{ $field }}">{{ $s['label'] }}</label>
                        <div class="flex items-center gap-2">
                            <input id="{{ $field }}" name="{{ $field }}" type="number" min="1" inputmode="numeric" class="input w-28 text-right" value="{{ $s['current'] }}" required>
                            <span class="w-16 text-sm text-muted">{{ $s['unit'] ?? '' }}</span>
                        </div>
                    </div>
                @endif
            @endforeach
            <div class="p-4 sm:px-5"><button class="btn-primary w-full sm:w-auto">Save</button></div>
        </form>

        {{-- Advanced: rarely needed --}}
        {{-- Maintenance: close one part (or everything) with when it's back and what to do meanwhile --}}
        <div x-show="tab === 'maintenance'" x-cloak class="space-y-3">
            <p class="muted px-1">Close a part of PRS while you fix or change it. People who open it see when it should be back and what to do meanwhile. You (admins) can still open it, with a notice.</p>
            @foreach (\App\Support\Maintenance::AREAS as $key => $areaInfo)
                @php($cur = $maintenance[$key] ?? null)
                <form method="POST" action="{{ route('admin.settings.maintenance', $key) }}" class="card" x-data="{ on: @js((bool) $cur) }">
                    @csrf @method('PUT')
                    <label class="flex items-center justify-between gap-4 p-4">
                        <span class="min-w-0">
                            <span class="block text-[15px] font-semibold text-ink">{{ $areaInfo['label'] }}</span>
                            <span class="block text-xs {{ $cur ? 'font-semibold text-amber-700' : 'text-muted' }}">{{ $cur ? 'Closed for maintenance' : 'Open' }}{{ $key === 'everything' ? ' · everyone except admins' : '' }}</span>
                        </span>
                        <input type="hidden" name="on" value="0">
                        <input type="checkbox" name="on" value="1" class="switch" x-model="on">
                    </label>
                    <div x-show="on" x-collapse x-cloak>
                        <div class="space-y-3 border-t border-line p-4">
                            <div>
                                <label class="label" for="until-{{ $key }}">Expected back (optional)</label>
                                <input id="until-{{ $key }}" name="until" type="datetime-local" class="input" value="{{ $cur['until'] ?? '' ? str_replace(' ', 'T', $cur['until']) : '' }}">
                            </div>
                            <div>
                                <label class="label" for="message-{{ $key }}">What's happening (optional)</label>
                                <input id="message-{{ $key }}" name="message" class="input" maxlength="300" value="{{ $cur['message'] ?? '' }}" placeholder="Adding the new shirt sizes">
                            </div>
                            <div>
                                <label class="label" for="alt-{{ $key }}">If someone needs it now</label>
                                <textarea id="alt-{{ $key }}" name="alternative" rows="3" class="input" maxlength="600" placeholder="Pay the treasurer in cash and keep your receipt. It will be recorded once Payments is back.">{{ $cur['alternative'] ?? '' }}</textarea>
                            </div>
                        </div>
                    </div>
                    <div class="flex justify-end border-t border-line px-4 py-3" x-show="on || @js((bool) $cur)" x-cloak>
                        <button class="btn-sm" :class="on ? 'btn-primary' : 'btn-secondary'" x-text="on ? '{{ $cur ? 'Save changes' : 'Close for maintenance' }}' : 'Reopen now'">Save</button>
                    </div>
                </form>
            @endforeach
        </div>

        <div x-show="tab === 'advanced'" x-cloak class="space-y-4">
            <p class="text-sm text-muted">You normally don't need to change these.</p>
            <form method="POST" action="{{ route('admin.settings.update') }}" class="card divide-y divide-line">
                @csrf @method('PUT')
                <p class="card-title p-4 sm:px-5">Attendance &amp; reminders</p>
                @foreach ($settings->reject(fn ($s) => $s['simple'] ?? false) as $key => $s)
                    @php($field = str_replace('.', '__', $key))
                    <div class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <label class="text-sm text-ink" for="{{ $field }}">{{ $s['label'] }}</label>
                        <div class="flex items-center gap-2">
                            <input id="{{ $field }}" name="{{ $field }}" type="number" min="1" inputmode="numeric" class="input w-28 text-right" value="{{ $s['current'] }}" required>
                            <span class="w-16 text-sm text-muted">{{ $s['unit'] ?? '' }}</span>
                        </div>
                    </div>
                @endforeach
                <div class="p-4 sm:px-5"><button class="btn-primary w-full sm:w-auto">Save</button></div>
            </form>

            <form method="POST" action="{{ route('admin.settings.notifications') }}" class="card divide-y divide-line">
                @csrf @method('PUT')
                <div class="p-4 sm:px-5">
                    <p class="card-title">Where alerts are sent</p>
                    <p class="text-xs text-muted">Each person can still mute Telegram topics for themselves on the Telegram page.</p>
                </div>
                @foreach ($events as $event => $def)
                    <div class="p-4 sm:px-5">
                        <p class="text-sm font-medium text-ink">{{ $def['label'] }}</p>
                        <p class="text-xs text-muted">To: {{ $def['audience'] }}</p>
                        <div class="mt-2.5 flex flex-wrap gap-2">
                            @foreach ($channels as $channel => $label)
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-full border border-line bg-card px-3 py-1.5 text-xs font-medium text-ink transition has-[:checked]:border-primary has-[:checked]:bg-brand-50 has-[:checked]:text-brand-900 active:scale-95">
                                    <input type="checkbox" class="checkbox size-4" name="channels[{{ $event }}][{{ $channel }}]" value="1" @checked($matrix[$event][$channel] ?? in_array($channel, $def['defaults'], true))>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                <div class="p-4 sm:px-5"><button class="btn-primary w-full sm:w-auto">Save</button></div>
            </form>
        </div>
    </div>
</x-layouts.app>
