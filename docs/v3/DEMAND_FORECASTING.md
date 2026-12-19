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
| Flag stock-out periods that may suppress observed sales | `StockoutScanner`, `StockoutScan` | Done — §6 |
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
series, and the points returned to the caller are always exactly the horizon asked for.

**No band is drawn on a sparse series**, and that follows from the widening rather than sitting
beside it. The comparison is the error in the total over the window, so the published MAE, MAPE and
RMSE are errors in that total; the per-bucket residual is the question `window()` records that none
of these methods claims to answer. Filling the per-step spread from those residuals anyway put the
two halves of the Outlook card in different units: on 100, 0, 100, 0 … at a horizon of 2 the window
totals match exactly, so RMSE is an honest 0.0000, while the ±50 single-bucket residuals drew a
ribbon 98 wide — from −48 to 148 around a projected 50. A zero error reads as a method that is
never wrong and a band four times the forecast reads as one that knows nothing, and the reader had
no way to choose. So the spread comes back empty, `interval_shown` is false, and `interval_basis`
carries the reason in the place the band's own sentence goes: this method projects a rate, not a
schedule — it says how much, not when. Both clients render it, and both render `accuracy.basis`
beside the error figures.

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

## 6. The buckets where supply, not demand, set the figure

A month in which a line sold four units because four is all anyone wanted and a month in which it
sold four because the fifth customer was turned away record the same figure, and every method in
`ForecastMethod` reads the second as the first. The forecast is then low, the reorder built on it
is low, and next month looks the same for the same reason — the one failure in this engine that
feeds itself.

**Nothing here corrects a figure.** An adjusted history would put a number on the screen that no
record in Odoo supports, which §58 forbids, and it would be worse than the understatement it
fixed: unconstrained demand during a stock-out is not knowable from the sales that did not
happen. What `StockoutScanner` does is name the buckets, so that a reader and a reorder can both
be told the history is a floor there rather than a measurement. A test deletes the movements and
compares the two runs to hold that the history and the projection do not move.

### Reconstructing the shelf

Odoo stores the quantity on hand *now* — `stock.quant`, mirrored into `inventory_balances` — and
every movement that led to it. It does not store what was on the shelf in March. So March is
today's balance walked back through every movement since:

```
on hand at T  =  on hand now  −  net of every done movement between T and now
```

That is an arithmetic identity rather than an estimate, on one condition: that every movement in
between is in the mirror. The condition is checked before the walk starts, against the same
backfill marker `HistoricalCoverage` reads, and a backfill that does not reach the window refuses
the scan with both dates in the sentence. The failure it prevents is not symmetric — a missing
receipt subtracts from the past, so an incomplete run invents stock-outs rather than hiding them.

Four things the walk reads carefully, each held by a mutation test:

- **A movement is a pair of locations, not a direction.** Odoo has no direction column. Internal
  to customer is stock leaving, supplier to internal is stock arriving, and internal to internal
  is the same goods on another shelf — net nothing. Reading the last as an outbound would invent
  a stock-out on the day a warehouse reorganised.
- **`state = 'done'`.** A delivery in any other state is an intention, and the order can be
  cancelled.
- **A quant outside an internal location is not on the shelf.** It is the record of goods that
  have left or have not yet arrived; counting one would add every delivery back to the shelf it
  left, and no product would read as out of stock again.
- **Units are converted or the walk refuses.** Odoo keeps the unit on the move, so the same pen
  can be received in boxes and delivered in units, while the quant is counted in the product's
  own unit. Boxes are converted through `UnitBasis::toReference()`; kilograms against pieces
  refuse, because adding them makes the opening balance a figure in no unit at all and the
  stock-outs read off it arbitrary. A movement whose unit Odoo never set is read as the product's
  own, which is what an unset one means.

### What is reported

Days, not a boolean. A bucket at nought for one day of thirty is not the bucket at nought for
twenty-two, and the reader is better placed than this engine to say which matters. A day counts
when the shelf held nothing **at any point in it**, not when it closed at nothing: a line ordered
down to nought on the 3rd and restocked on the 4th closed both days with stock and was
unavailable in between, which is exactly what a pharmacy's stock-outs look like. That
over-reports an instant at nought between an outbound and the inbound that followed it the same
hour, and over-reporting sends a reader to look where they need not rather than away from where
they must.

The scan also carries the derived opening and the measured closing balance, so the arithmetic can
be checked from outside, and `went_negative`, which says the reconstruction passed below nought —
either Odoo really did, or the mirror is missing a movement, and both are worth a reader's
attention rather than silence.

Two questions it declines:

