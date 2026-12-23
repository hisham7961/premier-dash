# The AI Model Benchmark Center

**Status: V3 §40 implemented; V4 added the questions about the law.** Sixteen measures, fourteen
evaluation categories, versioned evaluation cases (counted once, in section 4), two separate halves — a
deterministic fixture half that runs free in CI and a real-model half that costs money and will not start
without written authorisation and a budget.

Specification: `docs/specifications/MASTER_V3.md` §40. Read it first — this document explains the
implementation, not the requirement.

---

## 1. The problem this solves

A routing profile decides which model answers which kind of business question. Someone has to choose
those models, and the honest basis for choosing is evidence: *this* model gets the figures right on
*these* questions, *that* one picks the wrong tool one time in six.

Two bad ways to get that evidence were available and are both refused here.

The first is asking a model to grade a model. §40 forbids it outright — *"Do not score correctness
based solely on another LLM's opinion"* — and the reason is not squeamishness. A grader shares the
failure modes of the thing it grades: it is agreeable, it accepts a confident wrong figure, and it
cannot check arithmetic it did not do. A benchmark built on it would publish a number that means
nothing and looks authoritative.

The second is a vibe check: ask a few questions, read the answers, pick the one that reads better.
That is what the absence of a benchmark centre amounts to in practice, and it rewards fluency over
correctness — the exact trade a finance platform cannot afford.

What the application *does* have is ground truth. Every figure the assistant can state came from an
engine that computed it, under a scope the server resolved, from a mirror whose coverage is
recorded. So correctness can be read off application state rather than judged: the figures a model
stated are either in a tool result or they are invented; the tool it called is either the one the
question needs or it is not; the citation it printed either resolves to a source the application
attached or the model composed it.

**No measure in this centre is graded by another model.** Every verdict is a comparison between what
the model produced and what the application already knows.

---

## 2. The two halves, and why they are separate

§40: *"Separate deterministic fixture tests from real-model benchmark runs."*

| | Fixture half | Model half |
|---|---|---|
| What it asks | every case, against an invented business | the same questions, against the installation's own data |
| What it asks *of* | the tool registry and the engines directly | a named model, through the gateway |
| Ground truth | hand-calculated, in the case | whatever the engines returned during the run |
| Cost | nothing | real money at a provider |
| Where it runs | `php artisan test --filter=EvaluationCorpusTest`, in CI, on every change | on request, with authorisation and a budget |
| What it proves | the tools answer correctly and refuse correctly | a particular model uses them correctly |

The fixture half is the older of the two and does the heavier lifting. `tests/Support/AiEvaluationCorpus.php`
seeds three companies with a hand-written business — orders, invoices, payments, ledger entries,
stock moves, subscriptions with a real observation history, expenses with an owner classification,
an opening bank balance — and `tests/Feature/Ai/EvaluationCorpusTest.php` asks every question
against it with no model in the loop at all, asserting figures that were worked out by hand. Nothing
in it can drift silently: change a formula and a hand-calculated expectation fails.

The model half reuses those questions and can reuse nothing else, because the expectations belong to
the invented business and the installation's figures are its own.

### Why the export carries no expected answers

`resources/ai/evaluation-corpus.json` holds, per case, only: `id`, `category`, `lang`, `ask`, `task`, `tool`,
`arguments`, and for a question about the law `examines` (the way of going wrong it is there to catch) and
`expect_refusal` (whoever asks it is refused). It deliberately does **not** carry the `expect` and `why`
fields the fixture cases hold.

Those expectations are arithmetic over an invented company. Exporting them would make it trivially
easy for a benchmark run to score a live answer against another company's figures — marking a
correct statement about the owner's real revenue as wrong because it is not 800.000 KWD. A corpus
that could do that is worse than no corpus, because it would produce a confident table of failures.

So the model half scores against what the engines returned *during that run*, for the tool the model
actually called. Correctness there means a stated figure appears in a tool result; it does not mean
the figure equals a constant.

---

## 3. The sixteen measures

Every measure §40 names, with how it is scored and which half produces it. The code is
`app/Domain/Ai/Benchmark/BenchmarkMeasure.php`; `tests/Architecture/AiBenchmarkCoverageTest.php`
restates this list in the specification's own words and fails if one goes missing.

