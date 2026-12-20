# Navigation, design and what was actually looked at

Sections 42, 43 and 49 of the V2 brief: how a reader moves through the product on each
client, the persistent way to the assistant, Arabic and English, light and dark, large text
and failure states — and the verification pass behind every claim here.

Nothing in this file is asserted from a reading of the source. Each claim below names the
picture or the measurement it came from, and the three defects it opens with were found by
rendering, not by review.

---

## 1. What this pass found

| # | Where | What was wrong | How it was found |
|---|---|---|---|
| NAV-01 | Handset, every tab | The assistant was the seventh line of a twenty-one-line menu. §43 asks for a persistent entry point and there was none. | Reading the brief against `shell_screen.dart`; the web already had one in its top bar. |
| NAV-02 | Handset, More | Twenty-one destinations in one unbroken list, in no order a reader could predict, while the web groups the same destinations under three headings. | `mobile/test/shots/shell-more-*` — the first picture ever taken of the sheet. |
| NAV-03 | Handset, bottom bar | At 1.5× text the bar kept its fixed 80pt height, so "Dashboard" wrapped and the second line was drawn **below** the bar: a lone "d" hanging off the bottom of the screen. | `mobile/test/shots/shell-large-en-dark` |
| NAV-04 | Handset, Arabic, every screen | Flutter draws `Icons.trending_up` mirrored in an RTL layout, so the Sales tab's rising line **fell** — on a tab that opens charts still plotting time left to right, and beside a web client whose own sales glyph does not mirror. `Icons.functions` was a backwards Σ for the same reason. | `mobile/test/shots/shell-large-ar-light`, read against `Icons.trending_up_rounded`'s own `matchTextDirection: true` in the SDK's icon table |
| WEB-01 | Web, every charted page | Each chart's hidden text equivalent is a `<table>`, and a table takes its width from its content whatever `width` says. `document.scrollWidth` was 392 at a 390px viewport: a horizontal scrollbar on a phone with nothing to scroll to. | Measured, not seen: `shoot.mjs --measure document.documentElement.scrollWidth` |
| WEB-02 | Web, Statistics Centre and Data Explorer | At 390px the conditions row squeezed its labels until **محسوب على** broke between its two words, leaving a stray "على" sitting in the sentence beside it. | `tools/screens/shots/sweep-phone-statistics-ar` |
| WEB-03 | Web, dashboard, when the API refuses | A 403 drew the hero panel in full — its label, its company, its date pill — around nothing, with the refusal pushed below it. A labelled frame with no number in it reads as a figure the product failed to print. | `tools/screens/shots/state-forbidden-ar` |
| WEB-04 | Web, dashboard, phone | The headline figure is set at a fixed 40px. A group's receivables in a three-decimal currency — `10,010,032,693.980 KWD` — is 443px wide, and the whole page went to 463px on a 390px screen. Measured, not seen: a full-page capture hides sideways overflow. | `shoot.mjs --measure document.documentElement.scrollWidth` against `fixtures/stress-dashboard.json` |
| WEB-05 | Web, the shared table, phone | A seven-column table on a 390px screen gives the product name about 170px, so one name became **nine lines**, `CRS-0131` broke into `CRS-` and `0131`, and the price the reader came for sat past the right edge behind a horizontal scroll. Every value present, none of it readable — on the one component twenty-five pages are built from. | `tools/screens/shots/hard-names-phone-{ar,en}` against `fixtures/stress-products.json` |
| WEB-06 | Web, Reports Centre, phone | The catalogue is full height above the report, so choosing a report left you looking at the catalogue: the rail measured 812pt and the report began at 1,093pt on an 844pt screen. | Measured at a true 390×844 viewport, because `100vh` expands during a full-page capture and the first reading of this — "about thirty-five names" — was an artefact of that |
| WEB-07 | Web and handset, the filter sheet | The reporting currency has no override by default, and `null` matches no `<option>`: the web drew a labelled empty box, which reads as a value the page failed to load. On the handset nothing was lit, and a reader who had chosen a currency could only undo it by tapping the lit chip again — an undo nothing on the screen offers. | `tools/screens/shots/hard-co-phone-{ar,en}`, taken with the filter sheet opened; the sweep never opens it |
| WEB-08 | Web, the shared table, phone, Arabic | **Introduced by the fix for WEB-05 and found by looking at it.** Each card label is drawn by the cell's own `::before`, so a reference cell's monospace face reached the label naming it — and a monospace font has no Arabic cursive. «الفاتورة» came out as «ا لـفا تورة»: joins broken, letters pushed apart. | `tools/screens/shots/sweep-phone-invoices-ar`, then the computed `font-family` of that `::before` read out of the live page |

