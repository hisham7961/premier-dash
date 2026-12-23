# Forecasting and anomaly detection

The authoritative description of how Premier Dashboard projects a figure forward and how it
decides a measured bucket was unusual. Section 15 of the V2 brief opens with a prohibition,
and this file is organised around it:

> *Use deterministic statistical methods. Do not delegate mathematical forecasting entirely
> to an LLM. Do not present forecasts as guaranteed future outcomes. Do not infer causation
> from correlation.*

**No model writes a number here.** Every figure on the Outlook screen comes out of arithmetic
in `app/Domain/Intelligence/Forecast/`, in `BigDecimal` from end to end, and the same input
produces the same output on every run. There is no AI in this path and there is no place to
put one: the AI Core, when it arrives, will be allowed to *read* a projection through a typed
tool and quote it, never to produce one.

---

## 1. What a projection is, and what the screen says it is not

A projection extends the shape of measured history. It knows nothing about promotions,
holidays, price changes, a lost customer or a won tender. That sentence — `Projection::caveat`
— is attached to every answer the API returns, in both languages, and both clients print it
under the chart rather than in a tooltip. It is not a disclaimer bolted on at the end; it is
the field that keeps the rest of the screen honest.

Three further things the interface never claims:

- **It is not a probability.** The band is the spread of *past* errors at that distance, and
  the answer says exactly that (`interval_basis`). A reader who wants "a 95% chance" is being
  told, in the same breath, that what they are looking at is how wrong this method has been
  before.
- **It is not a commitment.** The owner sets targets elsewhere; nothing on this screen becomes
  a plan by being drawn.
- **It never explains itself.** An anomaly carries the measured figure, the expected figure
  and the gap. There is no `cause` field, deliberately — see §5.

---

## 2. The history it starts from

The history is read through `QueryEngine`, the same engine that answers the dashboard, the
Statistics Centre, the Reports Centre and the Data Explorer. `ForecastApiTest` asserts this
the only way that means anything: it calls `/analytics/forecast` and `/analytics/query` with
the same question and requires the two histories to be identical, digit for digit. A
forecasting module with its own SQL would be a second definition of revenue.

Consequences that fall out of that, rather than being implemented again:

- The reader's companies, permissions, currency and tax presentation apply unchanged.
- A metric the reader may not see is refused by the engine with 403, not by a check written
  here.
- A bucket the engine could not measure is **not** read as zero. It is counted in
  `meta.buckets_not_measured` and left out of the series.

  That sentence stood here for two passes while being true of only *some* metrics. The count
  rises on `! $value->isAvailable()`, and the engine's time axis used to answer an absent bucket
  with `Metric::ok(0)` for every money and count metric — which, per the clients' own filter, is
  most of what anyone forecasts. Only a ratio could produce an unavailable bucket, so only a
  ratio was ever counted. The series fed to the fit silently contained whatever zeros the window
  reached past.

  The engine now asks the mirror how far back it can answer for before it fills the axis, and a
  synthesised bucket containing time the backfill never reached is `before_coverage` rather than
  zero — see *The coverage horizon* in `BI_ENGINE.md`. A bucket wholly inside the imported
  history with nothing in it is still a zero, because a month the business did not trade is a
  measurement. The sentence above is now true of every metric, and
  `CoverageHorizonTest` holds both halves of it.
- A series with a hole in it is **never fitted across**. Every method here reads a bucket by
  its position in the array — the trend regresses on position and the seasonal offsets index
  by it — so a missing bucket does not shorten the history, it shortens the distance between
  the buckets either side of it. On a line rising by exactly 100 a month with April absent, the
  slope was read as 110.9091 and the third projected bucket came out at 2460.000 against a
  right answer of 2400.000.
- A hole costs the fit the buckets behind it, **not the projection**. The two bullets above
  describe the same event from both ends: dropping an unmeasurable bucket is what puts the hole
  there, so refusing the whole question for a hole made `meta.buckets_not_measured > 0` mean
  "no forecast at all", while both clients went on printing their "some buckets could not be
  measured" note beside a chart with no projection in it: `OutlookPage.vue` renders that note on
  `meta.buckets_not_measured` whatever `projection.available` says, and
  `mobile/lib/models/forecast.dart` parses the same count. `Series::contiguousTail()` is what
  the engine fits on instead — the run of consecutive buckets that *ends* the history, which is
  the run a projection extends in any case. The buckets behind the hole are named in
  `projection.buckets_excluded` with the sentence saying why, and only a history whose trailing
  run is shorter than `ForecastEngine::FLOOR` is refused; that refusal names the unmeasured
  buckets rather than advising a period change that would not have addressed them. **Both
  clients now print that sentence beside the chart**, third of the three that caption it: what
  the window could not measure, what has not finished yet, and then what the fit was left with.
  The first two stay outside the projection's own card in both clients, deliberately — they are
  facts about the measured line, the chart draws the history whether or not a projection was
  made, and where every bucket in the window was unmeasurable the history is empty and
  `meta.buckets_not_measured` is the only account of why. A window of nine unmeasurable monthly
  buckets renders as the refusal, the chart's own "No results.", and "9 periods in this window
  could not be measured, and are left out of the history."

