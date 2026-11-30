<x-layouts.app title="Settings">
    <x-page-header title="System settings" />

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            @php
                $sections = [
                    'Accounts & login' => ['auth.', 'registration.'],
                    'Attendance rules' => ['attendance.'],
                    'Payments' => ['payments.'],
                ];
            @endphp
            <form method="POST" action="{{ route('admin.settings.update') }}" class="card divide-y divide-line">
                @csrf @method('PUT')
                @foreach ($sections as $title => $prefixes)
                    <div class="card-body space-y-3">
                        <p class="card-title">{{ $title }}</p>
                        @foreach ($settings as $key => $s)
                            @continue(! \Illuminate\Support\Str::startsWith($key, $prefixes))
                            @php($field = str_replace('.', '__', $key))
                            @if ($s['type'] === 'bool')
                                <label class="flex items-start gap-3 text-sm">
                                    <input type="hidden" name="{{ $field }}" value="0">
                                    <input type="checkbox" name="{{ $field }}" value="1" class="checkbox mt-0.5" @checked($s['current'])>
                                    <span>{{ $s['label'] }}</span>
                                </label>
                            @else
                                <div class="flex items-center justify-between gap-4">
                                    <label class="text-sm text-ink" for="{{ $field }}">{{ $s['label'] }}</label>
                                    <input id="{{ $field }}" name="{{ $field }}" type="number" min="1" class="input w-24 shrink-0 text-right" value="{{ $s['current'] }}" required>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
                <div class="card-body"><button class="btn-primary">Save settings</button></div>
            </form>

            <form method="POST" action="{{ route('admin.settings.notifications') }}" class="card">
                @csrf @method('PUT')
                <div class="border-b border-line px-5 py-3">
                    <p class="card-title">Notification channels</p>
                    <p class="text-xs text-muted">Choose how each event is delivered. Telegram only reaches people with Telegram permission who connected their account.</p>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Event</th>@foreach ($channels as $label) <th class="text-center">{{ $label }}</th> @endforeach</tr></thead>
                        <tbody>
                            @foreach ($events as $event => $def)
                                <tr>
                                    <td><p class="text-sm text-ink">{{ $def['label'] }}</p><p class="text-xs text-muted">{{ $def['audience'] }}</p></td>
                                    @foreach ($channels as $channel => $label)
                                        <td class="text-center"><input type="checkbox" class="checkbox" name="channels[{{ $event }}][{{ $channel }}]" value="1" @checked($matrix[$event][$channel] ?? in_array($channel, $def['defaults'], true))></td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-line p-4"><button class="btn-primary">Save channels</button></div>
            </form>
        </div>

        <div class="space-y-5">
            <div class="card card-body space-y-3">
                <p class="card-title">Integrations</p>
                @php($row = fn ($ok, $label, $hint) => ['ok' => $ok, 'label' => $label, 'hint' => $hint])
                @foreach ([
                    $row($integrations['telegram'], 'Telegram bot', $integrations['telegram_bot'] ? '@'.$integrations['telegram_bot'] : 'Set TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_USERNAME'),
                    $row($integrations['telegram_secret'], 'Telegram webhook secret', 'TELEGRAM_WEBHOOK_SECRET'),
                    $row($integrations['push'], 'Phone push notifications', 'VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY'),
                    $row($integrations['cron'], 'Cron token', 'CRON_TOKEN'),
                    $row($integrations['mail'], 'Email (password reset)', 'MAIL_MAILER and SMTP settings'),
                    $row($integrations['billplz'], 'Online payment (Billplz)'.($integrations['billplz'] && $integrations['billplz_sandbox'] ? ' — test mode' : ''), 'BILLPLZ_API_KEY, BILLPLZ_COLLECTION_ID, BILLPLZ_X_SIGNATURE'),
                ] as $item)
                    <div class="flex items-start gap-2 text-sm">
                        <span class="mt-0.5 size-2.5 shrink-0 rounded-full {{ $item['ok'] ? 'bg-emerald-500' : 'bg-amber-400' }}"></span>
                        <div><p class="text-ink">{{ $item['label'] }}</p><p class="text-xs text-muted">{{ $item['ok'] ? 'Configured' : $item['hint'] }}</p></div>
                    </div>
                @endforeach
            </div>

            <div class="card card-body space-y-3 text-sm">
                <p class="card-title">Telegram webhook</p>
                <p class="text-xs text-muted">Register once after deploying (needs public HTTPS):</p>
                <p class="break-all rounded-md bg-surface p-2 font-mono text-[11px]">{{ $integrations['webhook_url'] }}</p>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.settings.telegram-webhook') }}">@csrf <button class="btn-secondary btn-sm">Register webhook</button></form>
                    <form method="POST" action="{{ route('admin.settings.telegram-test') }}">@csrf <button class="btn-ghost btn-sm">Send test to me</button></form>
                </div>
            </div>

            <div class="card card-body space-y-2 text-sm">
                <p class="card-title">External cron</p>
                <p class="text-xs text-muted">Call this every 1–2 minutes during program hours (cron-job.org) with header <span class="font-mono">X-Cron-Token</span> or <span class="font-mono">?token=</span>:</p>
                <p class="break-all rounded-md bg-surface p-2 font-mono text-[11px]">{{ $integrations['cron_url'] }}</p>
            </div>
        </div>
    </div>
</x-layouts.app>
