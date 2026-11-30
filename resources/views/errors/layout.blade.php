<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') · PRS Management System</title>
    <link rel="icon" type="image/png" href="/icons/favicon-64.png">
    <style>
        body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f5f5f7;color:#1d1530;font-family:Inter,ui-sans-serif,system-ui,sans-serif}
        .box{max-width:26rem;padding:2rem;text-align:center}
        .code{font-size:.8rem;font-weight:600;letter-spacing:.15em;color:#b34c91}
        h1{margin:.4rem 0 .6rem;font-size:1.5rem;color:#35145c}
        p{color:#6b6578;font-size:.95rem;line-height:1.5}
        @media (prefers-color-scheme: dark){body{background:#0e0a14;color:#ece8f3}h1{color:#dcc9f2}p{color:#a39bb2}a{background:#8a57c9!important}}
        a{display:inline-block;margin-top:1.2rem;padding:.6rem 1.1rem;border-radius:.5rem;background:#35145c;color:#fff;text-decoration:none;font-size:.9rem}
    </style>
</head>
<body>
    <div class="box">
        <div class="code">ERROR @yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a href="{{ url('/dashboard') }}">Back to dashboard</a>
    </div>
</body>
</html>
