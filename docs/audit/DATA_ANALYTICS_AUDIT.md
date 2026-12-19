# Data and analytics audit

Executive Review Board · bi-architect and data-analyst roles · 2026-12-13 · branch
`claude/affectionate-cray-1vk336` at `831c8e7`.

---

## 1. One implementation, three surfaces

The structural decision this whole area rests on: **web and mobile never recompute a figure.**

`App\Domain\Analytics\KpiService` produces every number shown in the web dashboard, the mobile
app and every export. The clients render what the API sends.

That is why the dashboard, the phone and the CSV cannot disagree — and it is the opposite of
how these products are usually built, where each surface sums its own list and the three
quietly diverge. `docs/KPI_DEFINITIONS.md` states it as the first line of the document.

The one place the rule is partly broken is **ARC-05**, below.

---

## 2. Every figure is defined

`docs/KPI_DEFINITIONS.md` — 326 lines, **17 figures**, each stating source records, formula,
date basis, currency policy and unavailability rule:

Confirmed sales orders · Net invoiced sales (revenue) · Gross profit · Net profit · Total
expenses · Average order value · Customer payments received (collections) · Customer
receivables as of a date · Supplier payables as of a date · Bank and cash balances · Growth
percentage · New vs returning customers · Credit notes and physical returns · Inventory value ·
Sales target progress · Combined multi-company reporting · the unavailability contract.

The same text is served at `GET /api/v1/kpis/definitions` and shown behind the ⓘ on each card,
so the owner can see how a figure was produced **where they are reading it** rather than in a
document they would have to go and find.

`tests/Feature/Analytics/KpiDefinitionTest.php`:

- `every_figure_is_explained_in_both_languages` — a figure with no Arabic definition fails the
  suite, so a new KPI cannot ship undocumented
- `a_reader_is_only_told_about_the_figures_their_role_shows_them` — the list is
  permission-scoped, so it does not become a catalogue of what you are not allowed to see
- `the_owner_is_given_every_definition_in_the_envelope_the_page_reads`

### The conventions that do the real work

Read the top of `KPI_DEFINITIONS.md` and five decisions are stated that most dashboards leave
implicit:

| Convention | Why it matters |
|---|---|
| *Posted* means `account.move.state = 'posted'` | Draft moves are not accounting facts. Counting them means disagreeing with the accountant. |
| *Eligible sales order* is `state ∈ {sale, done}` | Quotations are not orders. Counting them inflates the pipeline into revenue. |
| Company set `C` is the **server-resolved** intersection | The client cannot widen its own scope by asking |
| Rates are a **step function, not an interpolation** | An interpolated rate is a rate that never existed |
| Rounding happens **once**, at presentation | Rounding mid-chain accumulates |

And the one that reads like someone had been bitten:

> *A comparison period is the same number of days ending the day before the range starts,
> except for the calendar presets … clamped to the end of that month or year. **The clamp
> matters on 31 March: without it a 31-day window back-dated into a 28-day February would run
> to 3 March and count three days of the current month as last month's trading.***

That is the level of specificity a figure needs before an owner can rely on a growth
percentage.

---

## 3. Orders, invoices and payments are three different things

The brief: *"Do not double count orders, invoices, and payments."*

The definitions document labels confirmed sales orders an **operational** measure and points at
the warning under *Net invoiced sales (revenue)*. In the UI they are separate cards with
separate labels. `orders_and_invoices_are_reported_separately_and_never_summed` asserts the
separation directly rather than trusting the layout.

The purchasing side makes the same distinction and states it in the response:

- an order placed is a **commitment**
- a bill received is an **expense**
- a bill paid is a **cash movement**

`the_response_says_a_commitment_is_not_an_expense` and
`what_is_ordered_but_not_yet_received_or_billed_is_reported_separately`.

---

## 4. Multi-company and multi-currency

### Combining

`## Combined (multi-company) reporting` in the definitions document. A combined figure
converts each company's amounts into the reporting currency at each transaction's own date,
then sums. It does not sum first and convert once, which would be wrong whenever the
currencies differ.

`totals_are_scoped_too_not_just_the_rows` is the test that catches the class of bug where the
rows are filtered and the aggregate is not — and it caught **DB-04**, exactly that, in the
customer surface.

### The unavailability contract

