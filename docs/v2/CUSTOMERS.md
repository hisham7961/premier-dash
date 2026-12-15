# Customer intelligence

The authoritative description of how Premier Dashboard decides what kind of customer somebody
is, and how it reports the way they settle their invoices. Section 18 of the V2 brief is two
sentences long and both are constraints:

> *Explainable RFM segmentation with configurable thresholds showing rules and evidence.
> Calculate payment delays from reliable accounting and reconciliation records. Do not infer
> creditworthiness without sufficient evidence. Do not duplicate shared customer identities in
> combined reports.*

Everything below exists to satisfy those four clauses and to be checkable against them.

---

## 1. One customer is one customer

A hospital that Odoo keeps as a purchasing office plus three delivery contacts is **one**
customer here, named after the office. Every query in this area groups on

```sql
COALESCE(f.commercial_partner_odoo_id, f.partner_odoo_id)
```

which is the same identity the customer directory, the customer profile and the receivables
ageing already use. `RfmSegmentationTest::class` pins it: Gulf Hospital has five orders on the
parent record and four on a contact, and the segmentation reports **nine orders and one
customer**, not two customers of five and four. That is the brief's "do not duplicate shared
customer identities" clause, tested rather than asserted.

---

## 2. Segmentation: RFM, and nothing hidden

### 2.1 What is measured

Three measurements over one window, per customer identity:

| Dimension | Measured as | Direction |
|---|---|---|
| **Recency** | days between today and the customer's most recent order date | fewer is better |
| **Frequency** | number of orders in the window | more is better |
| **Monetary** | order revenue in the window, folded into the thresholds' currency | more is better |

Revenue is folded through `MoneyAggregator::fold()` from `(identity, currency, day, company)`
groups, exactly as everywhere else in the application — there is no second revenue
calculation in this module. A customer whose revenue cannot be converted on some day (no rate
on file for that currency and date) is **not scored**, and is counted in
`coverage.excluded_no_convertible_revenue` where the screen prints it. It is never scored as
zero. That is the "never mark unavailable data as zero" rule from §59, applied here.

### 2.2 The window is its own

The segmentation window is `thresholds.window_days` long and ends today, in the business
timezone. **It deliberately ignores the page's date filter.** A segment describes the
customer, and the answer to "who are my champions" must not change meaning because somebody
narrowed the screen to last week. Both clients print the window under the heading —
`segments.windowNote`, *"Measured over 15 Dec 2025 to 14 Dec 2026, not the selected period."*
The API echoes `data.window` so nobody has to guess.

### 2.3 Scores

Each dimension is scored 1–5 against four cut points. Defaults:

| Dimension | Cuts | Score 5 | Score 1 |
|---|---|---|---|
| Recency | 30, 60, 120, 240 days | up to 30 days | 241 days and over |
| Frequency | 1, 2, 4, 8 orders | over 8 | 1 order |
| Monetary | 1,000 / 5,000 / 20,000 / 50,000 | over 50,000 | up to 1,000 |

Recency is inclusive from its lower bound (a customer at exactly 30 days scores 5); the two
ascending dimensions are exclusive (`from_exclusive: true`), because an amount cannot name its
own first value. Every band travels to the client as
`{score, from, to, unit, from_exclusive}` so the interface can write the boundary out as a
sentence rather than guess at it. `SegmentRulesTest` checks every default boundary and every
band edge.

### 2.4 Thresholds are the owner's, not ours

`RfmSettings` persists through `AppSetting` under `segmentation.rfm`, group `segmentation`.
`PUT /api/v1/customers/segments/thresholds` requires `admin.manage_settings`. Validation:

- window 30–3650 days;
- a 3-letter currency code;
- each cut list exactly four values, non-negative, strictly ascending, whole numbers where the
  unit is whole.

A list that is not strictly ascending is refused **422 keyed by field**, and nothing is
written. A stored row that no longer validates (because the rules tightened) falls back to the
defaults rather than scoring against nonsense. Changing a threshold re-segments on the next
read: **nothing is stored per customer**, so there is no stale label to go looking for.

Monetary cuts carry their own currency (`thresholds.currency`, default
`config('premier.reporting_currency')`). Revenue is converted into **that** currency before it
is scored, so a band does not quietly change meaning when a reader switches their display
currency.

