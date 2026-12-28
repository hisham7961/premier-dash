# Libraries: a small set for web and phone

Studied on 27 December 2026 for `OWNER_DIRECTIVE.md`; the study of the references is in `REFERENCES.md`.

**What stands since 28 December 2026.** Every drawing of the web is our own, in HTML and SVG and coloured by the tokens
(`CHARTS.md`), so `echarts` with its `zrender` is out of the product, and nothing draws a chart on a canvas. `@lucide/vue` is in.
`@floating-ui/dom` was not needed. Movement is `lib/motion.js` and `lib/pageMotion.js`. The web has one library of drawing left:
`three`, for the Virtual Office. Where the study below names ECharts it gives the reasons of the day it was written.

How the numbers were made:

- **Versions, dates, licences**: npm registry, pub.dev, and the licence files themselves.
- **Web sizes**: measured here. Each package was bundled alone with esbuild 0.28 (minified, `gzip -9`, Vue left out), only the
  named parts imported. In KB of 1024 bytes. Vite may differ by a few per cent.
- **Phone sizes**: *not measured yet*; Flutter stands at `/opt/flutter/bin` and a release build says it before a package is taken in. Where a number appears it is the size
  of a file in the package, and it is said so.
- **Content-Security-Policy**: the bundles were searched for `Function(…)`, `eval`, WebAssembly and added `<style>` elements, and
  compared with `backend/app/Http/Middleware/SecurityHeaders.php`. None was run in a browser under the policy.

---

## 1. The answer

| | Package | Version | Licence | Cost | State |
|---|---|---|---|---|---|
| Web | Drawings: our own, in HTML and SVG | – | ours | 0 for a library | `components/charts` |
| Web | `three` | 0.188.0 | MIT | 0 | here already, Virtual Office only |
| Web | **`@lucide/vue`** | 1.96.0 | ISC, part MIT | **7.0 KB** for 60 icons | in |
| Web | Motion: our own, on CSS, WAAPI, View Transitions and Vue | – | ours | about 3 KB, *estimated* | `lib/motion.js`, `lib/pageMotion.js` |
| Phone | `fl_chart` | 1.3.2 | MIT | 0 | here already, and current |
| Phone | **`animations`** | 3.0.0 | BSD-3-Clause | Dart code only | new |
| Phone | **`lucide_icons_flutter`** | 4.0.5 | MIT, icons ISC | fonts of about 3.6 MB *before* trimming, see 3.2 | new |
| Phone | Haptics, springs, Hero, painters | Flutter itself | BSD-3-Clause | 0 | built in |

Three new packages: one for the web, two for the phone. No library for motion, none for charts on the web, no player for
animation files.

## 2. Web

### 2.1 The project's policy, and what it decides

In production `script-src` is `'self'` alone: no inline script, no `unsafe-eval`, **and no `wasm-unsafe-eval`**. `connect-src` is
`'self'`. `style-src` allows inline styles. So:

- **Rive and dotLottie cannot run.** Both compile WebAssembly, which this policy blocks, and by default both fetch it from
  a public CDN, which `connect-src` blocks. They would need a security change, and that needs separate approval.
- The full `lottie-web` contains `eval`. Its light build does not.
- Libraries that write inline styles or add a `<style>` element are allowed.

### 2.2 The candidates

