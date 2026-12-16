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
| Returns | `returned_qty`, `returned_value`, `return_rate` |
| Refunds | `returned_value` — credit notes, read through Odoo's own sign |
| Discounts | `discount_amount`, `discount_rate` |
| Product rankings | the `product` dimension, and the `product_ranking` statistic |
| Geographic sales | the `country` and `city` dimensions |
| Delivery performance | [TRANSFER_PERFORMANCE.md](TRANSFER_PERFORMANCE.md) |
| Revenue by channel | the `sales_channel` dimension, registered **unavailable** with its reason |
| Payment methods, where available | the `payment_journal` dimension, new — see §3 |
| Repeat customers | not built — see §5 |
| Customer cohorts | not built — see §5 |

Two of those deserve a word. **Revenue by channel** has been registered since V2 as a dimension
that exists and cannot be answered: no channel field is imported from Odoo, and the registry says
so with a sentence the interface shows, rather than offering a filter that silently returns
nothing. Sales team is the nearest thing the mirror holds and the entry names it. That is the
honest answer to §19's ask, and it stays that way until a commerce platform is connected.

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
| Operating expenses | not built — see §5 |
| Project revenue, project costs | not built: no project model is mirrored |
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

## 3. The two dimensions this added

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

## 4. Which profiles see them

`product_type` is offered to **services, SaaS, software and projects** — the activities that sell
labour and for which the split is the first question — and to **trading**, which sells both.
`payment_journal` goes to **retail** and **e-commerce**, where how the money arrived is a daily
question rather than an accounting one. As everywhere in `BusinessProfile`, a dimension left off a
profile is narrowed out of what is offered, not hidden.

## 5. What is not built, and what each needs

- **Operating expenses** — posted supplier bills are in the mirror and no metric reads them. The
  `invoices` fact source is filtered to `Invoice::CUSTOMER_TYPES`, so the three supplier types are
  invisible to the engine, and `invoice_items.account_odoo_id` with the mirrored
  `accounting_accounts` table would give expenses by account — which is to a cost what
  `product_type` is to revenue. This is the largest buildable gap left in §18: a supplier-side
  source, an account dimension, and the payables figures (`amount_residual_signed` and
  `invoice_date_due` are both on the header) that mirror the receivables side.
- **Repeat customers** — customers with more than one order in the period. Not expressible as a
  metric today: the registry's expressions are aggregates over the fact rows, and "distinct
  customers having more than one order" needs a grouped subquery the engine has no way to declare.
  It needs either a metric kind that carries its own derived table, or to live as a statistic
  computed above the engine.
- **Customer cohorts** — needs each customer's first purchase date, which is not a column but a
  query over all history, and then a grid rather than a row. It is a screen, not a metric, and
  belongs with the drilldown architecture of §20.
- **Project revenue and costs** — `project.project` and `project.task` are not in `ModelRegistry`
  and nothing is mirrored for them. §17's discovery pattern applies: ask the deployment whether it
  has the models before building figures that assume them.
