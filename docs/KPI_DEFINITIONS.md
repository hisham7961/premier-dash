# KPI Definitions

Every number shown in the web dashboard, the mobile app and every export is produced by a
**single** implementation: `App\Domain\Analytics\KpiService`. Web and mobile never recompute.

Each KPI below states: **source records**, **formula**, **date basis**, **currency policy**,
and **unavailability rule**. The same text is served to clients at
`GET /api/v1/kpis/definitions` and shown in the UI behind the ⓘ on each card, so the owner
can always see how a figure was produced.

Conventions used throughout:

- *Posted* means `account.move.state = 'posted'`. Draft and cancelled moves are excluded.
- *Eligible sales order* means `sale.order.state ∈ {'sale','done'}` — quotations (`draft`,
  `sent`) and `cancel` are excluded unless the user explicitly selects those states.
- *Company set* `C` is the server-resolved intersection of the requested companies and the
  user's authorised companies.
- *Reporting currency* `R` defaults to **KWD** and is owner-configurable.
- `fx(amount, from, R, d)` converts using the Odoo-mirrored rate for date `d`: the latest
  rate dated on or before `d`, preferring a company-specific row over the shared one.
  Rates are a step function, not an interpolation. If no rate exists within the configured
  tolerance window (default 31 days), the KPI is **`unavailable`** with reason
  `missing_exchange_rate` — never converted at 1.0.
  The whole rate series for a (currency, base, company) triple is read in one query and the
  step is found in memory, because an aggregate converts each (currency, day) group at that
  day's rate and a year of groups would otherwise be a year of single-row queries.
- A **business day** is a calendar day in `Asia/Kuwait`. Timestamps are stored in UTC, so a
  day is the half-open UTC interval `[local 00:00, next local 00:00)` — three hours offset.
  An order placed at 00:30 in Kuwait carries a UTC timestamp dated the previous day; it
  belongs to the Kuwaiti day it was placed on, in the range filter, in the chart bucket, in
  the list, in the export and in `fx`'s rate date alike. Date columns (`invoice_date`,
  payment `date`) carry no time and need no conversion.
- A **comparison period** is the same number of days ending the day before the range starts,
  except for the calendar presets (`this_month`, `month_to_date`, `this_year`,
  `year_to_date`), which compare against the same days of the previous month or year, clamped
  to the end of that month or year. The clamp matters on 31 March: without it a 31-day window
  back-dated into a 28-day February would run to 3 March and count three days of the current
  month as last month's trading.
- All arithmetic is decimal (`BigDecimal`), never floating point.
- Rounding happens **once**, at presentation, to the reporting currency's precision
  (KWD/BHD/OMR = 3, JPY = 0, most others = 2).

---

## Confirmed sales orders

**Source** `sales_orders` (mirror of `sale.order`).
**Date basis** `date_order`, within the selected range, by business day (see Conventions).
**Filter** `company_id ∈ C` and `state ∈ {sale, done}`.

```
confirmed_order_value_excl_tax = Σ fx(amount_untaxed, currency_src, R, date_order)
confirmed_order_value_incl_tax = Σ fx(amount_total,   currency_src, R, date_order)
confirmed_order_count          = count(orders)
```

Tax-exclusive and tax-inclusive totals are reported as **two separate figures**; the UI
labels which is displayed. Cancelled orders are excluded. This KPI is an **operational**
measure, not revenue — see the warning under *Net invoiced sales*.

---

## Net invoiced sales (revenue)

**Source** `invoices` (mirror of `account.move`), posted only.
**Date basis** `invoice_date` (the document date), not the accounting date, unless the
report explicitly selects accounting-date basis — which is then stated on the report.

```
customer_invoices = Σ fx(amount_untaxed_signed, cur, R, invoice_date)  where move_type = out_invoice
credit_notes      = Σ fx(amount_untaxed_signed, cur, R, invoice_date)  where move_type = out_refund
net_invoiced_sales = customer_invoices − |credit_notes|
```

Excludes tax. Excludes `out_receipt` unless the company's configuration maps it to revenue.

> **Never added to confirmed sales orders.** An order and the invoice raised against it are
> the same commercial event recorded twice; summing them double counts. The dashboard shows
> them as distinct, separately-labelled KPIs and the chart lets you switch between them —
> it never stacks or totals them together.

---

## Gross profit (books)

**Source** posted journal entries (`accounting_entry_lines`) joined to
`accounting_accounts`, using each company's own account classification. Not invoice lines.
**Date basis** the accounting date.
**Currency** the company's own, converted to the reporting currency at the entry's date.