### Buckets that are estimates

A bucket the engine answered with an estimate stays in the series and is said to be one: its point
carries `state` and `basis`, `meta.buckets_estimated` counts them, and `meta.notes` says it in whole
sentences that both clients print under the chart and the assistant carries with its answer. The
case that matters is a quantity counted off invoice lines of which Odoo did not say the kind: such a
line may be the cost of a sale and not the sale (`CommercialBasis`), so a month whose lines were read
again stands lower than one whose lines were not, and a line through both reads the synchronisation
as a trend of the business.

Where more than half of the buckets the fit would read are of that kind, there is no projection and
nothing is called unusual; the reason stands in place of both. Nothing is divided or corrected to
make the months comparable. `DoubtfulBuckets` holds the rule and the words.

### Buckets that have not finished

A bucket still filling up is not comparable to the ones before it. The window may stop
mid-month, or the month may simply be this one; either way the figure in it is a part-figure,
and a method fitted on it reads the missing days as a fall and projects the fall forward.

So the controller drops trailing incomplete buckets — `Grain::bucketEnd()` against the earlier
of the window's end and the present moment — and reports how many it dropped in
`meta.buckets_incomplete`. Both clients print that as a sentence under the chart. The series
is shortened, never silently.

Only figures that survive being extended are offered: `aggregation === 'additive'` and not a
percentage. A balance is a position at a moment and a ratio is not additive over time;
projecting either from a run of buckets would be arithmetic about nothing.

### The page, and which end of the history it takes

The engine answers one page at a time, and the history asks for the largest one it will give:
`AnalyticsQuery::MAX_LIMIT`, 500 buckets. That is two years of months and sixteen months of
days, so a daily question over a longer window runs past it.

Which end of the history survives the page matters more than the ceiling itself. The query
asked ascending, and the page is sliced after the sort, so a 600-day window returned **days 1
to 500** and dropped the hundred days nearest the question: the fit read a history ending three
months ago, the projection was drawn forward from there, and the chart simply stopped early
with nothing on the axis to say why. Measured, not inferred —
`ForecastApiTest::a_history_longer_than_one_page_keeps_its_recent_end` seeds 600 trading days
over a window ending 2026-08-23 and the history came back ending **2026-05-15**.

The query now asks descending and the controller reverses the rows before a figure is read, so
the page is taken from the recent end. What falls off is the oldest part of the history, and
`meta.buckets_dropped` says how many buckets did — counted from `QueryResult::$totalGroups`,
which the engine computes before it slices, so it is the real shortfall rather than an estimate.
Both clients print it as a sentence under the chart, beside the two disclosures that were
already there.

---

## 3. The eight methods

Each is a few lines of arithmetic, named in both languages, and each carries a methodology
sentence the screen prints verbatim. `ForecastMethod::ALL` is the whole list; there is no
ninth hiding behind a flag.

| Method | What it does | Minimum measured buckets |
|---|---|---|
| `naive` | Every future bucket equals the last measured one. | 2 |
| `seasonal_naive` | Every future bucket equals the same position in the previous cycle. | 2 × season |
| `moving_average` | The mean of the last three buckets, repeated. | 4 |
| `exponential_smoothing` | A level that moves 30% of the way towards each bucket in turn, repeated. | 3 |
| `linear_trend` | A least-squares straight line through every bucket, extended. | 4 |
| `seasonal_trend` | A line fitted to deseasonalised values, with the season added back. | 2 × season + 2 |
| `croston` | A demand size and a gap between demands, smoothed separately; the rate is one over the other. | 3 demands |
| `croston_sba` | The same, multiplied by 1 − α/2 to remove the bias in that ratio. | 3 demands |

