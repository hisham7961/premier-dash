{{--
    The letters and inks every printed paper of the house is set in. The letters are written into the page, because the browser that
    prints it is given no way out and a file beside it is not always one it may open. What they have no sign for comes from the
    machine. On paper everything is ink on white: the grounds of the screen would be toner, and the hues would be lost in grey.
--}}
@php
    static $letters = null;
    $letters ??= array_filter(array_map(
        static fn (array $one): ?array => is_readable($path = resource_path('fonts/'.$one[2])) ? [$one[0], $one[1], base64_encode((string) file_get_contents($path))] : null,
        [
            ['Alexandria', 'U+20, U+60C-6FF, U+FB50-FEFC', 'alexandria/arabic.woff2'],
            ['Geist', 'U+21-7E, U+A0-FF, U+2010-2026, U+20AC, U+2212', 'geist/geist-latin-wght-normal.woff2'],
        ],
    ));
@endphp
@foreach ($letters as [$family, $range, $bytes])
@font-face { font-family: '{{ $family }}'; font-weight: 100 900; src: url('data:font/woff2;base64,{{ $bytes }}') format('woff2'); unicode-range: {{ $range }}; }
@endforeach
:root { --ink: #0a0a0c; --ink-2: #43454f; --ink-3: #5f626e; --line: #a9adb8; --face: 'Geist', 'Alexandria', 'Noto Sans Arabic', 'DejaVu Sans', system-ui, sans-serif; }
* { box-sizing: border-box; }
html, body { margin: 0; font-family: var(--face); color: var(--ink); print-color-adjust: exact; font-variant-ligatures: none; font-variant-numeric: tabular-nums; }
/* Pairs of Arabic letters drawn as one sign are read out of the finished file the wrong way round, and a word with one is not found in it. */
h1, h2, p { margin: 0; }
