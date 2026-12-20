# Web dashboard UI/UX audit

Executive Review Board · web-designer role · 2026-12-13 · branch
`claude/affectionate-cray-1vk336` at `831c8e7`.

Vue 3.5 · Tailwind 4 · Vite 8 · ECharts · 31 routes · Arabic RTL default, English LTR.

---

## Method — and why it matters

**Every finding in this report came from looking at a rendered screenshot, not from reading
code.** That distinction is the point of the exercise.

A screenshot harness was built (`tools/screens/shoot.mjs`, committed at `cfe27d3`) that boots
the real SPA against fixture data in headless Chromium and photographs a route at a given
locale, theme and viewport. 77 images are currently on disk; `tools/screens/shots/` is
gitignored because the fixtures are committed and the images are reproducible from them.

```
PLAYWRIGHT_PATH=/opt/node-tools/node_modules/playwright/index.js \
  node tools/screens/shoot.mjs '["invoices","/invoices",{"locale":"ar","theme":"dark"}]'
```

The matrix: 31 routes × {ar, en} × {light, dark} × viewports 1920×1080, 1440×900, 1280×800,
768×1024, 390×844.

Three of the worst defects found in this cycle — an invoice labelled "4 Days left" when it was
four days **overdue**, an Arabic audit log printing English, an Arabic date rendered
left-to-right — **were invisible to the test suite and obvious in a picture**. Each would have
passed any assertion written against the data, because in each case the data was right and
what the reader saw was wrong.

That is the argument for this method. A financial dashboard is read, not queried.

---

## 1. The design direction

`docs/DESIGN_SYSTEM.md` is authoritative, and both surfaces implement its tokens.
`.claude/skills/premier-ui-excellence/SKILL.md` (194 lines) is the project's own standard,
created as the brief required, and the official Anthropic `frontend-design` plugin was
installed (`/plugin install frontend-design@claude-plugins-official`) and used.

### Where the composition came from

The owner supplied two Zid merchant-app screenshots as a visual reference. What was taken from
them is the **composition grammar** — a dark gradient hero bleeding into a light rounded
content sheet, a segmented pill toggle, a hero metric with its freshness line beneath, a 2×2
metric grid with circular icon badges, tinted status chips, a spline area chart with a dashed
crosshair.

What was **not** taken is the identity. Zid is purple/magenta e-commerce; this is a
navy→indigo executive finance identity. The design system names the departures explicitly: no
decorative background blobs, no magenta, flatter elevation, tabular-figure numerics, and
denser information per card — executive, not merchant-retail.

### Against the generic-dashboard tells

The `frontend-design` skill names the traits that mark a page as generated. Checked against
this product:

| Tell | Present? |
|---|---|
| Warm cream background with a terracotta accent | No — navy/indigo, light and dark |
| Near-black with a single acid accent | No |
| Broadsheet hairline rules, zero radius | No — 28 px sheet corners, soft elevation |
| Every section chopped into identical rounded cards with the same shadow | **Partly.** The metric grid is deliberately uniform (it is a grid of comparable figures); the hero, sheet, chart and tables are not. Accepted as correct for this content. |
| Tracked-out ALL-CAPS eyebrow above every heading | No |
| Meta strings joined with middle dots | **Yes, in two places** — the freshness line ("last updated … • every N min") and the order card meta. Both are taken directly from the owner's reference material, so they are the brief's own grammar rather than a default. |
| `→` appended to button text | No |
| Fade-and-slide-up entrance on every section | No — motion is limited to chart draw and sheet open |

The honest reading: this does not look generated, and the two patterns that *could* read that
way are in the design because the owner's reference put them there.

---

## 2. The defects the pictures showed

### UI-01 (P1, fixed · `3768717`) — an invoice four days overdue was labelled "4 Days left"

The worst finding of the cycle.

`InvoicesPage.vue` rendered the overdue chip as:

```js
`${row.days_overdue} ${t('inventory.daysRemaining')}`
```

`row.days_overdue` was correct. `inventory.daysRemaining` is a string from the **inventory
expiry** dictionary: "Days left". So an invoice four days past due read as four days of grace
remaining — the screen told the owner the opposite of the truth about money owed.

No test would have caught it. The value was right; only the label was borrowed. It took
looking at the screen.

Fixed: `tn('invoices.daysOverdue', row.days_overdue)`, with its own CLDR plural entries in both
languages. The regression guard is `resources/js/i18n/i18n.test.mjs`, which asserts key parity
in both directions — so the missing key that caused a label to be borrowed now fails the suite.

### UI-03 (P1, fixed · `3768717`) — the Arabic audit log printed its actions in English

The Arabic admin audit log showed `Export · created`: the raw action key, humanised into
English, under an Arabic heading, in an RTL layout.