The last three arrived with V3 §33 and the two Croston variants are offered only on a series
that is mostly nothing, which is a different gate from a length —
[`docs/v3/DEMAND_FORECASTING.md`](../v3/DEMAND_FORECASTING.md) is where that story is told,
including the one case where this work changed an answer the engine already gave.

The season comes from the bucket size — 24 hourly, 7 daily, 52 weekly, 12 monthly, 4
quarterly — and a yearly series has none, so the two seasonal methods are not offered on one.

The minimum in that table is what the *method* needs to produce a number. Being scored needs
more, because a backtest has to hold buckets out as well as fit on them: one window takes
`minimum + window` observations and publishing an error takes `minimum + 2 × window`, where the
window is the horizon capped at six. For a seasonal monthly method, whose own minimum is 24,
that is three states rather than two, and the horizon moves the boundaries:

| Horizon | Offered from | Compared on from | Published from |
|---|---|---|---|
| 3 | 24 | 27 | 30 |
| 6 | 24 | 30 | 36 |

Between the first and the last it is listed with the sentence saying what was and was not done
rather than with an empty error column (§4).

`naive` is kept deliberately as the baseline any other method has to beat on this history
before it is used. A forecasting screen whose cleverest method cannot beat "same as last
month" should say so, and this one does: on the demo dataset's monthly revenue, `naive` wins. On
a series that is mostly nothing it is withdrawn instead, because there its answer is a property
of where the window was cut rather than of the business; that is the one exception and
`DEMAND_FORECASTING.md` §3 measures it.

---

## 4. How the method is chosen

Rolling-origin backtesting, on the reader's own series, in `ForecastEngine::backtest()`.

1. Hold out the last *w* buckets, where *w* is the horizon capped at six.
2. Fit each candidate on everything before them and project *w* ahead.
3. Score the projection against the buckets that were held out.
4. Step the origin back and repeat, up to four folds.
5. Use the method with the smallest mean absolute error.

**At least two folds, or nothing is published.** One fold is one origin: it says how wrong a
method was on a single occasion, and an MAE, a MAPE, an RMSE and a 95% band built from it read
as evidence while resting on one subtraction. Five monthly buckets at a horizon of one used to
produce exactly that — `mae 5.0000`, `mape 4.00`, `rmse 5.0000` and a band of ±9.8000, all of
them the same comparison. Below `ForecastEngine::MIN_FOLDS` no error figure is published and no
band is drawn.

**Publication, not eligibility — and the difference is a P1.** `MIN_FOLDS` was briefly applied
as a gate on which candidates could be scored at all, which took each seasonal candidate out of
the running until `minimum + 2 × window` rather than `minimum + window`: at a horizon of six,
from 24 observations through 35 instead of through 29. On a monthly series whose every December
recorded 500.000 and every other month 100.000, thirty observations then chose a moving average
whose measured MAE over four windows was 100.0000 ahead of a seasonal method whose measured MAE
over its one window was 0.0000, and projected **100.000 for December 2026** — a fifth of what
every measured December of that series recorded. Choosing on a weak measurement and publishing
it are different claims, and declining to look at the one window available is not neutrality: it
is a decision to use whichever method the rest of the table leaves standing. So the one-window
score goes to `Accuracy::provisional()`, which keeps it in `selectionMae` for the comparison,
publishes `mae`, `mape` and `rmse` as null, and carries the sentence saying it was measured over
one window and not published.

Ties go to the method already chosen, and the candidates are tried simplest first, so a tie
never buys complexity.

Three errors are reported for every candidate, not only the winner, and both clients show the
whole table:

- **MAE** — the average distance between projection and actual, in the figure's own unit.
- **MAPE** — the same as a percentage. Held-out buckets whose actual is below
  `Accuracy::PERCENTAGE_FLOOR` — a hundredth of the median actual — are skipped and counted in
  `buckets_without_percentage`, because dividing by zero is not a percentage and dividing by
  near-zero produces one that describes the divisor rather than the forecast. One month of
  0.500 KWD among months near 5,000 used to turn the one error measure that is comparable
  across metrics into 84,993.50% while the field beside it reported nothing had been skipped.
  MAE and RMSE still carry every bucket, including that one.
- **RMSE** — the same with large misses weighted more heavily. It is what the band is built
  from.

A candidate the history is too short to backtest is listed **with the reason it could not be
scored**, rather than left out or shown with a blank error. An empty error column reads as a
method that was tried and was no good; `accuracy.reason` and `accuracy.observations_needed` say
instead that it was never tested and what it would take — "2 held-out windows of 3 buckets are
needed, which takes 30 observations, and this history has 24".