| Candidate | Version, date | Licence | KB gzip | RTL | Reduced motion | Policy | Verdict |
|---|---|---|---|---|---|---|---|
| **`echarts`** | 6.1.0, May 2026 | Apache-2.0 | 199.9 for the parts in use, 374.6 whole | none; axes stay, we place the rest | none; `chartMotion()` does it | passes | Kept in the study, **out** since our own drawings stand |
| `vue-echarts` | 8.4.0, Dec 2026 | MIT | not measured | – | – | – | No. Our components already do this |
| `d3-hierarchy`, `d3-sankey` | 3.1.3, 0.12.3 | ISC, BSD-3 | 2.0, 2.7 | neutral | none | passes | No. ECharts draws both. `d3-sankey` dates from 2019 |
| Recharts, Nivo, Tremor | 3.11.3, 0.99.0, 3.18.7 | MIT, MIT, Apache-2.0 | – | – | – | – | No. React only |
| **`@lucide/vue`** | 1.96.0, 23 Dec 2026 | ISC, part MIT | 1.9 for one, 7.0 for 60 | we mirror with CSS | still pictures | passes | **Add** |
| `lucide-vue-next` | 1.0.0 | ISC | – | – | – | – | No. **Deprecated**; its notice points to `@lucide/vue` |
| **`@floating-ui/dom`** | 1.8.1, 18 Dec 2026 | MIT | 5.5 | yes, it reads the direction | no motion | passes | **Add** |
| `reka-ui` | 2.13.1, 26 Dec 2026 | MIT | 36.6 for dialog, tooltip and tabs | yes | – | passes | Not now. We have our own dialog, tabs and select with tests. Look again if we need a searchable multi-select |
| `motion-v` (Motion for Vue) | 2.15.0, 20 Dec 2026 | MIT | 55.9 with layout, 37.4 the lazy way | neutral | `MotionConfig`, off unless set | passes | No, see 2.3 |
| `motion/mini` | 15.0.3, 15 Dec 2026 | MIT | 3.2 | neutral | by hand | passes | In reserve |
| `@vueuse/motion` | 3.0.3, Mar 2025 | MIT | 14.2 | neutral | by hand | passes | No. Slow maintenance |
| `@formkit/auto-animate` | 0.11.0, Nov 2026 | MIT | 4.1 | neutral | yes | passes | No. Vue's `TransitionGroup` does this |
| `animejs` | 5.1.0 | MIT | 14.3 | neutral | by hand | passes | No |
| `gsap` | 3.15.1 | its own "no charge" licence, not open source | 27.2 | neutral | by hand | passes | No |
| `@number-flow/vue` | 0.5.2, Jul 2026 | MIT | 6.1 | **its authors say RTL locales and non-Latin digits are not supported** | yes | passes | No |
| `lottie-web`, light build | 5.13.0, May 2025 | MIT | 46.8 | neutral | by hand | passes | No |
| `@lottiefiles/dotlottie-web` | 0.85.0 | MIT | 13.3 and 482 of WebAssembly | neutral | by hand | **blocked** | No |
| `@rive-app/canvas-lite` | 2.61.0 | MIT | 60.2 and 383 of WebAssembly | neutral | by hand | **blocked** | No |
| `@vue-flow/core` | 1.48.2 | MIT | 49.8 | – | – | – | No. **Deprecated**, moved to `@xyflow/vue`; `StepGraph.vue` is enough |
| `@dagrejs/dagre` | 3.1.5 | MIT | 17.0 | neutral | – | passes | In reserve, if a graph outgrows our columns |
| React Bits, Magic UI, Motion Primitives, shadcn/ui | – | see `REFERENCES.md` | – | – | – | – | React. Ideas only |

**`@lucide/vue` and our own icons.** `UiIcon.vue` holds about a hundred marks on the same grid of 24, with a line of 1.6 instead of 2.
It stays the *only door* to icons: pages go on writing `<UiIcon name="…">`, Lucide is imported in that one file, by name, with
`stroke-width` 1.6. Our own marks stay where they say something Lucide does not (consolidation, Odoo, the centres). The file's
comment explains why no library was wanted when two dozen marks were enough. The directive now covers every module, and only
named icons are bundled. The licence asks that its notice travel with the copies: add it to the project's third-party notices.

**`@floating-ui/dom`.** Keeps tooltips, menus and explanations inside the window in both directions. The browser's own means
(CSS anchor positioning) is too new: `anchor-name` needs Safari 26 and Firefox 147, `position-anchor` Safari 27 and Firefox 151.
Remove the package once those are common.

### 2.3 Why no motion library on the web

What we need, the browser and Vue already do:

| Need | Means | Support |
|---|---|---|
| Springs | CSS `linear()` curves, worked out once, see 5.2 | Chrome 113, Firefox 112, Safari 17.2 |
| Entering and leaving | Vue `Transition`, already used | all |
| Rows that change place | Vue `TransitionGroup`, already used in the dashboard builder | all |
| Card into page, moving tab mark | View Transitions within a page, with `view-transition-name` | Chrome 111, Firefox 144, Safari 18. Elsewhere the change is immediate and nothing is lost |
| Interruptible motion started by code | `element.animate()` | all |
| Movement in charts | `goesFrom()` and `fades()` of `lib/motion.js`, on `element.animate()` | all |

`motion-v` would add 56 KB for springs that can be interrupted and for shared identity. The one real gap is dragging with a
throw at the end, which the web version hardly needs. If it does, start with `motion/mini` at 3.2 KB.

### 2.4 Each idea: port, counterpart, or our own

| Idea | Decision | What the licence asks |
|---|---|---|
| Any component of React Bits | **No port.** Own work from the general idea | Commons Clause: its text also forbids redistributing "a ported version", and our repository is public |
| Number ticker (Magic UI, MIT) | Own: the digit turn, `TurningFigure.vue` | nothing, no code taken |
| Animated list (Magic UI, MIT) | Vue `TransitionGroup` | nothing |
| Animated beam (Magic UI, MIT) | Own SVG with `stroke-dashoffset`, on `StepGraph.vue` | nothing. A true port would have to carry the MIT notice |
| Sliding tab mark, morphing dialog (Motion Primitives) | View Transitions or CSS `transform` | The README says MIT but its licence file is missing: do not copy |
| Smooth tabs (Motion+) | Own | The source is paid and was not read |
| Side sheet, dialog, tooltip (shadcn, MIT) | Our `SheetSurface`, `UiModal` and `MetricHint`, with its measures | nothing |
| Bar race, drill-down (ECharts, Apache-2.0) | ECharts itself | keep its licence and notice |
| Animated icons (Rive marketplace, CC BY) | Own, two states in SVG and CSS | attribution if a file were ever used |

## 3. Phone

The lock file asks for Dart 3.14.3 and Flutter 3.47 or newer; the checks run on Flutter 3.50.3; iOS starts at 15. The project uses
`material_ui` and `cupertino_ui`, so every package must agree with those.

### 3.1 The candidates

| Candidate | Version, date | Licence | Fits our Dart and Flutter | RTL | Reduced motion | Verdict |
|---|---|---|---|---|---|---|
| **`fl_chart`** | 1.3.2, 27 Nov 2026 | MIT | yes, in use | axes stay, as we want | ours, through `Motion.allowed` | **Keep.** Line, bar, pie, scatter, radar, candles, **gauge** |
| `syncfusion_flutter_charts` | 36.1.30 | **commercial**; free only below 1 million USD revenue a year and with fewer than five developers | yes | – | – | **Refuse** |
| `graphic` | 2.7.0, Feb 2026 | MIT | yes | – | – | No. A second system for charts |
| `cristalyse` | 2.1.0, Dec 2026 | MIT | yes | – | – | No. Young, about 3,500 downloads a month |
| `community_charts_flutter` | 1.0.4, May 2024 | Apache-2.0 | declared yes | – | – | No. No release since 2024 |
| `flutter_echarts` | 2.5.0, Aug 2023 | stated as unknown | declared yes | – | – | No. A web page inside the application; old |
| `graphview` | 1.5.1, Oct 2025 | MIT | yes | – | – | No. Our own painter with fixed places |
| **`animations`** | 3.0.0, 19 Aug 2026 | BSD-3 | yes, with `material_ui` 1.x | to be tested, see below | by hand | **Add** |
| `flutter_animate` | 4.5.2, Nov 2024 | BSD-3 | declared yes | neutral | by hand | No. It invites an effect on everything |
| `rive` | 0.15.0, 24 Dec 2026 | MIT | yes | neutral | by hand | **Not now** |
| `lottie` | 3.8.2, 2 Nov 2026 | MIT | yes | neutral | by hand | **Not now** |
| `skeletonizer`, `shimmer` | 3.0.0, 4.0.0 | MIT, BSD-3 | yes | – | – | No. We have `Skeleton` and `PanelSkeleton` |
| `haptic_feedback` | 1.0.0, Dec 2026 | BSD-3 | needs AGP 9 and a Gradle migration | – | – | No. Flutter now has what we need |
| `smooth_sheets` | 1.4.0, Nov 2026 | MIT | yes | – | – | No. `showModalBottomSheet` with a draggable sheet |
| `animated_flip_counter` | 0.3.4, Apr 2024 | MIT | declared yes | – | – | No. Own digit turn |
| **`lucide_icons_flutter`** | 4.0.5, 27 Nov 2026 | MIT, icons ISC | yes | **yes**, each icon has a `Dir` form that mirrors | – | **Add** |
| `lucide_flutter` | 1.96.0, 23 Dec 2026 | MIT | yes | none found | – | Second choice. Newer icons, one font of 1.06 MB |

