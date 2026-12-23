# Feature parity: web, iOS and Android

The rule this file exists to enforce is section 41 of the V2 brief: *"Do not build a reduced
mobile companion."* Every business-facing surface belongs on all three clients. The intended
exception is administration — creating users, pasting an Odoo API key, editing roles — which
stays on the web, because those screens handle secrets and are used at a desk.

**A row is not complete because the endpoint exists.** The verification columns record what
was actually looked at: a rendered page or a photographed screen, not a reading of the source.

Legend — Implemented: ●  Partial: ◐  Not started: ○  Web-only by design: ▣

| Surface | API | Web | Flutter | Web verified | Mobile verified | Notes |
|---|---|---|---|---|---|---|
| Sign in, two-factor, forced password change | ● | ● | ● | rendered | photographed | |
| Biometric lock | — | ▣ | ● | — | photographed | A browser tab has no equivalent. |
| Server address setup | — | ▣ | ● | — | photographed | The web is served by its own backend. |
| Dashboard | ● | ● | ● | rendered | photographed | |
| **Data-honesty banners: demo, never read, sync failing, older than expected** | ● | ● | ● | rendered | widget tests | The row this file was missing, and its absence is how the two clients diverged for a whole cycle: the web drew a danger banner over a response whose data had never been read from Odoo and the handset drew nothing, which no row here could catch because no row here mentioned banners. Both clients now read the named datasets as well as the response-level state, so a response that has never read one dataset and last read another a month ago says *both* — `Freshness::overall()` files every sync step under exactly one of failing / never-read / late, and two populated lists are two different datasets. The web rule is `resources/js/lib/freshness.js` (it lived inside a single-file component, which nothing in this repository can mount, which is how it stayed wrong); the handset's is `FreshnessBanners` in `ui/widgets/metrics.dart`. **Verified differently on the two clients:** the web four-banner case was rendered in Arabic, English, dark and at 414 px with the console read; the handset is covered by `test/freshness_banner_test.dart` feeding the same payloads, and is *not* in the golden screenshots. |
| Sales analytics | ● | ● | ● | rendered | photographed | One headline, five qualifying figures, the trend, the ranking panel and the calendar. The five fixed top-five lists it used to carry are gone. |
| **Ranking panel: any figure, any breakdown, seven orders, five page sizes** | ● | ● | ● | rendered | photographed | Identifiers only, to `POST /analytics/query`. Both clients send the same shape, so a ranking on a phone is the ranking in a browser. |
| **Ranking by movement: largest rise, steepest fall, fastest growth, steepest decline** | ● | ● | ● | rendered | photographed | `change:` and `change_percent:` are two different questions; both are offered, neither stands in for the other. |
| **Drilldown with a trail, and a row that opens its own record** | ● | ● | ● | rendered | photographed | Web: breadcrumb buttons, verified by driving a real browser. Mobile: chips. A breakdown whose rows have a page of their own says so instead of promising a drilldown. |
| **Trading calendar: a square a day, quantile scale** | ● | ● | ● | rendered | photographed | Time runs left to right in both languages. A day with no trade is an outline, never a fill. |
| **Busiest and quietest trading day, days with no trade, share by weekday** | ● | ● | ● | rendered | photographed | The weekday share is withheld below 28 days; only the proportion is printed, never a total. |
| Export of an ad-hoc ranking as displayed | ● | ● | ● | `POST /analytics/query/export` | `AdHocExportTest`, `ranking_test.dart` | CSV, XLSX and Arabic PDF of the view on the screen — the same query body, re-run server-side, never a file assembled from the rows in memory. `scope=page` by default, `scope=all` for every group behind it. Web: three buttons under the list with the whole-set choice beside them. Phone: a sheet, then the handset's share sheet. Needs `reports.export`. |
| Finance analytics | ● | ● | ● | rendered | photographed | |
| Inventory analytics | ● | ● | ● | rendered | photographed | |
| **Statistics Centre** | ● | ● | ● | rendered | photographed | 26 declared panels, 8 sections. |
| **One panel in full, re-sorted and re-bucketed** | ● | ● | ● | rendered | photographed | Web: the Explorer. Mobile: `PanelScreen`. |
| **Data Explorer** | ● | ● | ● | rendered | photographed | |
| **Saved analyses: list, open, save, delete** | ● | ● | ● | rendered | photographed | |
| **Reports Centre: catalogue, run, re-group, re-sort, draw** | ● | ● | ● | rendered | photographed | 34 declared reports in 5 categories. An unavailable report is listed with its reason, not hidden. |
| **Tax reports (14)** | ● | ● | ● | rendered | photographed | The whole tax section, behind `finance.view`. A grouping whose values are codes is printed as words in the reader's language on both clients, from the vocabulary the answer carries. |
| **Company tax settings, and which return line each tax is reported on** | ● | ● | ● | rendered | not yet | Web-only until V4, which put it on the phone as well (`tax_settings_screen.dart`). The reports it feeds, and the review of where it disagrees with the books, are on both clients. `/admin/tax` — `TaxPage.vue`, behind `admin.manage_settings`, calling all four `tax.*` routes. **This row said `rendered` while no screen existed** (TAX-02): the routes had been written and nothing on either client called them, so the only writer of `tax_category_assignments` was the controller and *Tax by return line* could answer nothing but `unknown`. Now rendered in Arabic and English, light and dark, and at 414 px — `tools/screens/shots/tax-settings-*`, over payloads `TaxScreenFixtureTest` captures from the controller. |
| **Saved report setups: list, open, save, delete** | ● | ● | ● | rendered | photographed | Configuration only — no page number, no SQL. Re-authorised on every run. The handset sheet is `mobile/test/shots/reports-saved-setups-*`, four pictures: this row claimed `photographed` for a while when nothing in the shot harness opened the sheet, which `parity-saved-and-standing-sheets-not-photographed` caught. |
| **Standing report deliveries: list, create, pause, delete** | ● | ● | ● | rendered | photographed | One file per slot; every delivery revalidates the owner. The handset sheet is `mobile/test/shots/reports-schedules-*`, four pictures showing a sent delivery with the time it last ran and one that has not run yet, each row carrying its own pause and delete. Added for the same reason as the row above. |
| **Outlook: projection, its method and its measured error** | ● | ● | ● | rendered | photographed | `/outlook` and `OutlookScreen`. Deterministic arithmetic, no model. See `docs/v2/FORECASTING.md`. |
| **Outlook: the methods that were beaten, with their errors** | ● | ● | ● | rendered | photographed | Web shows MAE, MAPE and RMSE in a table; the phone shows MAE and MAPE in a list, same figures. |
| **Unusual periods, with the gap and no claimed cause** | ● | ● | ● | rendered | photographed | Rings on the measured line on both clients, then the figures. |
| **What the history is missing: unmeasurable, unfinished, and past the page** | ● | ● | ● | rendered | `outlook_test.dart` | Three sentences under the chart, on both clients, in both languages: buckets the mirror could not measure, trailing buckets still filling up, and — new — the oldest buckets of a window longer than one page of the engine. The third exists because the page used to be taken from the *oldest* end: a 600-day window was fitted on days 1–500 and projected forward from three months ago, with the chart simply stopping early. The page comes from the recent end now and `meta.buckets_dropped` says how many fell off the far one. The handset's rendering is asserted in the Flutter harness, including the Arabic dual, rather than photographed. |
| **Why a figure is missing, in words rather than a code** | ● | ● | ● | rendered | `metric_reason_test.dart` | Sixteen refusal codes — `never_synced`, `before_coverage`, `missing_exchange_rate` and the rest — each with a sentence in both languages on both clients. The handset had none of them: it printed `reason` straight onto the screen, so a business owner saw `never_synced` under a blank tile, in Arabic too, while the web has shown the sentence since cycle 1. `Metric.reasonText` now applies one rule in one place — dictionary first, because it is translated; the server's own `detail` / `detail_ar` as the fallback for a code this build has no entry for. Both clients' dictionaries are pinned against the server's constant list by a test, so a reason added server-side without a sentence fails a test rather than reaching a reader. |
| **A period older than the imported history** | ● | ● | ● | rendered | `CoverageHorizonTest` | An absent bucket in a window reaching past the backfill is `before_coverage`, not `0.000`. Before this, a chart drew a flat line along the bottom for a year nobody had read and the projection was fitted on it. The complementary half is held too: a quiet period *inside* the imported history is still a zero, because a week with no trade is a measurement. Server-side rule, so both clients and the AI's analytics tool inherit it; the sentence beside the chart is the existing "could not be measured" note, which this is what finally makes fire for an ordinary revenue series. |
| **A target whose achievement cannot be measured** | ● | ● | ● | rendered | `TargetApiTest` | The target is shown, the progress is not drawn, and the card says why. Both clients used to coerce an unavailable percentage to `0` — an empty bar and a chip reading 0.00%, so an owner who was in fact meeting a target saw a flat failure. The server also reported the three derived figures as `no_target_set` when a target was plainly set, pointing the reader at the wrong fix; they now carry the achievement's own reason. |
| Global filters: period, companies, currency | ● | ● | ● | rendered | photographed | |
| **Tax presentation (4 forms)** | ● | ● | ● | rendered | photographed | |
| Orders list and order detail | ● | ● | ● | rendered | photographed | |
| Invoices list and invoice detail | ● | ● | ● | rendered | photographed | |
| Products list and product detail | ● | ● | ● | rendered | photographed | The detail page opens on how the product sells; the catalogue fields are kept at the foot. |
| **How one product sells: revenue, quantity, orders, buyers, each against the comparison** | ● | ● | ● | rendered | photographed | One `GET /products/{id}` answer, assembled by the BI engine. Neither client works out a figure. |
| **What one product earns: profit, margin, average selling price, discounts** | ● | ● | ● | rendered | photographed | Profit always states how many order lines in the period carry a cost, and how many do not. |
| **Returns against one product** | ● | ● | ● | rendered | photographed | One sentence with quantity, value and rate — not three tiles of zero when there were none. |
| **One product's revenue over time, at a suggested grain** | ● | ● | ● | rendered | photographed | A period that cuts a bucket short is named in words and drawn dashed on both clients. |
| **Who buys one product, ranked, with the units each took** | ● | ● | ● | rendered | photographed | Top five of the period, with the full count of buyers stated. |
| **Where one product's stock sits, by warehouse** | ● | ● | ● | rendered | photographed | Available and on hand per warehouse with a total row, and a note that it is a reading now, not a sum over the period. |
| Customers list and customer profile | ● | ● | ● | rendered | photographed | |
| **Segment distribution, ten rows with counts and revenue** | ● | ● | ● | rendered | photographed | A second view of the customers page on both clients, not a module of its own. Its window is its own and both clients say so. |
| **Drilldown into one segment's members** | ● | ● | ● | rendered | photographed | Web: a table under the distribution. Phone: a card under the bars. |
| **Band table and the full rule table** | ● | ● | ● | rendered | photographed | Web: a `<details>` disclosure. Phone: an `ExpansionTile`. Both read the rules out of the answer rather than hard-coding them. |
| **Segment and its evidence on one customer** | ● | ● | ● | rendered | photographed | The label, the rule that fired, and one line per dimension with its measurement and band. |
| **Settlement history on one customer** | ● | ● | ● | rendered | photographed | Average, median, earliest, latest, on-time, the four unmeasured counts, and the caveat the server sends. |
| **Slowest to settle, ranked** | ● | ● | ● | rendered | photographed | Web: a table on the finance page. Phone: a card on the finance screen. Neither client asks for it without `finance.view_receivables`. |
| **Segmentation thresholds** | ● | ▣ | — | — | — | API only so far on both clients: `PUT /customers/segments/thresholds`, behind `admin.manage_settings`. No editing screen on either client yet; the thresholds in force are printed on both. |
| Suppliers list and supplier profile | ● | ● | ● | rendered | photographed | |
| Purchase orders list and detail | ● | ● | ● | rendered | photographed | |
| **Stock balances, by warehouse** | ● | ● | ● | rendered | photographed | A warehouse picker on both, fed by `GET /inventory/warehouses`, and on both a search and an on-hand-only switch. |
| **Lot and expiry list** | ● | ● | ● | rendered | photographed | A second view of the stock screen on both clients, with its own search and an already-expired filter. Lots are not warehouse-scoped, so neither client offers a picker there, and the phone drops the warehouse choice when the view changes rather than ignoring it. A date already past is said in words — *Expired 24 days ago* — not only in red. |
| **Payments list and payment detail** | ● | ● | ● | rendered | photographed · widget tests | Internal transfers excluded by default, named on screen, switchable. The detail says what each payment settled, or why that cannot be shown. A transfer status Odoo never recorded is a third state and not a quiet *no*: it is withheld from the default list, counted separately from the transfers, and shown as *unknown* rather than as *not a transfer*. The two verification words are both true and mean different things — the web states were rendered and looked at, the mobile chip and its heading were asserted in the Flutter harness and no picture of them was taken. |
| **Deliveries list and delivery detail** | ● | ● | ● | rendered | photographed | Kind filtered by permission; the date basis is named on both clients. |
| **Targets: list, set, edit, delete** | ● | ● | ● | rendered | photographed | The whole screen, not a reader's copy of it: setting and deleting are on the phone, behind `targets.manage`, and a reader with only `targets.view` is offered nothing to press. Editing offers the amount, the currency and the note on both clients, and reads the figure and the period back, because the server refuses to change either. Progress stays on the dashboard, measured once. |
| Global search | ● | ● | ● | rendered | photographed | |
| Report exports: run, history, download | ● | ● | ● | rendered | photographed | csv, xlsx and Arabic pdf, from the Centre and from the exports screen. Mobile streams to disk and shares natively; its exports screen is now named *Exported files*, the word *Reports* having gone to the Centre. |
| **A long report: queued, watched, stopped** | ● | ● | ● | `BoundedExportTest` | `exports_test.dart` | A range longer than a quarter is handed to a worker instead of being built inside the request, which answers 202 with a row in `queued`. Both clients then watch the row — refreshing while anything is in flight, showing `progress_rows` in the column where the total will land — and offer one stop, `POST /exports/{id}/cancel`, which both describe as taking effect at the next block of rows rather than instantly, because that is what it does. A stopped run reads *Stopped* / *أُوقف*, not *Failed*. Web polls every 2.5 s and stops as soon as nothing is in flight; the handset's watch used to give up after 24 seconds, which was the whole of an in-request build, and now lasts as long as the screen does. |
| **A file whose access has since been withdrawn** | ● | ● | ● | `ExportRevocationTest` | `exports_screen.dart` | A file is kept for 48 hours and is re-authorised on every fetch, not only when it was written: the companies it covered must all still be in scope, and the figures in it must still be the reader's to see — the catalogue's rule for a declared report, the metrics on the row for a view the reader assembled themselves. The history keeps the row, because the owner ran it, and both clients drop the download affordance and say which of the two kinds of access went: *a company you no longer have access to*, or *figures your role no longer includes*. Two keys, `exports.revoked_company_revoked` and `exports.revoked_not_permitted`, in both languages on both clients, pinned by a test on each side because the key is built from a server reason code and neither scanner can see an interpolated key. |
| Notifications list and read state | ● | ● | ● | rendered | photographed | Scoped on every read, not only when the alert was written: a notification about a company the reader has since lost leaves the feed, the unread count and *mark all as read*. A platform alert carries no company and stays. Nothing was needed on either client — the server simply stops sending it — and `premier:prune-notifications` drops a read one after 90 days and an unread one after four times that, so the feed is not an archive of figures nobody re-checks. |
| Push delivery | ● | — | ◐ | — | — | Blocked on OWN-07 (Firebase project and APNs key). |
| **KPI definitions reference** | ● | ● | ● | rendered | photographed | The whole catalogue on both clients, searchable in either language and filtered server-side to what the role may see. Mobile also states each figure's basis beside the figure, which it did before; the catalogue is the page that answers "and what does that one mean". |
| Settings: language, theme, sessions, devices | ● | ● | ● | rendered | photographed | |
| Admin: users, roles, companies, brands, thresholds | ● | ▣ | — | rendered | — | Web-only by design. |
| Admin: Odoo connection and sync | ● | ▣ | — | rendered | — | Web-only by design: handles the API key. |
| Admin: audit log | ● | ▣ | — | rendered | — | Web-only by design. |