Both clients print that sentence, and they print it where the dash is: on the headline card it
sits directly under "Average error", and in the table of candidates under the method's own
name, so the three figure columns stay columns of figures. Where every candidate carries the
same sentence — which is what a history between one and two held-out windows long produces —
it is said once above the rows instead of copied onto each of them. Until this was wired, a
provisional score reached the reader as three em dashes and nothing else, which is the one
reading the field exists to prevent: it says the method *was* measured and that the figure is
deliberately withheld.

That disclosure does not make the choice right where there is nothing at all to compare. On
exactly two years of a perfectly seasonal monthly series at a horizon of three, `seasonal_naive`
cannot be held out from even once — its first origin falls at 27 observations — and a moving
average wins, projecting 233.333333 for a January that has never been anything but 100.000. The
screen says which method could not be tested and why; a reader with 24 months of a seasonal
business should force `seasonal_naive` or wait for the twenty-seventh month. Letting a method
that was never measured win would break the one rule the engine is built on — no method is
trusted, each is scored — and a method measured once is not that method: it was scored, on
held-out buckets, and only its publication is withheld.

Whichever method is used, the answer carries that method's own accuracy card. Where none could
be scored it carries the chosen candidate's own reason rather than an empty `Accuracy::none()`,
which used to leave the headline with nine nulls while the identical method, listed again two
lines below among the candidates, explained itself in full.

### The band

**±1.96 × the RMSE of the backtest errors measured at that same distance ahead.** Step 2's band
is built from the step-2 residuals of every fold, step 6's from the step-6 residuals, and a step
the backtest never reached carries no band at all.

It used to be ±1.96 × a *pooled* RMSE × √step, and that counted the dependence on distance
twice. `backtest()` already measures a step-6 error over six buckets, so the pooled RMSE is
itself an average across distances, and multiplying it again by √6 is the same adjustment
applied a second time. The result matched the measured error at no distance: on a 24-month
zig-zag at a horizon of six the engine drew ±112.63 … ±79.63 worth of measured spread as
±99.64 rising to ±244.07 — 12% too narrow one month out and three times too wide six months out.
On a shorter fixture whose residuals are whole numbers (`ForecastIntervalTest`) the measured
spread is 117.6000, 117.6000 and 13.8594 against an old band of 96.3528, 136.2641 and 166.8880.

Where the backtest measured no errors — a flat series, fewer than two folds, or a step beyond
the window — **no band is drawn for that step**, and the screen says why. A ribbon of zero width
reads as certainty.

`interval_basis` says what the band is rather than claiming a coverage nothing computes. The
sentence used to read "roughly 95% of backtested buckets fell inside a band this wide", which is
a coverage figure, and no coverage is measured anywhere in this path.

The band is not clipped at zero. On a noisy weekly series its lower bound can fall below zero,
and that is the honest reading: at six weeks out, this method's past errors are larger than the
figure itself. Clipping it would make a wide band look narrow, and no metric in the registry
declares itself non-negative, so clipping would also be a property this application invented.

### Too little history

Below four measured buckets nothing is projected. The answer carries `available: false`, the
reason in both languages, and the two numbers that matter: `observations_needed` and
`observations_available`. Asking for a specific method the history cannot support answers the
same way, naming that method's own minimum. Neither client draws a line in that state.

---

## 5. Anomalies

`AnomalyDetector` scores each measured bucket with a **modified z-score**: the gap from the
median, divided by the median absolute deviation, scaled by 0.6745. A bucket past 3.5 is
reported.

Why the median and MAD rather than the mean and standard deviation: a single large month
inflates both the mean and the standard deviation, so the very spike you are looking for drags
the threshold up past itself and hides. `AnomalyDetectorTest` holds that case — a 5,000 among
figures near 100 scores under 3.5 the naive way and over 100 this way.

Three refinements, each with a test:

- **Deseasonalised first** where every position in the cycle has at least
  `AnomalyDetector::SEASON_OBSERVATIONS` = **three** observations behind it, so a December that
  is large every December is not reported every year. Three and not two, and the reason is the
  robustness argument the whole detector rests on: a position's baseline is the median of the
  observations at it, and the median of two observations is their mean. A bucket that collapses
  then pulls its own baseline half-way down to meet itself and lifts its one partner by as much.
  On a fortnight of a business taking 100 to 102 a day with one day shut, the detector reported
  **two** anomalies — the shut day against an invented baseline of 52.0000, and an ordinary
  102.000 day beside it — and the figure 52.0000 appears nowhere in the measured series. With
  two observations there is no way to tell which of the pair is the outlier, so below three the
  season is left in and `AnomalyDetector::removesSeason()` says which baseline was used. The
  insight card prints it: *"Seasonality was not removed: there are fewer than 3 observations at
  each position in the cycle."* That is a worse baseline for a genuinely seasonal series between
  two and three cycles, and it is an honest one — the comparison is then against the median of
  figures the business actually recorded.