### 3.2 Notes

- **`animations`** gives four transitions that Flutter does not have in this form: a card that opens into its page (300 ms),
  shared axis, fade through, and a fade with scale for dialogs (150 ms in, 75 ms out). Its archive is 36 MB, but an application
  compiles only the Dart code it uses. Whether its horizontal shared axis reverses in Arabic **must be tested first**.
- **`lucide_icons_flutter`** contains Lucide 1.81.0, so its newest icons lag behind the web. Its notes say that seven fonts of about
  3.6 MB are cut to about 7 KB in a release build after a call to `LucideIcons.forceCompileTimeTreeShaking()`. **Check this on a
  real build before accepting it.** If it fails, use `lucide_flutter`. Both are the work of individuals. The
  application now uses about 160 different Material and Cupertino icons; replace them through one file of names, not page by page.
- **Haptics.** `HapticFeedback` in Flutter 3.50.3 has `selectionClick`, `lightImpact`, `mediumImpact`, `heavyImpact`, and
  `successNotification`, `warningNotification`, `errorNotification`. The application uses none of them today. Rule: only to confirm what the reader did.
- **Springs.** `SpringDescription.withDurationAndBounce` is in Flutter 3.50.3, so web and phone can share the same two numbers.
- **Rive and Lottie: may the files be used commercially?** Rive marketplace: CC BY, yes **with attribution**. LottieFiles free files:
  "Lottie Simple License", yes, attribution optional, changed files keep the licence. LottieFiles premium files are sold. The
  *runtimes* are MIT.
- **Why not now.** `rive` rests on `rive_native`, which **downloads prebuilt native libraries during the build**: a supply-chain
  question and more weight. Both need an artist to make original files, and stock files give the general look the
  directive refuses. Our figures are already drawn by painters. If original animation is commissioned one day, choose
  **`lottie`** (pure Dart, no native code), and keep its files in the application.

## 4. The two tables

*Exists* means that something in the project does the job today. *Partly* means it does so only for one case or only as a list.

### 4.1 The 20 kinds of chart (section 5)

KB is what the parts add to the ECharts already in use. The parts share code, so together they cost less than their sum.

