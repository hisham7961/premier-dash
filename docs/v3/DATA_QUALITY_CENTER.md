# The Data Quality Center and the Reconciliation Center

**Status: V3 §30 and §31 implemented.** Twenty-four conditions, each with a check of its own; eight
financial measures reconciled against Odoo with server-side aggregation; one exportable discrepancy
report; no quality score, and a published reason for not having one.

Specification: `docs/specifications/MASTER_V3.md` §30 (Data Quality Center) and §31 (Odoo
Reconciliation Center). Read those first — this document explains the implementation, not the
requirement.

---

## 1. Why this exists at all

Every figure in this platform is read from a mirror of Odoo, and a mirror can be short in ways no
screen shows. An invoice outside the imported history, a product with no cost in the company that
sold it, a tax Odoo describes in fields this version does not read — each makes some figure
unavailable or incomplete, each is correct behaviour given the data, and each is invisible to
somebody reading a revenue card.

The platform already refuses rather than guesses: a margin with no cost basis says `no_cost_basis`,
a quantity across unlike units says `units_do_not_convert`, a period before the mirror's coverage
says `before_coverage`. Those refusals are individually right and collectively mute. An owner sees a
card that will not answer and has nowhere to find out why.

This is that place. It answers one question — *what, specifically, is wrong with the data behind my
figures* — and it answers it without contacting Odoo, so it costs nothing to open and can be the
page somebody refreshes whenever a number looks wrong.

---

## 2. The four states, and the one rule that matters

§30: *"Separate warnings, unknowns, confirmed discrepancies, and healthy checks. Do not convert a
failed check into a healthy result."*

| State | What it means | Example |
|---|---|---|
| `confirmed` | Measured. Two figures that should agree do not, or a required record is demonstrably absent. | 14 sold products have no cost in the company that sold them |
| `warning` | Worth a look, not proven wrong. | Two customers share a name — ordinary, and it splits a retention figure |
| `unknown` | **The check could not run.** | Odoo refused the integration user; the reconciliation has never been run |
| `healthy` | Looked at, and clean. Published explicitly. | Every ledger line reaches a document |

`unknown` is the state that makes the other three worth reading. Without it every unanswerable
question lands in `healthy`, and a page of green ticks would mean "we could not check" as often as
"nothing is wrong". Three things produce it, and all three are reported as themselves:

- a check whose Odoo model is not installed,
- a check Odoo refused the integration user,
- a check that **threw an exception** — `QualityCenter` wraps every check in its own try/catch and
  turns a failure into an `unknown` naming the check. A page that went blank because one query broke
  would tell the owner nothing about the other twenty-three conditions.

`healthy` being published explicitly matters for the same reason in reverse: an empty confirmed list
and a page that never ran look identical unless the clean checks say so.

---

## 3. The twenty-four conditions

Kept in `QualityRegistry` in §30's own order, keyed by §30's own words, so the specification
paragraph and the registry can be read side by side.
`tests/Architecture/DataQualityCoverageTest` asserts that correspondence in both directions — a
condition without a check fails a test, and a check the specification does not name fails one too.