- **Positions come from the bucket's own date**, not from its place in the array: a daily
  series is keyed on the weekday, a monthly one on the month. A caller that leaves out the days
  a business was closed hands over five buckets a week, and under array arithmetic the second
  week's Sunday would land on the first week's Friday.

- **A mean-absolute-deviation fallback** (constant 0.7979) where the MAD is zero, with a stated
  materiality floor. Eleven identical months make the MAD zero and the score undefined, which
  silently hid a genuine shock in the twelfth — but in that branch the score carries no
  information about the size of the gap at all. Where exactly one of *n* buckets differs, the
  mean absolute deviation is the gap divided by *n*, so the score is 0.7979 × *n* — 9.57 at
  twelve buckets, against a threshold of 3.5 — whether the gap is 200.000 KWD or 0.001.
  `AnomalyDetector::MATERIALITY` sets the smallest reportable gap at a hundredth of the median,
  so a flicker is arithmetic and a tripling is still an event.

  So the score is no longer published in that branch. Every finding carries `spread_basis`
  naming the spread it was divided by, and where that is the mean absolute deviation `score` is
  null and `gap_share_percent` — the gap as a share of the baseline — stands in its place. The
  insight card names the spread actually used in its method sentence, which previously said the
  median absolute deviation in both branches.

Fewer than eight buckets: nothing is reported. A series with no spread at all: nothing is
reported.

What an anomaly says: the bucket, the direction, the measured figure, the expected figure, the
gap, the spread it was measured against, the gap as a share of the baseline, and — where the
spread can tell one size of gap from another — the score. What it does not say: why. There is no cause field in `Anomaly`, and that
is a design decision rather than an omission — the detector measures a gap, and a field naming
a reason would be the application guessing at the business. Both clients print the note *"The
gap is the finding; its cause is not."*

---

## 6. The API

`GET|POST /api/v1/analytics/forecast`, behind `dashboard.view` and the analytics throttle.

| Parameter | Meaning |
|---|---|
| `metric` | Required. One metric identifier from the registry. No dimensions: a forecast of eleven product lines is eleven forecasts, and asking one at a time keeps each one's accuracy its own. |
| `grain` | Optional. Omitted, the server suggests one from the period, and `meta.grain` says what it chose. |
| `horizon` | 1 to 24 buckets, default 3. Beyond that, 422 — not clamped. |
| `method` | Optional. One of the five. An unknown name is 422. |
| `threshold` | Optional, 1 to 20. The anomaly score to report past; 3.5 by default. |
| `range`, `start`, `end`, `companies`, `currency`, `tax`, `filters` | As every other analytics request. |

The answer carries `data.history`, `data.projection`, `data.anomalies`, and in `meta`: the
metric, the grain, the horizon, `observations`, `buckets_not_measured`, `buckets_incomplete`,
`buckets_estimated`, `buckets_dropped`, `notes`, `anomaly_threshold`, and every method with the history it would need — so
the interface can say "needs 24 measured periods" before the reader asks for one.

`data.projection` carries `buckets_excluded` beside its points: the measured buckets the fit was
moved off because a hole sat in front of them, with `buckets_excluded_reason` and
`buckets_excluded_reason_ar` saying why. Empty and null on an unholed series, which is the
ordinary case. `meta.observations` counts the measured history; a projection over eight of
thirteen of them is a different claim from one over all thirteen, and `buckets_excluded` is
where that difference is stated.

### One service, two callers

The whole of that action's body lives in `App\Domain\Intelligence\Forecast\Outlook`, and
`AnalyticsController::forecast()` is nine lines that delegate to it. It was moved there when the
assistant needed the same answer (`docs/v2/AI_CORE.md` §6d): a forecast computed a second way for
the chat would be a second forecast, answering the same question with a different method, a
different trim and a different count of buckets it could not measure, with nothing to say which
one the reader had. *"Do not introduce duplicate financial calculation engines"* applies to a
projection as much as to revenue. The 57 tests this endpoint already had pass unchanged over the
extracted service; `ForecastAnswerTest` adds 17 over the tool.