## What "verified" means here

**Rendered** — the page was loaded in a real browser by `tools/screens/shoot.mjs` against
recorded API answers, photographed at the viewports in `tools/screens/README.md`, in Arabic
and English and in light and dark, and the resulting pictures were looked at. The console was
checked for errors on every run.

**Photographed** — the screen was built by `mobile/test/screen_shots.dart` against the *same*
recorded answers, in the same four language/theme combinations, and the pictures were looked
at. The Statistics Centre is photographed on a tall surface rather than a handset viewport, so
that the panels below the fold are in the picture: the cycle-1 audit missed defects precisely
because its screenshots cropped them.

**Widget tests** — weaker than either, and written here only where it is the truth. The widget
was built in the Flutter test harness and its output asserted, but no picture was taken and
nobody looked at one. A row carrying this word is a row where the handset's behaviour is
pinned but its appearance is not, and that is worth knowing before trusting it.

None of these is a device test. Nothing in this file claims an iOS build: see
`docs/RELEASE.md` and OWN-08.

## The AI Core

| Surface | Web | iOS / Android | Note |
|---|---|---|---|
| Is the assistant available, and why not | ✅ `/admin/ai` and `GET /ai/status` | ✅ `AssistantScreen` | The same narrow reading on both — ready, and the blockers as sentences the server wrote. Neither client decides what counts as ready, and neither offers a box to type in until it is |
| What the assistant can look up | ✅ `GET /ai/capabilities` | ✅ | Same endpoint, same permission filter |
| **Asking, and the answer as blocks** | ✅ rendered | ✅ photographed | Paragraph, list, figures, table and note on both. A block type a client does not know is dropped rather than guessed at |
| **A shortened table says five of how many** | ✅ rendered | ✅ photographed | `total_rows` is the count of groups before the cap, so both clients can say it |
| **Sources that open the record they cite** | ✅ rendered | ✅ photographed | The application builds and validates every link; a path the model invented opens nothing. Mobile pushes the customer, product or supplier screen; the web routes to the same page |
| **A refusal is drawn as a refusal** | ✅ rendered | ✅ photographed | Chip plus the server's own sentence, not a silent empty answer |
| **Conversation list, open, delete** | ✅ rendered | ✅ photographed | Deleting asks first on both clients, and takes the turns with it: no endpoint returns a deleted conversation |
| **A title the reader may no longer read** | ✅ rendered | ✅ photographed | A conversation's title is written from its first question, so it can name a customer or a company — and unlike a turn, it was shown in the list whatever the reader's access had become since. The companies in scope when the title was typed are now stamped beside it, re-checked on every listing, and a title the reader has lost is withheld in favour of its own words — *Withheld* on both clients, not *Untitled*, which would say the owner never named it. A rename is judged on the access held when the new title was typed, not the old one's |
| **Turns hidden by a permission since taken away** | ✅ rendered | ✅ photographed | Counted and named on both, never quietly dropped |
| **What needs you (Insights Centre)** | ✅ rendered | ✅ photographed | `GET /insights` on both. Severity, the arithmetic behind each finding, the figures, and a separate list of what could not be checked and why |
| **Asking out loud** | ✅ rendered | ✅ photographed | `POST /ai/conversations/voice/transcribe` on both. The recording goes to the owner's own gateway; neither client touches the device recogniser, and a test on each side reads its own source and fails if one reappears. §33 |
| **The transcript is handed over, never asked** | ✅ rendered | ✅ photographed | The words land in the composer unsent, under the sentence that says to read them first. `confirm_before_asking` comes from `GET /ai/capabilities`: the server's decision, not a client's manner |
| **One recording, one way to end it** | ✅ rendered | ✅ photographed | A strip with the word *Recording*, a clock that stays left-to-right in Arabic, a level that moves with the voice, **Discard** and **Stop**. The control that started the recording does not also end it |
| **A mis-heard language is said plainly** | ✅ rendered | ✅ photographed | *"Heard as ⁨Arabic⁩, which is not the language you chose"* — capitalised and bidi-isolated the same way on both, so a figure or a code cannot move inside the sentence |
| **Nothing is kept** | ✅ | ✅ | Streamed from the request's temporary file on the server; deleted on the handset whether the upload succeeded, was refused, or was abandoned. Three tests check the file is gone on disk |
| **Reading an answer aloud** | ✅ rendered | ✅ photographed | Device speech on both — `speechSynthesis` in the browser, `flutter_tts` on the handset — because the words are already on the screen and sending them out again would disclose them twice. Prose, notes, lists and figures are read; a table is not |
| **No approved model means no microphone at all** | ✅ | ✅ | `GET /ai/capabilities` decides, and both clients read it from there. A control that is always present and always refuses teaches the reader the feature is broken rather than not configured |
| **Attaching a file, and what was read out of it** | ✅ rendered | ✅ photographed | `POST /ai/conversations/attachments` on both. The server reads the file and says what it got; neither client decides anything about a file it has not seen. §34 |
| **A file nothing could be read from says so** | ✅ rendered | ✅ photographed | A scan with no text layer is named, kept, and explained in the server's own sentence. It cannot be carried on a question — there is nothing to carry — and the control for it is disabled rather than silently ignored |
| **A file carrying instructions for the assistant is flagged** | ✅ rendered | ✅ photographed | The attempt is printed where the reader can see it, in both languages. Contents reach the model as quoted material inside a fence and are never acted on |
| **Choosing which files a question is about** | ✅ rendered | ✅ photographed | A checkbox on the web, a chip and a sheet on the handset — a phone pattern, the same decision. The server re-checks every id against the reader and the conversation |
| **The files a past question carried, on the question** | ✅ rendered | ✅ photographed | Under the bubble on both, so an answer drawn partly from a document is not mistaken for one drawn from the ledger alone |
| **Downloading a stored file** | ✅ rendered | ✅ photographed | Streamed on both; the handset writes it to disk a chunk at a time and hands it to the share sheet, never holding it whole |
| **Deleting a file deletes the bytes** | ✅ rendered | ✅ photographed | Asked first on both. Deleting the conversation removes its files too |
| **Opening the assistant from inside a module, about the thing on the screen** | ✅ rendered | ✅ photographed | `POST /ai/conversations/ask` takes a `context` — kind, id, range, currency, tax — and an `intent`. The server resolves the record, writes the question itself, and answers in a side panel on the web (§42) and a sheet on the handset (§43). Both send the same payload and neither sends a label, a question or a company list: `askAbout.js` and `ask_about.dart` are mirrored, and a test on each side fails if either starts sending them |
| **What the subject was, above the reader's own question** | ✅ rendered | ✅ photographed | The record the server resolved, its reference, the period and the currency — stored on the turn as `asked_about` and drawn from the stored turn, not reconstructed by the client. The reference is kept whole: a code broken at its hyphens reads as two codes |
| Gateway address, key, switch, timeouts | ✅ | ⛔ **intended exception** | A gateway key is an administrative secret. §41: *"administrative secrets may remain web-only."* |
| Providers, approvals, models, prices, routing, budgets | ✅ | ⛔ **intended exception** | Same reason: these are the controls that decide what may leave the building |
| Verifying a model by paying for a generation | ✅ | ⛔ **intended exception** | |

