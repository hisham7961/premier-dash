# Financial accuracy audit

Executive Review Board · accountant and CFO roles · 2026-12-13 · branch
`claude/affectionate-cray-1vk336` at `4550a35`.

---

## The one thing to read first

**Not a single figure in this product has been compared against the owner's real Odoo.**

Everything below proves that the *arithmetic* is right and that the *definitions* are
consistent. It proves nothing about whether this product reads the owner's chart of accounts
correctly, because it has never seen it. Those are different claims and conflating them would
be the most expensive mistake this audit could make.

What is proven: given a set of accounting entries, this product computes revenue, cost of
sales, gross profit, operating expenses, net profit, margin, collections, receivables,
payables and ageing in a way that balances, does not double-count, does not mix currencies,
and does not use floating-point arithmetic anywhere.

What is not proven: that the entries it reads are the entries the owner's accountant would
point at. That is **OWN-04** — reconcile every headline figure against Odoo's own reports,
once a live connection exists — and until it is done, no figure here should be used to make a
decision about money.

**No external accountant, auditor or financial specialist reviewed this.** The work was done
by this session through the `accountant`, `cfo` and `auditor` roles under `.claude/agents/`.

---

## 1. Money is never a float

The brief: *"avoid floating-point arithmetic for financial values"*.

`App\Domain\Money\Money` wraps `brick/math`'s `BigDecimal`. It cannot be constructed from a
float at all — `it_refuses_to_be_built_from_a_float` asserts the refusal rather than trusting a
convention.

`tests/Unit/Money/MoneyTest.php` — 10 tests:

| Test | What it pins |
|---|---|
| `it_refuses_to_be_built_from_a_float` | the type system does the work, not discipline |
| `the_classic_floating_point_error_does_not_occur` | 0.1 + 0.2 |
| `a_thousand_additions_of_a_third_of_a_fils_stay_exact` | accumulated drift, which is how this goes wrong in practice |
| `adding_two_currencies_throws_rather_than_producing_a_number` | the brief's "do not mix currencies without conversion", enforced by the type |
| `kuwaiti_dinars_carry_three_decimals_and_other_currencies_two` | KWD is a 3-decimal currency; defaulting to 2 loses fils |
| `rounding_is_half_up_so_a_half_fils_rounds_away_from_zero` | one stated rounding rule, not the engine's default |
| `full_precision_is_kept_internally_and_only_rounded_for_display` | rounding at the boundary, not in the middle |
| `subtraction_and_negation_hold_their_sign` | credit notes and refunds |
| `zero_is_zero_in_every_currency_but_still_will_not_mix` | the tempting special case that breaks the invariant |

**FIN-05 (P1, fixed · `ebb4dfd`)** — two aggregates added money with PHP floats before reaching
`Money`. The result was correct to the fils for small sets and drifted for large ones, which is
the worst possible failure shape: right in the test fixture, wrong in production.

### A note on the environment

**This container's** PHP has neither `bcmath` nor `gmp`, so `brick/math` falls back to its
pure-PHP calculator — correct, but slower. That is visible in the performance numbers:
`DATABASE_PERFORMANCE_AUDIT.md` shows the uncached dashboard spending roughly 200 ms in PHP
against 92 ms in SQL, and decimal aggregation is most of that 200 ms.

The **deployment image already installs it** — `infrastructure/Dockerfile` runs
`docker-php-ext-install pdo_pgsql bcmath intl opcache pcntl zip` — so the production figures
should be better than the ones measured here, not worse. **Correctness does not depend on
either extension.**

---

## 2. Currency conversion

`App\Domain\Money\CurrencyConverter`. `tests/Unit/Money/CurrencyConverterTest.php` — 13 tests.

The decisions worth naming:

- **A missing rate throws; it does not assume parity.**
  `a_missing_rate_throws_instead_of_assuming_parity`. Assuming 1:1 is how a KWD figure quietly
  becomes a USD figure.
- **Conversion is by transaction date**, not by today's rate.
  `it_converts_using_the_rate_for_the_transaction_date` and
  `the_same_amount_converts_differently_on_two_dates`.
- **A stale rate is refused, not stretched.**
  `a_rate_far_outside_the_tolerance_window_is_not_used`. If the newest rate for a currency is
  older than the tolerance, the figure comes back `unavailable` with a reason, rather than
  converted at a rate nobody should trust.
- **Round-tripping holds.** `a_round_trip_through_the_company_currency_returns_the_original_amount`.
- **The caller can ask first.** `it_reports_in_advance_whether_a_conversion_is_possible`, so a
  screen can show "unavailable, no rate for 2026-03-14" instead of failing mid-render.

**ODO-08 (P1, fixed · `2ce8990`, `bd0c138`)** — `res.currency.rate` exposes `rate`,
`company_rate` and `inverse_company_rate`, which mean different things. The mapper read
whichever was present. Now the preference order is explicit, `company_rate` is trusted only
when the row names a company, and a shared row's base currency is **named** (the lowest-id
active company's currency) rather than assumed to be the reporting currency.
`a_company_rate_still_wins_over_the_shared_one_when_both_series_exist` pins it.

