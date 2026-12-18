@php
    $whole = $area['key'] === 'everything';
    $until = $area['until'];
    $title = $whole ? 'PRS is under maintenance' : $area['label'].' is under maintenance';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Maintenance · PRS Management System</title>
    <link rel="icon" type="image/png" href="/icons/favicon-64.png?v=2">
    <script>try { document.documentElement.classList.toggle('dark', localStorage.getItem('prs.theme') === 'dark'); } catch (e) {}</script>
    <style>
        @font-face { font-family: 'Figtree'; font-weight: 300 900; font-display: swap; src: url('/fonts/figtree.woff2') format('woff2'); }
        :root { --bg: #f5f4f9; --card: #fff; --ink: #1a1726; --muted: #625e73; --line: #e7e5ef; --brand: #5418c2; --soft: #ece6fd; --soft-ink: #2e0a7a; }
        .dark { --bg: #0f0d16; --card: #1a1724; --ink: #f1effa; --muted: #a29db3; --line: #2a2635; --brand: #8900f2; --soft: #2a2140; --soft-ink: #e3ccff; color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; min-height: 100dvh; display: grid; place-items: center; padding: 24px 16px; background: var(--bg); color: var(--ink);
            font-family: 'Figtree', system-ui, 'Segoe UI', Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
        .box { width: 100%; max-width: 26rem; }
        .card { background: var(--card); border-radius: 18px; padding: 24px 20px; box-shadow: 0 0 0 1px var(--line); }
        .logo { height: 64px; width: auto; display: block; margin: 0 auto 16px; }
        h1 { margin: 0 0 6px; font-size: 1.45rem; font-weight: 600; letter-spacing: -0.02em; text-align: center; text-wrap: balance; }
        .lead { margin: 0; color: var(--muted); font-size: 0.95rem; line-height: 1.5; text-align: center; }
        .eta { margin: 18px 0 0; padding: 14px 16px; border-radius: 14px; background: var(--soft); color: var(--soft-ink); }
        .eta small { display: block; font-size: 0.8rem; opacity: .85; }
        .eta strong { display: block; margin-top: 2px; font-size: 1.15rem; font-weight: 600; font-variant-numeric: tabular-nums; }
        .alt { margin: 12px 0 0; padding: 14px 16px; border-radius: 14px; box-shadow: inset 0 0 0 1px var(--line); }
        .alt p { margin: 0; }
        .alt .label { font-weight: 600; font-size: 0.95rem; }
        .alt .text { margin-top: 4px; color: var(--muted); font-size: 0.92rem; line-height: 1.5; white-space: pre-line; overflow-wrap: anywhere; }
        .actions { display: grid; gap: 8px; margin-top: 16px; }
        .btn { display: flex; align-items: center; justify-content: center; min-height: 46px; border-radius: 12px; border: 0; font: inherit; font-weight: 600; font-size: 0.95rem; text-decoration: none; cursor: pointer; transition: transform 160ms cubic-bezier(0.23,1,0.32,1); }
        .btn:active { transform: scale(0.97); }
        .primary { background: var(--brand); color: #fff; }
        .secondary { background: var(--soft); color: var(--soft-ink); }
        .note { margin: 14px 4px 0; text-align: center; color: var(--muted); font-size: 0.8rem; }
    </style>
</head>
<body>
    <main class="box">
        <div class="card">
            <img class="logo" src="/icons/prs-crest.png" alt="PRS" width="133" height="160">
            <h1>{{ $title }}</h1>
            <p class="lead">{{ $area['message'] ?: 'We are improving this part of PRS. Everything you saved before is safe.' }}</p>

            <div class="eta">
                @if ($until && $until->isFuture())
                    <small>Expected back</small>
                    <strong>{{ $until->isToday() ? 'Today' : ($until->isTomorrow() ? 'Tomorrow' : $until->format('l, j M')) }}, {{ $until->format('g:i A') }}</strong>
                    <small>About {{ $until->diffForHumans(['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }} from now</small>
                @elseif ($until)
                    <small>Expected back</small>
                    <strong>Any moment now</strong>
                    <small>It should have been ready at {{ $until->format('g:i A') }}. This page checks again by itself.</small>
                @else
                    <small>Expected back</small>
                    <strong>As soon as it's ready</strong>
                    <small>This page checks again by itself.</small>
                @endif
            </div>

            <div class="alt">
                <p class="label">Need it right now?</p>
                <p class="text">{{ $area['alternative'] ?: 'Contact a teacher or the PRS committee and they will help you.' }}</p>
            </div>

            <div class="actions">
                <button type="button" class="btn primary" onclick="location.reload()">Try again</button>
                @unless ($whole)
                    <a class="btn secondary" href="{{ url('/dashboard') }}">Back to dashboard</a>
                @endunless
            </div>
        </div>
        <p class="note">PRS Management System</p>
    </main>
    <script>
        // Reopen the page by itself once it's back: check every minute, and right when the expected time passes.
        (function () {
            var check = function () {
                if (!navigator.onLine) return;
                fetch(location.href, { method: 'HEAD', cache: 'no-store', credentials: 'same-origin' })
                    .then(function (r) { if (r.status !== 503) location.reload(); })
                    .catch(function () {});
            };
            setInterval(check, 60000);
            @if ($until && $until->isFuture() && now()->diffInSeconds($until) < 86400)
                setTimeout(check, {{ (int) now()->diffInMilliseconds($until) + 5000 }});
            @endif
        })();
    </script>
</body>
</html>
