<!doctype html>
{{--
    A standalone page, not part of the single-page application: an app-store reviewer
    has no account here and should not need JavaScript, a bundle or a network round
    trip to read the policy. Everything it needs is in this file.
--}}
<html lang="{{ $language }}" dir="{{ $direction }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- In Arabic it is called as the paper beneath calls it. --}}
    @php($called = $language === 'ar' ? 'لوحة بريمير' : config('premier.app_name', 'Premier Dashboard'))
    <title>{{ $title }}{{ $language === 'ar' ? '،' : ',' }} {{ $called }}</title>
    <meta name="robots" content="noindex">
    <style>
        :root {
            color-scheme: light dark;
            --page: #ffffff;
            --ink: #111827;
            --muted: #4b5563;
            --rule: #e5e7eb;
            --quote: #f8fafc;
            --mark: #1e1b4b;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --page: #0b1120;
                --ink: #e5e7eb;
                --muted: #9ca3af;
                --rule: #1f2937;
                --quote: #111827;
                --mark: #c7d2fe;
            }
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: var(--page);
            color: var(--ink);
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            font-size: 16px;
            line-height: {{ $language === 'ar' ? '1.9' : '1.65' }};
            -webkit-text-size-adjust: 100%;
        }
        main {
            max-width: 40rem;
            margin-inline: auto;
            padding: 48px 24px 96px;
        }
        header {
            display: flex;
            align-items: center;
            gap: 10px;
            padding-block-end: 28px;
            margin-block-end: 28px;
            border-block-end: 1px solid var(--rule);
        }
        header svg { flex: none; }
        header span { font-weight: 700; letter-spacing: -0.01em; }
        h1 { font-size: 1.75rem; line-height: 1.25; margin: 0 0 4px; letter-spacing: -0.02em; }
        h2 {
            font-size: 1.0625rem;
            margin: 40px 0 8px;
            padding-block-start: 20px;
            border-block-start: 1px solid var(--rule);
        }
        h1 + p { color: var(--muted); margin-block-start: 0; }
        ul, ol { padding-inline-start: 1.35em; }
        li { margin-block: 6px; }
        hr { border: 0; border-block-start: 1px solid var(--rule); margin-block: 40px; }
        code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.9em;
            direction: ltr;
            unicode-bidi: isolate;
        }
        blockquote {
            margin: 16px 0;
            padding: 14px 18px;
            background: var(--quote);
            border-inline-start: 3px solid var(--rule);
        }
        blockquote p { margin: 0; }
        blockquote p + p { margin-block-start: 10px; }
        a { color: inherit; text-underline-offset: 3px; }
        a:focus-visible { outline: 2px solid currentColor; outline-offset: 3px; border-radius: 2px; }
    </style>
</head>
<body>
    <main>
        <header>
            {{-- The same mark the apps carry, drawn from the geometry in tools/icons. --}}
            <svg width="26" height="26" viewBox="0 0 1000 1000" fill="var(--mark)" aria-hidden="true">
                <path d="M300 250H400V780H300Z
                         M300 415A165 165 0 1 1 630 415A165 165 0 1 1 300 415Z
                         M400 415A65 65 0 1 0 530 415A65 65 0 1 0 400 415Z"/>
            </svg>
            <span>{{ $called }}</span>
        </header>
        {!! $body !!}
    </main>
</body>
</html>