The assistant's tool narrows the endpoint's surface in two places, and in both the narrower
behaviour is the safer one: there is no `method` argument, because a model allowed to choose one
could choose the method whose line it preferred; and the horizon stops at 12 rather than 24,
because a sentence in a chat does not need two years of monthly buckets. It also snaps its history
window forward to the next whole bucket, which the endpoint deliberately does not — the screen's
ranges are the owner's own and may begin mid-period, while `last_365_days` at a monthly grain
would otherwise hand the fit a fortnight dressed as a month.

---

## 7. Where it is on screen

| | Web | Mobile |
|---|---|---|
| Screen | `/outlook` — *Outlook / نظرة مستقبلية* | `OutlookScreen`, from the navigation sheet |
| Chart | `ForecastChart.vue` (ECharts) | `ForecastChart` (fl_chart) |
| Measured vs projected | Separate series: solid, then dashed | Same |
| Band | Transparent ribbon, omitted when withheld | Same |
| Anomalies | Rings on the measured line, and a table | Rings, and a list |
| The method and its error | "How this was made" card | Same card |
| The methods it beat | Table with MAE, MAPE, RMSE | List with MAE and MAPE |
| Why an error is withheld | `accuracy.reason` under the facts, and under the method's name in the table | Same, under the facts and under each name |
| What the fit was moved off | `buckets_excluded_reason` beside the chart, after the window's own two notes | Same, in the chart's card |
| The caveat | Printed under the facts | Printed under the facts |

Both clients were rendered and looked at in Arabic and English, light and dark:
`tools/screens/shots/outlook-*.png` and `mobile/test/shots/outlook-*.png`. The ordinary answer
withholds nothing and fits on everything, so the three states the sentences exist for are shot
separately — a published error with a trimmed fit, a provisional one, and a refusal — from
`mobile/test/outlook_states_shots.dart` and from `tools/screens/shoot.mjs` with the matching
fixture swapped in:

```bash
cd mobile && flutter test --update-goldens test/outlook_states_shots.dart
# mobile/test/shots/outlook-{trimmed,provisional,holed}-{ar,en}-{light,dark}.png

cd backend && node ../tools/screens/shoot.mjs \
  '["outlook-provisional","/outlook",{"fixtures":{"**/api/v1/analytics/forecast*":"analytics-forecast-provisional.json"}}]'
```

---

## 8. Verification

| Claim | How it was checked |
|---|---|
| The arithmetic is right | `tests/Unit/Intelligence/ForecastEngineTest.php` — tests against hand-computed series: a straight line through a straight line, a season repeated exactly, a growing season exceeding its last cycle at every position, and `Accuracy::of` computed by hand |
| Each band is the spread measured at its own distance | `tests/Unit/Intelligence/ForecastIntervalTest.php` — a twelve-month fixture whose every backtest residual is a whole number, so 117.6000, 117.6000 and 13.8594 are checkable on paper; also the withheld single-fold figures, the unscoreable candidate's reason and the MAPE floor |
| A one-window score still decides, and still publishes nothing | Same file — `seasonal_naive` is chosen from 27 months at a horizon of three and from 30 at a horizon of six, the first month at which one window can be held out for it, and December 2026 comes out at 500.000 rather than 100.000, with `mae` null and the sentence in both languages. At 25 and 26 months it has no window at all and `naive` is chosen, which the same test pins |
| A hole moves the fit rather than cancelling it | Same file — twelve rising months with April absent project 2200.000, 2300.000 and 2400.000 off the eight months that follow the hole, not 2460.000 across it, and the three months behind it are named; a history whose trailing run is one bucket long is refused with the unmeasured buckets named |
| …but only where moving it costs nothing | Same file — thirty-five months of the every-December-500 series project that December at 500; with July 2024 unmeasurable the run is 28 buckets, one short of the 30 `seasonal_naive` needs to be tested, and the question is refused rather than answered at 100 by a moving average. A hole in the second month costs nothing and is still fitted around. A run of four, which can test nothing at a horizon of six, is refused the same way, and a named method refused on the run still carries the hole and the 25 buckets behind it |
| An unmeasurable bucket does not cost the projection | `tests/Feature/Intelligence/ForecastApiTest.php` — one month of `delivery_rate` with no ordered quantity to divide by: `meta.buckets_not_measured` is 1, `observations` is 13, and the projection is still drawn |
| The robust detector finds what the naive one hides | `tests/Unit/Intelligence/AnomalyDetectorTest.php` — the 5,000-among-100s case and the zero-MAD fallback |
| Three observations per seasonal position, and what happens below it | `tests/Unit/Intelligence/SeasonalBaselineTest.php` — the fortnight with one day shut reports that day and only that day, against a baseline of 101.0000 rather than 52.0000; a weekday keeps its position when the closed days are absent |
| The closed days and the chosen card | `tests/Feature/Intelligence/AnomalousPeriodInsightTest.php` — a business shut at weekends is told nothing; a fortnight holding both a +3.72 spike and a −7.45 collapse shows the collapse |
| A bucket's end is where the calendar puts it | `tests/Unit/Intelligence/GrainTest.php` — February in a leap year, the business timezone, an unknown grain refused |
| The history is the dashboard's own | `tests/Feature/Intelligence/ForecastApiTest.php` — identical to `/analytics/query`, digit for digit |
| Permissions and companies hold | Same file — a reader without `dashboard.view` is refused; `gross_profit` is refused by the engine; an unseen company is absent from the line |
| An unfinished bucket is excluded and reported | Same file — a window ending mid-March measures 14 buckets, not 15, and says so |
| The phone reads the same envelope | `mobile/test/outlook_test.dart` — 10 tests against the recorded answer, both languages |
| A withheld figure reaches the phone as a withheld figure, not an unmeasured one | `mobile/test/outlook_disclosure_test.dart` — 8 tests over two recorded answers: `ForecastAccuracy.published` is false with `folds` 1 and the sentence present, the two reasons arrive as different sentences, `buckets_excluded` carries its five buckets and its sentence in both languages, and the screen draws all three where a dash alone used to be |
| It renders | The shots named in §7, looked at |