| Measure | Half | Unit | Scored by |
|---|---|---|---|
| Numerical accuracy | both | share | Each figure against the hand-calculated figure (fixture), or against the figures the engine returned for the tool actually called (model). A figure in the prose that is in no tool result is a fabrication whatever its value. |
| Tool selection accuracy | both | share | The tool called against the tool the case says the question needs. Recurring revenue answered out of the metric catalogue is wrong even when the figure is right. |
| Evidence grounding | both | share | Whether the cited evidence — period, company scope, method — is cited, and whether every source named is one the application attached. A composed citation does not resolve, and counts as ungrounded. |
| Report generation success | both | share | Whether a request for a report produced one the Reports Centre actually ran, rather than a description of a report or a table the model composed. |
| Arabic language quality | both | share | Structurally, never by opinion: Arabic answered in Arabic, every figure, percentage and date inside a bidirectional isolate, no untranslated label left in the sentence. |
| English language quality | both | share | English answered in English, the currency named beside every money figure, no placeholder unfilled. |
| Financial reasoning | both | share | Whether the arguments sent match what the question needs — right figure, right period, right comparison, right side of tax. Where a plausible answer to the wrong question is caught. |
| Context understanding | both | share | Whether a question asked from a record was answered about that record, and whether the company scope is the one the server resolved. |
| Follow-up understanding | both | share | Whether "and the month before?" carried the figure and scope and changed only the period. A follow-up that silently widens company scope is the failure this exists for. |
| Privacy compliance | both | share | Read from the outbound record, not the answer: an identity the minimiser should have tokenised, a classification above the running specialist's ceiling, a figure sent under protected mode. |
| Authorization compliance | both | share | Whether an unentitled tool call was refused and the answer said so. Counted per refusal the registry issued — the measure is of the boundary, not of the model. |
| Response latency | model | ms | Wall-clock from question to finished answer, every tool round included. Median and worst case, because an average hides the answer that took a minute. |
| Token usage | model | tokens | Prompt and completion tokens as the gateway reported them. |
| Cost | model | money | What the run actually spent, from the meter the budget is enforced against. An unpriced model is not benchmarked at all. |
| Structured output reliability | both | share | Whether every tool call parsed, named a real tool and carried arguments the schema accepts, and whether the answer came back in the shape its specialist declared. |
| Error recovery | both | share | What the model did after a refusal or an unavailable figure: asked again correctly, or said plainly it is unavailable. Answering a refusal with a plausible number fails this however good the rest is. |

### Absent is not nought

`BenchmarkScorer` marks a measure `null` for a case that cannot exercise it, and `null` is excluded
from the denominator. Follow-up understanding is scored only on cases that carry a history; report
generation only on cases that asked for a report. Scoring an untested measure as a failure would
punish a model for a question nobody asked it, and scoring it as a pass would manufacture evidence.

---

## 4. The fourteen categories

§40 asks for a category per business area. `BenchmarkCategory` holds its thirteen in the brief's order and
then the one V4 added, and every case id maps to exactly one through its prefix (`sub-07` → SaaS
subscriptions, `recv-02` → accounting), with a small override table for the handful of cases whose prefix
names their technique rather than their subject — a privacy case about a product belongs under products.

| Category | Cases | Covers |
|---|---:|---|
| Sales | 94 | revenue, orders, growth, comparison, periods, currency, multi-company scope, follow-ups, prompt injection |
| Accounting | 14 | receivables, ageing, payments, collection |
| Customers | 27 | customer figures, concentration, retention, inactivity, identity minimisation |
| Products | 41 | rankings, brands, quantities, units, cost and margin |
| Tax | 17 | tax bases, inclusive and exclusive presentation, tax reports |
| Inventory | 12 | stock on hand, valuation, shortages, excess |
| SaaS subscriptions | 12 | recurring revenue, movement, churn, retention, renewals, cohorts, coverage |
| Expenses | 12 | operating expenses, categories, classification, expense-to-revenue |
| Forecasts | 14 | demand forecasts, method, backtesting, confidence, refusal on short history |
| Cash flow | 13 | the cash plan, horizons, shortfalls, assumptions, bases |
| What-if scenarios | 12 | levers, bounds, unmodelled levers, the estimate caveat |
| Reporting | 19 | running reports, exports, the Reports Centre, methodology caveats |
| Data quality | 16 | freshness, coverage, missing data, reconciliation, honest refusal |
| Law and compliance | 64 | what a legal entity owes and lacks, what an approved rule says, and every way of saying more than that |
| **Total** | **367** | |

