# What needs you — the Insights Centre

*"Intelligent business insights"* is §28 of the V2 brief, and it sits in the AI chapter. This
one is not an AI feature. Every finding on this screen is computed by a detector from figures
the metric registry measured, with a threshold written in the code and shown to the reader.
No model is called, nothing is generated, and the sentence the owner reads was composed by
the application in their own language.

That is deliberate. §25 of the brief: *"Do not rely on LLM arithmetic for authoritative
financial results."* A screen whose whole purpose is to say "this needs you" has to be right
about which things do.

## The shape of an answer

`GET /api/v1/insights`, behind `dashboard.view`, taking the same period and currency as every
other analytical endpoint plus an optional `severity`.

Three parts, and a client needs all three:

| Part | What it is |
|---|---|
| `data` | the findings, most urgent first |
| `meta.unavailable` | checks that started and could not finish, each with a reason code and a sentence in both languages |
| `meta.withheld` | checks this reader's role does not open, named rather than hidden |

An empty `data` with both of those empty means **nothing is wrong**. An empty `data` with
entries in them means **we did not look**. The two are different answers and neither client
is allowed to draw them the same way: `meta.ran` counts the checks that started and
`completed = ran − unavailable` counts the ones entitled to speak for the period, which is
the number the quiet state prints.

`meta.counts` describes what came back; `meta.found` describes the period. They differ when
`severity` narrows the list, and keeping both is what stops a ledger reading "2 urgent" over
an empty screen. `meta.state` describes the period, not the filter.

## The six detectors

| Kind | Fires when | Severity | Needs |
|---|---|---|---|
| `stale_data` | a dataset has not synchronised for 24 hours, or has never synchronised | urgent | nothing beyond being signed in |
| `revenue_shift` | revenue moved 10% or more against the compared period | urgent when it fell, notable when it rose | `sales.view` |
| `margin_compression` | gross margin moved 2 points or more | urgent when it fell, notable when it rose | `finance.view_profit` |
| `receivables_growth` | the receivable balance as at the period end grew 10% or more against the balance as at the previous period end; urgent at 25% | urgent / notable | `finance.view_receivables` |
| `customer_concentration` | one customer holds 25% or more of the period's revenue; urgent at 40% | urgent / notable | `sales.view_customers` |
| `anomalous_period` | the day furthest from its own baseline, by magnitude, on a modified Z-score over the median absolute deviation | urgent when below the usual, notable when above | `sales.view` |

A detector a reader's role does not open is **not run**, and its kind is listed in
`meta.withheld`. A shorter list than the owner's is a fact about the role, not about the
business, so it is said rather than left to be inferred from an absence.

Thresholds are constants in each detector, and each finding carries the `method` sentence
that states its own: *"Reported at 10% growth or more."* A figure whose basis cannot be read
is a figure on trust.

Two of those sentences described a measurement the code was not taking, and both are worth
recording because the sentence is the only thing a reader can check the figure against.

**`receivables_growth`** promised *"outstanding balance as at the end of each period — a
balance, compared at two points and never summed across dates"* while comparing the
`outstanding_balance` metric over this period against the same metric over the previous one.
That metric is the residual of the invoices **dated inside the window**: a cohort, not a
balance. The earlier window is therefore a different set of invoices which has had a month
longer to be paid, so a business invoicing and collecting exactly as it did last month reported
growth every month. On the fixture in `ReceivablesInsightTest` — 200.000 KWD invoiced on the
10th of every month, settled 130.000 the month after and 70.000 the month after that — the two
cohorts read 200.000 and 70.000, which the detector published as *"Receivables grew 185.7%"* at
urgent severity, every period, for ever. The balance as at those two dates was 270.000 KWD both
times. The detector now reads `FinanceMetrics::receivablesAsOf()` at the end of each period,
which is the same reading the finance screen it links to already shows, and the method sentence
names both dates so the pair of figures can be checked against that screen.

**`anomalous_period`** said seasonality is removed "when two full cycles are available", and
named a bucket count without saying the count is of buckets *with sales in them*. Both are now
stated, along with which baseline this particular finding was measured against — see
`docs/v2/FORECASTING.md` §5 for why three observations per seasonal position and not two.

## What is not claimed

- **A finding is not a cause.** `anomalous_period` says a day does not look like the others
  and gives the recorded and the expected figure. It does not say why, and §15 forbids
  inferring causation from correlation.