| # | §30's name | Check | What it looks at |
|---|---|---|---|
| 1 | synchronization completeness | `SyncCompleteness` | The verifier's nine states per step; a connection with no verification at all is `unknown` |
| 2 | missing models | `MissingModels` | Models the registry reads, with the metric ids each absence costs. Not the three an account may do without (`may_be_left_out`): their absence costs no figure, and the check that needed one says so itself |
| 3 | missing required fields | `MissingRequiredFields` | `ModelRegistry` required fields against the probe |
| 4 | missing optional fields | `MissingOptionalFields` | The same for optional ones — a warning, because the figures that need them are unavailable, which is correct |
| 5 | missing historical periods | `MissingHistoricalPeriods` | Backfill checkpoints, and subscription observation coverage |
| 6 | missing currency rates | `MissingCurrencyRates` | Documents in a currency other than their company's, with no rate inside the tolerance |
| 7 | invalid currency mappings | `InvalidCurrencyMappings` | Unknown codes, null codes, active currencies with no decimal places |
| 8 | missing product costs | `MissingProductCosts` | Products **sold in the last year** with no cost in the selling company |
| 9 | unresolved customer relationships | `UnresolvedCustomerRelationships` | Documents whose partner is not mirrored |
| 10 | unresolved company relationships | `UnresolvedCompanyRelationships` | Stock with no company; any row pointing at another connection's company |
| 11 | unresolved document relationships | `UnresolvedDocumentRelationships` | Links between documents that cannot be followed |
| 12 | duplicate source identities | `DuplicateSourceIdentities` | One part number, customer name or warehouse code on two records |
| 13 | unexpected local records | `UnexpectedLocalRecords` | Rows Odoo did not return — demo data told apart from records deleted at source |
| 14 | incomplete invoice lines | `IncompleteInvoiceLines` | Posted invoices whose lines do not add up to the invoice |
| 15 | incomplete order lines | `IncompleteOrderLines` | The same for confirmed orders |
| 16 | unavailable tax data | `UnavailableTaxData` | Invoices charging tax with no tax lines; taxes not mirrored; taxes not classified |
| 17 | invalid unit conversions | `InvalidUnitConversions` | Units with no group or factor **that documents actually use**; lines across groups |
| 18 | missing warehouse mappings | `MissingWarehouseMappings` | Internal stock belonging to no warehouse |
| 19 | stale records | `StaleRecords` | Each step against multiples of its own interval |
| 20 | unsupported subscription data | `UnsupportedSubscriptionData` | The discovered shape per connection; contracts Odoo never priced |
| 21 | skipped synchronization records | `SkippedSyncRecords` | `records_skipped` against `records_read` per step |
| 22 | mapper failures | `MapperFailures` | Unresolved sync errors grouped by model and code |
| 23 | source schema changes | `SourceSchemaChanges` | Fields that appeared or disappeared since the last probe |
| 24 | Odoo reconciliation discrepancies | `OdooReconciliationDiscrepancies` | §31's last run — read, never re-run |

Conditions added after V3 are listed in `DataQualityCoverageTest::ADDED_AFTER_V3`. The last of them,
`OwnBooksCompleteness`, names the months of books kept by hand that are short of something or not verified.
A company of the legal centre that has no books in Odoo is on this page whichever companies are chosen,
because it belongs to none of them.

### What the schema already guarantees, and what that changed

Writing these checks turned up something worth recording: on all thirteen transactional tables,
`company_id` is `NOT NULL`, and all four line tables require their parent document key. So two of the
conditions cannot occur in the shapes one would first write a query for — a document with no company
cannot be stored, and an orphan line is never written at all.

Rather than leave two checks quietly asking impossible questions, both were rewritten around what
*can* happen:

- **Company relationships** now checks the two tables where a null company is a defect
  (`inventory_balances`, `inventory_locations` — for products and partners a null company is Odoo's
  own "shared by every company" and correct), plus **any row pointing at another connection's
  company** across all seventeen keyed tables. That second query should never return anything; it is
  run from the data rather than assumed from the constraints because it is the one shape that could
  carry a figure across the isolation boundary. Found, it is `critical`.
- **Document relationships** now checks links *between* documents: a ledger line belonging to neither
  an entry nor an invoice (the one table whose parent keys are both nullable), a ledger line of an
  invoice the mirror does not hold, a payment whose journal entry is missing, an invoice naming a
  source order that is absent. None makes a total wrong; each makes a drilldown stop.

---

## 4. Each finding carries nine things

§30: *"For each finding show: connection; company; affected dataset; severity; evidence; affected
metrics; suggested remediation; whether retry is available; last verification date."*

All nine are constructor arguments of `App\Domain\Quality\Finding`, not keys of a loose array,
because a finding that reached a screen without its evidence is one a reader cannot act on and the
type system is a cheaper place to find that out than the screen.

Two of them deserve a note.

**Affected metrics** are the names of the figures a condition spoils — most of them ids in
`MetricRegistry`, a few (`trial_balance`, `stock_by_warehouse`) the name of a report or a view that
has no single metric behind it — so a reader can see which screens a condition touches and the AI
can join a warning to a figure. Checks whose cost depends on *which* record tripped them —
`MissingModels`, `OdooReconciliationDiscrepancies` — return nothing from
`QualityCheck::affectedMetrics()` and set it per finding with `Finding::withMetrics()`.

