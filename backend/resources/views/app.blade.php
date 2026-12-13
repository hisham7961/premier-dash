<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar', 'fa', 'he']) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <title>{{ config('premier.app_name', 'Premier Dashboard') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Inter:wght@400;450;500;600;700&family=JetBrains+Mono:wght@500&display=swap">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    {{-- The boot payload rides on the element rather than in an inline script: the content
         security policy admits first-party scripts only, and resources/js/boot.js reads it. --}}
    <div id="app" data-boot="{{ json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"></div>
    <noscript>
        <p style="font-family: system-ui; padding: 2rem">
            This dashboard needs JavaScript. / تحتاج هذه اللوحة إلى تفعيل الجافاسكربت.
        </p>
    </noscript>
</body>
</html>
