# Demand forecasting

> V3 §33. The V2 engine — history, backtesting, method selection, intervals, anomalies and the
> refusals — is documented in [`docs/v2/FORECASTING.md`](../v2/FORECASTING.md) and is not
> repeated here. This document covers what §33 added: forecasting a single product, demand that
> arrives in bursts rather than steadily, and the two places where asking for a number is the
> wrong answer.

---

## 1. What §33 asks for, and where each part is

| §33 asks for | Where it is | State |
|---|---|---|
| Product-level forecasting | `ForecastRequest::historyQuery()` passes `filters` into the same query the dashboard asks | Done — §2 |
| Methods beyond naive extrapolation | `ForecastMethod` — exponential smoothing, Croston, Croston-SBA | Done — §3 |
| Intermittent and lumpy demand | `Series::isIntermittent()`, the two Croston variants, the scoring window | Done — §3, §4 |
| Method selection by time-series backtesting | `ForecastEngine::backtest()`, rolling origin, no future data in any fit | Done before §33 — `FORECASTING.md` §4 |
| Confidence intervals | `ForecastEngine::band()` from the per-step spread of the backtest | Done before §33 — `FORECASTING.md` §4 |
| Refuse rather than fabricate | `Projection::insufficient()`, and §5 below | Done — §5 |
| Flag stock-out periods that may suppress observed sales | — | **Not built — §7** |
| Seasonality and trend decomposition per product | `seasonal_trend`, and the demand decomposition in §4 | Partly — the seasonal arm is the V2 one |

---

## 2. One product rather than the whole company

There is no product-level forecasting engine, and there should not be one. A forecast is a
projection of a measured series, the measured series comes from `QueryEngine`, and `QueryEngine`
already answers "revenue, by month, for this product" because a filter keys on the dimension's
own expression. `ForecastRequest::historyQuery()` passes `filters` straight through, so

```
GET /api/v1/analytics/forecast?metric=quantity_sold&grain=month&horizon=3
    &filters[product][]=481
```

is the company question with one clause added. Brand, category, customer, supplier and company
work the same way, as does any combination of them.

Two things follow, and both are held by a test rather than by this paragraph
(`tests/Feature/Intelligence/ForecastApiTest.php`):

- **The projection moves with the filter.** A passthrough that silently answered the company
  question would look identical from the outside, so the test sells one product a flat 200 a
  month beside another's 1,000 rising by 100 and asks three times: filtered to the first the
  answer is 2,400 / 2,500 / 2,600, filtered to the second it is 200 / 200 / 200, and unfiltered
  it is the two added.
- **The filter is not a second way in.** The scope is applied before the filter is reached, so a
  reader holding one company who names a product selling only in another gets fourteen measured
  noughts and a projection of nought — not the other company's 200s. The same product asked by a
  reader who holds that company projects them.

The second is worth stating plainly: the answer is *a* number rather than a refusal because
those fourteen buckets are inside imported history, where a bucket with no line is a measured
nought. The reader is told this product sold nothing in the companies they hold, which is true
of the companies they hold.

---

## 3. Demand that arrives in bursts

A pharmacy sells paracetamol every day and a defibrillator battery four times a year. The second
series is not a short version of the first: most of its buckets are nought, and the question
"how much will sell next month" has a different shape — a size, and how long until the next one.

`Series::isIntermittent()` is the test, and it is a shape rather than a length: demand in **three
buckets in four or fewer**, with no bucket below nought (a return is neither a demand nor an
interval, so a series carrying one is not read this way at all).

Croston's method decomposes such a series into two smoothed quantities, updated only on the
buckets where something arrived:

- **size** — the quantity that arrives when something arrives, smoothed at α = 0.2;
- **interval** — the number of buckets between one arrival and the next, smoothed the same way.

The projection is size ÷ interval, repeated for every future bucket: a rate, not a schedule.
Both the label and the methodology sentence say so, because a reader who reads 14.352 as "14 next
month" has been told something the method does not claim. `croston_sba` multiplies that rate by
1 − α/2 = 0.9, which removes the upward bias in the ratio of two independently smoothed
quantities; on a series whose spacing is steady this makes it worse, and on a lumpy one better,
so both are offered and the backtest decides.