| # | Kind | Web | KB | Phone | Exists |
|---|---|---|---|---|---|
| 1 | Animated KPI counters | Own digit turn, final value from the first frame | – | Own widget with the same rule | Partly: a cross-fade on both |
| 2 | Interactive area and line | ECharts line, `DataZoom` | 11.4 | `fl_chart` line with touch | Yes, without zoom |
| 3 | Revenue waterfall | `WaterfallChart.vue` | 0 | The bridge of the subscriptions page, on `core/waterfall.dart` | Yes |
| 4 | Cash flow | ECharts bars above and below nought, net as a mark, balance on its own small line | 0 | `fl_chart` bars, or one divided bar | Partly |
| 5 | Treemap | ECharts treemap | 13.7 | Own painter; on small phones a sorted list | No |
| 6 | Sankey | ECharts Sankey | 11.5 | A list of flows with bars; own painter on tablets | No |
| 7 | Heatmap | HTML table with stepped tints, ECharts only above some 500 cells | 0 or 13.6 | Own grid, as in `risk_grid.dart` | Partly: cohorts, risk |
| 8 | Radar | ECharts radar, **only** for scores on one scale, two shapes at most | 3.6 | `fl_chart` radar | No |
| 9 | Funnel | `FunnelBlock.vue`, bars from one edge with the loss in words | 0 | The same as rows | Web yes, phone partly |
| 10 | Calendar heatmap | `CalendarHeatmap.vue` | 0 | `TradingCalendar` | Yes |
| 11 | Forecast | `ForecastChart.vue` | 0 | `ForecastChart` | Yes |
| 12 | Geography | Sorted bars first; ECharts map with our own cut of Natural Earth | 26.8 and the map | Sorted bars | No |
| 13 | Gauge | Straight bar with a target mark; an arc in SVG for one figure only | 0 | The same; the gauge of `fl_chart` if needed | Partly: `ProgressBar` |
| 14 | Sparklines | `Sparkline.vue` | 0 | Own painter | Web yes, phone no |
| 15 | Interactive timelines | Own HTML for events; ECharts custom series for bars in time | 0 or 7.7 | Own vertical list | Partly: `TimelineBlock` and legal pages |
| 16 | Animated bars | ECharts bars or `BarList`; only the order moves | 0 | `fl_chart` or `BarList` | Yes, without change of order |
| 17 | Network | `StepGraph.vue` with fixed places; ECharts graph above some 40 nodes | 0 or 12.6 | Own painter with `InteractiveViewer` | Partly |
| 18 | Drill-down | Press, open, path above; `UniversalTransition` | 7.8 | Card opens into its page | Partly: by links |
| 19 | Period comparison | Second line dashed; dumbbell from the custom series | 0 or 7.7 | The same in `fl_chart` | Partly |
| 20 | Scenario comparison | Lines that part after today, table beside; tornado bars | 0 | Own painter, as in `what_if_screen.dart` | Partly |

**Maps.** World Atlas 2.0.2 (ISC, from Natural Earth, which is public domain) weighs 37 KB in its coarse form, **which leaves out
Bahrain**, and 224 KB in the finer one. Cut the Gulf from the finer one. Borders are a political statement: the owner should
see the map before it is used.

**`AriaComponent`** (1.1 KB) adds descriptions and *patterns* to series: the hatching for forecasts and prints. Add it at once.

### 4.2 The 18 motions (section 6)

| # | Motion | Web | Phone | Exists |
|---|---|---|---|---|
| 1 | Animated numbers | Digit turn, 240 ms, WAAPI | `AnimatedSwitcher` for each digit | Partly: cross-fade |
| 2 | Smooth data transitions | Rows by `TransitionGroup`; charts change at once or cross-fade | Implicit animations for place, not for amounts | Partly |
| 3 | Animated navigation | One mark that slides; page fade of 180 ms | Tab bar with a sliding mark, shared axis | Partly: page fade |
| 4 | Interactive tooltips | The panel of the drawing, over the chosen place | Touch in `fl_chart`, click at each new point | Partly |
| 5 | Springs | `linear()` | `SpringSimulation` | No |
| 6 | Shared element | View Transitions | `Hero`, `OpenContainer` | No |
| 7 | Animated charts | `goesFrom()`, from what stood there, 240 ms | `ChartReveal`, `ChartSweep` | Yes |
| 8 | Stagger | `.reveal--n`, 40 ms a step | `Interval` | Web yes, phone no |
| 9 | Notifications | `ToastHost` with `TransitionGroup` | `AnimatedList` | Web yes, phone no |
| 10 | Skeletons | the CSS `skeleton` | `Skeleton`, `PanelSkeleton` | Yes |
| 11 | Empty states | `StateBlock` with a drawing that moves once | `StateBlock` with a painter | Partly: still |
| 12 | Progress | `ProgressBar`, by `transform: scaleX` | `ProgressBar`, `TweenAnimationBuilder` | Partly |
| 13 | Success and error | Own SVG, the line of the tick draws itself, 240 ms; an error does not shake | Painter and haptics | No |
| 14 | Status indicators | Mark, word, and a slow pulse **only while work is running** | The same | Partly: `StatusChip` |
| 15 | Dialogs and side panels | `UiModal`, `SheetSurface`, with the spring | Bottom sheet, `showModal` | Yes, without spring |
| 16 | Haptics | none | `HapticFeedback` | No |
| 17 | Illustrations | Own SVG, coloured by tokens | The same drawings as painters | Partly: icons and the office |
| 18 | Light 3D | `three`, Virtual Office only | The drawn office | Yes |

