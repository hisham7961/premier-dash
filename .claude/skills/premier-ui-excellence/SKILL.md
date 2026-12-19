---
name: premier-ui-excellence
description: The visual and interaction standard for every Premier Dashboard interface — Vue web, Flutter mobile, Arabic RTL and English LTR, light and dark. Read this before creating or redesigning any screen, component, chart or empty state in this repository, and before judging whether a rendered screen is good enough.
---

# Premier UI Excellence

`docs/DESIGN_SYSTEM.md` holds the tokens: colour, type scale, spacing, radii, elevation,
motion, RTL rules. It is authoritative and this skill does not restate it. This skill is about
**judgement** — what to build with those tokens, and what not to.

---

## 1. Who this is for, and why that decides everything

One person owns several companies in Kuwait. They open this on a phone between meetings, and
on a desktop when they sit down to look properly. They already know their business. They are
not being onboarded, sold to, or taught. They want to know whether anything needs them today.

Three consequences that outrank every aesthetic preference:

1. **Density is a kindness.** An executive tool that shows six figures per screen is worse
   than one showing sixteen, because the sixteen fit in one glance and the six need scrolling
   and memory. Generous whitespace reads as premium on a marketing page and as evasive on a
   financial one.
2. **The figure is the interface.** Numbers are the content. Everything else — card, border,
   icon, label — exists to make a number findable and trustworthy. Any pixel that does not
   serve a number is a candidate for deletion.
3. **Arabic is not a translation layer.** It is the default locale. A screen is not done until
   it has been *looked at* in Arabic. Mixed-direction money strings (`١٢ ديسمبر` next to
   `665,756.004 KWD`) are the normal case here, not an edge case.

---

## 2. The tells to delete

These are the marks of a generated dashboard. Treat each as a defect to be fixed, not a style
to be debated.

**Layout**
- A grid of identical rounded cards, one per figure, every card the same size, radius and
  shadow. Real hierarchy means a figure that matters more is *bigger or placed differently*,
  not merely earlier in a uniform grid.
- The same composition on every screen — hero, then card row, then chart, then table.
- Whitespace used to make a thin screen look designed.

**Decoration**
- An icon in a tinted rounded square in the corner of every card. If an icon is not the
  fastest way to recognise that card, it is decoration.
- A coloured dot beside a label that carries no state.
- Gradient washes as background texture. One dark panel with a purposeful gradient is a
  choice; gradients on cards, headers and buttons is a habit.
- Glassmorphism, neon, glow, decorative illustration, badge inflation.
- Different shadow depths with no layering meaning behind them.

**Typography**
- Tracked-out ALL-CAPS eyebrow labels above every heading. Never in Arabic at all.
- One word of a headline in a different colour or weight.
- A monospace face used for small labels because it "looks technical". Monospace is for
  identifiers: order numbers, SKUs, references.
- A `→` appended to button or link text.
- Meta strings joined with middle dots, applied as a reflex.

**Charts**
- A chart where a number or a small table would answer the question faster.
- A donut of four categories.
- Smoothed splines that invent values between points.
- A second series on a second axis because the space was there.
- An axis not starting at zero for a magnitude comparison.

**Motion**
- Fade-and-slide-up on every section at load.
- Hover lift on every card.
- Chart series re-animating on every filter change. The value is the point, not the flourish.

---

## 3. What to do instead

**Hierarchy by weight, not by uniformity.** One figure per screen is the answer to that
screen's question; it is set large and alone. Three to five supporting figures are secondary.
Everything else is a table. A screen with eight equally-sized KPI cards has not decided what
it is about.

**Borders before shadows.** Structure comes from a hairline and a change of surface. Shadow
only tells you something is floating above the page — a sheet, a popover, a dragged item.

**Group by meaning, separate by rule.** Figures that belong to one question sit in one bounded
region with a single quiet heading. A divider between groups beats a gap between cards.

**State is a word plus a shape.** Never colour alone: `▲ +10.11%` in green, `▼ −4.55%` in red,
status chips with the status word written out. Someone colour-blind, or reading a printed
export, must get the same information.

**Empty, loading, error, stale, forbidden, demo — six real states.** Skeletons that match the
shape of the content, never a centred spinner. An empty state says what would fill it. An
error says what failed and offers the retry. A stale banner says the time of the last good
sync. None of them is decorative.

---

## 4. Numbers, money and bidirectional text