Three details are deliberate:

- **The opening interval is measured between the first two demands, not from the start of the
  window.** Where the window is cut is an artefact of the question — a series beginning with four
  quiet months would otherwise open at an interval of five and carry that error through every
  update.
- **Three demands minimum.** Two give one measured gap, which is a gap rather than a spacing.
- **An intermittent method is withdrawn from a dense series in `candidates()` rather than left to
  fail in the backtest.** A null projection is skipped fold by fold, so letting it through would
  be safe and would read wrong: the method would be listed carrying *"could not be backtested on
  this history"*, which says the history was too short when what happened is that the series was
  never this shape. A candidate that was never applicable is worse than an absent one, because a
  reader checking why it lost is given a reason that is not the reason.

### The answer this changed

This is the one place where §33 changed an answer the engine already gave, and it had to.

A series recording 40 to 50 units every third month for eighteen months — 271 units, a rate of
about 15 a month — asked three months ahead, chose `naive` and projected **0.000**. The series
ends on a quiet bucket, so the last value repeated is nought, and nought scored the lowest mean
absolute error of any candidate, because two buckets in three really are nought.

The error measure was not wrong. A reorder built on that answer would have ordered nothing for a
line that has sold reliably for a year and a half.

Two changes answer it, and §4 is the second. The first: **a method whose answer is the repetition
of one bucket is withdrawn from a sparse series.** What makes `naive` inadmissible there is not
that it loses — on eighteen buckets it loses badly either way — but that when it wins, it wins
for a reason that is a property of where the window was cut: the same six orders read over
sixteen months project 46 instead of nought. Measured across eight sparse shapes at three
horizons, this withdrawal changes five answers, and all five are short histories where the folds
are few enough for a flat nought to survive even the scoring of §4. On a dense history none of it
applies and `naive` stays the baseline every other method must beat.

---

## 4. What the comparison measures on a sparse series

Scored bucket by bucket, the mean absolute error of a flat rate *r* against eighteen buckets of
which six carry about 45 is

```
(12r + 6|45 − r|) ÷ 18   =   (6r + 270) ÷ 18   for r < 45
```

— strictly increasing in *r*. The comparison therefore prefers the lowest rate on offer, and
would prefer nought if nought were on the table. That is not a flaw in the measure: mean absolute
error is minimised by the median, and the median of a series that is mostly nothing is nothing.
It is a question none of these methods claims to answer. Croston's own description says it gives
the rate and says nothing about which bucket the next demand lands in, so scoring it on which
bucket is scoring it against a claim it did not make.

So on an intermittent series two things change in `ForecastEngine::backtest()`:

1. **The held-out window widens** to the average spacing between demands, capped at six
   (`ForecastEngine::window()`). A window narrower than the spacing is mostly quiet buckets.
2. **Each fold contributes one pair, the total over that window**, rather than one pair per
   bucket. The quantity scored becomes how much arrives over a stretch, which is what the series
   supports.

`Accuracy::basis` carries that in both languages whenever it applies, and is null otherwise,
because "mae 3.6933" means two different things in the two cases and a reader cannot tell which
from the number.

Measured on that eighteen-bucket series at a horizon of one, scoring window totals of three:

| Method | MAE (window total) | Folds |
|---|---|---|
| `croston` | 3.6933 | 3 |
| `moving_average` | 4.5000 | 4 |
| `croston_sba` | 7.6173 | 3 |
| `exponential_smoothing` | 10.4232 | 4 |
| `linear_trend` | 34.8836 | 4 |

`croston` is chosen and the first point is **14.352** against a measured rate of 271 ÷ 18 =
15.06. At a horizon of six it still wins, on a provisional one-window score, with
`moving_average` the best published at 7.5000.

The widening applies to scoring only. `window()` returns the horizon unchanged on a dense
series, the points returned to the caller are always exactly the horizon asked for, and the band
reads the per-step spread as before.

### What the answer carries

