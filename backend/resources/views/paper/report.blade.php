{{--
    How a report stands on paper. Its first sheet says what it is, over which days, and the figure it comes down to; every sheet
    after it says whose it is, the days, the currency and when it was made, because a sheet is handed on alone. A table has one
    hairline under its head and one over what is a total; the rows are held together by fives and not by lines.

    What is written in the margins of a sheet is a string of the stylesheet. `$running` comes escaped for that (`ReportWriter::marginText`).
--}}
@include('paper.letters')
@page {
    size: A4 landscape; margin: 19mm 12mm 17mm;
    @foreach ($running as $place => $text)
    {{ '@'.$place }} { content: "{!! $text !!}"; direction: {{ $direction }}; font-family: 'Geist', 'Alexandria', 'Noto Sans Arabic', 'DejaVu Sans', sans-serif; font-variant-ligatures: none; font-size: 7.5pt; color: {{ str_contains($place, 'top') ? '#0a0a0c' : '#5f626e' }}; @if (str_starts_with($place, 'top')) font-weight: 600; @endif @if ($place === 'top-center') white-space: nowrap; padding: 0 5mm; @endif }
    @endforeach
    {{ '@bottom-center' }} { content: "{{ $page }} " counter(page) " {{ $of }} " counter(pages); direction: {{ $direction }}; font-family: 'Geist', 'Alexandria', 'Noto Sans Arabic', 'DejaVu Sans', sans-serif; font-variant-ligatures: none; font-size: 7.5pt; font-weight: 600; color: #0a0a0c; }
}
@page :first { margin-top: 12mm; @top-left { content: none; } @top-center { content: none; } @top-right { content: none; } }
body { font-size: 8.5pt; line-height: 1.45; }
[dir='rtl'] body { line-height: 1.6; }
header { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: 5mm 12mm; margin-block-end: 6mm; }
.house { display: flex; flex: 0 0 100%; align-items: center; gap: 2.5mm; font-size: 8.5pt; font-weight: 600; }
.house svg { flex: none; width: auto; height: 6mm; }
.named { flex: 1 1 70mm; max-width: 150mm; }
h1 { font-size: 25pt; font-weight: 700; line-height: 1.25; text-wrap: balance; }
.is-long h1 { font-size: 17pt; }
.days { margin-block-start: 1.5mm; font-size: 12pt; color: var(--ink-2); }
/* A day is not taken apart at its hyphens. */
/* What an Arabic letter has under its line keeps clear of the days. */
[dir='rtl'] .days { margin-block-start: 3mm; }
h1 bdi, .days bdi { white-space: nowrap; }
.days b { font-weight: 400; color: var(--ink-3); }
.figures { display: flex; flex-wrap: wrap; justify-content: end; gap: 4mm 12mm; }
.figures.of-four { display: grid; grid-template-columns: auto auto; }
.figure b { display: block; font-size: 38pt; font-weight: 660; line-height: 1.05; font-variant-numeric: tabular-nums; }
.of-many b { font-size: 21pt; }
.figure i, .num i, td i { font-style: normal; color: var(--ink-3); }
.figure i { font-size: 0.55em; font-weight: 400; }
.figure span { display: block; margin-block-start: 1mm; font-size: 10pt; color: var(--ink-2); }
.subtitle { display: flex; flex: 0 0 100%; flex-wrap: wrap; gap: 1.5mm 7mm; font-size: 8.5pt; }
.subtitle b { margin-inline-end: 1mm; font-weight: 400; color: var(--ink-3); }
.subtitle bdi { font-weight: 600; }
.notes { flex: 0 0 100%; column-gap: 12mm; color: var(--ink-2); }
.notes.in-two { columns: 2; }
.note { max-width: 190mm; font-size: 7.5pt; color: var(--ink-2); break-inside: avoid; }
.note[dir] { text-align: -webkit-match-parent; text-align: match-parent; }
.note + .note { margin-block-start: 1mm; }
section { margin-block-end: 9mm; }
/* What rises over its first line is room of its own, or it is printed at the foot of the sheet before. */
h2 { margin-block-end: 1.5mm; padding-block-start: 1.5mm; font-size: 14pt; font-weight: 600; line-height: 1.35; break-after: avoid; }
section > .note { break-after: avoid; }
/* A heading asks for the room of its notes, the head of its table and a row, or it goes over the page with them. */
section:has(> table) > h2 { padding-block-end: 30mm; margin-block-end: -28.5mm; break-inside: avoid; }
table + .note { margin-block-start: 2mm; }
table { width: 100%; margin-block-start: 3mm; border-collapse: separate; border-spacing: 0; }
table ~ table { margin-block-start: 8mm; }
thead { display: table-header-group; }
th { padding: 1.4mm 1.6mm; border-block-end: 0.6pt solid var(--ink); font-size: 7.5pt; font-weight: 400; line-height: 1.35; color: var(--ink-2); text-align: start; vertical-align: bottom; }
.whose th { padding: 2mm 3mm; border: 0; border-radius: 2.4mm; background: var(--ink); font-size: 11pt; font-weight: 600; color: #ffffff; }
/* What is true of every row under it, and quiet before it which check said so where the sheet before named it. */
.sentence th { padding: 3mm 1.6mm 1mm; border: 0; font-size: 10pt; font-weight: 600; color: var(--ink); }
.sentence small { margin-inline-end: 3mm; font-size: 8pt; font-weight: 400; color: var(--ink-3); }
table.more { margin-block-start: 3mm; }
.few { break-inside: avoid; } .few .sentence th { border-block-end: 0.4pt solid var(--ink-3); }
/* How many each check found, the most first. */
.found { columns: 3; column-gap: 9mm; margin: 1mm 0 6mm; padding: 0; list-style: none; }
.found li { padding-block: 0.7mm; break-inside: avoid; }
.found span { display: flex; align-items: baseline; justify-content: space-between; gap: 3mm; font-size: 8.5pt; }
.found b { font-weight: 660; font-variant-numeric: tabular-nums; }
.found s { display: block; min-width: 0.4mm; height: 1mm; margin-block-start: 0.3mm; border-radius: 1mm; background: var(--ink); }
/* A name takes a second line; a figure and a day never do. */
/* The points of a column of figures stand under each other in both languages, so it is set to the right in both. */
th.num { text-align: right; }
td { padding: 0.95mm 1.6mm; vertical-align: top; }
tr { break-inside: avoid; }
tbody tr:first-child td { padding-block-start: 1.9mm; }
.fives tbody tr:nth-child(5n of :not(.told)):not(.led) td { padding-block-end: 3mm; }
td.num, td.tight { white-space: nowrap; font-variant-numeric: tabular-nums; }
td.num { text-align: right; font-weight: 500; }
td.why { text-align: right; }
td.nil { color: var(--ink-3); font-weight: 400; }
.first { font-weight: 600; }
.whole { white-space: nowrap; }
.part td { padding-block-start: 4mm; font-size: 10pt; font-weight: 600; }
.part { break-after: avoid; }
.code { display: block; margin-block-start: 0.4mm; font-size: 7pt; font-weight: 400; line-height: 1.35; color: var(--ink-3); }
/* Where one figure ends and the next begins. */
.new td { padding-block-start: 3mm; }
.turned th { font-size: 9pt; font-weight: 600; color: var(--ink); }
/* What is said of the rows over it goes with them. */
.last { break-before: avoid; } .last td { padding-block-start: 3mm; font-size: 7.5pt; color: var(--ink-2); }
.sum td { padding-block: 1.6mm 3mm; border-block-start: 0.4pt solid var(--ink-2); font-weight: 660; }
/* A sentence said of one row stands under it and goes with it. */
.led { break-after: avoid; } .led td { padding-block-end: 0.6mm; }
/* A long one may go on over the page. */
.told.long { break-inside: auto; }
.told td { padding-block: 0 3mm; }
.told p { max-width: 230mm; padding-inline-start: 4mm; font-size: 8pt; font-weight: 400; line-height: 1.55; color: var(--ink-2); }
.told b { margin-inline-end: 1mm; font-weight: 400; color: var(--ink-3); }
/* How long a row is beside the longest of them, which is known once the last is written. */
.drawn { vertical-align: middle; }
.drawn s { display: block; width: calc(var(--of) / var(--longest) * 100%); min-width: 0.4mm; height: 1.9mm; border-radius: 1mm; background: var(--ink); }
.drawn s.less { border: 0.6pt solid var(--ink); background: none; }
.said { max-width: 190mm; font-size: 11pt; line-height: 1.7; }
.said + .said { margin-block-start: 2mm; }
section.after { margin-block-start: 9mm; }
.nothing { max-width: 190mm; padding-block-start: 6mm; font-size: 21pt; font-weight: 600; line-height: 1.4; }