Every metric travels in an envelope with a `state` of `ok`, `estimated` or `unavailable`.
`## Unavailability contract` states when each applies. The rule that matters:

> If no rate exists within the configured tolerance window (default 31 days), the KPI is
> `unavailable` with reason `missing_exchange_rate` — **never converted at 1.0**.

A figure converted at an assumed parity is a KWD figure presented as a USD figure. There is no
visual difference and no way for a reader to tell.

`a_commitment_that_cannot_be_converted_is_unavailable_and_not_partial` — a partial total is a
wrong total that looks complete.

### ANA-02 (P1, fixed · `ebb4dfd`) — an estimate that did not say what it left out

An `estimated` figure was rendered as a value with a badge and nothing else. An estimate whose
bound the reader cannot see is indistinguishable from a wrong number. The envelope now carries
`reason` and `reason_ar`, and both surfaces render them.

---

## 5. Charts and aggregation

| Property | How it is held |
|---|---|
| The chart adds up to the headline | `the_chart_adds_up_to_the_headline_figure` |
| Buckets use the business day | `an_order_placed_after_midnight_locally_lands_in_that_local_days_bucket` |
| The list shows exactly what the figures count | `the_order_list_shows_exactly_the_orders_the_figures_count` |
| The export matches the dashboard | `an_export_of_a_month_includes_the_last_day_of_that_month`, `the_export_lists_the_same_open_lines_as_the_dashboard` |

Those four are the ones an owner would actually ask for. A chart whose bars do not sum to the
number above them, or an export that disagrees with the screen it came from, destroys trust in
both — and neither is caught by testing the aggregate alone.

### Rate reading (ANA-01, P1, fixed · `3758af9` and `2ce8990`)

An aggregate converts each `(currency, day)` group at that day's rate. Reading one rate per
day meant a year of groups was a year of single-row queries. The whole series for a
`(currency, base, company)` triple is now read in one query and the step found in memory.

The important part is the test that came with it:
`a_rate_outside_the_tolerance_window_is_still_refused_when_the_series_is_read_whole`. A
performance fix that quietly loses a safety check is worse than the slow version.

The same commit fixed the cache stampede — two readers arriving at an expired key both built
the value — with a build lock, and
`a_reader_is_answered_even_when_the_builder_never_finishes` is the test that distinguishes a
cache lock from a deadlock.

---

## 6. ARC-05 (P2, fixed · `b8df342`) — the one place the single-implementation rule was broken

The range presets exist in three places:

| Where | What it does |
|---|---|
| `app/Domain/Analytics/Support/DateRange.php:70,86,115` | the authoritative definition |
| `resources/js/stores/filters.js:19` | the list, for the picker; ranges come from the API |
| `mobile/lib/state/app_state.dart:341,441` | the list **and its own computation**: `'this_month' => (DateTime(t.year, t.month, 1), t)` |

The phone computes `this_month` from the **device clock**.

FIN-03/FIN-04 fixed one calendar day having six definitions on the server. The phone has a
seventh. A device set to a timezone other than `Asia/Kuwait` will disagree with the server
about when a range starts.

**Why it is P2 and not P1:** the phone sends the preset *name* to the server for every figure
it displays, and the server resolves it. The local computation drives the label and the local
filtering of an already-fetched list. So the figures are right and the label can be wrong.

**The fix:** have the phone display the resolved window the API returns, rather than computing
one. That is the single-implementation rule applied consistently.

---

## 7. What an analytics review cannot establish here

| | |
|---|---|
| Whether these figures are the figures the owner's accountant recognises | **OWN-04** |
| Whether the chart of accounts mapping is right | Fixtures, not the real chart (**OWN-03**) |
| Whether the growth comparisons hold against real seasonality | 26 months of *generated* history |
| Whether the figures stay fast at real volume | Measured — `docs/v2/PERFORMANCE.md`. Twelve of 43 cases miss §50 at three million rows; the cause of eleven is the currency fold |
| Whether the definitions read naturally in Arabic to a native reader | Present and grammatical; register is the owner's call |

The definitions are the most valuable artefact in this area, and they are also the easiest
thing to get subtly wrong — because a definition that is precise and *wrong* is more dangerous
than one that is vague. Reconciling them against Odoo's own reports (**OWN-04**) is the only
check that settles it.
