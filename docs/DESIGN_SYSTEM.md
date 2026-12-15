# Premier Dashboard — Design System

Status: authoritative. Both `backend/resources` (web) and `mobile/lib/design` (Flutter)
implement these tokens. Do not introduce ad-hoc colours, radii, or type sizes.

---

## 1. Visual direction

Reference material supplied by the owner (Zid merchant app, Arabic RTL) established the
**composition grammar** we adopt. The **visual identity is original** — Zid is purple/magenta
e-commerce; Premier Dashboard is a navy→indigo executive finance identity.

Composition patterns taken from the references:

| Reference pattern | Premier Dashboard implementation |
|---|---|
| Dark gradient hero bleeding into a light rounded content sheet | `HeroPanel` + `SheetSurface` (radius 28 top corners, −24px overlap) |
| Segmented pill toggle on translucent track | `SegmentedTabs` (active = elevated white / `surface-raised`) |
| Hero metric: label above, very large value, "last updated … • every N min" below | `HeroMetric` + `FreshnessLine` |
| Date-range pill with calendar glyph, opposite corner to hero metric | `DateRangePill` → opens `DateFilterSheet` |
| 2×2 metric grid, circular icon badge + value + coloured series dot + label | `MetricGrid` / `MetricTile` |
| Spline area chart, gradient fill, dashed crosshair, floating tooltip card with series dots | `TrendChart` (ECharts web / fl_chart mobile) |
| Amber "attention" banner with circular bell badge | `AlertBanner` (tone: info/success/warning/danger) |
| Target card: title + edit affordance, monthly/annual segmented toggle, progress bar, `actual / target` | `TargetCard` |
| Order cards: number, customer + badge, date, amount, **tinted status chips** | `OrderCard` + `StatusChip` |
| Multi-currency amounts rendered with ISO code (SAR, OMR, AED) | `MoneyText` — always prints currency code, never a bare number |
| Bottom tab bar, icon + label, active tinted, unread dot | `PremierBottomNav` (5 tabs) |

Deliberate departures: no decorative background blobs, no magenta, flatter elevation,
tabular-figure numerics, denser information per card (executive, not merchant-retail).

---

## 2. Colour tokens

Brand ramp (indigo):

| Token | Light | Dark |
|---|---|---|
| `--brand-50` | `#EEF2FF` | `#1E1B4B` |
| `--brand-100` | `#E0E7FF` | `#272360` |
| `--brand-300` | `#A5B4FC` | `#4F46E5` |
| `--brand-500` | `#6366F1` | `#818CF8` |
| `--brand-600` | `#4F46E5` | `#6366F1` |
| `--brand-800` | `#312E81` | `#312E81` |
| `--brand-900` | `#1E1B4B` | `#17153B` |

Core surfaces:

| Token | Light | Dark |
|---|---|---|
| `--bg` | `#F8FAFC` | `#0B1120` |
| `--surface` | `#FFFFFF` | `#111A2E` |
| `--surface-raised` | `#FFFFFF` | `#16203A` |
| `--surface-sunken` | `#F1F5F9` | `#0E1627` |
| `--border` | `#E2E8F0` | `#1E293B` |
| `--border-strong` | `#CBD5E1` | `#334155` |
| `--text` | `#111827` | `#F1F5F9` |
| `--text-muted` | `#64748B` | `#94A3B8` |
| `--text-subtle` | `#94A3B8` | `#64748B` |
| `--text-on-brand` | `#FFFFFF` | `#FFFFFF` |

Hero gradient (the dark panel): `linear-gradient(135deg, #111827 0%, #1E1B4B 45%, #312E81 100%)`.
Dark mode uses the same ramp — the hero is dark in both themes, by design.

Semantic:

| Token | Base | Tint (chip bg, light) | Tint (chip bg, dark) |
|---|---|---|---|
| `--positive` | `#10B981` | `#ECFDF5` | `rgba(16,185,129,.14)` |
| `--warning` | `#F59E0B` | `#FFFBEB` | `rgba(245,158,11,.14)` |
| `--danger` | `#EF4444` | `#FEF2F2` | `rgba(239,68,68,.14)` |
| `--info` | `#0EA5E9` | `#F0F9FF` | `rgba(14,165,233,.14)` |
| `--neutral` | `#64748B` | `#F1F5F9` | `rgba(100,116,139,.18)` |

