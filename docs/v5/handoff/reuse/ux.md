# `ux`: what pages are built from, on the web and on the phone

Web: `backend/resources/js/`, phone: `mobile/lib/`. Read first: `components/legal/README.md`, `ui/screens/legal/README.md`.

## 1. One entry with grouped pages inside

The legal centre is the pattern, written for `/legal` by name; `web` and `phone1` make it take a second centre, once.

| Part | Web | Phone |
|---|---|---|
| List of pages | `lib/legalModules.js`: `LEGAL_GROUPS`, `LEGAL_MODULES` (`{to, key, group}`), `PAGES_WITHIN` (found by name, not in the navigation) | `ui/screens/legal/legal_modules.dart`: enum `LegalModule`; `legal_pages.dart` |
| What this reader sees | `legalNavigation(opens, path, resting)`: groups with their pages, empty ones left out | `legalNavigation(...)`: group to pages |
| Where the entry leads | `wayIntoTheCenter(opens)`: an address, or null and no entry | the same |
| Entry and frame | `components/SideNav.vue`, `pages/legal/LegalCenter.vue` | `ui/screens/shell_screen.dart`; no frame |
| A page | `components/legal/LegalPage.vue`: `title subtitle entity several period follows whose within`, slots `actions choices default` | `LegalPage(module, title, auth, filters, regions, entity, several, period, follows, actions, floatingAction, foot)` |

**A new page**: a row `new Page('strategy.brands', '/strategy/brands', [P::STRATEGY_VIEW], [<names of the routes it opens with>])` in `app/Domain/Navigation/Pages/*.php`; `php tools/navigation/table.php`; a line in `router.js` by the same name, **without a permission**; a row of the centre's list. Its name in both languages.
- `/auth/me` gives `user.pages`: `open`, `partial` (some sections closed) or `off`; a closed page is absent. The menu, search and every link ask `useOpenable()` (an address, or null: then draw the words, not a link) or are an `OpenableLink`.
- A section that needs more: `parts:` in the row, its name in `lang/{en,ar}/pages.php`, `<ClosedPart part="…"/>` where it would stand.
- `off` is known under `/legal` only (`Page::capability()`): V5's switch has to be added there.
- `X-Authority` on each answer is another mark when rights changed: `stores/auth.js` drops the answer, reads `/auth/me`, asks the GET once more. A page does nothing for it.
- **Phone**: the same rows. `auth.opensPage('strategy.brands')` decides whether there is an entry, a row that leads somewhere or a button; a screen is pushed inside `OwnPage(page: …)`, which closes it and says why when the right is taken away; a closed section stands by its name and is not asked for. No permission of a page stands in the app (`reader_pages_test`, which reads the files: add yours to its list). A permission is asked for an act only.
- `ModuleTabs` divides a page; `within` in the route gives a record its way back.

## 2. Company, entity, period

- **Company.** `stores/filters.js` holds `companies`; `api/client.js` adds `companies[]` to every request, a page never passes it.
- **Loading, web**: `useResource((signal, ...args) => api.x(...), { immediate, ready, also })`. Who reads and which companies are part of the question by themselves: when they change the answer goes before anything is drawn, a late one is dropped, the last question is asked again. `also: () => […]` holds what the page narrows by; until the new answer comes `isEarlier` is true and `ResourceState` dims the old one. `ready: () => bool` says whether there is a question. `useCompanyResource(loader, also)` and `useEntityResource(loader, also, { several, alone })` also ask by themselves.
- **No watcher for companies and no answer in a `ref` of the page.** What must be kept is dropped in a watcher on `filters.companies` with `flush: 'sync'`.
- **Loading, phone**: `AsyncView(load:, builder:, also:)`, `AsyncSection(load:, builder:)`, `PagedList(fetch:, …)`: they stand under `ReadingScope` and need nothing more. A state that loads by hand takes `with FollowsReading` and gives `forgetAnswer()` and `asksAnother()`.
- A new choice in view (market, brand) lives in the address as `useLegalView(follows)` keeps country and day, and is part of `also`.
- **Entity**: `useLegalEntity()`, `EntityPicker`; phone `state/legal_scope.dart`. Several together only for who may combine: `useEveryEntity()`, `EachCompany` says what was left out. Period: `filters.query`.

## 3. Figures and charts

A figure is the server's envelope (`state`, `amount` as a **decimal string**, currency, decimals, `reason`). A client never adds, converts or rounds: `lib/money.js`, `lib/format.js::sumDecimalStrings`; phone `MoneyText`.

