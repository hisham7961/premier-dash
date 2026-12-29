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
        --page: #000000; --tile: #1a1b1e; --up: #28292e; --line: #303238; --edge: #7d7f89;
        --text: #ffffff; --text-2: #c6c8cf; --text-3: #9c9ea8;
        --signal: #d2fb28; --on-signal: #0d1000; --signal-ink: #d2fb28;
    }
    @media (prefers-color-scheme: light) {
        :root {
            --page: #e8eaee; --tile: #ffffff; --up: #eff1f4; --line: #dfe2e8; --edge: #7b7f8b;
            --text: #0a0a0c; --text-2: #43454f; --text-3: #5f626e;
            --signal: #d2fb28; --on-signal: #0d1000; --signal-ink: #4a5f00;
        }
        /* The tile of the house keeps its graphite in the light. */
        .house { --tile: #1a1b1e; --text: #ffffff; --text-2: #c6c8cf; --text-3: #9c9ea8; }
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