## 5. The budget

### 5.1 Weight

Measured from the build in this tree: the main script of the application, `app-DL66KTtS.js`, is **940 KB gzip** (3.3 MB). ECharts was
a file of 154 KB and is gone; three.js is one of 145 KB. The first number matters more to speed than anything proposed here,
and dividing it (the texts of both languages are a likely part; this was not examined) should be a task of its own.

| What | At most, gzip |
|---|---|
| Every page, new packages and motion together | **20 KB** (icons 7, floating 5.5, motion and digit turn 3, room 4.5) |
| Our drawings, loaded only by pages that draw them | 30 KB for one page |
| A map | **0**: there is none |
| Animation players, WebAssembly, stock animations | **0** |
| 3D outside Virtual Office | **0** |
| Phone, growth of the release package | **300 KB**, to be measured before and after |

### 5.2 Time

The four durations of `docs/DESIGN_SYSTEM.md` §5 stay: 120, 180, 240 and 320 ms. Enter with `cubic-bezier(.2,0,0,1)`, leave with
`cubic-bezier(.4,0,1,1)`. Three springs are added, the same on web and phone, said as duration and bounce. The other columns
were computed for a mass of 1.

| Spring | Duration, bounce | Stiffness, damping | Settles | Passes the end by | For |
|---|---|---|---|---|---|
| `snap` | 200 ms, 0 | 987, 62.8 | 240 ms | 0 | Tab mark, switch, pressed state |
| `settle` | 300 ms, 0 | 439, 41.9 | 360 ms | 0 | Rows that change place, card into page |
| `sheet` | 380 ms, 0 | 273, 33.1 | 450 ms | 0 | Bottom sheets and side panels |

On the web, all three share one curve with a different duration (240, 360, 450 ms):

```css
--spring: linear(0, .082, .243, .413, .562, .682, .774, .841, .89, .925, .949, .965, .977, .984, .99, .993, 1);
```

Further rules:

- **Nothing that stands for money passes its end.** No bounce on bars, lines, figures or progress.
- Leaving takes at most two thirds of the time of entering.
- Stagger: 40 ms a step and five steps at most, as `.reveal--1` to `--5` in `app.css` already do; first arrival only. The whole
  page stands still within 520 ms.
- A loop is allowed only while real work is running, at 1.6 s or slower. It ends with the work.
- Movement of 4 to 8 px, scale from 0.96. Never from 0.
- Reduced motion: no movement. Content is there at once, or fades within 120 ms. No information is carried by motion alone.
- Haptics: `selectionClick` for a new point, tab or company; `successNotification` for what is saved or approved; `errorNotification`
  for a refusal. Never when data simply arrive.

### 5.3 60 frames a second

- A frame has 16.7 ms; keep our own work under 8 ms. On screens of 120 Hz a frame has 8.3 ms.
- Move only `transform` and `opacity`. Never `width`, `height`, `top`, `box-shadow` or `filter: blur`. Set `will-change` only during the motion.
- One large movement at a time, and at most twelve small ones. Reduce the number of points before drawing.
- Phone: a `RepaintBoundary` around each chart, no `Opacity` over large trees, no `saveLayer` in painters, and painters that say truthfully in
  `shouldRepaint` when they changed.
- Measure on a middle-class Android phone in profile mode, and on the web with the processor slowed four times. Accept when 95% of
  frames are in time. A build that passes proves nothing about this.

## 6. Open points

1. **For the owner:** digit turn (recommended) or a true count-up, which changes the rule of V3 §45.
2. **For the owner:** the map, once drawn, because of its borders.
3. Before accepting them: the size of the icon font in a release build, and the direction of the shared axis in Arabic.
4. `StepGraph` and the custom painters carry the network of agents. If more than about 40 nodes must be shown, look at `dagre` again.
