# The service side and the commerce side

V3 §18 asks for service, contract and project revenue; §19 asks for e-commerce intelligence. Both
were audited against the registry before anything was written, the way §16 was, because the fastest
way to waste this work is to build a figure that already exists under another name.

## 1. §19, item by item

| §19 asks for | Where it is |
|---|---|
| Orders | `order_count` |
| Order value | `revenue`, `gross_sales`, `invoiced_total` |
| Units | `qty_ordered`, `qty_delivered`, `invoiced_qty` |
| Average order value | `average_order_value` |
| Returns | `returned_goods_qty`, `returned_goods_movements` — the goods; see §8 |
| Refunds | `returned_qty`, `returned_value`, `return_rate` — credit notes, read through Odoo's own sign |
| Discounts | `discount_amount`, `discount_rate` |
| Product rankings | the `product` dimension, and the `product_ranking` statistic |
| Geographic sales | the `country` and `city` dimensions |
| Delivery performance | [TRANSFER_PERFORMANCE.md](TRANSFER_PERFORMANCE.md) |
| Revenue by channel | the `sales_channel` dimension, registered **unavailable** with its reason |
| Payment methods, where available | the `payment_journal` dimension, new — see §3 |
| Repeat customers | `new_vs_returning`, in the ledger engine — see §5 |
| Customer cohorts | not built — see §7 |

Two of those deserve a word. **Revenue by channel** has been registered since V2 as a dimension
that exists and cannot be answered: no channel field is imported from Odoo, and the registry says
so with a sentence the interface shows, rather than offering a filter that silently returns
nothing. Sales team is the nearest thing the mirror holds and the entry names it. That is the
honest answer to §19's ask, and it stays that way until a commerce platform is connected.

**Returns were answered and answered in the wrong currency**, which §8 below sets out: all three of
those metrics read credit-note lines, and a credit note is a refund rather than a return. The goods
side now has a source of its own.

**Marketing costs, ROAS, CAC, abandoned carts and conversion rates** are not built and are not
gaps. §19 permits them "only when corresponding reliable source data exists", and none of it does:
Odoo sales carry no attribution, and inventing it from them is what §19's next sentence forbids.
The connector seam for an authorized commerce or advertising platform is the same one §17 built for
external billing — a registered interface with no provider in it — and there is nothing to add
until a provider is authorized.

## 2. §18, item by item

| §18 asks for | Where it is |
|---|---|
| Revenue by customer | the `customer` dimension, keyed on Odoo's commercial partner |
| Outstanding customer balances | `outstanding_balance`, and `collection_rate` beside it |
| Service profitability | `margin_percent` and `gross_profit`, grouped by `product_type` |
| Revenue by service type | the `product_type` dimension, new — see §3 |
| Service revenue | `revenue` filtered to `product_type = service` |
| Billable services | `qty_invoiced` against `qty_ordered` on service lines |
| Operating expenses | `operating_expenses`, in both engines: the total on the dashboard, by account in the explorer — see §5 and §6 |
| Project revenue, project costs | not built: no project model is mirrored — see §7 |
| Contract revenue, recurring income, contract expiration | [SUBSCRIPTION_SOURCE.md](SUBSCRIPTION_SOURCE.md) |

§17 already asked this database what it has, and recorded the answer per connection: whether the
Odoo deployment carries subscription, plan or contract models at all. §18's contract revenue,
recurring service income and contract expiration are that same question, and they stay answered
the same way — by discovery, with four states kept apart, and with no figure inferred from repeated
invoices.

**Application telemetry is not built and will not be derived.** §18 is explicit: downloads, active
users, usage events, conversion funnels and acquisition costs need their own verified sources, and
accounting records are not those sources. An invoice says somebody was billed; it does not say
anybody logged in. The adapter seam is §17's.

## 3. Two dimensions for the sales side

**`product_type` — what kind of thing was sold.** `products.product_type` is Odoo's own `type`,
mirrored since V2 and read by nothing. It is the only field in this mirror that tells a service
apart from a good, and without it a company selling both labour and stock could not ask what share
of its revenue was labour. Offered on every source that carries a product: sales lines, invoice
lines, purchase lines and the stock snapshot.

