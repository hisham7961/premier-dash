<!DOCTYPE html>
{{-- For somebody who holds a link and has no session here. See OutsidePageController. --}}
<html lang="{{ $boot['locale'] }}" dir="{{ $boot['locale'] === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    {{-- In the page as well as in a header: a server in front of this one adds a header of its own
         after ours, and what the page says outranks both. --}}
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <title>{{ $boot['appName'] }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Inter:wght@400;450;500;600;700&display=swap">

    @vite(['resources/css/app.css', 'resources/js/outside/index.js'])
</head>
<body>
    <div id="app" data-boot="{{ json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"></div>
    <noscript>
        <p style="font-family: system-ui; padding: 2rem">
            This page needs JavaScript. / تحتاج هذه الصفحة إلى تفعيل الجافاسكربت.
        </p>
    </noscript>
</body>
</html>