- **A question that is not about one product.** A stock-out is a fact about one shelf. "The
  catalogue had nothing on hand" is true of a company out of one line in two thousand, so the flag
  would appear on every bucket of every unfiltered forecast and mean nothing by the third reading.
- **A reader without the inventory permission.** The forecast may be of revenue, which a sales
  reader is entitled to; what the shelf held is a second question about a second permission, and
  answering it as a side effect of a sales question is the "aggregates" route §27 names. The
  projection is unaffected and the refusal says so.

Both refusals say which, because an empty list of flagged buckets and an unmade scan look
identical to a reader and are opposite statements about the projection. A clean scan says *"stock
was on hand throughout every bucket of this history"* in both languages for the same reason.

### Where it is read

On `/api/v1/analytics/forecast` as `data.stockouts`, and in the assistant's `forecast` tool as a
`stockouts` block with a note and a direction telling it not to describe a flagged bucket as a
fall in demand. That note takes priority over the general "history is not complete" caveat and is
not merged with it: a hole is a bucket the mirror could not measure, and a flagged bucket is one
it measured correctly where the figure is a floor. Collapsing them would lose the only one the
assistant can be actively wrong about, because a bucket during which nothing was on the shelf
looks exactly like an ordinary measured low month.

---

## 7. Verification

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
| The months the shelf was empty, with the days each was empty for | `tests/Feature/Intelligence/StockoutScanTest.php` — 12, 15, 22 and 1 day across four months, against a path written out in the fixture's own docblock |
| The opening balance is derived and the closing one measured | Same file — 50 is nowhere in the database and is 120 less the +70 the movements net to |
| A clean history says so rather than saying nothing | Same file |
| The flag changes no figure | Same file — the movements are deleted and the two runs' history and points compared |
| An internal transfer nets to nothing, and a planned move is not a move | Same file |
| Another company's balance and movements stay out of this shelf | Same file — 5,000 and 1,000 filed elsewhere leave the opening at 50 |
| A quant in a customer or supplier location is not on the shelf | Same file |
| The walk runs to today and the buckets reported stop at the window | Same file — asked to March, April's stock-out is walked through and not reported |
| Boxes are converted and kilograms against pieces refuse | Same file |
| A question that is not about one product, and a reader without the permission | Same file |
| A backfill that does not reach the window refuses the walk | Same file — both dates in the sentence |

Nine mutations were applied to the decisions above and all nine were caught: the repeated-bucket
gate removed; the scoring window never widened; per-bucket pairs restored on a sparse series; the
basis sentence dropped; the opening interval measured from the window start; the single-demand
refusal removed; Croston offered on any series; the SBA bias correction dropped; and the sparsity
threshold loosened from three buckets in four to all of them.

Twelve more were applied to the stock-out walk and all twelve were caught: each of the two
company clauses removed; the internal-location filter widened; planned movements counted; an
internal transfer read as a receipt; the backfill check removed; the inventory permission not
checked; the unit factor not applied; mixed unit categories allowed; the one-product guard
removed; buckets past the window reported; and only a closing nought counted instead of a nought
at any point in the day. Three of them survived the first pass and the fixture was the reason
each time — no balance filed against another company, no quant outside an internal location, and
no stock-out after the window's end to be wrongly reported — which is recorded here because a
mutation that survives a thin fixture reads exactly like safe code.

---

## 8. What is not built

- **The flagged buckets are not yet read by a method.** §6 names them and every method in
  `ForecastMethod` still fits straight through them. Weighting a flagged bucket down, or fitting
  only on the unflagged ones, is a decision about what to do with a floor, and it needs §34's
  reorder beside it to be worth making: the reader who acts on it is the one placing the order.
  Until then the flag is a statement to a person, and the projection is the same number it would
  have been.
- **Lost sales are not estimated.** Nor will they be from this data. What a stock-out cost is the
  demand that did not become a sale, and no record in Odoo holds it; a figure for it would be a
  fabrication of exactly the kind §58 names. A business that records refused orders could support
  one, and nothing of that shape is mirrored.
- **XYZ variability classification.** §32 asks for it beside ABC, and it needs the demand series
  this document produces. The coefficient of variation is cheap; agreeing what counts as stable
  when most buckets are nought is not, and doing it badly would classify the defibrillator
  battery as erratic for selling exactly four times a year.
- **A seasonality decomposition per product.** `seasonal_trend` fits a season to whatever series
  it is given, product filter included, but the engine does not report the seasonal profile
  itself, and on an intermittent series it is not offered at all.
- **Promotion and price-change effects.** No method here reads a promotion, a price change or a
  competitor; a bucket lifted by a one-week discount is history like any other.
