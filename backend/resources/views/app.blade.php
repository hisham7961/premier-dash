<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar', 'fa', 'he']) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <title>{{ config('premier.app_name', 'Premier Dashboard') }}</title>

    {{-- The letters are served with the product. The two scripts are asked for early, so that the first page and the first chart are written in them. --}}
    @foreach (['arabic', 'latin'] as $script)
    <link rel="preload" as="font" type="font/woff2" href="{{ Vite::asset("resources/fonts/alexandria/{$script}.woff2") }}" crossorigin>
    @endforeach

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
