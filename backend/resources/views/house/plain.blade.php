{{--
    What a page of the server's own is set in: the privacy policy, and what is said when something went wrong. It stands in the
    page, because neither may wait for the files of the application: the one is read by somebody without it, and the other may be
    shown because it is not there. The colours and sizes are those of `resources/css/tokens.css`, which `plain.test.mjs` holds
    beside each other. The letters come with the build, and where there is none the ones of the device are taken.
--}}
@php
    $letters = rescue(fn () => [
    'U+20, U+60C-6FF, U+FB50-FEFC' => Vite::asset('resources/fonts/alexandria/arabic.woff2'),
    'U+20-7E, U+A0-FF, U+2010-2026' => Vite::asset('resources/fonts/alexandria/latin.woff2'),
], [], false);
@endphp
<style>
    @foreach (array_filter($letters) as $range => $file)
    @font-face { font-family: 'Alexandria'; font-weight: 100 900; font-display: swap; src: url('{{ $file }}') format('woff2'); unicode-range: {{ $range }}; }
    @endforeach
    :root {
        color-scheme: dark light;
        --page: #0e0e0d; --tile: #1c1c1a; --up: #2a2a27; --line: #34332f; --edge: #77756b;
        --text: #f3f1e8; --text-2: #bdbbb0; --text-3: #9a988d;
        --signal: #dce17c; --on-signal: #1b1c0d; --signal-ink: #dce17c;
    }
    @media (prefers-color-scheme: light) {
        :root {
            --page: #e4e0d6; --tile: #f4f1ea; --up: #e4dfd4; --line: #d3ccbd; --edge: #7f7a68;
            --text: #191916; --text-2: #4d4b43; --text-3: #605d53;
            --signal: #d6dd63; --on-signal: #1b1c0d; --signal-ink: #5f6712;
        }
        /* The tile of the house keeps its graphite in the light. */
        .house { --tile: #1c1c1a; --text: #f3f1e8; --text-2: #bdbbb0; --text-3: #9a988d; }
    }
    * { box-sizing: border-box; }
    body {
        margin: 0;
        background: var(--page);
        color: var(--text);
        font: 400 15px/1.6 'Alexandria', 'IBM Plex Sans Arabic', system-ui, sans-serif;
        -webkit-text-size-adjust: 100%;
    }
    h1, h2, p, ul, ol { margin: 0; }
    a { color: inherit; text-decoration-thickness: 1px; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
    a:hover { text-decoration-color: currentColor; }
    :focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 3px; border-radius: 4px; }
    .house { display: flex; align-items: center; gap: 16px; padding: 16px 24px; border-radius: 26px; background: var(--tile); color: var(--text); }
    .house svg { flex: none; height: 30px; width: auto; }
    .house p { font-size: 17px; line-height: 1.35; }
    @media print { .house { padding: 0; background: none; color: inherit; } }
</style>