Chart series (ordinal, colour-blind-checked, used in this order):
`#6366F1` `#14B8A6` `#F59E0B` `#8B5CF6` `#EF4444` `#0EA5E9` `#10B981` `#EC4899`.
Series are **also** distinguished by dash pattern / marker in line charts so colour is never
the only channel.

**Financial semantics are never colour-only**: gains carry `▲`, losses `▼`, plus a sign on
the number. Chip text restates the status word.

Branding (logo, primary colour, app name) is owner-configurable in **Admin → Branding**;
tokens above are the shipped defaults.

---

## 3. Typography

- Latin: **Inter** (`ss01`, `cv05`, `tnum` on).
- Arabic: **IBM Plex Sans Arabic** — chosen for a true companion weight range to Inter and
  correct Kuwaiti/Gulf numeral shaping. Falls back to Noto Sans Arabic → system.
- Numerals: `font-variant-numeric: tabular-nums` on **every** figure in tables, KPI cards and
  money text, so digits do not jitter between refreshes.

| Role | Size / line | Weight | Tracking |
|---|---|---|---|
| `display` (hero metric) | 40 / 44 | 700 | −0.02em |
| `h1` | 28 / 34 | 700 | −0.015em |
| `h2` | 22 / 28 | 650 | −0.01em |
| `h3` | 18 / 24 | 600 | −0.01em |
| `body` | 15 / 22 | 450 | 0 |
| `body-sm` | 13.5 / 20 | 450 | 0 |
| `label` | 12.5 / 16 | 600 | +0.02em |
| `overline` | 11 / 14 | 700 | +0.08em, uppercase (Latin only — never uppercase Arabic) |
| `metric` | 26 / 30 | 700 | −0.015em, tabular |
| `mono` | 13 / 20 | 500 | JetBrains Mono — IDs, SKUs, order numbers |

Arabic never uses uppercase or letter-spacing; `overline` in Arabic renders as `label` weight 700.

---

## 4. Spacing, radius, elevation

Spacing scale (4px base): `0 2 4 6 8 12 16 20 24 32 40 48 64`.

Radii: `sm 8` · `md 12` · `lg 16` · `xl 20` · `2xl 28` (sheets) · `pill 999`.

Elevation — soft and low, never heavy drop shadows:

| Level | Light | Dark |
|---|---|---|
| `e0` | none | none |
| `e1` (cards) | `0 1px 2px rgba(16,24,40,.04), 0 1px 3px rgba(16,24,40,.06)` | `0 1px 2px rgba(0,0,0,.4)` |
| `e2` (raised/hover) | `0 4px 8px -2px rgba(16,24,40,.06), 0 2px 4px -2px rgba(16,24,40,.04)` | `0 4px 10px -2px rgba(0,0,0,.5)` |
| `e3` (sheets, popovers) | `0 12px 24px -6px rgba(16,24,40,.10), 0 4px 8px -4px rgba(16,24,40,.06)` | `0 12px 28px -6px rgba(0,0,0,.6)` |

Borders do structural work; shadows only signal layering.

---

## 5. Motion

Durations `120 / 180 / 240 / 320ms`; easing `cubic-bezier(.2,0,0,1)` for enter,
`cubic-bezier(.4,0,1,1)` for exit. Chart series animate once on mount (320ms) and **do not
re-animate on filter change** — the value is what matters, not the flourish.
All motion respects `prefers-reduced-motion` / `MediaQuery.disableAnimations`.

---

## 6. RTL / i18n

- Arabic (`ar`, RTL) and English (`en`, LTR); Arabic is the default locale.
- Layout uses logical properties only (`margin-inline-start`, `padding-inline-end`,
  `start`/`end`) — never `left`/`right`.
- Directional glyphs (chevrons, trend arrows, back arrows) mirror; **logos, charts, numerals,
  currency codes and progress direction do not mirror**.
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
- Visible focus ring: 2px `--brand-500` + 2px offset, never removed.
- Charts expose an accessible data table (`<table class="sr-only">` web, `Semantics` mobile).
- All icons that carry meaning have labels; decorative icons are `aria-hidden` / `excludeSemantics`.