The administrative rows are the exception the brief grants, written down rather than assumed.
How a reader reaches any of these — the groups, the bottom bar, the persistent way to the
assistant — is `docs/v2/NAVIGATION_AND_DESIGN.md`.

Voice is built on both clients and is not a parity gap, but it has a prerequisite neither
client can satisfy: a recording is confidential and cannot be masked, so protected privacy
mode — the default — keeps it away from every hosted provider. Until a transcription model
runs on the owner's own hardware, `voice.input` is false and both clients draw no microphone,
identically. Reading aloud needs nothing and is available on both today.

Both assistant surfaces were photographed against the same recorded answers the web tool
records, so the two clients are judged on identical figures: `mobile/test/shots/insights-*`
and `assistant-*`, and `tools/screens/shots/` for the browser. The mobile pictures are taken
in both languages and both themes, and the request is made in the picture's own language —
a stored answer is a record of what was said, so an English answer read on an Arabic phone
keeps its English wording and is laid out left to right rather than poured into an Arabic
paragraph.

## Known limitations

- **Segmentation thresholds have no editing screen.** The thresholds in force are printed on
  both clients and changed through `PUT /customers/segments/thresholds` behind
  `admin.manage_settings`. A screen for them is open work, and the gap is the same on both
  clients rather than a mobile shortfall.
- **A target's progress is on the dashboard, not on the targets screen.** The screen lists
  and sets goals; how one is going is read on the dashboard, from the one engine. Showing
  progress per target would mean measuring a brand-scoped or salesperson-scoped goal through
  the BI query engine while the company-scoped one is measured through the KPI service —
  two vocabularies for one figure, which §8 forbids. Reconciling them is open work and is
  the same gap on both clients.
- **Push is built but unproven.** The transport, the payload and the device registration are
  implemented and tested against fakes. Nothing has been delivered to a real handset, because
  that needs a Firebase project and an APNs key the owner has not yet created.
