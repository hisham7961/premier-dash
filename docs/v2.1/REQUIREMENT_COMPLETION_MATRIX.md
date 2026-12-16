# V2.1 completion — what is actually true at this SHA

V2.1 §29 forbids beginning V3 before the V2.1 completion gate has been evaluated. This is that
evaluation. It re-checks `VERIFICATION_GAP_REGISTER.md` against the current tree rather than
trusting its verdicts, because 30 commits and 162 changed files in `backend/` separate the
register's SHA (`046b0ac`) from this one.

**Rule for this file, same as the tracker's: a verdict says "closed" only when a command was
run here and its output was read.** A finding whose evidence I re-checked says so and names
what I ran. A finding I did not re-check says `not re-checked` — not "probably fine".

Register totals: 73 rows, of which 21 were marked closed during V2.1 and **52 stood open**.
(The register's own prose says 70 findings and 49 open; the table holds 73 and 52. The table
is the register of record and is what this file counts.)

---

## 1. The gate, in one line

**V2.1 is not complete.** Of the 52 findings open at the register's SHA:

| | Count | Where |
|---|---|---|
| Closed on evidence read here, no work needed — they had already been done | 7 | §2 |
| Closed by work done this pass | 2 | §4 |
| Closed as refuted: the prescribed remedy was built, measured, and did nothing | 1 | §4 |
| Re-confirmed open, by re-running the register's own check | 3 | §3, §5 |
| Not re-checked — 13 of them blocked on a device or the owner's Odoo | 39 | §6 |

`insights-residual-correlated-subquery` appears in both §4 and §6: it was confirmed with a
fresh measurement but not fixed, so it is counted once, as not closed.

Along the way the measurement turned up a financial-correctness defect that the register does
not name, in which a reversed payment kept settling its invoice for good. It is described in
§4 and is fixed.

What still stands between here and a complete V2.1 is mostly one thing and one constraint: the
evaluation corpus holds 216 of the 300 cases §24 requires and is missing five of §24's named
categories (§5), and thirteen findings need a device or the owner's own Odoo and cannot be
closed from this container at all (§6).

## 2. Closed since the register, on evidence read here

| Finding | Severity | What was run | Result |
|---|---|---|---|
| `eval-corpus-absent` | **critical** | `wc -l tests/Support/AiEvaluationCorpus.php`; `php artisan test tests/Feature/Ai/EvaluationCorpusTest.php` | The corpus exists — 3,982 lines, versioned in the repository, 216 cases, 4 tests / 1,591 assertions green. §24's "store the versioned evaluation corpus in the repository" is met. |
| `eval-arabic-questions-near-zero` | high | counted `lang` across `AiEvaluationCorpus::cases()` | 140 English, **76 Arabic**. 35% of the corpus is Arabic; "near zero" no longer describes it. |
| `eval-zero-forecast` | high | counted `task` across the corpus | **14 forecast cases**, all routed to the `forecast` tool. |
| `eval-zero-rankings-quantity-company` | high | counted the corpus groups | `quantityAnalysis` 14, `companyComparison` 12, `productRankings` 14, `brandCategoryRankings` 12. |
| `eval-zero-tax-presentation` | medium | counted the corpus groups | `taxPresentation` **17 cases**. |
| `no-ai-report-generation` (re-confirmed closed) | high | listed `app/Domain/Ai/Tools/Definitions/` and read each `key()` | **9 tools**, not the 5 the register saw: `query_metrics`, `read_attachment`, `financial_audit`, `forecast`, `business_insights`, `list_metrics`, `list_reports`, `run_report`, `data_freshness`. |
| `uom-records-not-mirrored` | low | `grep units_of_measure app/Domain/Sync/Mappers/` | Mirrored. `ProductMapper`, `InvoiceLineMapper` and `PurchaseOrderLineMapper` all resolve `uom_id` against a `units_of_measure` table created by `2026_12_16_140000_create_units_of_measure.php`. |
| `rate-calendar-not-scheduled` (half of `rate-calendar-not-scheduled-and-adds-per-request-probes`) | low | `grep rate-calendar routes/console.php` | Scheduled at `routes/console.php:71` under the name `rate-calendar`, and rebuilt after sync by `PostSyncPasses::rebuildRateCalendar`. The per-request-probe half of the finding is **not re-checked**. |

## 3. Re-confirmed open, by running the check the register ran

| Finding | Severity | What was run | Result |
|---|---|---|---|
| `eval-zero-reports-exports` | high | counted `tool` across the corpus | `run_report` and `list_reports` exist as tools, and **no evaluation case calls either**. The capability landed; the cases did not. |
| `eval-case-count-48-of-300` | **critical** | counted `AiEvaluationCorpus::cases()` | **216 of 300.** Up from the 48 the register found, short of §24 by 84. |
| `eval-categories-covered-only-as-component-tests` | medium | counted the corpus against §24's own eighteen categories | **13 of 18 covered by cases.** Five have none: currency conversion, report generation, exports, multi-step and follow-up. §5 has the table. |

