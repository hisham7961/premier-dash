# Premier Dashboard: the design system in the code

The look and its rules stand in [`design/SYSTEM.md`](design/SYSTEM.md), and every size, space, corner, time and colour in
`design/tokens.json`. This file says how the web and the phone take them, and holds the rules that are not about looks:
direction, figures inside a sentence, states and accessibility. Where the two differ, `SYSTEM.md` holds.

---

## 1. Where a value comes from

`node design/build.mjs` writes `design/tokens.json` out three times: `backend/resources/css/tokens.css` for everything laid
out in the document, `backend/resources/js/lib/designTokens.js` for a canvas, and `mobile/lib/theme/tokens.dart`. With
`--check` it ends with an error where a written file differs or a pair of colours is too faint. No page writes a value of its own.

A new page takes the tokens themselves: `--page`, `--tile`, `--up`, `--float` for the grounds, `--line` and `--edge` for lines,
`--text`, `--text-2`, `--text-3` for ink, `--bone` for what is chosen, `--signal` for the one thing that needs somebody,
`--in` and `--out` for money and change, `--good`, `--watch`, `--critical` for states, `--type-0` to `--type-7`, `--space-1` to
`--space-8`, `--corner-mark`, `-inner`, `-tile`, `-pill`, `--time-quick`, `-base`, `-slow` and `--spring`.

## 2. The former names

Pages written before keep the names they were written in. Each is an alias in `backend/resources/css/app.css`, said again for
`.ink`, the tile that stays graphite on a light page. A tint is its state at a few hundredths, worked out there.

| Name | Token |
|---|---|
| `--bg` | `--page` |
| `--surface` | `--tile` |
| `--surface-raised` | `--float` |
| `--surface-sunken` | `--up` |
| `--border` | `--line` |
| `--border-strong` | `--edge` |
| `--border-control` | `--edge` |
| `--scrim-soft` | `--scrim` |
| `--text-muted` | `--text-2` |
| `--text-subtle` | `--text-3` |
| `--brand-ink` | `--text` |
| `--brand-fill` | `--bone` |
| `--brand-fill-hover` | `--text-2` |
| `--brand-600` | `--bone` |
| `--brand-500` | `--text-3` |
| `--brand-300` | `--edge` |
| `--brand-50` | `--up` |
| `--brand-100` | `--up` |
| `--brand-800` | `--text` |
| `--hero` | `--bone` |
| `--text-on-brand` | `--on-bone` |
| `--positive` | `--good` |
| `--positive-text` | `--good` |
| `--warning` | `--watch` |
| `--warning-text` | `--watch` |
| `--danger` | `--critical` |
| `--danger-text` | `--critical` |
| `--danger-fill` | `--critical` |
| `--info` | `--text-3` |
| `--info-text` | `--text-2` |
| `--info-tint` | `--up` |
| `--neutral` | `--text-3` |
| `--neutral-text` | `--text-2` |
| `--neutral-tint` | `--up` |
| `--ink-on-fill` | `--tile` |
| `--heat-4` | `--center-b` |
| `--chart-axis` | `--line` |
| `--chart-label` | `--text-3` |
| `--chart-tooltip-bg` | `--float` |
| `--chart-tooltip-text` | `--text` |
| `--chart-marker-ring` | `--tile` |
| `--chart-gain` | `--in` |
| `--chart-loss` | `--out` |
| `--chart-ahead` | `--edge` |
| `--chart-marker` | `--text-2` |
| `--chart-marker-text` | `--text` |

### Charts

A series takes the four hues in their order (`--in`, `--out`, `--third`, `--fourth`), then the second step of each, nearer to the
ink; the summed rest of a long ranking is `--text-3`. `backend/resources/js/lib/chartPalette.js` works them out, together with
the furniture of a chart (`--chart-*`). A dash and a marker go with each series, so a print without colour can be read. **Gains and
losses never rest on colour alone**: they carry `▲` or `▼` and a sign. Which drawing answers which question, and what each takes:
`docs/design/CHARTS.md`.

---

## 3. Letters

Alexandria for both scripts, JetBrains Mono for what a machine reads. The files are served by ourselves
(`backend/resources/fonts`, each with its licence), so no request leaves for them and the Content-Security-Policy names no other
host. Digits are tabular everywhere. Nothing is under 12, nothing in capitals, no letters are spaced.

| Class | Size | Weight |
|---|---|---|
| `t-display` | `--type-5` to `--type-6`, as wide as the window lets it | 300 |
| `t-h1`, `t-h2` | `--type-4` | 500 |
| `t-h3` | `--type-2` | 500 |
| `t-metric` | `--type-5` | 300 |
| `t-body` | `--type-2` | 400 |
| `t-body-sm` | `--type-1` | 400 |
| `t-label` | `--type-1` | 500 |
| `t-overline` | `--type-0` | 500 |