**ANA-01 (P1, fixed · `3758af9`)** — the rate table was read once per date; it is now read once
per series. `the_rate_table_is_read_once_per_series_not_once_per_date`, and
`a_rate_outside_the_tolerance_window_is_still_refused_when_the_series_is_read_whole` — because
the fast path must not quietly lose the safety check.

---

## 3. The profit chain

`tests/Feature/Analytics/FinancialAccuracyTest.php` — 17 tests over hand-calculated fixtures.
The chain is asserted link by link **and** as a whole:

| Test | The claim |
|---|---|
| `revenue_is_credits_less_debits_on_income_accounts` | revenue is a ledger figure, not a sum of order lines |
| `cost_of_sales_is_read_from_the_ledger_not_estimated` | the brief forbids fabricating metrics |
| `gross_profit_is_revenue_less_cost_of_sales` | |
| `operating_expenses_exclude_cost_of_sales_so_nothing_is_subtracted_twice` | **the double-count the brief names** |
| `net_profit_chains_cleanly_from_revenue_through_cost_to_expenses` | |
| `the_profit_chain_adds_up` | the whole chain, end to end, in one assertion |
| `gross_margin_is_the_profit_as_a_share_of_revenue` | |
| `the_whole_ledger_balances_to_zero` | the accounting identity itself |
| `no_line_carries_both_a_debit_and_a_credit` | a data-shape invariant that, if broken, makes every figure above meaningless |

### Double counting

The brief: *"Do not double count orders, invoices, and payments."*

`orders_and_invoices_are_reported_separately_and_never_summed` asserts the separation
directly. In the UI they are separate cards with separate labels, and
`docs/KPI_DEFINITIONS.md` states for each figure which documents it reads.

`a_credit_note_reduces_invoiced_sales_rather_than_adding_to_it` — a credit note is a `move_type`
of `out_refund` with positive amounts, so summing by amount adds it. It is subtracted.

### FIN-02 (P0, fixed · `ea818ce`) — collections counted our own transfers

The collections figure summed every payment row, and in Odoo an internal transfer between two
of the company's own accounts is a payment row. Moving KWD 50,000 from the current account to
petty cash appeared as KWD 50,000 collected from customers.

`moving_our_own_money_between_our_own_accounts_is_not_a_collection` and
`a_transfer_does_not_change_the_cash_position_either`. The second matters: a fix that removed
the transfer from collections but left it inflating the cash position would have moved the
error rather than removed it.

### Posted, and in the period

`unposted_entries_are_not_counted` and `figures_outside_the_period_are_not_counted`. Draft
entries in Odoo are not accounting facts; counting them means the dashboard disagrees with the
accountant.

---

## 4. Receivables and payables

### FIN-01 (P0, fixed · `6c3ed9e`) — ageing on the wrong basis

The buckets read `amount_residual` — the residual **now** — and bucketed it by due date. An
invoice issued in March, due in April and paid in May showed, in a report run against March, as
fully outstanding and 0–30 days late.

Receivables ageing is the figure an owner reads before chasing a customer or extending credit.
Aged on the wrong basis it overstates what is owed, and overstates it **most for the customers
who pay reliably** — exactly backwards from what the report is for.

The residual is now computed **as of the report date**, by subtracting reconciled amounts whose
own date is on or before that date.

`tests/Feature/Analytics/ReceivablesAgeingTest.php` — 5 tests:

| Test | The claim |
|---|---|
| `a_payment_made_after_the_as_of_date_does_not_settle_anything_yet` | the defect itself |
| `a_settled_invoice_leaves_no_trace_in_any_bucket` | the opposite direction |
| `no_bucket_is_negative_when_every_credit_line_is_reconciled` | over-subtraction |
| `the_headline_receivable_and_the_buckets_tell_the_same_story` | the headline and the detail cannot disagree |
| `the_export_lists_the_same_open_lines_as_the_dashboard` | and nor can the export |

Those last two are the tests an owner would ask for. A dashboard whose total does not equal the
sum of its own buckets destroys trust in both.

`receivables_are_the_account_balance_so_payments_reduce_them` pins the headline.

### Payables

`tests/Feature/Analytics/SupplierDirectoryTest.php` — 16 tests, mirroring the receivables work
on the purchasing side:

- `a_credit_note_reduces_the_payable_instead_of_adding_to_it`
- `a_bill_is_aged_by_its_due_date_and_not_by_when_it_was_raised`
- `the_aging_of_one_supplier_adds_up_to_its_open_payable`
- `what_is_ordered_but_not_yet_received_or_billed_is_reported_separately`
- `the_response_says_a_commitment_is_not_an_expense`

The last two are the distinction that matters most on the purchasing side. An order placed is
a **commitment**, not an expense; a bill received is an expense; a bill paid is a cash
movement. Three different numbers that are routinely conflated, reported separately here and
labelled as such in both languages.