## 9. What is not done

- **No live Odoo data has passed through any of this.** Every figure above was measured on the
  demo dataset. OWN-04 — reconciling against Odoo's own reports — is still open.
- **No external regressor.** Price, promotion and calendar effects are not modelled, which is
  why the caveat names them one by one.
- **500 buckets is still a ceiling.** The page is now taken from the recent end and the
  shortfall is reported, so a long window costs the oldest part of the history and says so —
  but a reader asking for hourly figures across a year, or daily across three, is fitted on the
  most recent 500 and not on everything the mirror holds. Raising it means paging the history in
  the controller and holding more of it in memory at once, which is a change to the engine's
  contract rather than to this endpoint, and it is not taken here.
- **No per-dimension forecasting.** One figure at a time, by design (§6).
- **The band assumes the error distribution does not change.** It is built from past errors
  and says so; a business that changes shape invalidates it, and nothing here can detect that.
- **No coverage is measured.** The band is 1.96 standard errors of the measured per-step
  residuals, which is the usual 95% interval for a symmetric error distribution — but the share
  of held-out buckets that actually fell inside it is not computed, and `interval_basis` no
  longer claims it was.
- **A step beyond the backtest window has no band.** The window is the horizon capped at six,
  so a horizon of 24 carries bands on its first six buckets and none on the other eighteen.
  Widening the folds to cover further out is possible and is not done.
- **A method may be chosen on one held-out window.** Between `minimum + window` and
  `minimum + 2 × window` observations that is the whole of the evidence behind the choice, and
  one origin can flatter a method that happens to suit it. The alternative measured worse on the
  same series and the trade was taken deliberately (§4); what is not done is weighting a fold
  count into the comparison, so a method with one window and a marginally smaller MAE beats one
  with four. The answer says how many windows each candidate had, and nothing is published from
  one.
- **The trim is still bounded by a clause whose reason has now gone.** The engine refuses rather
  than trims wherever the shorter run cannot do what the whole history could: it must still be
  able to fit **and test** something, *and* to fit and test a seasonal method where the history
  had one. The first clause stands on its own — a run of four out of twenty-nine measured
  buckets would otherwise come back as the simplest method, untested, drawn like any other
  answer. The second stood on the clients' silence: `buckets_excluded` named the buckets the fit
  was moved off and neither client read the field, so a tail fit would have reached the reader
  as an ordinary projection. **Both clients now render it** — `OutlookPage.vue` prints
  `buckets_excluded_reason` beside the chart and `outlook_screen.dart` does the same, in both
  languages, and the shots in §7 show it — so **the second clause is now a decision rather than
  a consequence, and it is the one to revisit**: a tested seasonal fit on a shorter run, shown
  as such, is a better answer than a refusal. It is deliberately left alone here, because that
  is a change to `ForecastEngine::project()`'s guard and to the tests pinning it
  (`ForecastIntervalTest` holds the thirty-five-month case at 28 buckets), not to the wiring.
  Until it is taken, the refusal still names the hole, the length of the run, what the run is
  too short for, and two things the reader can do about it.