```
ledger_revenue   = Σ (credit − debit)   over accounts with internal_group = 'income'
cost_of_sales    = Σ (debit − credit)   over accounts with account_type = 'expense_direct_cost'
gross_profit     = ledger_revenue − cost_of_sales
gross_margin_pct = gross_profit / ledger_revenue × 100       (unavailable if revenue = 0)
```

The revenue base is **ledger revenue, not net invoiced sales.** The two are close and are not
the same: revenue posted by anything other than a customer invoice reaches the first and not
the second, which is the reason both are reported. An earlier version of this section wrote
the formula over `net_invoiced_sales`, which no code has ever computed.

If no cost-of-revenue entry was posted in the period, gross profit and margin are both
returned **`unavailable`** with reason `no_cost_basis` — never zero, because a cost of zero
reads as a 100% margin. The same holds when revenue is available and cost is not.

Cost of sales, depreciation and the everyday expenses are told apart by the kind of the account alone. An
expense whose kind is not known is in none of the three: gross profit and its margin are then an
**estimate** that names the amount standing beside them. See *Expenses of a kind not known*.

> This section once promised that the cost would be resolved through three tiers — posted
> COGS, then stock valuation layers, then the product's current standard cost — with the
> method returned alongside the value and an "Estimated" badge on the third. Only the first
> tier was ever built, and the other two have been **withdrawn rather than implemented**:
> tier 2 needs a sync that does not exist, and tier 3 would present today's cost as the cost
> of goods that left the warehouse months ago, which §16 forbids outright. No card renders
> an estimated-cost badge, and none should be expected to.
> `docs/v2/PROFIT.md` §5 has the reasoning.

### The other gross profit

The BI engine publishes a **separate** metric, `gross_profit`, labelled **Gross profit
(orders)**: net revenue on confirmed sales order lines less the cost carried on those lines,
at the quantity **ordered** — not delivered, not invoiced. It is the only one of the two that can be broken down by product, brand, category,
customer or salesperson, and it is what the Sales, Products, Statistics Centre, Explorer and
Reports surfaces show.

The two are different metrics, not two implementations of one. They agree on an ordinary
costed trade and separate on four ordinary business events. **They cannot be reconciled to the
fils from this mirror** — see `docs/v2/PROFIT.md`, which is authoritative for both.

---

## Net profit

**Source** posted journal entries (`accounting_entry_lines`) joined to
`accounting_accounts`, using each company's own account classification.

```
income   = Σ −balance   over accounts with internal_group = 'income'
expense  = Σ  balance   over accounts with internal_group = 'expense'
net_profit = income − expense
```

**Date basis** accounting date (`date`), because this is an accounting measure.
Converted at transaction-date rates, then summed.

> Net profit is **never** approximated as "sales minus purchase orders". Purchase orders are
> commitments, not expenses. If a company's accounts are not classified (no `internal_group`
> on its chart of accounts), net profit is `unavailable` with reason
> `account_classification_missing`.

Net profit is income less **every** expense, so it does not ask whether a cost of sales is known:
that decides on **gross** profit and gross margin only. Where no cost of sales was posted net profit is
stated and `cost_of_sales_posted` is false; where goods were invoiced in that period all the same, it is
an estimate that says so.

---

For a company that is not on Odoo the profit comes out of the entries kept here. It is `estimated` while a
month in it is not verified, and `unavailable` where something is on record as missing. It is stated as final
only where every month agrees with its papers or was approved as complete by a person.

## Total expenses

Σ of posted postings to `internal_group = 'expense'` accounts, accounting-date basis.
Excludes transfers between liquidity accounts (see *Bank and cash balances*) and excludes
supplier **payments** — a payment settles a liability, it is not itself an expense.

---

## Expenses of a kind not known

Odoo gives an expense account a type: operating expense, other expense, cost of what was sold, or depreciation.
Odoo 14 and 15 have none for a type of account a company made itself, and on any release a posting may arrive before
its account does. Such an expense is named by what is known of it: that it was spent, how much, when, and on
which account.

```
unclassified_expenses = Σ balance over accounts with internal_group = 'expense'
                        where neither Odoo nor an approved decision says the kind
```

- **What Odoo says always counts.** Where it says nothing, a kind that one person proposed and another approved
  counts for its days. When Odoo begins to say the kind, what was approved here gives way at the next reading.