| Question | Web | Phone |
|---|---|---|
| One figure | `FigureValue(metric, kind, signed)` | `Figure(label, metric, …)` |
| The one a page is about | `LeadFigure(label, metric, kind, statement)` | `LeadFigure(label:, metric:, kind:, verdict:)` |
| A row of them | `FigureStrip(figures: [{key, label, metric, kind, to, tone, note}], basis)` | `FigureStrip(figures:, basis:)` |
| With change | `MetricTile(label, metric, percent, points, kind, icon, to)` | `MetricTile(label:, metric:, change:)` |
| Any metric by a dimension | `AnalysisChart(kind, rows, metric, definition, currency, grain, dimension, meta)` | `AnalysisSeries`, `AnalysisRanking` |
| Over time | `TrendChart(points: [{bucket, value, count}], currency, decimals, grain, partialFrom)` | `TrendChart` |
| With forecast | `ForecastChart(history, points, currency, grain, anomalies)` | `ForecastChart(forecast:)` |
| Totals, ranks, targets | `WaterfallChart(steps, currency)`, `BarList(rows, currency)`, `ProgressBar(percent, tone, label)` | rows, `BarList`, `ProgressBar` |

- A missing value is its reason in words or a gap, never nought. An estimate arrives as `estimated` or `range` with a basis and is marked by itself.
- There is no scatter, map, radar or matrix. A new one copies `TrendChart.vue`: colours, dashes and markers of `lib/chartPalette.js`, `lib/motion.js`, a table for screen readers. The phone paints by hand (`fl_chart` is refused).

## 4. Lists, records, tables

- `DataTable(columns: [{key, label, sortable, numeric, …}], rows, state, sort, direction, rowTo, totals, most)`, slots `cell-<key>`; sorting is the server's; a row becomes a card on a narrow screen. `rowTo` may give null.
- `useLegalList(loader, names, follows, {several, also, under})` keeps filters and page in the address, with `FilterBar`, `TablePager`; it goes back to page 1 for another company. Phone `SearchedList`.
- Dated facts: `DatedRecords(records, mayWrite, proposed, correctable)`; confirmed and proposed never look alike. Comparing: `ComparisonTable.vue`, `FigureTable.vue`.

## 5. Forms and acts

- A form is a list of fields `{key, type, label, required, options, when}` (`lib/formFields.js`): in a dialog `useDialog()` with `LegalDialog`, on a page `PlainForm(action, fields, held, send)`; phone `FormSheet(title:, action:, asks:, send:)`. A refusal stands under its field; `meta.waits` means "waits for approval", never "saved". `ApprovalDialog(approval, desk)`.
- One press: `useAct()`. Dialogs and act sheets with typed words ask before they go; a page of writing uses `useUnsaved(isUnsaved)`, phone `AsksBeforeLeaving`.

## 6. Reports, files, search, assistant, words

- `ReportLink(report, of)`, `useDownload().download(fetch, name)`. `SearchBox`; on the phone a kind of record without a branch in `search_screen.dart` opens nothing, and a kind of source of an answer without one in `assistant_screen.dart` neither. Assistant: `AskPanel`, one in the product.
- Words: `i18n/en.js`, `ar.js`, `l10n/strings.dart`; `t(key, values)`, `tn(key, count)`. A key made from a code has every value in both languages. Latin names in `<bdi>`, figures `.num`.
- States: `ResourceState`, `StateBlock`; phone `AsyncView`, `StateBlock`. Empty, not measured, refused, off, offline and failed differ.

## 7. What a new page falls under

| Test | Wants |
|---|---|
| `PageRegistryTest` | the row asks what its addresses ask; names; `testing/pages.json` made anew |
| `pages/companySwitch.test.mjs`, `company_switch_test.dart` | every page of router and navigation, opened, then another company with the answer held back: nothing of the first stays. Requests of no company are in the short list on top |
| `router`, `links`, `beforeTheCenter` | links by right, old pages where they were |
| `lib/legalModules.test.mjs`, `legal_frame_test.dart` | list and routes are one set, web and phone in one order; **no main entry whose address holds assist, workspace, /ask, chat or review** |
| `pages/legal/parityDocument.test.mjs` | each page with its phone screen, or why there is none |
| `sharedParts.test.mjs`, `legal_shared_parts_test.dart` | no store, chart or table of its own; a page at most 320 lines, a Dart class 520. Add your folder |
| `pagesLoad`, `tokens`, `layout`, `contrast`, `rawMarkup`, `moneyPrecision`, `chartNulls`, `refusals` | tokens only, no `v-html`, no fixed decimals, no `?? 0`, no error read by hand |
| `i18n.test.mjs`, `manifest.test.mjs`, `strings_parity_test.dart` | each key in both languages; the lead makes the manifest |
| `navigation_test`, `loading_states_test` | every destination opens, a skeleton and no spinner |

Your own: `openPage(path, { answers, companies, selected, permissions })` of `testing/openPage.mjs` with `page.choose([2])`, `page.asked`, `page.text()`, `NOT_YET`; phone `openLegalScreen(tester, module, answers:)` of `test/legal_screen.dart`.

## 8. How pages stay short

The answer first (`LeadFigure`, `FigureStrip`), then the first few with a press for the others (`FirstFew(rows, most, named)`), what nobody needs at once in `FoldedPart` with its count, a record on a page of its own. Late, open or refused is never folded.