This is where a finance interface is won or lost.

- **Tabular figures everywhere** a number can change: `font-variant-numeric: tabular-nums`,
  `FontFeature.tabularFigures()`. Digits must not shift width between refreshes.
- **Currency precision is per currency.** KWD, BHD and OMR take three decimals; JPY takes
  none. Never a global two.
- **Never a bare number.** A figure in a mixed-currency product always carries its code:
  `665,756.004 KWD`. The code is set smaller and muted, never larger than the value.
- **Isolate every number in Arabic text** — `direction: ltr; unicode-bidi: isolate` on the web,
  `Directionality` / `TextDirection.ltr` on a `Text` span in Flutter. Without it a minus sign,
  a percentage or a currency code jumps to the wrong end of the string, which looks like a bug
  and sometimes *is* a different number.
- **Align money right in LTR tables and left in RTL tables** — which is to say, align it to the
  *end*, with logical properties, so decimal points line up on the correct edge.
- **Abbreviate only in constrained space,** and never for a figure the owner might read aloud
  to someone: `381.5K KWD` is fine on a tile; a receivables total on the finance screen is
  written in full.
- **Negative is a minus sign and a colour and a word** where a word fits. Parentheses for
  negatives are an accounting convention worth using in tables and worth avoiding in tiles.

---

## 5. Arabic and English, in both themes

- Logical properties only — `margin-inline-start`, `padding-inline-end`, `inset-inline`. No
  `left`/`right` anywhere in new CSS; no `EdgeInsets.only(left:)` in new Flutter.
- Mirror: chevrons, back arrows, progress direction, drawer side, bottom-sheet handles.
- Do not mirror: the logo, chart axes and plotting direction, numerals, currency codes, and
  any icon that depicts a real-world object with a fixed orientation.
- Arabic never takes uppercase or letter-spacing. An `overline` token in Arabic renders as a
  heavier `label`.
- Line height is looser in Arabic than Latin at the same size — Arabic ascenders and descenders
  collide at Latin leading.
- Test both themes on every screen. A tint that reads as "attention" on white often disappears
  on `#0B1120`; a border that structures a light layout vanishes in dark and the layout
  collapses into a soup of floating text.

---

## 6. Charts

Pick by the question, not by variety:

| The question | The right form |
|---|---|
| Is this rising or falling over time? | Line. Area fill only when one series. |
| How do these compare right now? | Horizontal bars, sorted, labelled with values. |
| What is the exact figure? | A number, or a table. Not a chart. |
| How is a whole divided, with few parts that genuinely sum? | Stacked bar. Donut only for two or three parts. |
| Where is this concentrated? | Sorted bars with a cumulative line, or a plain top-N table with a stated remainder. |

Rules:
- Every chart states its period and its currency, near the chart, not only in a page filter.
- Series are distinguished by more than colour — dash pattern or marker — because an export
  may be printed.
- A chart with no data says so in words; it does not render empty axes.
- Every chart has an accessible equivalent: a visually-hidden table on the web, `Semantics` in
  Flutter.
- Charts animate once on mount, 320ms, and never again on a filter change.

---

## 7. Mobile is not a narrow desktop

- A table on a phone becomes a list of rows where the two figures that matter are visible
  without opening anything.
- Filters live in a bottom sheet, with the current selection visible on the screen behind it.
- Primary actions sit in the bottom third, within thumb reach.
- Pull-to-refresh on every data screen; it re-fetches and says when it last succeeded.
- Haptics only to confirm a state change the user caused.
- Respect the safe area at both ends, and test at textScaleFactor 1.5 — a finance app's
  audience is often reading at larger than default sizes.
- Nothing financial on the lock screen. A push says something happened; the figure is behind
  authentication.

---

## 8. Before calling a screen done

1. Rendered and **looked at** — Arabic and English, light and dark, at the viewport sizes the
   repo's `tools/screens/README.md` lists. Source review is not verification.
2. The six states exist and were each seen.
3. The hard data was tried: a very large value, a long company name, a long product name, an
   empty table, a very long table, several currencies at once.
4. Keyboard focus is visible on every interactive element; the tab order follows the reading
   order in both directions.
5. Contrast meets 4.5:1 for text and 3:1 for boundaries in both themes.
6. `prefers-reduced-motion` honoured.
7. Nothing from section 2 is present.
8. One last pass to remove something. If nothing can go, the screen is probably still too
   decorated to notice what could.