## 4. Closed by doing the work, this pass

| Finding | Severity | What was done, and what was measured |
|---|---|---|
| `no-trigram-index-for-global-search` | medium | `pg_trgm` installed and one GIN trigram index added per column `GlobalSearch` actually matches — 17 across five tables, in `2026_12_17_010000_trigram_indexes_for_global_search`. Measured on 200,000 rows with the same OR-of-ILIKE shape: **243.3 ms by sequential scan against 0.13 ms by bitmap index scan**. The write cost was measured too and is real: 100,000 inserts went from 882 ms to 2,316 ms with three such indexes, and the indexes came to 33 MB against a 19 MB table. `Tests\Feature\Search\SearchIndexTest` asks the planner, with sequential scans off, whether the predicate is indexable at all. |
| `reconciliations-no-composite-index` | high | **Closed as refuted.** The prescribed indexes were built and measured against 20,000 receivable lines: 86.1 ms with them, 79.7 ms without, and in both plans the planner read the single-column index that was already there (`Heap Blocks: exact=1`). A move-line id is nearly unique in that table, so a wider key saves nothing. They were removed rather than shipped. The register entry carries the numbers. |

### A defect found while measuring

Nothing in the register names it, and it is the most serious thing this pass found.

`AccountingEntryLine::reconciledAmountAsOfSql()` builds raw SQL against
`accounting_reconciliations`, so it never sees `PresentInOdooScope` — the global Eloquent scope
that hides rows Odoo no longer has. When Odoo un-reconciles (a payment reversed, a matching
undone), the mirror marks the row `removed_at` rather than deleting it, and **the residual
calculation kept subtracting it for good**: the invoice read as settled and the money owed
vanished from the ageing.

Reproduced first, then fixed, in
`Tests\Feature\Analytics\ReceivablesAgeingTest::a_reconciliation_odoo_has_removed_stops_settling_the_invoice`
— a 10,000 KWD invoice 121 days overdue read as `0.000` in the 90+ bucket. The fix adds
`removed_at IS NULL` and, for the same reason M1 did everywhere else, an explicit
`odoo_connection_id` match. A second test pins what the fix must *not* change: the total owed
is the same either way, because un-reconciling moves money between buckets rather than creating
it.

V2.1 §29 and V3 §58 both say never to fabricate financial results. An invoice that reads as
paid because a reversed payment is still on file is exactly that.

### Confirmed and carried forward with a measurement

`insights-residual-correlated-subquery` (high) is **real, and now has a plan to point at**.
The same EXPLAIN shows `SubPlan 1 … loops=20000`: the subquery runs once per receivable line
and visits one heap block each time, so the cost grows with the ledger — 86 ms at 20,000 lines,
against the 4,340 ms p95 the register measured where the insights detector takes two such
readings over the real mirror. No index removes it. The fix is the pre-aggregated join the
register prescribes, and it is a real piece of work rather than a line change:
`reconciledAmountAsOfSql()` returns a scalar expression that four call sites interpolate into
queries of their own, including ones `MoneyAggregator` builds, so the contract changes
everywhere at once. **Not attempted this pass. Baseline for whoever does: 86.1 ms at 20,000
lines, 20,000 subplan loops, on PostgreSQL 16.15.**

## 5. The corpus, measured against §24's own list

§24 names eighteen categories. Measured by counting `task`, `tool`, `reader` and `arguments`
across all 216 cases:

| §24 category | Cases | Verdict |
|---|---|---|
| sales | 52 | covered |
| finance | 32 (profitability 9, invoicing 12, cash 7, receivables 4) | covered |
| customers | 25 | covered |
| products | 19 | covered |
| company comparisons | 12 | covered |
| tax presentation | 11 by task / 17 by group | covered |
| quantity rankings | 14 | covered |
| forecasting | 14 | covered |
| privacy | 14 + 3 injection | covered |
| insufficient data | 6 freshness + 12 refusal/unavailable expectations | covered |
| permissions | 7 distinct readers — `alpha`, `beta`, `owner`, `sales`, `dashboard`, `reports`, `nowhere` | covered |
| tool selection | the classifier assertion in `EvaluationCorpusTest` | covered |
| numerical accuracy | every case carries an independently derived `expect` and a `why` showing the arithmetic | covered |
| currency conversion | 8 | **added this pass.** Was 0; `ConversionCorpus.php` covered conversion as a component corpus, which is precisely what `eval-categories-covered-only-as-component-tests` objects to. |
| report generation | 12 | **added this pass.** Was 0, although the `run_report` tool existed. |
| exports | 6 | **added this pass.** Was 0. |
| multi-step questions | 6 | **added this pass.** Was 0; no case had declared more than one tool call. |
| follow-up questions | 6 | **added this pass.** Was 2. |

**All eighteen categories now have cases.** The five that had none are filled, and the corpus
stands at **254**, up from 216. Forty-six short of §24's 300.

