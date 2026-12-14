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

---

## 3. The five methods

Each is a few lines of arithmetic, named in both languages, and each carries a methodology
sentence the screen prints verbatim. `ForecastMethod::ALL` is the whole list; there is no
sixth hiding behind a flag.

| Method | What it does | Minimum measured buckets |
|---|---|---|
| `naive` | Every future bucket equals the last measured one. | 2 |
| `seasonal_naive` | Every future bucket equals the same position in the previous cycle. | 2 × season |
| `moving_average` | The mean of the last three buckets, repeated. | 4 |
| `linear_trend` | A least-squares straight line through every bucket, extended. | 4 |
| `seasonal_trend` | A line fitted to deseasonalised values, with the season added back. | 2 × season + 2 |

The season comes from the bucket size — 24 hourly, 7 daily, 52 weekly, 12 monthly, 4
quarterly — and a yearly series has none, so the two seasonal methods are not offered on one.

`naive` is kept deliberately as the baseline any other method has to beat on this history
before it is used. A forecasting screen whose cleverest method cannot beat "same as last
month" should say so, and this one does: on the demo dataset's monthly revenue, `naive` wins.

---

## 4. How the method is chosen

Rolling-origin backtesting, on the reader's own series, in `ForecastEngine::backtest()`.

1. Hold out the last *w* buckets, where *w* is the horizon capped at six.
2. Fit each candidate on everything before them and project *w* ahead.
3. Score the projection against the buckets that were held out.
4. Step the origin back and repeat, up to four folds.
5. Use the method with the smallest mean absolute error.

Ties go to the method already chosen, and the candidates are tried simplest first, so a tie
never buys complexity.

Three errors are reported for every candidate, not only the winner, and both clients show the
whole table:

- **MAE** — the average distance between projection and actual, in the figure's own unit.
- **MAPE** — the same as a percentage. Held-out buckets that recorded nothing are skipped,
  because dividing by zero is not a percentage, and the count of skipped buckets is reported.
- **RMSE** — the same with large misses weighted more heavily. It is what the band is built
  from.

A candidate the history is too short to backtest is listed with no score rather than left out:
"not scored on this history" is information, and hiding it would make the chosen method look
unchallenged.

### The band

±1.96 × RMSE × √step, widening with distance. Where the backtest measured no errors — a flat
series, or too little history to hold anything out — **no band is drawn at all**, and the
screen says why. A ribbon of zero width reads as certainty.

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

Two refinements, each with a test:

- **Deseasonalised first** where the series holds at least two full cycles, so a December that
  is large every December is not reported every year.
- **A mean-absolute-deviation fallback** (constant 0.7979) where the MAD is zero. Eleven
  identical months make the MAD zero and the score undefined, which silently hid a genuine
  shock in the twelfth.

Fewer than eight buckets: nothing is reported. A series with no spread at all: nothing is
reported.

What an anomaly says: the bucket, the direction, the measured figure, the expected figure, the
gap and the score. What it does not say: why. There is no cause field in `Anomaly`, and that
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
`anomaly_threshold`, and every method with the history it would need — so the interface can
say "needs 24 measured periods" before the reader asks for one.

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
| The caveat | Printed under the facts | Printed under the facts |

Both clients were rendered and looked at in Arabic and English, light and dark:
`tools/screens/shots/outlook-*.png` and `mobile/test/shots/outlook-*.png`.

---

## 8. Verification

| Claim | How it was checked |
|---|---|
| The arithmetic is right | `tests/Unit/Intelligence/ForecastEngineTest.php` — 19 tests against hand-computed series: a straight line through a straight line, a season repeated exactly, a growing season exceeding its last cycle at every position, the band widening by √h, and `Accuracy::of` computed by hand |
| The robust detector finds what the naive one hides | `tests/Unit/Intelligence/AnomalyDetectorTest.php` — 11 tests, including the 5,000-among-100s case and the zero-MAD fallback |
| A bucket's end is where the calendar puts it | `tests/Unit/Intelligence/GrainTest.php` — February in a leap year, the business timezone, an unknown grain refused |
| The history is the dashboard's own | `tests/Feature/Intelligence/ForecastApiTest.php` — identical to `/analytics/query`, digit for digit |
| Permissions and companies hold | Same file — a reader without `dashboard.view` is refused; `gross_profit` is refused by the engine; an unseen company is absent from the line |
| An unfinished bucket is excluded and reported | Same file — a window ending mid-March measures 14 buckets, not 15, and says so |
| The phone reads the same envelope | `mobile/test/outlook_test.dart` — 10 tests against the recorded answer, both languages |
| It renders | The shots named in §7, looked at |

## 9. What is not done

- **No live Odoo data has passed through any of this.** Every figure above was measured on the
  demo dataset. OWN-04 — reconciling against Odoo's own reports — is still open.
- **No external regressor.** Price, promotion and calendar effects are not modelled, which is
  why the caveat names them one by one.
- **No per-dimension forecasting.** One figure at a time, by design (§6).
- **The band assumes the error distribution does not change.** It is built from past errors
  and says so; a business that changes shape invalidates it, and nothing here can detect that.
