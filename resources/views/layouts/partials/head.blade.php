<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#35145C">
<script>
    // Apply the saved theme before the page paints (no white flash in dark mode).
    (function () {
        try {
            var choice = localStorage.getItem('prs.theme') || 'system';
            var dark = choice === 'dark' || (choice === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        } catch (e) {}
    })();
</script>
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="PRS">
<title>{{ isset($title) ? $title.' · ' : '' }}PRS Management System</title>
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" type="image/png" href="/icons/favicon-64.png">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
@vite(['resources/css/app.css', 'resources/js/app.js'])