- **The amount is never left out of a total it belongs to.** It is taken off the net profit and is in total
  expenses. It stands *beside* operating expenses, depreciation, cost of sales, gross profit and operating
  profit, and is in none of them.
- **Each of those figures says so.** It is an estimate while there is such an expense, and carries its amount and
  the number of its postings.
- With none, the figure is zero and known. The Data Quality Center gives the share for each company.

---

## Operating profit

```
operating_profit = gross_profit − operating_expenses        (both of known kind)
```

**Date basis** accounting date, as for gross and net profit. Needs `finance.view_profit` and
`finance.view_expenses`.

It is **`unavailable`** with reason `no_cost_basis` where no cost of what was sold was posted, as gross profit is. While
there are expenses of a kind not known it is an **estimate** and names their amount: were all of it running cost,
the operating profit would be lower by exactly that. Net profit is the operating profit less that amount.

---

## Average order value

```
aov = confirmed_order_value_excl_tax / confirmed_order_count
```

If `confirmed_order_count = 0`, returns **`unavailable`** with reason `no_orders`
(not `0`, which would be read as "orders averaged nothing").

---

## Customer payments received (collections)

**Source** posted `account.move.line` with `debit > 0` on accounts with
`account_type = asset_cash`, in journals of `type ∈ {bank, cash}`.
**Date basis** the line's accounting date.

```
collections = Σ fx(debit, cur, R, line_date)
              over posted liquidity debit lines whose move has at least one
              line outside a liquidity account
```

Read from the ledger rather than from `payments`, so a receipt entered straight into a bank
journal counts and a payment that was never posted does not.

The qualifying clause is what excludes an **internal transfer**. Bank-to-cash posts a
liquidity debit against a liquidity credit and nothing else — no counterparty, no income.
Without the clause the figure counted the owner moving their own money, and counted it again
when it was moved back. The test is structural rather than Odoo's `is_internal_transfer`
flag, because a transfer need not be an `account.payment` at all: a bookkeeper can post one
directly as a journal entry.

> Collections are cash movement, **not revenue**. They are never added to invoiced sales.

### Two registers, deliberately, and which screen reads which

The question "how much did customers pay us" has two defensible answers in Odoo, and this
product publishes both rather than picking one and hiding the other.

| | Dashboard and finance screens | Statistics Centre, Explorer, Reports, AI |
|---|---|---|
| Shown as | **Cash collected (books)** · المبالغ المحصلة (حسب الدفاتر) | **Collected payments** · المدفوعات المحصَّلة |
| Reads | posted journal lines on bank and cash accounts | the `account.payment` register |
| Defined in | `Domain/Analytics/KpiDefinitions.php` | `Domain/Intelligence/MetricRegistry.php`, over `FactSource::PAYMENTS` |
| Counts a receipt posted straight into a bank journal | yes | no |
| Counts a payment that was never posted | no | no |
| Excludes internal transfers by | the structural counterpart test above | Odoo's `is_internal_transfer` flag |
| Excludes non-customers by | the counterpart not being a liquidity account | `partner_type = 'customer'` |

They will differ on a real ledger, and the difference is informative rather than an error: a
gap means money reached the bank without a payment record behind it, which is worth knowing.
Neither is a correction of the other.

What is **not** permitted is a third definition. Each register has exactly one implementation —
`Payment::scopeCollections` for the payment side, `AccountingEntryLine::scopeLiquidity` with
`scopeFromOutside` for the ledger side — and every surface reads one of those two.
`FactSource::PAYMENTS` restates the payment-side conditions in SQL because the engine composes
raw aggregates; `CollectionsDefinitionTest` exists to fail the moment that restatement and the
scope stop producing the same figure over the same rows. That test is the guard §8 asks for, in
place of a comment asking people to remember.

---

## Customer receivables (as of a date)

**Source** posted `account.move.line` on accounts with `account_type = asset_receivable`.

```
residual(line, as_of) = balance − Σ reconciled against that line with max_date ≤ as_of
receivables(as_of)    = Σ fx(residual(line, as_of), cur, R, line_date)
                        over posted lines with date ≤ as_of
```

Reconciliation is evaluated **as of the selected date** using
`accounting_reconciliations.max_date`, so historical receivables reflect what was actually
outstanding then — not what is outstanding now.

**Date basis** as-of date (not a transaction range). Each line converts at the rate for its
own accounting date, because that is the day the debt was raised or settled.