**Last verification date** is the honest answer, not the current time. For a check that reads the
mirror it is the moment the mirror was last written (`MirrorCheck::mirrorWrittenAt()`); for a
condition with a verification of its own — completeness, reconciliation — it is the date of that run.
A finding dated "now" would claim a freshness no check has.

**Severity is set from what the condition does to the figures, never from how many rows tripped it.**
A thousand products with no cost is `high` because gross profit is wrong for all of them; one invoice
with no lines is `medium` because one total is unexplained. Scaling severity by row count would let a
hundred harmless findings outrank one that makes a margin wrong.

---

## 5. Why there is no quality score

§30 permits one: *"If providing a quality score, publish its weighted methodology, denominator,
unknown coverage, and limitations."*

There is none, and `methodology.why_no_score` says so on the page, in both languages. The reason is
that no defensible weighting exists. A single number would have to weigh one unclassified tax against
a month of missing invoices, and there is no unit in which those are commensurable — any weighting
would be arbitrary, and an owner would act on it anyway, because a percentage invites exactly that.

What is published instead:

```json
"methodology": {
  "conditions_total": 24,
  "checks_run": 24,
  "checks_not_permitted": 0,
  "conditions_unknown": 2,
  "score": null,
  "why_no_score": { "en": "...", "ar": "..." },
  "unknown_coverage": { "en": "2 of 24 conditions could not be evaluated...", "ar": "..." }
}
```

`score` is present and null on purpose: a consumer that looks for it finds an explicit "there is
none" rather than a missing key it might read as a bug.

---

## 6. Three views, one code path

§30 asks for global, per-connection and independent company views. They differ only in the scope
handed to the checks:

```
GET /api/v1/admin/data-quality                       → every company the reader holds
GET /api/v1/admin/data-quality?connection_id=3       → that connection's share of them
GET /api/v1/admin/data-quality?company_ids[]=7       → one company
GET /api/v1/admin/data-quality?checks[]=stale_records → one condition, any scope
```

`QualityScope` resolves the companies once and every check receives the ids it may read — the same
rule the analytics engine works under. Narrowing happens there and nowhere else, so no check can
widen its own scope by writing its own query, and there is no second code path in which the
per-company view could resolve the boundary differently from the global one. §27 is explicit that
hiding a menu is not authorization; three query paths would be three chances to prove it.

A connection appears only through the companies the reader holds. There is deliberately no route from
"this reader may open the admin pages" to "this reader may see every company's data quality": the
quality of a company's data is a statement about that company's records.

The endpoint sits behind `admin.view_sync_health`, beside the rest of the sync health surface.

---

## 7. The Reconciliation Center (§31)

§31 has two halves and warns against confusing them: *"Do not claim financial reconciliation merely
because row counts match."* They are two endpoints for that reason.

### The structural half — already shipped

`CompletenessVerifier`, `POST sync/verify`, `GET sync/completeness`. Per step: Odoo's count for the
equivalent domain, the mirror's distinct rows, and where the model is small enough, the ids
themselves and the records missing on either side. Nine states, including `unverifiable` and
`access_restricted`.

### The financial half — this milestone

Eight measures, declared once in `FinancialMeasure` as a pair of equivalent questions — one for Odoo,
one for the mirror:

| Measure | Odoo model | Summed | Shape |
|---|---|---|---|
| `sales_total` | `sale.order` | `amount_untaxed` | flow, per month |
| `invoiced_revenue` | `account.move` | `amount_untaxed_signed` | flow, per month, company currency |
| `payments` | `account.payment` | `amount` | flow, per month |
| `receivables` | `account.move.line` | `amount_residual` | balance, as at |
| `payables` | `account.move.line` | `amount_residual` | balance, as at |
| `taxes` | `account.move` | `amount_tax_signed` | flow, per month, company currency |
| `inventory_quantity` | `stock.quant` | `quantity` | balance, now |
| `inventory_value` | `stock.quant` | `value` | balance, now |

