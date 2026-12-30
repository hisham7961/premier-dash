<!doctype html>
{{--
    What the server says itself when it cannot give the page that was asked for: whether it is the reader or the house, and what to
    do now. Whose language it is nobody knows here, so it stands in both, the Arabic first. It needs nothing of the application,
    which may be what is not there, and no reason of the program is told.
--}}
@php
    $code ??= isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500;
    $again ??= false;
@endphp
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="dark light">
    <title>{{ $arabic[0] }}، لوحة بريمير</title>
    @include('house.plain')
    <style>
        .page { display: grid; grid-template-rows: auto 1fr; gap: 8px; min-height: 100vh; min-height: 100dvh; padding: 8px; }
        main { display: grid; align-content: center; gap: 48px; padding: 48px 24px; border-radius: 26px; background: var(--tile); }
        .said { display: grid; justify-items: start; gap: 8px; max-width: 34rem; }
        .said h1, .said h2 { font-weight: 600; line-height: 1.35; }
        .said h1 { font-size: 30px; font-weight: 700; }
        .said h2 { font-size: 21px; }
        .said p { color: var(--text-2); }
        .said a { display: inline-flex; align-items: center; min-height: 44px; margin-block-start: 8px; }
        .said .act { min-height: 52px; padding-inline: 32px; border-radius: 999px; background: var(--signal); color: var(--on-signal); font-weight: 500; text-decoration: none; }
        .house > .current { display: none; }
        .code { color: var(--text-3); font-size: 12px; direction: ltr; }
        @media (min-width: 900px) {
            .page { grid-template: minmax(0, 1fr) / minmax(0, 7fr) minmax(440px, 5fr); padding: 16px; }
            .house { position: relative; align-items: flex-start; overflow: hidden; padding: clamp(32px, 4vw, 64px); }
            .house > svg { display: none; }
            .house > .current { position: absolute; inset: 0; display: block; width: 100%; height: 100%; }
            .house p { position: relative; font-size: 21px; font-weight: 600; }
            main { padding: 48px; }
        }
    </style>
</head>
<body>
    <div class="page">
        <header class="house">@include('house.mark')@include('house.current')<p>لوحة بريمير</p></header>
        <main>
            <section class="said">
                <h1>{{ $arabic[0] }}</h1>
                <p>{{ $arabic[1] }}</p>
                <a class="act" href="{{ $again ? '' : '/' }}">{{ $again ? 'إعادة المحاولة' : 'إلى الصفحة الأولى' }}</a>
            </section>
            <section class="said" lang="en" dir="ltr">
                <h2>{{ $english[0] }}</h2>
                <p>{{ $english[1] }}</p>
                <a href="{{ $again ? '' : '/' }}">{{ $again ? 'Try again' : 'Go to the first page' }}</a>
            </section>
            <p class="code">{{ $code }}</p>
        </main>
    </div>
</body>
</html>