Odoo 19 split the old `product` type into `type` plus `is_storable`, so a pre-19 mirror says
`product` where a 19 mirror says `consu`. Both words are labelled, because a mirror that has seen
both generations holds both. A product Odoo gave no type is `unknown` and is never filed as goods:
the registry does not decide on Odoo's behalf what an unlabelled product was.

**`payment_journal` — how the money arrived.** §19 asks for payment methods "where available".
Odoo keeps the method on `account.payment.method.line`, which this mirror does not carry. What it
carries is the journal, by id and by type, and the journal is how an owner actually separates ways
of being paid: a KNET terminal, a cash drawer, a bank account. The dimension is labelled from the
journal's own name where the mirror has reached that journal — the word the owner chose in Odoo —
and from the journal type where it has not, because `bank` is coarser than a name and still true.

It is named for the journal and **not** for the method. Two methods can share one journal, so a
column headed "Payment method" would claim a distinction the records do not hold; that mislabel is
the one this registry has had to undo twice already. Two journals of one type stay two rows: the
owner separated them for a reason.

## 4. Which profiles see those two

`product_type` is offered to **services, SaaS, software and projects** — the activities that sell
labour and for which the split is the first question — and to **trading**, which sells both.
`payment_journal` goes to **retail** and **e-commerce**, where how the money arrived is a daily
question rather than an accounting one. As everywhere in `BusinessProfile`, a dimension left off a
profile is narrowed out of what is offered, not hidden.

## 5. Two of these were already answered, by the other engine

The first draft of this document named operating expenses and repeat customers as the largest gaps
left in §18 and §19. That was wrong, and the error is recorded here rather than quietly deleted,
because it is the exact error this audit existed to prevent: both figures are built, and they are
built in the **ledger** engine, which the audit had read past. A tracker that names a shipped
feature as the largest remaining gap sends the next session to build it twice.

| Figure | Where | Basis |
|---|---|---|
| Operating expenses | `KpiDefinitions::operating_expenses`, computed by `FinanceMetrics::operatingExpenses()`, served at `finance.profitability.operating_expenses` | Debits less credits on posted journal lines over expense accounts, excluding `AccountingEntryLine::COGS_TYPES`, in company currency at the accounting date's rate. Behind `finance.view_expenses`. |
| Owed to suppliers | `KpiDefinitions::payables`, computed by `FinanceMetrics::payablesAsOf()`, served at `finance.working_capital.payables` | The balance of the payable accounts up to the end of the period. `SupplierDirectory::openPayableBySupplier()` already breaks it down per supplier. Behind `finance.view_payables`. |
| Repeat customers | `KpiDefinitions::new_vs_returning`, computed by `CustomerMetrics::newVersusReturning()` | Confirmed orders, counted by parent company. "New" means the first confirmed order **ever** falls inside the period, so a customer returning after a quiet year is not counted as new. Behind `sales.view_customers`. |

Cost of sales is excluded from operating expenses deliberately, so that revenue less cost of sales
less expenses is a chain with nothing subtracted twice. `net_profit` is that chain, and it names
both of its parts in its own provenance.

**None of the three was rebuilt on a second basis, and the reason is a test.**
`MetricBasisLabelTest::the_two_engines_never_label_a_shared_money_figure_the_same_way` exists
because a figure published twice under one name is two numbers an owner cannot tell apart. The
obvious way to answer §18 would have been a vendor-bill `operating_expenses` in `MetricRegistry`,
and it would have been precisely that: a bill is dated when it arrived and a journal line when it
was posted, `InvoiceLineMapper` drops every bill line that carries no product, and an expense with
no bill at all — a bank charge, a payroll journal, a depreciation entry — has a line and nothing to
read it from. The ledger figure is the correct one and it is already on the dashboard.

What the BI engine's silence cost was **grouping**, not the figure. `operating_expenses` was a
single total: an owner could see what was spent and not what it was spent on. §6 is what closed
that, and it closed it by reading the very same ledger lines rather than by finding a second
source for them — which is why the figure stays one figure under one name.

Payables and repeat customers are left where they are. Payables already has the breakdown that
matters — `SupplierDirectory::openPayableBySupplier()` gives it per supplier, which is the cut an
owner chasing a balance actually wants — and repeat customers is a count, not a sum, so grouping it
raises a different problem that §7 names.