**Like for like**, as §31 requires, means four decisions this catalogue makes and states:

- **States and document types.** Both sides filter to the same ones, and to the ones the owner's
  figure uses — sales totals cover confirmed and done orders, because that is what the revenue card
  counts. A reconciliation that agreed on every draft quotation would be arithmetic about numbers
  nobody reads.
- **Dates.** The same business date on both sides — order date, invoice date, payment date. Never the
  write date, which moves when somebody edits a note.
- **Currencies.** A flow measure is grouped by the document's own currency on both sides and compared
  *within* each currency, because summing across them would make one dinar and one dollar look like
  two of something. A balance is read in the company's own currency, which Odoo holds as one figure
  per company.
- **Tax bases.** Revenue reconciles the untaxed total and tax reconciles the tax, separately. A
  tax-inclusive comparison would hide a tax error inside a revenue figure — and there is a test that
  fails if the two are ever merged.
- **Signs.** A measure covering a population that holds both a document and its reversal reconciles
  Odoo's signed company-currency column, because that is the column every metric it declares
  aggregates. The unsigned magnitude agrees on 1,000 + 400 while the figure on screen is
  1,000 − 400, and it agrees just as happily with a mirror in which an invoice has been inverted.
  A signed column is in the company's own currency, so such a measure is not grouped by document
  currency. The count of measures is unchanged: still eight, in §31's own order.

A few shapes are worth spelling out:

- **The comparison is on magnitudes for line-level work and on signed values here.** Where Odoo signs
  credit notes differently across versions, the check compares what both sides actually store.
- **Stock has no history in Odoo.** `stock.quant` is current state; there is no "as at last March".
  Both sides are therefore read as they stand now whatever window was asked for, and every such row
  carries a note saying exactly that. Reporting a past balance as verified would be the dishonest
  alternative.
- **The tolerance is one smallest unit of the currency** (a thousandth for KWD, a hundredth for AED),
  or `0.001` for a quantity. Both sides sum the same stored figures, so a real difference is a
  missing or extra record and is orders of magnitude larger. The tolerance exists for the last
  decimal place, not to make disagreements go away — and it is computed in exact decimals, like every
  other money comparison here.

### Bounded, resumable, and cheap

Each source figure is **one `read_group`**, and from Odoo 20 on one `formatted_read_group` — server-side
aggregation, one request, no records transferred — grouped by company and currency so that one request
covers every company at once rather than one each. A test asserts that a second company does not cost a
second request.

The work is enumerated up front into units (one measure over one period) and stored on the run. A
pass does at most twenty of them, writes its rows, saves the cursor and queues the next. A pass that
dies loses one pass's reads, not the comparison. The job runs on the connection's own sync lane, so a
reconciliation never competes with a synchronisation of the same account for Odoo's attention.

A run that is stopped writes `not_attempted` for every unit it never reached, so the page and the
export can tell *we did not look* from *we looked and agreed*.

### Reading it, and exporting it

```
POST /api/v1/admin/reconciliation/run     (admin.run_sync)           → 202, queued
GET  /api/v1/admin/reconciliation         (admin.view_sync_health)   → the latest run and its rows
GET  /api/v1/admin/reconciliation/export  (admin.view_sync_health)   → §31's discrepancy report, CSV
```

Starting a run is behind the permission for *running* a sync even though it writes nothing to Odoo,
because it spends the owner's Odoo capacity. Reading one is behind the health-page permission. The
export is scoped to the reader's own companies — §27 lists export files among the routes that must
not leak — and writes every figure as the decimal string it is stored as, unrounded, because an
export is the artefact somebody takes to an accountant and a figure rounded for readability will not
tie out when they add the column up.

A run is refused with `409` while another is open for the connection, and refused while a sync is
running, because a comparison against a mirror that is being written to is not a comparison.

### What a status does and does not mean

`agrees` means the two aggregates matched to within the currency's smallest unit over the window
asked, and nothing more. It is not an audit opinion. `differs` records both numbers and the
difference; **neither side is adjusted to meet the other**, and nothing in Odoo is ever changed to
make a comparison pass. `source_unavailable`, `access_restricted` and `unverifiable` are the three
ways Odoo could not be asked, and none of them is ever written as agreement.