`a_commitment_that_cannot_be_converted_is_unavailable_and_not_partial` — a multi-currency
commitment with one missing rate is reported as unavailable, not as a partial total. A partial
total is a wrong total that looks complete.

---

## 5. Figures that are not available

The brief: *"Do not fabricate unavailable financial metrics"* and *"Do not show mock values as
real data"*.

Every metric travels in an envelope:

```json
{ "state": "ok" | "estimated" | "unavailable",
  "value": "12480.500", "currency": "KWD", "decimals": 3,
  "basis": "...", "reason": "...", "reason_ar": "...", "meta": {} }
```

Three states, and the UI renders each differently: a value, a value marked as an estimate with
what it excludes, or a plain statement of why there is no figure — in the reader's language.

| Test | The claim |
|---|---|
| `cost_of_sales_is_unavailable_rather_than_zero_when_nothing_is_posted` | zero and unknown are different numbers |
| `stock_whose_cost_was_never_recorded_is_left_out_rather_than_valued_at_zero` | an unvalued item does not silently value at nothing |
| `a_warehouse_with_no_recorded_costs_at_all_withholds_the_figure` | and a warehouse of them withholds the total |
| `a_missing_rate_raises_the_alert_and_says_the_filter_did_not_run` | even an alert says when its threshold could not be applied |

**ANA-02 (P1, fixed · `ebb4dfd`)** — an estimated figure was shown without saying what it left
out. An estimate the reader cannot bound is indistinguishable from a wrong number.

### The low-stock policy

The owner's instruction: *"Keep the existing low-stock threshold policy. Add an explicit
unconfigured state for products without thresholds rather than silently treating them as
healthy stock."* Done at `43793e9`, before this review: a product with no threshold rule
reports **unconfigured**, not healthy.

---

## 6. Demo data

*"Never mix demo records with production records. Never silently fall back to mock data when
production synchronisation fails."*

- The demo dataset is generated and marked. The dashboard shows a visible **Demo Data**
  indicator whenever it is in use, in both languages.
- There is no fallback path from a failed sync to the mock provider. A failed sync reports a
  failed sync; `tests/Feature/Odoo/DemoDatasetConsistencyTest.php` and the sync tests cover
  the failure paths.
- `premier.demo_mode` gates it, the figures carry `meta.demo = true`, and the indicator is
  **non-dismissible** — a reader cannot close it and then forget.
- Moving from demo to live is a deliberate operator action:
  `php artisan odoo:sync --reset-mirror` deletes the connection's mirrored rows first, and its
  own help text says **"LOCAL ONLY — never touches Odoo"**.

---

## 7. Every figure is defined, in both languages

`docs/KPI_DEFINITIONS.md` states, for each figure, what it reads, what it excludes, which
currency it is in and how it rounds. It is served to the UI, so a reader can ask what a number
means where they are reading it.

`tests/Feature/Analytics/KpiDefinitionTest.php`:

- `every_figure_is_explained_in_both_languages` — a figure with no Arabic definition fails the
  suite.
- `a_reader_is_only_told_about_the_figures_their_role_shows_them` — the definitions list is
  permission-scoped, so it does not become a catalogue of what you cannot see.
- `the_owner_is_given_every_definition_in_the_envelope_the_page_reads`.

---

## 8. One calendar day

**FIN-03 / FIN-04 (P1, fixed · `f01a631`)** — "today" was computed six ways across the
analytics layer: server local time, UTC, `Asia/Kuwait`, the company timezone, the start of the
UTC day and the start of the Kuwait day. Between 21:00 and midnight Kuwait time, six endpoints
disagreed about which day it was.

One `BusinessTime`, one timezone, one day boundary, used by every range preset and every
endpoint that takes a date. `tests/Feature/Analytics/BusinessDayBoundaryTest.php` — 6 tests,
including `the_chart_adds_up_to_the_headline_figure` and
`a_quotation_at_the_first_instant_of_the_next_month_is_not_counted_in_this_one`.

**ARC-05 (P2, fixed · `b8df342`)** — the phone computed `this_month` from the device clock
(`mobile/lib/state/app_state.dart:441`). It sends the preset *name* to the server for every
figure it displays, so the figures are right; the local computation drives the label and local
filtering. A seventh definition of "this month", on a device the business does not control.

---

## 9. What the CFO role would still want before signing

| | Blocked on |
|---|---|
| Every headline figure traced to Odoo's own report, line by line | **OWN-04** |
| The chart of accounts read from the owner's real accounts, not fixtures | **OWN-03** |
| A month closed in Odoo and the dashboard agreeing with the closing figures | **OWN-04** |
| Multi-currency verified against Odoo's own rate table on a real date | **OWN-03** |
| Confirmation that both companies' bases are what the code assumes | **OWN-02** |

Until those, the honest statement is: **the arithmetic is verified, the mapping is not.**