A projection from an intermittent method serialises a `demand` block beside its points — the
smoothed size, the smoothed interval, the number of demands and the number of buckets they are
spread over, with a sentence saying the figure is a rate and not a schedule. It is null on every
continuous method, so its presence is itself the statement that this series was read as bursts.

---

## 5. Where a number is the wrong answer

Two refusals, both narrow, both from the arithmetic rather than from a threshold someone chose.

**One demand in the whole history.** A single arrival gives a size and no interval, and a rate is
a size over an interval. Before this refusal, eight monthly buckets recording one order of 40
published **13.333 a month** — the mean of the last three buckets, two and a half times the 5 a
month the series records, built from one order whose spacing nothing in the history measures. The
order may be annual, may be the first of many, may never repeat; the series does not say. The
refusal names what would fix it: a second demand, or a coarser grain that puts two inside one
bucket.

**Nought demands is answered, not refused.** A line that recorded nothing in every measured
bucket has a measured rate, and it is nought. This mirror fills a bucket with a zero only inside
imported history (`HistoricalCoverage::importedFrom`), so these are measured noughts rather than
silence, and refusing here would withhold the one forecast the data fully supports. That is why
the rule is written on the count of demands rather than on sparsity.

Both sit beside the refusals V2 already had — too short a history, a hole that breaks the run,
a forced method the series cannot support — which `FORECASTING.md` §4 covers.

---

## 6. Verification

| Claim | Where |
|---|---|
| A sparse series is recognised and a dense one is not, and a negative bucket disqualifies either | `tests/Unit/Intelligence/IntermittentDemandTest.php` |
| Croston projects size ÷ interval, and SBA is exactly 1 − α/2 of it | Same file |
| The opening interval is measured between demands, not from the window start | Same file |
| A dense series is refused by the method itself as well as by the engine's gate | Same file |
| The reliable slow mover is no longer projected at nothing | Same file — every point positive, and above 10 against a measured 15 |
| A repeated-bucket method is withdrawn from a sparse series | Same file — eight buckets at a horizon of six, `moving_average` at 15.000 rather than `naive` at 0.000 |
| The comparison is on window totals, and says so in both languages, and says nothing on a dense series | Same file |
| One demand is refused and nought demands is answered | Same file |
| A forecast can be asked of one product, and the answer moves with the filter | `tests/Feature/Intelligence/ForecastApiTest.php` |
| A product outside the reader's companies yields noughts, and the figures exist to be leaked | Same file |
| Every method names and explains itself in both languages | `IntermittentDemandTest`, and `ForecastApiTest` for the API's own list |

Nine mutations were applied to the decisions above and all nine were caught: the repeated-bucket
gate removed; the scoring window never widened; per-bucket pairs restored on a sparse series; the
basis sentence dropped; the opening interval measured from the window start; the single-demand
refusal removed; Croston offered on any series; the SBA bias correction dropped; and the sparsity
threshold loosened from three buckets in four to all of them.

---

## 7. What is not built

- **Stock-out flagging.** §33 asks that periods where stock ran out be flagged, because observed
  sales in them understate demand. The mirror holds current on-hand as a snapshot
  (`FactSource::isSnapshot()`) and the movements behind it, so a past on-hand has to be
  reconstructed by walking `inventory_movements` back from today's balance — the same gap
  `ComparisonEngine`'s docblock records for any historical balance. Until it is built, a bucket
  during which a line was unavailable is read as a bucket in which it did not sell, and nothing
  in the answer says otherwise. This is the largest honest gap in §33 and it understates demand
  rather than overstating it.
- **XYZ variability classification.** §32 asks for it beside ABC, and it needs the demand series
  this document produces. The coefficient of variation is cheap; agreeing what counts as stable
  when most buckets are nought is not, and doing it badly would classify the defibrillator
  battery as erratic for selling exactly four times a year.
- **A seasonality decomposition per product.** `seasonal_trend` fits a season to whatever series
  it is given, product filter included, but the engine does not report the seasonal profile
  itself, and on an intermittent series it is not offered at all.
- **Promotion and price-change effects.** No method here reads a promotion, a price change or a
  competitor; a bucket lifted by a one-week discount is history like any other.