---

## 4. Surfaces

The four grounds of `SYSTEM.md`: page, tile, sheet, float. Only what floats has a shadow (`--e3`); `--e2` belongs to the plates over
the model of the Virtual Office.

---

## 5. Motion

`--time-quick` for an answer to a touch, `--time-base` for a change of value or place, `--time-slow` for a page or a sheet, all on
`--spring`; what leaves goes by `--exit`. A figure runs from the value that stood there to the new one and never up from zero.
Only `transform` and `opacity` run on every frame. All of it stops under `prefers-reduced-motion` and
`MediaQuery.disableAnimations`.

---

## 6. RTL / i18n

- Arabic (`ar`, RTL) and English (`en`, LTR); Arabic is the default locale.
- Layout uses logical properties only (`margin-inline-start`, `padding-inline-end`,
  `start`/`end`) — never `left`/`right`.
- Directional glyphs (chevrons, trend arrows, back arrows) mirror, and a bar that fills up begins
  where reading begins, on both clients; **logos, charts, numerals and currency codes do not
  mirror**.
- Dates/numbers via `Intl` (web) / `intl` (Flutter) with the business timezone **Asia/Kuwait**.
- Numerals: Latin digits in both locales by default (owner-configurable to Arabic-Indic),
  because finance staff cross-read against Odoo.
- Currency precision is per-currency — **KWD, BHD, OMR = 3 decimals**, JPY = 0, most = 2.

### Figures in bidirectional text

A figure is **one run, in one direction, always**. "One figure" means the digits with their
sign, decimal separator and group separators, the per-cent sign, and the currency code — one
indivisible left-to-right run, inside a sentence or a label of either direction.

Without that the Unicode bidirectional algorithm takes the run apart in Arabic: an Arabic
letter before the digits reclassifies them as an Arabic number, which no longer absorbs the
neighbouring `%` or minus, so `40.8%` paints as `%40.8` and `-300,000` paints as `300,000-`.
The reader sees a different number from the one the server sent.

1. **Isolate the run.** Web: `direction: ltr; unicode-bidi: isolate` on the element, or the
   characters U+2066 LEFT-TO-RIGHT ISOLATE ... U+2069 POP DIRECTIONAL ISOLATE around the text
   where it has no element of its own — chart axis labels and tooltips are canvas text, which
   CSS does not reach and only the characters can fix. Flutter: `textDirection:
   TextDirection.ltr` on the `Text`, or a `Directionality` around it; the isolate characters
   only where the figure sits inside a translated sentence.
2. **The currency code follows the amount, in both languages** — `463,332.392 KWD`, never
   `KWD 463,332.392`. That is what `Figures::money()` writes on the server, so a client that
   puts the code first disagrees with its own API.
3. **Never a `Row`, and never neighbouring spans, for the parts of a figure.** A row is laid
   out in the direction of the screen, so three children that read `29.23 %` in English read
   `% 29.23` in Arabic. Build the string first, then draw it once.

Where it lives:

| | Composes a figure | Repairs prose that arrived bare |
|---|---|---|
| Server | `Figures::inline()`, `Figures::money()` | — |
| Web | `figure()` / `isolate()` in `resources/js/components/figureText.js`, `MoneyText.vue` | `isolateFigures()`, under `direction === 'rtl'` |
| Mobile | `figureRun()` / `isolateFigure()` in `lib/ui/widgets/figure_text.dart`, `MoneyText` | `isolateFiguresInProse()`, under `Directionality.of(context) == TextDirection.rtl` |

A figure composed in our own code is isolated unconditionally, in both locales. A sentence that
arrives already assembled — an insight body, an estimate basis — is repaired only under RTL,
where the characters change what a reader sees; under LTR they would change nothing on screen
and only turn up in copied text.

---

## 7. States — every list and panel implements all six

`loading` (skeleton, never a spinner-only screen) · `empty` (illustrated, with the action that
fills it) · `error` (cause + retry) · `offline` / `stale` (amber freshness banner stating the
last successful sync time) · `forbidden` (explains the missing permission, does not 404) ·
`demo` (persistent "Demo data" badge in the header, amber, never dismissible).

---

## 8. Accessibility

- Contrast ≥ 4.5:1 for text, ≥ 3:1 for UI boundaries and chart strokes, in both themes.
- Hit targets ≥ 44×44pt mobile, ≥ 32px web.
- Visible focus ring: 2px `--signal-ink` + 2px offset, never removed.
- Charts expose an accessible data table (`<table class="sr-only">` web, `Semantics` mobile).
- All icons that carry meaning have labels; decorative icons are `aria-hidden` / `excludeSemantics`.