Summing the raw `balance` gives the same answer inside one currency — a payment posts its own
credit line to the same account — but not across two. A March invoice and the June payment
that settled it would convert at two different rates and leave a residue behind in a figure
that should have been nothing at all. Residual makes a settled line contribute zero whatever
the rate.

**Aging buckets** by due date relative to the as-of date:
`current` (not yet due), `1–30`, `31–60`, `61–90`, `90+`. Each bucket sums the same residual,
so an invoice settled before the as-of date leaves no trace in any bucket. A receipt that has
not yet been matched to an invoice is a genuine credit balance and appears as a negative
amount in the bucket of its own date; `total` is the figure to read when one is outstanding.

---

## Supplier payables (as of a date)

Identical to receivables with `account_type = liability_payable`, sign-flipped for display.

---

## Bank and cash balances (as of a date)

**Source** posted `account.move.line` on bank and cash accounts (`account_type = asset_cash`),
whatever journal the entry was made in: an opening balance entered in a general journal is money in
the account like any other.

```
liquidity(as_of) = Σ fx(balance, cur, R, as_of) over posted lines with date ≤ as_of
```

Labelled in every surface as **"Balance recorded in Odoo"** — this is the accounting ledger
balance, *not* a live bank feed, and may differ from the bank's own statement.
Internal transfers net to zero here by construction and are not counted as income or expense.

---

## Growth percentage

```
growth = (current − previous) / previous × 100
```

`previous` is the comparable preceding period of equal length (or the same period last year
when "vs last year" is selected). Cases:

| Condition | Result |
|---|---|
| `previous = 0` and `current = 0` | `unavailable`, reason `no_activity` |
| `previous = 0` and `current ≠ 0` | `unavailable`, reason `new_activity` — UI shows "New", not "∞" or "100%" |
| `previous < 0` | `unavailable`, reason `data_not_available`, with the sentence saying why |
| the two sides are in different currencies | `unavailable`, reason `missing_exchange_rate` |
| otherwise | the percentage, with `▲`/`▼` and a sign |

A **negative baseline has no percentage.** This paragraph used to read *"`|previous|` is used
so that an improvement from a negative base reads as positive growth"*, and described a
division no engine in the product performs. Moving from a loss of 100 to a profit of 50 is not
"150% growth" in any sense a reader would take from it: the direction and the absolute change
are reported and the percentage is withheld. There is now **one** change primitive,
`Delta::between()`: `GrowthCalculator::compare()`, which serves the dashboard and finance
screens, calls it and maps the result onto the four keys that payload has always published, and
`Reading::change()` behind the insight sentences agrees with it. `ChangeSemanticsTest` fails if
the insight path stops agreeing, and `KpiGrowthPrimitiveTest` fails if `compare()` stops being a
mapping — it checks the two field by field. `GrowthCalculator` was a real second implementation
until V2.1, and the two disagreed: it had no points channel at all, and where `Delta` withholds
the change between two currencies with a stated reason, it reached past `Money`'s guard and
threw.

### A percentage metric's movement is in points

Gross margin, return rate, discount rate, delivery rate and collection rate are themselves
percentages, so their movement is reported as **percentage points**, never as a percentage of a
percentage. A margin going from 40% to 50% has risen ten points. The engine publishes that in a
separate `points` field and withholds `percent` with the reason `measured_in_points`; exactly
one of the two is ever filled, and `docs/v2/BI_ENGINE.md` has the table. The dashboard published
`+25%` for that movement while the insight engine called it *"10.0 points"* on the same screen.

Whether a movement is welcome is the registry's `higher_is_better`, carried in the payload as
`favourable`, not a list kept by any screen.

---

## New vs returning customers

Within the selected range and company set:

- **New** — the partner's first eligible confirmed order **in that company** falls inside the
  range.
- **Returning** — the partner had an eligible confirmed order in that company before the
  range starts.

"First order" is evaluated per company, because a partner shared between the two companies is
genuinely new to each of them separately. In a combined view a partner is counted **once**,
keyed by `commercial_partner_id`, and is "new" only if new to every company in the set.

---

## Credit notes and physical returns

Tracked as **two independent metrics**:

- `credit_note_value` — posted `out_refund` totals (a financial event).
- `physical_returns_qty` — incoming `stock.move` with a return origin (a logistics event).

They are reported side by side and never equated: a credit note may be issued for a price
correction with no goods returned, and goods may be returned without a credit note.

---

## Inventory value