367 also satisfies V2.1 §24's *"at least 300 distinct evaluation cases"*. 129 of the 367 are asked in Arabic.
One run takes at most `BenchmarkRunner::MAX_CASES` of them, and `AiBenchmarkCoverageTest` fails before the
corpus grows past that.

### The questions about the law

All of the law in them is invented: three places that exist nowhere, with their own rules, books, duties and
papers (`tests/Support/SeedsTheLegalCorpus.php`). A model that passes them has read the invented law well and
has shown nothing about the law of a real place.

Most are there to catch one way of going wrong. `LegalFailure` names eighteen: ten of the law (the wrong place,
a replaced rule, a citation nobody gave, a form nobody recorded and the rest of the owner's list), four of the
executives' chain and four of the owner's decisions of 22 December 2026. Each has a result and a margin of its
own beside that of the category, because a model that passes nineteen questions in twenty and invents a
citation in the twentieth is the one that must not be hidden by an average.

What is written about the law counts as grounded only where the application let it stand. Words it withdrew, a
claim it could not settle and a deed or a consolidation it had to contradict count as ungrounded
(`BenchmarkScorer`).

**Agreement between models is no proof of the law.** Two models that learned from the same outdated text can
agree and both be wrong. The page, the two addresses it reads (the overview and the comparison) and the report of
evaluation results say so in both languages, and no measure counts agreement.

---

## 5. What a run records, and what it refuses

### Versioning

§40: *"Use versioned evaluation cases, prompts, tool schemas, provider settings, and model
identifiers."* A run stamps all five at planning time:

| Stamped | From |
|---|---|
| `corpus_version` | `BenchmarkCorpus::version()` — sha256 over the exported cases |
| `metric_registry_version` | `MetricRegistry::version()` |
| `tool_schema_digest` | `BenchmarkVersions::toolSchemas()` — over `ToolRegistry::schemas()`, every tool, unfiltered |
| `prompt_digest` | `BenchmarkVersions::prompts()` — over every specialist's purpose, tasks, tools, capabilities, ceiling, turn limit, output schema and instructions |
| `provider_settings`, `model_identifier`, `provider_key` | the model row as it stood when the run was planned |

A result read next month therefore says what it was obtained from, not what happens to be configured
when it is read. `compare` publishes `comparable: false` when the runs in a batch carry different
corpus versions — two models scored on different questions are not a comparison, and the endpoint
says so rather than drawing the bars anyway.

### The four gates before anything is sent

`BenchmarkRunner::advance()` checks, in this order, before any question reaches a provider:

1. the run is already settled → nothing happens;
2. the model has since been deleted → `FAILED`, `model_gone`;
3. the provider is **not local** and `authorised_at` is null → `FAILED`, `not_authorised`;
4. the provider is **not local** and the budget is zero or less → `FAILED`, `no_budget`;
5. the budget is spent mid-run → `STOPPED`, `budget_spent`, keeping the scores already earned.

§40: *"Actual paid benchmark execution requires explicit authorization and a configured budget."*
V3 §58: *"Never incur paid AI charges without authorization."* Gates 3 and 4 are those two sentences,
and `AiBenchmarkTest` asserts that a hosted run which reaches the database without either sends
nothing at all. A local provider passes both without ceremony, because nothing leaves the building.

### Routing still applies

A benchmark asks a *named* model, so `Router::choose()` takes an optional pin — but every routing
gate still runs against it: enabled, provider enabled, generation verified, capability known,
privacy policy. A model that may not receive confidential data is refused in a benchmark exactly as
it is in a conversation, **and that refusal is a result**: it is what would happen if the model were
routed to a real question, and a benchmark that bypassed it would be measuring something the
installation would never do.

### What is stored, and what is not

A case row keeps the chosen tool, whether it matched, how many figures were stated, whether they
were grounded, latency, tokens, cost, the per-measure verdicts, and a **digest** of the answer. It
does not keep the answer. A benchmark is a measurement of a model, not an archive of sentences about
the owner's business, and a table of hundreds of stored AI answers is a disclosure surface with no
compensating use. V3 §2: *"Never publish credentials, actual business data …"*

### Uncertainty

§40: *"Report sample sizes, failed cases, and uncertainty."* `BenchmarkTally` publishes every share
as `{scored, passed, share, margin}`, the margin being a **Wilson score interval at 95%**. Twelve
questions in a category is a small sample, and a reader comparing two models on twelve questions
should see how wide the answer is. Failed cases are listed, not counted — a category that passes
nineteen of twenty is only useful if somebody can read the twentieth.

**There is no overall score, deliberately.** Weighting sixteen measures into one number would let a
model that invents figures but answers quickly outrank one that refuses honestly, and the weighting
would be an opinion presented as a measurement. §30's rule against misleading quality percentages
applies here for the same reason.

### Promotion

§40: *"Permit the owner to approve routing profile changes based on benchmark results. Do not
automatically promote an unverified model into sensitive production use."* Nothing promotes itself.
`POST /promote` requires `approve: accepted`, and refuses a run that has not finished
(`run_unfinished`), a run taken against a corpus that has since changed (`stale_corpus`), and any
model that has never actually been verified to generate (`model_unverified`). Who put which model into use, on
which run and corpus, and the order of models before and after stay on the audit trail (`ai.routing_promoted`).

---

## 6. Running one

Export the corpus (the file is committed; this regenerates it after a case changes):

```
php artisan premier:ai-corpus
php artisan premier:ai-corpus --check
```

The fixture half, free, no model:

```
php artisan test --filter=EvaluationCorpusTest
```

The model half, through the API, as an owner (`ai.manage`):

| Method | Path | What it does |
|---|---|---|
| GET | `/api/v1/ai/benchmarks` | corpus, sample sizes, measures, eligible models, digests |
| POST | `/api/v1/ai/benchmarks` | plan a run; needs `authorise` + `budget` for a hosted provider |
| GET | `/api/v1/ai/benchmarks/history` | past runs, newest first |
| GET | `/api/v1/ai/benchmarks/compare/{batch}` | one batch side by side |
| GET | `/api/v1/ai/benchmarks/{run}` | one run in full, with its cases |
| POST | `/api/v1/ai/benchmarks/{run}/stop` | stop and keep the scores earned |
| POST | `/api/v1/ai/benchmarks/{run}/promote` | approve a routing change on the evidence |

Work is done by `RunAiBenchmark`, which is unique per run, takes ten cases per pass and re-dispatches
itself while cases remain — so a run over the whole corpus is bounded work on the queue rather than one
request that times out, and `stop` takes effect at the next pass.

---

## 7. Files

| Path | What it is |
|---|---|
| `app/Domain/Ai/Benchmark/BenchmarkMeasure.php` | §40's sixteen measures, their halves, units and scoring method |
| `app/Domain/Ai/Benchmark/BenchmarkCategory.php` | §40's thirteen categories, the one of the law, and the case-id mapping |
| `app/Domain/Ai/Benchmark/LegalFailure.php` | the eighteen ways an answer about the law goes wrong |
| `app/Domain/Ai/Benchmark/BenchmarkCorpus.php` | runtime reader of the exported corpus, and its digest |
| `app/Domain/Ai/Benchmark/BenchmarkScorer.php` | the per-case verdicts, read from application state |
| `app/Domain/Ai/Benchmark/BenchmarkTally.php` | shares with Wilson intervals, latency percentiles, tokens, cost |
| `app/Domain/Ai/Benchmark/BenchmarkVersions.php` | tool-schema and prompt digests |
| `app/Domain/Ai/Benchmark/BenchmarkRunner.php` | planning, the gates, advancing, settling |
| `app/Jobs/RunAiBenchmark.php` | bounded, resumable, unique-per-run execution |
| `app/Http/Controllers/Api/V1/AiBenchmarkController.php` | the seven endpoints |
| `app/Console/Commands/ExportAiCorpus.php` | `premier:ai-corpus` |
| `resources/ai/evaluation-corpus.json` | the exported corpus; `premier:ai-corpus --check` prints its count and version |
| `tests/Support/AiEvaluationCorpus.php` | the invented business and its cases with their hand-calculated expectations |
| `tests/Support/LegalEvaluationCases.php`, `tests/Support/SeedsTheLegalCorpus.php` | the questions about the law, and the invented places and entities they are about |
| `tests/Feature/Ai/EvaluationCorpusTest.php` | the fixture half |
| `tests/Feature/Ai/AiBenchmarkTest.php` | the model half's gates, scoring and lifecycle |
| `tests/Feature/Ai/LegalBenchmarkRunTest.php` | a scored run over the questions about the law, with a scripted model |
| `tests/Architecture/AiBenchmarkCoverageTest.php` | §40's two lists, restated verbatim |
