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
| `receivables_growth` | the outstanding balance grew 10% or more; urgent at 25% | urgent / notable | `finance.view_receivables` |
| `customer_concentration` | one customer holds 25% or more of the period's revenue; urgent at 40% | urgent / notable | `sales.view_customers` |
| `anomalous_period` | a day whose modified Z-score on the median absolute deviation marks it out | urgent when below the usual, notable when above | `sales.view` |

A detector a reader's role does not open is **not run**, and its kind is listed in
`meta.withheld`. A shorter list than the owner's is a fact about the role, not about the
business, so it is said rather than left to be inferred from an absence.

Thresholds are constants in each detector, and each finding carries the `method` sentence
that states its own: *"Reported at 10% growth or more."* A figure whose basis cannot be read
is a figure on trust.

## What is not claimed

- **A finding is not a cause.** `anomalous_period` says a day does not look like the others
  and gives the recorded and the expected figure. It does not say why, and §15 forbids
  inferring causation from correlation.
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
`backend/tests/Feature/Intelligence/InsightApiTest.php` — 10 over the endpoint: an unknown
period refused rather than failing, counts that match the list beside them, and a reader with
no company given an explained answer rather than an empty one.
`mobile/test/insights_test.dart` — 17, including the bidi measurement and the three states a
reader must be able to tell apart.