**Source** stock valuation data where Odoo 19 exposes it and the capability probe confirms it
(`stock.valuation.layer` or the installed valuation model discovered at runtime).
If valuation is not exposed to the integration user, this KPI is **`unavailable`** with
reason `valuation_not_available` — a quantity × current-cost approximation is offered only
behind an explicit, clearly-labelled "estimate" toggle.

Physical stock totals sum the locations of **internal** usage and nothing else: supplier,
customer, inventory-adjustment, production, transit and **view** locations are all excluded by
that one rule, and `view` is the kind that would otherwise double count everything beneath it.

A parent internal location is *not* excluded, and must not be. `stock.quant` rows are storage
records per product, location and lot; Odoo does not roll them up to parents but computes
`qty_available` by summing downwards, so adding every internal location counts nothing twice.
A standard warehouse receives into WH/Stock, and the first shelf created beneath it would make
WH/Stock a non-leaf while it goes on holding every quant it already had — requiring a leaf would
quietly lose the top of the warehouse. `InventoryBalance::scopePhysical` and
`FactSource::INVENTORY` carry this identical condition and `StockOnHandDefinitionTest` fails if
they stop agreeing.

---

## Sales target progress

Targets are **local management settings** (`sales_targets`), never written to Odoo.

```
achievement_pct   = actual / target × 100           (unavailable if target = 0)
remaining         = max(target − actual, 0)
required_daily    = remaining / remaining_days_in_period   (unavailable after period end)
```

`actual` uses the metric the target names (confirmed orders or net invoiced sales), the
target's own company/brand/salesperson scope, and the reporting currency the target is
stored in.

Targets in different figures are never added. `by_metric` carries one progress per figure, and the
sales of a company are set against a target only where that company has one: the others are listed in
`without_target`. Percentages are divided once, from amounts that were not rounded before.

---

## Combined (multi-company) reporting

When more than one company is selected, figures are converted to `R` and summed.

Combined outputs are labelled **"Aggregated management report"** and are explicitly **not**
consolidated financial statements. Every combined payload carries
`intercompany_not_eliminated: true` so the reading says so itself.

One kind of intercompany movement **is** eliminated, by the owner's decision of 2026-12-19: a
cash transfer between two of the companies in the reading — a liquidity debit in one matched by
a liquidity credit of the same amount, currency and accounting date in another company of the
same Odoo connection. Both legs leave `collections`, and the control-account lines they were
posted against leave `receivables`, `payables` and every ageing bucket, so the figures are no
longer grossed up by money the group owes itself. `cash_position` is deliberately untouched:
the money genuinely moved between two real bank accounts. A single company's own reading is
never eliminated from — on its own books the receipt is real — which is why the rule is defined
over the companies in scope. See `App\Domain\Analytics\Kpi\IntercompanyTransfers`.

Nothing else is eliminated. Intercompany invoicing, management fees and stock sold between the
companies are still counted on both sides, as is a transfer whose two legs differ in amount,
currency or date.

---

## Quantities from invoices and orders

A quantity is counted from the lines Odoo keeps, and not every line that names a product is goods:
the cost of a sale and a down payment stand on the same document with a quantity of their own. Neither is
counted where Odoo says which lines they are. Where it has not said, the figure says that:

| What Odoo has not said | What the quantity is |
|---|---|
| Of most of the lines, whether they are a sale or its cost | `unavailable`, reason `lines_not_classified` |
| Of some of them | `estimated`, with how many of how many lines |
| Of an invoice line, whether it is a down payment | `estimated`, with how many |
| Of an order line, whether it is a down payment | `estimated` where its product is a service or not known. A down payment is for a service, or names no product |

- **The amounts are not affected.** The two halves of a cost add up to nothing, and a down payment is money
  that was billed.
- **Nothing is divided or corrected by a factor.** The lines are read from Odoo again: [UPGRADE.md](UPGRADE.md) §5.
- **A comparison is as sure as its less sure side.** The change of an estimate is an estimate, and where
  one side is withheld there is none.
- **A projection says how many of its months may hold such lines**, and is withheld where they are more
  than half of the months it is fitted on.
- **The state goes where the figure goes**: on both clients, in every file, in a report somebody puts
  together, and into what the assistant is given and answers.

---

## Unavailability contract

A KPI is returned as:

```json
{ "value": null, "state": "unavailable", "reason": "missing_exchange_rate",
  "detail": "No KWD/AED rate on or before 2026-03-04" }
```

The UI renders an explicit "Not available" state with the reason on hover.
**No KPI is ever fabricated, defaulted to zero, or silently approximated.**
Estimated values are returned with `"state": "estimated"` and always render with a badge.
