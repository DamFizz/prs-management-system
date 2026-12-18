<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#f5f4f9">
<script>
    // Apply the saved theme before the page paints.
    (function () {
        try {
            // White by default; dark only when someone chose it.
            document.documentElement.classList.toggle('dark', localStorage.getItem('prs.theme') === 'dark');
        } catch (e) {}
        // Slow or low-memory phones (or Data Saver): plain bars instead of glass, fewer animations.
        var n = navigator, c = n.connection || {};
        if ((n.deviceMemory && n.deviceMemory <= 3) || (n.hardwareConcurrency && n.hardwareConcurrency <= 4) || c.saveData) {
            document.documentElement.classList.add('lite');
        }
    })();
</script>
{{-- Pages start loading the moment a finger touches a link (Chrome/Edge/Android), so moving around feels instant. --}}
<script type="speculationrules">
{"prefetch": [{"where": {"and": [{"href_matches": "/*"}, {"not": {"href_matches": "/logout"}}, {"not": {"href_matches": "/*export*"}}, {"not": {"href_matches": "/*download*"}}, {"not": {"href_matches": "/*/receipt"}}, {"not": {"selector_matches": "[target=_blank], [download], [rel~=nofollow]"}}]}, "eagerness": "moderate"}]}
</script>
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="PRS">
<title>{{ isset($title) ? $title.' · ' : '' }}PRS Management System</title>
<link rel="preload" href="/fonts/figtree.woff2" as="font" type="font/woff2" crossorigin>
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" type="image/png" href="/icons/favicon-64.png?v=2">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png?v=2">
@vite(['resources/css/app.css', 'resources/js/app.js'])