### 2.5 The rules are published, in order

Ten rules, first match wins, evaluated top to bottom:

| # | Segment | Condition |
|---|---|---|
| 1 | Champions | R 4–5 and F 4–5 and M 4–5 |
| 2 | Cannot lose | R 1–2 and F 4–5 and M 4–5 |
| 3 | Loyal | R 3–5 and F 3–5 |
| 4 | New | R 5 and F 1 |
| 5 | Big spender | R 3–5 and F 1–2 and M 4–5 |
| 6 | Potential loyalist | R 4–5 and F 1–2 and M 1–3 |
| 7 | Needs attention | R 3 and F 1–2 and M 1–3 |
| 8 | At risk | R 1–2 and F 3–5 |
| 9 | Lost | R 1 and F 1 |
| 10 | Hibernating | R 1–2 and F 1–2 |

`SegmentRulesTest` walks all **125** score combinations and proves two things: every
combination matches a rule, and no rule is unreachable behind an earlier one. The table ships
to the client in `data.rules` with both labels, the rendered condition in both languages, and
the description — so the interface never hard-codes a rule and the two clients cannot drift.

These are **conventional retail RFM bands. They were not derived from this business.** The
docblock on `SegmentRules` says so, and the owner is expected to move the cut points once there
is a reason to. Nothing in the application treats a segment as a prediction; both clients carry
the sentence *"A segment describes past purchasing. It is not a prediction and not a credit
opinion."*

### 2.6 Explainable means the evidence travels with the label

Every scored customer carries, alongside `segment`:

- `rule` / `rule_ar` — the condition that fired, written out;
- `scores` — the three integers;
- `evidence` — `last_order_at`, `days_since_order`, `orders`, `revenue`, `currency`, and the
  three bands, each with its own boundaries.

The customer profile prints all of it: the label, the rule underneath it, and one line per
dimension reading *"Recency — 5 days · Score 5 · up to 30"*. A reader who disagrees with
"Champions" can see precisely which measurement and which boundary produced it, and can change
the boundary. That is the whole of what §18 means by *explainable*.

---

## 3. Payment behaviour: measured from the ledger, never a credit score

### 3.1 What is counted

Only invoices that can actually be measured:

- posted `out_invoice`,
- with a due date,
- fully settled (`amount_residual = 0`),
- settled by a **payment**, not by a credit note.

The settlement date is reconstructed from the accounting mirror, not inferred:

```
invoices i
  → accounting_entry_lines l   (l.invoice_id = i.id AND l.account_type = 'asset_receivable')
  → accounting_reconciliations r  (matching either side of l.odoo_id)
  → counterpart accounting_entry_lines cp
```

The settlement date is `MAX(r.max_date)`, and the invoice counts as paid only when at least one
counterpart line sits in a `bank` or `cash` journal (`payment_links > 0`). The delay is
`settled_on − invoice_date_due`, signed: negative is early.

### 3.2 What is reported

`average`, `median` (`PERCENTILE_CONT(0.5)`), earliest, latest, and a count of invoices settled
on or before their due date. Below **three** measured invoices, `average_days` and
`median_days` come back `null` and the card says *"Fewer than 3 settled invoices, so no average
is shown"* — best, worst and on-time are still reported, because those are facts about
individual invoices and need no sample size. That is the brief's "do not infer creditworthiness
without sufficient evidence", expressed as a refusal to publish an average of two.

### 3.3 What could not be measured is named, not swallowed

`unmeasured` reports four counts, each of which the clients print as its own line:

| Field | Meaning |
|---|---|
| `still_open` | has a residual balance — **not counted as late** |
| `no_due_date` | nothing to measure a delay against |
| `settled_without_payment` | closed by a credit note; counted apart |
| `no_reconciliation_in_mirror` | closed, but the mirror holds no matching entry |

The last one is a data-coverage statement about the sync, not about the customer.

### 3.4 The caveat is part of the payload

Every answer — profile card and ranking alike — carries `caveat` and `caveat_ar`:

> *Settlement dates recorded in the ledger, not a credit assessment. Open invoices are not
> counted as late, and invoices closed by a credit note are counted apart.*

It is a field, not a string in a template, so it cannot be dropped by one client and kept by
the other, and it reaches exports and the future AI tools with the figures it qualifies.

### 3.5 Permissions