Three things were worth the writing, beyond the count:

- **`fx-07`**, which asks for a *quantity* "in dollars". Eight gauges, calipers and wrenches are
  eight units whatever currency the question names, and no rate may touch the number.
- **`multi-06`**, which pins a property nothing else did: the figures *block* carries the last
  reading only, and the prose is checked against **every** reading the turn took. So a model
  that names an earlier step's figure is not warned about — and one that invents a figure still
  is. Had that check looked only at the last payload, a multi-step answer would have flagged
  its own correct arithmetic.
- **`fx-08`**, which found a real asymmetry. "Which products sold best?" reached the product
  specialist in English and the generic ranking specialist in Arabic, because the English
  vocabulary requires the phrase "best selling" while the Arabic matched a bare `أفضل`. One
  question, two languages, two specialists. The Arabic list now behaves as the English one
  does, and no existing case relied on the bare word — every other Arabic ranking case uses
  `أعلى`.

The remaining 46 are honestly outstanding. They are not written as filler: §24 forbids reaching
the count with *"repeated paraphrases"*, so the next pass has to find 46 questions that are
genuinely distinct, and the places left with real ground are permissions as a category of its
own, numerical accuracy, and tool selection.

§24 also asks for "a separately documented optional real-model evaluation command."
`grep` across `app/Console/Commands` and `docs/` finds no such command. **Open, not previously
registered as a finding.**

## 6. Not re-checked this pass

Thirty-eight findings. Listing them is the point — an unchecked finding that goes unlisted
becomes a finding nobody remembers.

**Blocked on a device or the owner, and cannot be closed from this container** (no Flutter
toolchain here, so no screenshot can be produced, and §53 forbids connecting to the owner's
live Odoo): `ai-refusal-widget-test-not-photographed`, `ai-withheld-states-never-rendered`
(the fixture half is fixable here; the photograph half is not),
`parity-auth-lock-setup-not-photographed`, `parity-panelscreen-zero-coverage`,
`parity-supplier-profile-not-photographed`,
`parity-saved-and-standing-sheets-not-photographed`,
`shots-untracked-and-web-shotlist-uncommitted`, `head-does-not-match-the-brief`,
`tree-not-clean`, `fixed-findings-sweep-no-absent-fix`, `gross-profit-unit-consistency`,
`provider-log-suppression-unasserted`, `qty-returned-absent`.

I did confirm one thing about the withheld-state fixtures, because it is cheap: no fixture in
`tools/screens/fixtures/` sets `title_withheld` true, and `ai-conversation-en.json` still holds
`"withheld": 0`. The fixture gap the register describes is real and unchanged.

**Evidence files unchanged since `046b0ac`, so the finding almost certainly stands as
written** — but I did not re-run its check: `customer-analysis-not-specialised`,
`product-analysis-not-specialised`, `no-document-comparison`, `verification-not-independent`,
`config-key-guard-reach`, `locale-ref-guard-reach`.

**Evidence files changed since `046b0ac`, so the finding needs a fresh look before anyone
trusts either verdict**: `insights-residual-correlated-subquery`,
`refused-functions-one-cell-from-re-refusal`,
`performance-doc-mismarks-the-sql-fix-as-not-attempted`,
`ceiling-test-only-exercises-the-slow-path`, `customer-document-history-capped`,
`customer-list-fold-unbounded`, `grain-two-ladders`, `no-answer-export`,
`no-result-cache-outside-the-four-kpi-views`, `prompt-names-not-minimised`,
`sumbykey-zero-nocurrency-divergence`, `uncached-dashboard-still-folds-in-php`,
`classifier-ties-unplaced`, `model-errors-not-minimised`, `moneysum-null-amount-throws`,
`physical-returns-unmetered`, `stale-test-counts`, `uom-description-overclaims`,
`askedabout-templates-asserted-only-by-length`, `mockchat-fixtures-untested`,
`multi-step-is-a-tool-loop`.

## 7. The three Odoo hotfixes

The tracker records these as the recent hotfix work carried in from before this session:
JSON-2 `confirm: true`, Odoo 19 compatibility, and sync data completeness. Verified only to
the extent that their suites are green — `tests/Feature/Sync` is 63 passed in the run above,
and the whole suite is 1739 passed / 1 skipped / 0 failed. **No live-Odoo verification was
performed and none may be** (§53). Any claim that a hotfix works against the owner's actual
installation has to come from the owner's own environment, not from here.

## 8. What this pass is doing about it

Closing what this container can close, in order of what the gate turns on:

1. ~~The five §24 categories with no cases~~ — **done**: 38 cases added, all eighteen
   categories now covered, corpus at 254 of 300 (§5).
2. The remaining 46 cases, written rather than padded.
3. The optional real-model evaluation command §24 asks for and nothing provides.
4. The pre-aggregated join for the residual subquery (§4), against the baseline recorded there.

Everything else is either blocked on a device the owner has and this container does not, or is
listed in §5 for a later pass that re-runs its check rather than guessing.