## 6. Expenses, by what the money went on

One fact source and one dimension, and the arithmetic is a plain sum because every decision is in
the source. The figure itself is the one the dashboard already published; what is new is that it
can now be cut.

**`FactSource::OPERATING_EXPENSE_LINES`** reads `accounting_entry_lines` clause for clause as
`FinanceMetrics::operatingExpenses()` reads it: the same company scope, posted moves only,
`internal_group = 'expense'`, cost of revenue excluded through the same
`AccountingEntryLine::COGS_TYPES`, measured on the accounting date, in the company's own currency
because that is the currency Odoo writes debit and credit in. Restating a definition is how two
surfaces come to disagree, so the restatement is pinned by a test rather than by care:
`ExpenseBreakdownQueryTest::both_engines_answer_the_same_total_for_the_same_lines` asserts the
dashboard and the explorer give the same figure on real posted lines, and a second test asserts
they stay together when a posting is added under them.

Cost of revenue is excluded **in the source** and not in each metric, which also keeps it out of
the groups: an expense report cut by account would otherwise carry a cost-of-goods row reading
nought, which is true and useless. Income lines are not in the source at all.

The source is narrowed to expense accounts for a second reason, and it is a disclosure boundary
rather than a convenience. A group's rows come from the source, so a source over the whole ledger
would let a holder of `finance.view_expenses` read the bank and receivable accounts out of an
expense report simply by grouping it by account. Expense accounts are what the permission names;
expense accounts are what the source holds. That permission, incidentally, has described itself as
covering "operating expense totals **and breakdown**" since V2, and until now there was no
breakdown and no metric in `MetricRegistry` read it at all.

**The `account` dimension** is keyed on the mirror's own row id and not on the account code. Two
companies keep two charts, and an account coded 6100 in one is not the account coded 6100 in the
other; keying on the code would have added two unrelated accounts into one row — harmless where a
group shares one chart, silently wrong where it does not. It is labelled with the code and the name
the owner chose in Odoo, and where the mirror has not reached the account itself the line's own
denormalised code still names it, which is coarser than a name and still true.

Two metrics: `operating_expenses`, the figure, and `expense_entry_count`, how many postings it is
made of — a total spread over three postings and one spread over three hundred are different things
to check. Both are behind `finance.view_expenses`. The dimension is offered to every profile,
because every business has expenses and none of them is a trading question.

`operating_expenses` is deliberately the **same id and the same label** in both engines.
`MetricBasisLabelTest::the_two_engines_never_label_a_shared_money_figure_the_same_way` normally
forbids that, and the exemption it grants is conditional on the agreement test named above. A
second wording would have invented a distinction that does not exist: a report headed "Expenses by
account" that did not add up to "Operating expenses" beside it is the confusion that test exists to
prevent, and renaming one of them would cause it rather than cure it.

## 7. What is not built, and what each needs

- **Expenses by account read off supplier bills** are deliberately not how §6 was built, and the
  obstacle is upstream of reporting: `InvoiceLineMapper` returns null for a line with no product,
  so rent, utilities and professional fees — the expense lines that matter most — are not in
  `invoice_items` at all. A breakdown built on bills would report whatever happened to carry a
  product, and would disagree with the dashboard besides: a bill is dated when it arrived and a
  journal line when it was posted, and a bank charge or a payroll journal has a line and no bill to
  read it from. Changing the mapper is a sync decision before it is an analytics one, and it is not
  made here.
- **Expenses cut by supplier, project or department** — the ledger line carries
  `partner_odoo_id`, so a supplier cut is a dimension away; whether Odoo fills it in on an expense
  posting is not established here and the fixtures say nothing either way about a real instance.
  Project and department are analytic-account fields and `account.analytic.line` is not mirrored.
- **Repeat customers as a figure inside a filtered report** — the count is built, in the ledger
  engine, and is listed in §5. What the BI engine cannot express is "customers with more than one
  order in this period" as a metric: its expressions are aggregates over the fact rows, and that
  needs a grouped subquery the engine has no way to declare. It wants either a metric kind that
  carries its own derived table, or a statistic computed above the engine. The business question is
  answered today; what is missing is asking it of an arbitrary slice.