All twelve are fixed, and four test files hold the ones a test can hold:
`mobile/test/navigation_test.dart` (ten cases), `backend/resources/js/lib/layout.test.mjs`
(seven, read out of the real stylesheet and out of the components themselves),
`mobile/test/icons_test.dart` (three, read out of the Flutter SDK's own icon table) and
`mobile/test/filter_sheet_test.dart` (four, which drive the sheet rather than read it). Each
file was watched to fail against the defect it describes before the fix went in.

---

## 2. The shape of the navigation

Both clients present the same destinations under the same three groups, in the same order,
so a reader who has learned one has learned the other.

| Group | Destinations |
|---|---|
| **Overview** / نظرة عامة | Dashboard, Statistics Centre, Data Explorer, Outlook, What needs you, Targets |
| **Records** / السجلات | Orders, Customers, Purchases, Suppliers, Invoices, Payments, Products, Stock, Deliveries |
| **Tools** / أدوات | Assistant, Search, Reports Centre, Exported files, Alerts, How figures work, Settings |
| **Administration** / الإدارة | Users, Roles, Companies, Odoo, Synchronisation, Brands, Stock thresholds, AI Core, Audit log — **web only**, which is the exception §41 grants |

**On the web** this is the side navigation: four groups, each with a quiet legend, each item
hidden entirely when the reader's role cannot open it, and a group with nothing left in it
removed along with its legend.

**On the handset** the four most-used destinations are the bottom bar — Home, Sales, Finance,
Inventory — and everything else is the More sheet, carrying the same three groups under the
same headings. Four, because a bottom bar with six is a bar nobody can hit.

A destination the role cannot open is **absent, not disabled**, on both. A control that is
always there and always refuses teaches a reader that the product is broken rather than that
this part of it is not theirs.

### The assistant follows the reader (§43)

| | Where it is | Gate |
|---|---|---|
| Web | A labelled chip in the top bar, on every signed-in page | `ai.use` |
| Handset | An icon in the app bar of every main tab, beside search and the filter | `ai.use` |

It is also still in the Tools group of both menus, because a reader looking for it in a list
should find it where the web keeps it, not only where it follows them.

### Asking about what is on the screen (§33, §42)

A second entry point, next to the record itself: **Ask about this** on product, customer,
supplier, order and invoice detail, on the Statistics Centre, on a report, and on the
dashboard hero. It is drawn only where `GET /ai/capabilities` offered that kind — absent
rather than disabled, because a control that is always there and always refuses teaches the
reader to stop reading the row it sits in.

| | What opens | Width |
|---|---|---|
| Web | A panel pinned to the inline-end edge, over the page it was opened from | `min(26rem, 100vw)`; a sheet at `78vh` under 640px |
| Handset | A modal sheet at 82% of the screen, the same place the filters open | Full width |

Four things make this different from opening the assistant and typing:

1. **The client sends a context, not a question.** `{kind, id, range, currency, tax}` and an
   `intent` key. It deliberately sends no label, no question text and no company list — the
   server reads the record itself, applies the reader's own company scope, and composes the
   question in the reader's language. `askAbout.js` and `ask_about.dart` are mirrors of each
   other and a test on each side fails if either starts sending any of the three.
2. **Every subject is re-authorised.** A record in a company the reader cannot see, a module
   their role cannot open, and a record that does not exist all return the same sentence, so
   the panel cannot be used to find out whether a record exists.
3. **The subject is drawn from the stored turn.** `asked_about` is written on the question
   as it is stored and read back from the server's own reply, so the line above the question
   — record, reference, period, currency — is provenance rather than a caption the client
   wrote from what it happened to have on screen.
4. **One renderer.** The panel and the full page draw a turn with the same component
   (`AnswerTurn.vue`, `AnswerTurn` in Flutter), so the block vocabulary, the source chips and
   the evidence line cannot drift apart between the two.

Two defects came out of looking at it rather than reading it. The subject chip was laid out
as a flex row, so a long product name took the whole width and pushed the reference to the
far edge: it read as a small table instead of a phrase. And once it was a phrase, the
reference broke at its own hyphens on a narrow panel — `GLV-NIT-PF-L` over two lines reads as
two different codes. On the web the reference is now `white-space: nowrap`; on the handset it
is a `WidgetSpan`, which line-breaking treats as one object.

---

## 3. Large text

A finance product is read by people who have turned their text up. The handset's bottom bar
now takes its height from the reader's text size rather than from a constant, to a ceiling of
1.8× — a bar that keeps growing eventually eats the screen it is meant to navigate.

The first tab is labelled **Home**, not **Dashboard**: nine characters in a fifth of a phone
broke after "Dashboar" and dropped a lone "d" onto a second line. The screen it opens still
calls itself Dashboard, and the Arabic word was already **الرئيسية** — "the main one" — so
the two languages now agree rather than diverge.

Photographed at 1.5× in both languages and both themes:
`mobile/test/shots/shell-large-{ar,en}-{light,dark}`. A test holds the five labels present at
that size and the layout free of overflow: `navigation_test.dart`.

---

## 4. A table on a phone

§43's rule — *do not simply reproduce desktop tables on small screens* — applies to the web
too, because the web is what an owner opens on a phone when they have a link. Below 640px the
one table component the product is built from stops being a table: each row becomes a card,
the header row is read out to screen readers but not drawn, and every cell carries the name of
its column beside its value.

One cell is promoted to the card's heading: no label, a little larger, above a rule. The page
may name it with `primary: true`; otherwise the component takes the first column that holds a
name rather than a reference or a figure, which is the column a reader scans for. Seven tables
declare it, all of them on a record's own page — on a customer's own invoices every row is
that customer's, so the invoice number is what tells the rows apart, and the heuristic would
have chosen the date.

What it looks like, checked at 390px in both languages: the heading, then `التاريخ` / `Date`,
`الحالة` / `Status`, `المبلغ` / `Amount`, each on its own line with the label at the start and
the value at the end. The figures keep their currency codes and their tabular digits; a
reference keeps its monospace face while the label naming it does not (WEB-08).

Twenty-five pages share this, because they share the component — fourteen lists, seven record
pages and four administration screens. It was measured as well as looked at: no page at 390px
is wider than 390px.

---

## 5. The verification pass (§49)

### The web: 300 renders, zero console errors

Every route the router declares — 42 of them, including each detail page, each administration
page and the not-found page — rendered by the real application, under the real
Content-Security-Policy, with the API answered from `tools/screens/fixtures/`:

| Sweep | Matrix | Renders |
|---|---|---|
| Desktop | 42 routes × {ar, en} × {light, dark} at 1440×1200 | 168 |
| Tablet and phone | 33 routes × {ar, en} × {834×1180, 390×1400} | 132 |

Every capture is **full-page**, not a viewport crop: `sweep-phone-notifications-en` is 27,710
pixels tall and `sweep-phone-definitions-en` is 26,318. §49 asks for the full scrollable
content because the previous audit missed defects by cropping, and a picture that stops at the
fold cannot answer the question it was taken for.

The console was read on every one of them. **No errors.** That is the one part of this a
machine can judge, and the tool fails the run when it is not true.

Horizontal overflow was measured rather than looked for, because a full-page capture hides
it: every narrow render reports `document.documentElement.scrollWidth` and
`window.innerWidth` beside its name. After WEB-01, WEB-04 and WEB-05, all 132 are equal.

### The four states a sweep cannot reach

A sweep renders what the fixtures answer, which is always a success. The states that matter
most when something is wrong were rendered separately, by intercepting the API:

| State | How it was forced | What it draws | Capture |
|---|---|---|---|
| Forbidden | The dashboard's figures answered `403` | The refusal is the whole page. No hero, no labels, no empty number slots — this is WEB-03, fixed. | `state-forbidden-{ar,en}` |
| Server error, page level | The Statistics Centre's own request answered `500` | One block under the page's title: «حدث خطأ» / "Something went wrong", the server's own sentence beneath it, and a retry. | `state-error-ar` |
| Server error, panel level | Each statistics panel answered `500` | Every panel keeps its name and its description and says "Something went wrong · The server could not answer that request" inside itself, with its own **Try again**. One failed panel does not take the page down. | `state-error-en` |
| Empty | Orders answered an empty page | "Nothing here yet · No orders in this period", and the pager reads "0 in total · Page 1 of 1" rather than hiding. | `state-empty-{ar,en}` |
| Signed out | No session at all; `/auth/me` answers `401` | The sign-in card alone, mirrored whole — brand panel left in English, right in Arabic — with no business chrome behind it. | `state-signedout-{ar,en}` |

Each was read at full size. None invents a figure, and none shows a zero where the answer is
unknown: the distinction §31 draws between a verified zero and missing information holds in
the interface as much as in the assistant.

One thing the harness cannot do: a signed-out visitor's language comes from the server's boot
payload, not from a user record, so `locale` has no effect there. The English sign-in capture
was taken by pressing the switcher on the page — which is the path a visitor has anyway, the
application's default being Arabic.

### The hard data a fixture never produces

§49 asks for large datasets, long company names and large financial values, for different
permission levels, and for the report and chart switching to be watched rather than assumed.
A sweep answers from fixtures written to look reasonable, so five more fixtures were written
to be unreasonable, and twenty-nine captures taken against them — including two that open the
filter sheet, which the sweep leaves closed.

| What was pushed | Fixture | What came out |
|---|---|---|
| A figure in the ten billions, three decimals | `stress-dashboard.json` — every money leaf × 2,617 | `10,010,032,693.980 KWD` at a fixed 40px is 443px wide. **WEB-04**; the headline type is now `clamp(26px, 7vw, 40px)` and the currency code may wrap below the digits, which the digits themselves never do. |
| Company names of 91 and 93 characters, one Latin and one Arabic | `me-longnames.json` | Both wrap inside their chips in the filter sheet and push nothing; the Latin name keeps its own direction inside the Arabic layout. This is also where **WEB-07** turned up, because opening the sheet is not something a sweep does. |
| Fifteen products with names of 80–110 characters | `stress-products.json` | **WEB-05** on the phone. On the desktop the names wrap inside their column and the SKU column wraps at the hyphen, which is correct there and was wrong at 390px. |
| An explorer result whose every row label is a long product name | `stress-explore.json` | The builder keeps its controls, the unavailable "Sales channel" dimension stays struck through, and the table scrolls inside itself rather than taking the page with it. |
| A role with seven permissions and one company | `me-sales.json` | Navigation narrows to what the role may open: no Administration group, no Assistant entry, no Finance. |

Four report definitions were opened in turn without a reload — `Sales by product`,
`Receivables ageing`, `ملخص الضريبة`, `أعمار الذمم المدينة` — and each redrew its own columns,
its own controls and its own methodology sentence; the tax report carried the "not a tax
return" disclaimer §11 requires, and its negative figure drew in red with a true minus sign.
Chart types were switched on the same data in Arabic, and time still ran left to right.

One honest limit, because §6 asks for it: the role captures verify the **navigation** and
nothing more. The dashboard payload behind them is answered from the same fixture whatever the
role, so those pictures say nothing about server-side filtering. That is held by
`backend/tests/Feature/Access/AuthorizationTest.php`, where a user without `finance.view_profit`
gets a dashboard with no `gross_profit` key in it.

### The handset: 204 pictures

`flutter test --update-goldens test/screen_shots.dart` — every screen in both languages and
both themes, with real fonts loaded (DejaVu for Latin and Arabic, and the SDK's icon font, or
every glyph draws as a box and a review concludes a screen is fine when a reader cannot tell
what a button does).

New in this pass: the shell itself. The bottom bar, the bar at 1.5× text, and the More sheet
had never been photographed at all, which is how NAV-02 and NAV-03 survived three cycles.

The icon font is now resolved from the Dart binary running the test as well as from
`FLUTTER_ROOT` and `PATH`. It was being found by neither on this machine, and the harness said
so in a warning nobody was reading.

### Mirroring, decided per glyph

An Arabic layout mirrors the reader's world, not the data's. Chevrons, back arrows and a
"send" follow the reader and should turn around. A rising line, a summation sign and a chart
axis do not: the web plots time from left to right in both languages, so a Sales glyph that
falls in Arabic contradicts the screen it opens.

Flutter marks about three hundred Material icons to mirror, and four of them are in use here.
Two were wrong (NAV-04) and now draw through `UprightIcon`; the two chevrons were right and
were left alone. `icons_test.dart` reads the SDK's table on every run, so the next icon that
mirrors has to be ruled on rather than discovered in a language nobody photographed.

---

## 6. What is still open

- **No build has run on a device.** "Rendered and inspected" is what the mobile pictures
  prove: layout, direction, theme, text and state. It is not a claim that the application
  runs on a phone. `OWN-08`.
- **A narrower role has been photographed, but only its navigation.** `me-sales.json` renders
  the web with seven permissions and one company, and the sidebar narrows correctly. The
  figures on that page still come from the same fixture whatever the role, so those pictures
  say nothing about server-side filtering; that is held by
  `backend/tests/Feature/Access/AuthorizationTest.php`, not by any capture.
- **Keyboard focus and contrast** are held by `contrast.test.mjs` for the palette and by the
  stylesheet for focus rings; neither has been walked route by route in this pass.
- **The Reports Centre on a phone is capped, not redesigned.** The catalogue now keeps its
  own scroll under `42vh` so the report opens on the screen that opened it (WEB-06), which is
  a correction rather than the pattern the handset client uses. Worth revisiting.