Payment behaviour is gated on `finance.view_receivables`, **not** on the customer permission: a
reader who may see customers but not receivables gets `state: unavailable`,
`reason: not_permitted`, and both clients say so rather than showing an empty card. The mobile
finance screen does not even ask for the ranking when the reader lacks the permission —
asserted in `standing_test.dart`.

---

## 4. Where it appears

| Surface | Web | iOS / Android |
|---|---|---|
| Segment distribution, ten rows with counts and revenue | Customers page, **Segments** tab | Customers screen, **Segments** chip |
| Drilldown into one segment's members | same tab, table below | same view, card below |
| Band table and the full rule table | `<details>` disclosure | `ExpansionTile` |
| Segment + evidence for one customer | Customer profile card | Customer profile card |
| Settlement history for one customer | Customer profile card | Customer profile card |
| Slowest to settle, ranked | Finance page card | Finance screen card |
| Threshold editing | `PUT /customers/segments/thresholds` (API) | same API |

Segmentation is a **second view of the customers page on both clients**, not a module of its
own and not a navigation entry: §16–18 asks for existing pages to be improved rather than
duplicated, and the question it answers is a question about the same list.

---

## 5. API

| Endpoint | Permission | Returns |
|---|---|---|
| `GET /api/v1/customers/segments` | `sales.view_customers` | distribution, rules, scored customers, coverage; `meta.thresholds` |
| `PUT /api/v1/customers/segments/thresholds` | `admin.manage_settings` | the stored thresholds, or 422 keyed by field |
| `GET /api/v1/customers/payment-behaviour` | `finance.view_receivables` | the ranking, `minimum_invoices`, `excluded_too_few`, caveat |
| `GET /api/v1/customers/{id}` | `sales.view_customers` | adds `segment` and `payment_behaviour` to the profile |

`limit` on the two list endpoints accepts 1–500 (the analytics default of 100 is overridden in
`CustomerListRequest`, with the reason in a comment) and the engine clamps as well. All four
are described in the generated OpenAPI document.

---

## 6. What this area does **not** do

- It does not **predict** anything. There is no churn probability, no lifetime-value
  projection, no next-order date. Forecasting lives in `docs/v2/FORECASTING.md` and is
  deterministic; segmentation is description, not projection.
- It does not **score credit**. No limit is suggested, no rating is produced, no customer is
  called risky. The ledger says how long invoices took; that is all it says.
- It does not **store a label**. Segments are computed on read, so a threshold change takes
  effect immediately and there is no second place for a stale answer to live.
- It does not **re-derive cost or profit**. It reuses the BI engine's `gross_profit`, which
  filters on `purchase_price IS NOT NULL` — the cost carried on the order line — and reports
  `lines_with_cost` / `lines_without_cost` beside the figure, and it adds no second
  calculation. That keeps this module clear of §17's "never present current cost as verified
  historical cost" by never reaching for a current cost; whether the line's own cost is
  historical is a question about the Odoo instance, open in `docs/v2/PROFIT.md` §6, and no
  screen here claims it is verified.

---

## 7. Tests

| File | Covers |
|---|---|
| `tests/Unit/Intelligence/SegmentRulesTest.php` | all 125 score combinations, rule order, reachability, bilingual conditions, every default boundary |
| `tests/Feature/Intelligence/RfmSegmentationTest.php` | identity folding, each segment on hand-built data, window and thresholds echoed, threshold changes moving a customer, unconvertible revenue excluded, permission refusal |
| `tests/Feature/Intelligence/PaymentBehaviourTest.php` | a hand-computed seven-invoice ledger: 3 measured, average 6.7, median 10.0, best −5, worst 15, and one invoice in each of the four unmeasured categories |
| `tests/Feature/Intelligence/CustomerIntelligenceApiTest.php` | the four endpoints, 422 by field, and the three permission gates |
| `mobile/test/standing_test.dart` | models, band and delay wording, both profile cards, the ranking, the permission case, and that the segmentation query carries no date |
| `backend/resources/js/**` via `npm test` | i18n key parity for every string added here |

The mobile test includes a cross-check worth naming: it reads the rule table out of the same
recorded answer the screen is drawing and asserts that **every** scored customer's scores fall
inside the ranges of the rule its own label names. A server that mislabels one customer in
ninety-eight fails it.