- **Customer cohorts** — needs each customer's first purchase date, which is not a column but a
  query over all history, and then a grid rather than a row. It is a screen, not a metric, and
  belongs with the drilldown architecture of §20. Nothing in `app/` implements a cohort today.
- **Project revenue and costs** — `project.project` and `project.task` are not in `ModelRegistry`
  and nothing is mirrored for them. §17's discovery pattern applies: ask the deployment whether it
  has the models before building figures that assume them.

## 8. Returns: two questions, two answers

§19 asks for returns, and the registry answered that from V2 with `returned_qty`, `returned_value`
and `return_rate` — all three read off credit-note lines. That is the right answer to the money
question and the wrong answer to the goods question, and `StockMoveMapper`'s own docblock has said
so since V2: *"a credit note may be a price correction with no goods returned, and goods may come
back without one."*

So there were two gaps, one of them a mislabel of this repository's own making.

**The mislabel.** A metric called "Returned quantity" that counts quantity on credit-note lines is
answering about refunds in the vocabulary of goods. On a price-correction credit note that quantity
is notional; on goods returned before anyone raised the paperwork it is absent. The three are now
called **Credit-noted quantity**, **Credit-noted value** and **Credit-note rate**, which is what
they measure. The ids are unchanged, so nothing that reads them breaks.

**The gap.** `inventory_movements.is_return` has been mirrored since V2 and was read by exactly one
line of one controller. `FactSource::RETURNED_GOODS` reads it: completed goods movements Odoo marked
as customer returns, measured on the day the goods moved, with `returned_goods_qty` and
`returned_goods_movements` over it. An owner comparing the two families is seeing something real —
a gap between them is unrefunded returns, or refunds with nothing sent back — which only works
because each figure says which it is.

Three decisions worth naming.

**A source of its own, not a filter on a wider one.** `inventory_movements` holds every goods
movement there is: internal transfers between a company's own shelves, scrap, inventory
adjustments, supplier receipts. A group's rows come from the source, so a movements source would
have let a `sales.view` holder read the warehouse's internal structure and the supplier list out of
a returns report by grouping it. The source offers five dimensions — company, product, brand,
category and customer — and `ReturnedGoodsQueryTest` asserts that list exactly, because nothing else
would notice a `location` arm being added to it.

**Done returns only.** A return in any other state is an intention: a customer has said they will
send something back. Counting it would put the figure in the period they changed their mind in and
take it out again if they never did. The transfer sources include drafts for the opposite reason,
and the reason is the same reason — there, a draft past its promised day is exactly the row the
figure exists to surface; here, a draft is not a thing that happened.

**No money metric.** The value of a return is on its credit note. A second return figure in money,
valued at cost or at list depending on who was asked, is how an owner comes to have two answers to
one question, so `FactSource::currencyColumn()` refuses this source with a message naming where the
amount actually lives.

### The transfer whose direction and counterparty disagree

`DeliveryController::allowedKinds()` maps `outgoing` to sales, `incoming` to purchases and
`internal` to inventory. That is right for every ordinary transfer: goods coming in come from a
supplier. A customer return is incoming and is not a purchase — it is the tail of a sale, and
without an exception a sales reader is refused their own returns and can only have them by also
holding the permission over the supplier list, which is a strange way to acquire the supplier list.

`GET /api/v1/deliveries?returns=1` is that exception, and it is written so the widening and the
narrowing cannot be separated: asking for returns adds `incoming` to a `sales.view` holder's kinds
**and** narrows the rows to transfers carrying a movement Odoo marked as a return. `is_return` is
set only for the customer-to-internal direction, so what this opens is customer returns and not
incoming transfers at large — `CustomerReturnsTest` pins the supplier receipt sitting in the same
table, both in the list and on the record route. The same exception is made in `show()`, because a
list that offers a reader their returns and a record route that 404s on every one of them is a
working list of broken links.

The drilldown target `returns` shares the transfers route and differs from `deliveries` only by
sending `returns=1`, which is what `DrilldownTarget::$fixed` is for: a returns figure opening the
whole transfers list would hand the reader a list its own total is a small part of.