Fixed with 44 action names translated in both languages. The first attempt used flat dotted
keys (`actions['export.created']`), which the i18n `lookup()` splits on `.` and could
therefore never reach — so the translations were present and unreachable, and the screen was
unchanged. Re-generated nested by family. The test
`the audit log can name auth.login, export.created and odoo.key_installed` exists because of
that mistake.

### UI-04 (P1, fixed · `3768717`) — an Arabic date rendered left-to-right

Two defects in one cell:

```html
<span class="num">{{ formatDateTime(row.created_at, { locale }) }}</span>
```

`formatDateTime` expects a locale **string** and was handed an object, so the timestamp
followed the browser's locale rather than the page's. And `.num` sets `direction: ltr` — right
for a money column, wrong for a date, where it scrambles the order of the Arabic parts.

Fixed: the locale string is passed, and a new `.datetime` class keeps tabular figures and bidi
isolation (`unicode-bidi: isolate`) **without** forcing direction.

The general lesson, now in the design system: `.num` is for figures. A date is text that
contains figures.

### UI-05, UI-06 (P1, fixed · `7530ea1`) — a figure that did not say which currency, or which company

Two companies, more than one currency, and a figure rendered as a bare number. In a
consolidated view that is not a reading error the owner can recover from — it is a number with
no unit.

`MoneyText` now always prints the ISO code, never a bare number, and company-scoped figures
carry their company. The design system records the rule.

### UI-07 (P1, fixed · `e291c13`) — table names shown to the owner as column headings

The admin sync page listed its steps by database table name — `accounting_entry_lines` — in a
screen an owner reads. Replaced with the business names, in both languages.

### UI-08 (P1, fixed · `e291c13`) — icons drawn as empty boxes

The icon font was not loading on the dashboard; every icon badge rendered as a box. Visible
instantly in a screenshot; invisible to every test.

### UI-09 (P1, fixed · `349b190`) — the sign-in screen was a form on a blank page

The front door of a premium executive product was an unstyled form. Rebuilt as the front door.
The harness grew a `signedOut: true` option so it can be photographed at all.

### UI-10 (P1, fixed · `349b190`) — data tables were unusable below 768 px

Fixed down to 768 px (tablet portrait), where the tables now reflow rather than clip.

### SEC-05 (P1, fixed · `164e809`) — the dashboard would not boot under its own CSP

The content security policy was correct and the application violated it, with inline bootstrap
data in the Blade template. Moved to `resources/js/boot.js`, read from a `data-` attribute.
**The application changed, not the policy** — which is the right way round, and the opposite of
what usually happens when a CSP is inconvenient.

---

## 3. Accepted, not fixed

### UI-11 (P1 → accepted) — tables scroll sideways at 390 px

At 390 px the data tables scroll horizontally, so money columns start off-screen.

Accepted because **the Flutter app is the phone surface**, and it renders the same records
natively at that width. Rebuilding the web table component as a card list for a viewport the
product does not target would be effort spent against the brief's stated priority. Stated here
rather than silently left.

### UI-12 (P3, fixed · `b8df342`) — the sidebar ended mid-page in a full-page screenshot

The sidebar is `100vh` and sticky, so a full-page capture of a long route shows it ending
partway down. Correct in a browser, odd in a screenshot. Cosmetic, and only in the harness.

---

## 4. Arabic and English, light and dark

Arabic is the default and RTL is the default direction, not a mode.

| Checked | How |
|---|---|
| Every string translated both ways | `resources/js/i18n/i18n.test.mjs` — every English key has an Arabic one, and vice versa, except Arabic-only CLDR plural categories (`zero`, `two`, `few`, `many`) |
| No phrase blank | same suite |
| Plurals follow CLDR | `tn(key, count)` via `Intl.PluralRules`; the Arabic table carries all six categories where the noun needs them |
| Numerals | tabular figures, `.num` LTR-isolated for money, `.datetime` bidi-isolated for dates |
| Dark mode | every route photographed; no token resolves to an unreadable pair |
| Mirrored layout | charts, progress bars, chips and the sheet overlap all mirror |

The four corners — ar-light, ar-dark, en-light, en-dark — are photographed for every route, so
a defect in one corner cannot hide behind three correct ones. That matrix is what found UI-03
and UI-04.

---

## 5. What the pictures cannot tell you

| | |
|---|---|
| How it feels on a real machine | Headless Chromium at a fixed viewport is not a person with a trackpad |
| Whether the Arabic reads naturally to a native reader | The grammar is correct — the plural forms were wrong and are now right — but *register* is not something a screenshot settles. Worth the owner's own read. |
| Real-data density | Every screenshot is fixture data. Real partner names are longer, real figures are wider, and real lists are messier. |
| Accessibility beyond the basics | Focus is visible, contrast was checked against the tokens, reduced motion is respected. No screen-reader testing was done. |
| Print | No print stylesheet exists. Exports are the intended path. |

The last point matters for an executive product: an owner who wants a figure on paper uses the
export, and the exports were audited separately (`QA_REPORT.md`).