- **A hole in the middle of a long history still costs the answer.** The two clauses above are
  satisfied only by a run long enough to carry the method, so one unmeasurable bucket halfway
  through three years of months refuses the question where HEAD refused it too — the trim buys
  back the holes near the start of a period, not the ones in the middle of it. Both ways out are
  real and neither is taken: index the season off each bucket's own date rather than its place in
  the array, as `AnomalyDetector::cyclePositions()` already does, so a hole stops shifting the
  cycle at all; or fill the hole by declared interpolation and say on the answer which bucket was
  filled. The first is the better engineering and the larger change. The objection that held
  both back — that the screen could not show that anything had been done — no longer holds now
  that both clients print `buckets_excluded_reason`; what holds them back now is only that
  neither is a change to the wiring.
- **A bucket key printed inside an Arabic sentence is read as a different date.** The engine
  names the unmeasurable buckets by their raw keys — `(2023-02-01 00:00:00, …)` — in both the
  refusal and the exclusion sentence. In Arabic prose the digits resolve as Arabic numbers, the
  hyphens are left as neutrals and take the paragraph's direction, and the three groups are laid
  out right to left: the browser draws **`01-02-2023`**. Measured rather than inferred, by
  reading each character's box out of the rendered page and rebuilding the line in the order
  they were painted. It is not new and not a client defect: both clients have
  printed `projection.reason` since before `buckets_excluded` existed, and neither can isolate a
  run inside a string the server composed. The fix belongs where the sentence is written, by
  wrapping each key in the isolate pair `Figures::inline()` already uses for money, or by
  naming the bucket the way the rest of the interface does. Every figure the clients compose
  themselves is isolated; these are the ones they do not compose.
- **The trim applies to the projection alone.** `AnalyticsController::forecast()` hands
  `AnomalyDetector` the whole measured series, holes included. That is the right input for this
  detector — it keys each bucket's seasonal position off the bucket's own date rather than off
  its place in the array — but it means the anomalies listed beside a trimmed projection can
  include buckets the fit never read.
- **The forecast endpoint scans the zero-filled series, and now survives it.** Both callers
  hand `AnomalyDetector` every measured bucket, zeros included, and it reports a zero unless
  nothing is what that position in the cycle usually records — the median of the figures at the
  position, not a count of its zeros — so a fortnight of a business shut on Friday and Saturday
  draws no rings, and two quiet Mondays among five on a weekday it trades draw two. It drew four
  closures between the three-observation seasonal minimum (§5) and that rule, and none before
  either of them, which is why the case is pinned in `SeasonalBaselineTest` at fourteen and
  twenty-one buckets. The rule needs two observations at a position before it can speak, so in a
  period holding a single cycle — any range of two days or fewer, which the engine reads at hour
  grain — it cannot speak at all, and neighbouring one-day and two-day windows can disagree about
  the same recurring closure.
- **The sparse series is closed, and closed at the arithmetic rather than at one caller.**
  Thirteen empty days and one order used to put one ring on the chart: the median of a mostly
  empty series is nothing, so the one trading bucket scored against it and was reported
  "against a typical 0.0000" — the absence of a baseline wearing the shape of a measurement
  (FOR-01). `AnomalyDetector::scan()` now reports nothing where the expected figure comes out at
  nothing, and `AnomalyDetector::hasBaseline()` answers the question that leaves behind: *was
  this period examined, or was there nothing in it to examine against?* Both callers print the
  answer — the Insights card as `Unavailable::noBaseline`, the forecast endpoint as
  `meta.anomalies_unavailable`, read by `OutlookPage.vue` and `outlook_screen.dart` — because a
  chart with no rings and no sentence reads as a period with no surprises in it. The endpoint
  gates the sentence on `AnomalyDetector::FLOOR`, since below the floor the honest answer is the
  window's shortness, which `meta.observations` and the projection's own reason already give.
  Where a season *can* be removed the per-position baseline survives this: a position whose own
  figures are usually nothing lands its zeros on the median, and a position that trades keeps its
  own offset, so a mostly-closed week inside a trading year is still scanned. Pinned in
  `AnomalyDetectorTest`, `AnomalousPeriodInsightTest` and `ForecastApiTest`.
