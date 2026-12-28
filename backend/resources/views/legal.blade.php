<!doctype html>
{{--
    A standalone page, not part of the single-page application: an app-store reviewer
    has no account here and should not need JavaScript, a bundle or a network round
    trip to read the policy. Everything it needs is in this file.

    Whoever opens it has one question out of a dozen, so what it speaks of stands beside it, each a way to its place.
--}}
@php
    // In Arabic it is called as the paper beneath calls it.
    $called = $language === 'ar' ? 'لوحة بريمير' : config('premier.app_name', 'Premier Dashboard');
    $parts = [];
    $paper = preg_replace_callback('~<h2>(.*?)</h2>~su', function (array $found) use (&$parts): string {
        $parts[] = $found[1];

        return '<h2 id="part-'.count($parts).'">'.$found[1].'</h2>';
    }, $body);
@endphp
<html lang="{{ $language }}" dir="{{ $direction }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}{{ $language === 'ar' ? '،' : ',' }} {{ $called }}</title>
    <meta name="robots" content="noindex">
    <meta name="color-scheme" content="dark light">
    @include('house.plain')
    <style>
        html { scroll-behavior: smooth; }
        .page { display: grid; gap: 8px; max-width: 1180px; margin-inline: auto; padding: 8px; }
        .parts { padding: 16px 24px; }
        .parts summary { min-height: 44px; align-content: center; cursor: pointer; color: var(--text-2); }
        .parts ol { display: grid; padding: 0; list-style: none; }
        .parts a { display: block; padding-block: 8px; font-size: 13px; line-height: 1.6; text-decoration: none; color: var(--text-2); }
        .parts a:hover { color: var(--text); text-decoration: underline; }
        main { padding: 32px 24px 64px; border-radius: 26px; background: var(--tile); }
        .paper { max-width: 68ch; font-size: 17px; line-height: 1.85; overflow-wrap: break-word; }
        .paper > * + * { margin-block-start: 16px; }
        .paper h1 { font-size: 28px; font-weight: 400; line-height: 1.35; }
        .paper h1 + p { margin-block-start: 4px; color: var(--text-3); font-size: 13px; }
        .paper h2 { margin-block-start: 48px; font-size: 20px; font-weight: 500; line-height: 1.35; scroll-margin-block-start: 24px; }
        .paper strong { font-weight: 500; }
        /* Arabic has no slanted letters. */
        [lang='ar'] .paper em { color: var(--text-2); font-style: normal; }
        .paper :is(ul, ol) { padding-inline-start: 1.35em; }
        .paper li + li { margin-block-start: 8px; }
        .paper li::marker { color: var(--text-3); }
        /* Where the policy ends and what is said about it begins: two things of different kinds. */
        .paper hr { margin-block: 48px 0; border: 0; border-block-start: 1px solid var(--line); }
        .paper code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.88em; direction: ltr; unicode-bidi: isolate; }
        .paper blockquote { margin-inline: 0; padding: 16px 24px; border-radius: 12px; background: var(--up); }
        .paper blockquote p + p { margin-block-start: 8px; }
        @media (min-width: 900px) {
            .page { grid-template-columns: 280px minmax(0, 1fr); align-items: start; padding: 16px; }
            .beside { position: sticky; inset-block-start: 16px; max-height: calc(100dvh - 32px); overflow-y: auto; }
            main { padding: 48px 64px 96px; }
            /* Beside the paper there is room for all of them. Where a browser cannot open them so, they wait behind the press. */
            @supports selector(::details-content) {
                .parts::details-content { content-visibility: visible; block-size: auto; }
                .parts summary { list-style: none; pointer-events: none; }
            }
        }
        @media print { .parts { display: none; } .page { display: block; } main { padding: 0; } }
    </style>
</head>
<body>
    <div class="page">
        <div class="beside">
            <header class="house">@include('house.mark')<p>{{ $called }}</p></header>
            @if (count($parts) > 1)
            <details class="parts">
                <summary>{{ $language === 'ar' ? 'في هذه الصفحة' : 'On this page' }}</summary>
                <ol>
                    @foreach ($parts as $at => $part)
                    <li><a href="#part-{{ $at + 1 }}">{!! $part !!}</a></li>
                    @endforeach
                </ol>
            </details>
            @endif
        </div>
        <main><article class="paper">{!! $paper !!}</article></main>
    </div>
</body>
</html>