- **A closed day is not a day with no trade, and the mirror cannot see which it is looking
  at.** The query engine fills the time axis so a chart has no holes in it, so a day the
  business was shut and a day it opened and sold nothing both arrive as an available 0.000 and
  no caller can hand the detector the difference. Buckets with no sales are left out of the
  count — ten empty days and one with an order are eleven measurements and one piece of
  information — but they are **not** left out of the scan. Dropping them was the first answer
  and it was wrong in the more expensive direction: a day the tills did not ring at all is the
  finding the owner most needs, on a period the detector still reports on, so the screen read
  "nothing unusual happened" about it. What tells the two zeros apart is the rest of the cycle
  rather than the value. A zero is scanned like any other bucket and reported unless nothing is
  what its own position in the cycle usually records — the **median** of the figures at that
  position, not a count of the zeros among them. Two shut Fridays in a fortnight are the shape
  of the week; one quiet Sunday beside a Sunday that traded is a day worth opening; and two
  quiet Mondays among five, on a weekday the business trades, are two days worth opening, which
  counting zeros silenced on the strength of those two alone. The median is literally the
  reading the seasonal baseline arrives at on its own once it has three observations at each
  position — a position whose median is nothing is given an offset that lands its own zeros on
  the median of the series, where they are no longer a surprise — so the two routes to silence
  agree; below that much history it is taken from the positions alone. The rule needs more than
  one observation at a position before it can speak, so it cannot speak at all in a period that
  holds a single cycle: any range of two days or fewer, which `DateRange::granularity()` reads
  at hour grain. Before the rule existed, a fortnight with four closed days produced four
  cards reporting that the shop was shut on the days it is shut every week — and then, once
  those buckets were dropped instead, no card at all on the day it took nothing. The same
  detector draws the anomaly rings on the Outlook chart, so both screens now say the same
  thing about the same zero.
- **Only one anomaly is shown, and it is the furthest from normal in either direction.** It
  used to be the highest signed score, so every rise outranked every fall and a day on which
  revenue collapsed to a fifth was replaced on screen by a day that was merely busy — with the
  drilldown under it pointing at the milder bucket. The fall is the one this detector marks
  urgent, so the sort was discarding exactly the finding worth showing. `figures.direction`
  now carries the direction as a value rather than only as a sentence — for an export or an API
  reader, not for the card, which says it in the title and shows it in the arrow and would
  otherwise print the raw `unusually_low` under a raw `direction`. The card's `weight` is
  the magnitude too: the engine orders the page by descending weight within a severity, so a
  collapse that reported its signed score marked itself urgent and then sorted behind every
  other urgent card. That was invisible while the chosen card was always a rise; ranking by
  magnitude made it the ordinary case, so both had to change together.
- **An inventory balance is never summed across dates**, and a receivables balance is
  compared at two points rather than added up. The detectors ask the Business Intelligence
  engine for each figure, so a metric's additivity is decided once, in the metric registry,
  rather than per detector.
- **A missing figure is not a zero.** A detector whose metric is unavailable for the
  companies in scope returns `metric_unavailable` with the metric named; one without enough
  history returns `too_little_history` with what it needed and what it had; one whose dataset
  has never arrived returns `not_synchronised` with the dataset named.

## Writing the figures

One formatter writes every figure on this screen and in the assistant's answers:
`App\Domain\Support\Figures`. It groups thousands, scales to the currency's own precision —
three decimals for KWD, never a global two — and never uses floating-point arithmetic.

Prose and structured figures are written differently on purpose:

- **Prose is isolated.** A money figure inside an Arabic sentence is wrapped in
  `U+2066 … U+2069`, because without it the currency code moves to the other end of the run
  and `−4.55%` reads as a gain followed by a dash. `Figures::inline()` does this for amounts
  and `Figures::name()` for a proper noun.
- **Structured figures are clean strings.** `figures.current` is `463,332.392 KWD` with no
  control characters in it, so a client can align it in a column, compare it, or put it in a
  file. Both clients force those left to right at the point of drawing them instead.

Measured rather than assumed, in both clients: in the browser by reading the rendered
positions of the number and the code with and without the isolate, and on the handset with a
`TextPainter` laid out right-to-left, asserting the digits land to the left of the code.

## Where it is drawn

| Client | Surface |
|---|---|
| Web | `/insights`, `InsightsPage.vue` |
| iOS / Android | the More sheet → *What needs you*, `insights_screen.dart` |

Both show the same three parts, the same ledger line, and the same method behind a control
the reader has to ask for. Pictures: `tools/screens/shots/insights-*` and
`mobile/test/shots/insights-*`, in both languages and both themes, including a period where
nothing was found, a period half of whose checks could not run, and the same period read by
a narrower role.

## The tests

`backend/tests/Feature/Intelligence/InsightEngineTest.php` — 19 tests over the thresholds,
the arithmetic, the isolation of prose and the cleanliness of the figures.
`backend/tests/Feature/Intelligence/ReceivablesInsightTest.php` — 5 over the balance as at a
date, including both readings of one steady business side by side.
`backend/tests/Feature/Intelligence/AnomalousPeriodInsightTest.php` — 6 over the closed days,
the day with nothing in it, and the choice between a spike and a collapse.
`backend/tests/Unit/Intelligence/SeasonalBaselineTest.php` — 14 over the seasonal minimum and
the zeros, including the fortnight both of the above are measured on.
`backend/tests/Feature/Intelligence/InsightApiTest.php` — 10 over the endpoint: an unknown
period refused rather than failing, counts that match the list beside them, and a reader with
no company given an explained answer rather than an empty one.
`mobile/test/insights_test.dart` — 17, including the bidi measurement and the three states a
reader must be able to tell apart.
