<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('code') · PRS Management System</title>
    <link rel="icon" type="image/png" href="/icons/favicon-64.png">
    <script>try { document.documentElement.classList.toggle('dark', localStorage.getItem('prs.theme') === 'dark'); } catch (e) {}</script>
    <style>
        @font-face { font-family: 'Figtree'; font-weight: 300 900; font-display: swap; src: url('/fonts/figtree.woff2') format('woff2'); }
        :root { --bg: #f5f4f9; --card: #fff; --ink: #1a1726; --muted: #625e73; --brand: #5418c2; --tint: #ece6fd; }
        .dark { --bg: #0f0d16; --card: #1a1724; --ink: #f1effa; --muted: #a29db3; --brand: #8900f2; --tint: #2a2140; color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; min-height: 100dvh; display: grid; place-items: center; padding: 24px 16px; background: var(--bg); color: var(--ink);
            font-family: 'Figtree', system-ui, 'Segoe UI', Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
        .box { width: 100%; max-width: 24rem; padding: 2rem 1.5rem; text-align: center; background: var(--card); border-radius: 26px;
            box-shadow: 0 1px 2px rgb(0 0 0 / .03), 0 10px 30px -12px rgb(0 0 0 / .15); }
        .logo { width: auto; height: 72px; display: block; margin: 0 auto 1rem; }
        .code { display: inline-block; font-size: .72rem; font-weight: 700; letter-spacing: .12em; color: var(--brand); background: var(--tint); padding: .25rem .6rem; border-radius: 999px; }
        h1 { margin: .7rem 0 .4rem; font-size: 1.55rem; font-weight: 700; letter-spacing: -.02em; }
        p { margin: 0; color: var(--muted); font-size: .95rem; line-height: 1.5; }
        a { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; margin-top: 1.4rem; padding: 0 1.4rem; border-radius: 999px;
            background: var(--brand); color: #fff; text-decoration: none; font-size: .95rem; font-weight: 600; }
        a:active { transform: scale(.96); opacity: .85; }
    </style>
</head>
<body>
    <div class="box">
        <img class="logo" src="/icons/prs-crest.png" alt="">
        <span class="code">ERROR @yield('code')</span>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a href="{{ url('/dashboard') }}">Back to dashboard</a>
    </div>
</body>
</html>