---

## 8. How the AI consumes this

§30 ends: *"The AI must consume relevant data quality warnings."* Two paths, and both read rather
than re-run:

1. **`DataQualityIssues`**, an Insights Center detector, carries the *confirmed* findings for the
   companies in scope into the same list as the revenue and margin observations, with the figures
   they affect and a route to the Data Quality Center. Only confirmed findings — warnings are correct
   behaviour reported honestly, and putting them in front of somebody reading a revenue card would
   teach them to dismiss the whole list. Severity follows the worst finding, not the count. It is
   gated on `admin.view_sync_health`: every sentence it can produce ends at the page, so a reader
   who cannot open the page would be handed a card whose only action is a closed door — and the gate
   also keeps the name of a figure such as `gross_margin` away from a reader barred from the margin.
2. **`StaleData`** answers the question that comes before all of them — how old are these numbers —
   for every reader, with no permission beyond being signed in, and reports the *oldest* dataset in
   scope rather than a list, because "can I trust today's figures" is decided by the worst one.

Neither contacts Odoo, which matters because insight lists are generated on a schedule as well as on
demand.

---

## 9. Tests

| File | What it holds |
|---|---|
| `tests/Architecture/DataQualityCoverageTest` | §30's twenty-four conditions and §31's eight measures restated verbatim and compared against the registries, in both directions; every check's key, dataset and bilingual remediation; every retry action naming a real route; the four states staying four |
| `tests/Feature/Quality/DataQualityCenterTest` | 29 tests. Each condition against a mirror seeded to trip it and nothing else; a throwing check becoming an `unknown`; the nine fields on every finding; a reader of one company seeing one company's findings; the endpoint's permission and its three views |
| `tests/Feature/Intelligence/DataQualityInsightTest` | 7 tests. The card from a confirmed finding, urgency from the worst severity, no card when nothing is confirmed, the unknown count as a stated limitation, a company outside the scope raising nothing, and the engine withholding the card from a reader without the health permission |
| `tests/Feature/Reconciliation/FinancialReconciliationTest` | 25 tests. Agreement, disagreement, per-currency comparison, the rounding tolerance, tax separate from revenue, a balance as at its date, stock's missing history, an uninstalled model, a refused user, the pass budget and resumption, one read per period, the domain sent to Odoo, the endpoints and the export |
| `tests/Architecture/FinancialEngineTest` | `Domain/Quality` and `Domain/Reconciliation` added to the engine, so money in them may not pass through a float |
| `tests/Feature/Odoo/ConnectionRetentionTest` | `reconciliation_checks` and `reconciliation_runs` purged with their connection, before `companies` whose cascade would otherwise take them mid-purge |

The guards were checked by breaking them. Removing `QualityCenter`'s try/catch, treating an
uninstalled model as an empty aggregate instead of as unanswerable, and widening the tolerance to
100,000 each produced failures — seven tests across the two suites — and all seven passed again once
the guards were restored. A guard that no test notices the absence of is not a guard.

---

## 10. Known limitations

- **The reconciliation is only as current as its last run.** Nothing here runs it automatically; the
  §30 check reports a connection that has never been reconciled as `unknown`, which is the honest
  answer and not a clean one. Whether to schedule it is the owner's call, because it spends their
  Odoo capacity.
- **`stock.quant` cannot be reconciled historically.** Odoo keeps no history of stock on hand, so an
  inventory measure is always a comparison of *now*, however the window was asked. Every such row
  says so.
- **A check reads the mirror, so it inherits the mirror's age.** A condition that was true at the
  last sync and has since been fixed in Odoo still reports until the next read. `StaleData` and the
  `last_verified_at` on every finding are what make that visible rather than misleading.
- **Duplicate identities can only be resolved in Odoo.** This platform will not merge two records
  that look alike, so those findings offer no retry; no re-import changes the answer.
- **The web and Flutter screens are not built yet.** The endpoints, the checks and the reconciliation
  are complete and tested; the surfaces that present them are part of the product-experience
  milestone.
