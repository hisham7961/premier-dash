# Opening a figure

V3 §20 asks that every figure, row, customer, product, invoice, order or payment support
meaningful navigation into the records behind it, through a shared drilldown registry declaring
target, scope, filters and permissions — and that nothing be made clickable that has no meaningful
destination.

Most of that had been half-built since V2 and nobody could see it, because the half that was
missing was the half that fails silently.

## 1. What was already there

`MetricDefinition` and `ReportDefinition` have each carried a `drilldown` string since V2. Both are
serialised into the API. Sixty-two metrics declare one and eleven reports do.

Nothing validated either of them, and nothing read them. The web client never used either string to
navigate — `resources/js` mentions the word twice, both times in a comment — so the strings had no
consequence, and with no consequence they drifted:

| | Metrics said | Reports said |
|---|---|---|
| Purchase orders | `purchase-orders` | `purchase_order` |
| Invoices | `invoices` | `invoice` |
| Customers | `customers` | `customer` |
| Deliveries | `deliveries` | `delivery` |
| Products | `products` | `product` |
| Stock | `stock` | — |

Two vocabularies for one idea, and `stock` named neither a route nor a page. The first client to
try navigating by these strings would have found about a third of its links dead, and would have
found it on the owner's screen rather than in a test.

## 2. The registry

`App\Domain\Navigation\DrilldownRegistry` names each target once: the list route, the record route
where there is one, the permission that route's own middleware enforces, the filters that carry a
figure's grouping into the list, and whether the list has a period to carry.

Eighteen targets: `told_facts`, orders, subscriptions, invoices, payments, customers, suppliers, products,
purchase-orders, deliveries, returns, stock, ledger-lines, and the records of the Legal Center,
legal-obligations, legal-documents, legal-rule-versions, legal-cases and legal-filings. The reports
now use the metrics' spelling, because it was the spelling used by five times as many declarations and it matches the
route paths — which is why the ids here are the ids in the registry rather than prose names, and
why `transfers` is spelled `deliveries`. This sentence said nine, and listed `transfers`, from
before subscriptions, returns and ledger-lines were added; `DrilldownRegistryTest` now asserts the
number against `DrilldownRegistry::all()`, so it cannot drift again.

`DrilldownRegistryTest` is what keeps it one vocabulary, and the checks are the three ways a
drilldown breaks its promise to a reader:

- every string either registry declares names a registered target;
- every target's route and record route exist in the router;
- **every target's permission is the one its route's middleware actually enforces.**

The third is the one worth having. A target naming a permission its route does not require is a
link that 403s on click — a failure that happens to the owner and not to the test suite. Reading the
permission off the route means the registry cannot promise a destination the router will refuse, and
cannot fall behind when a route is tightened.

Two more hold the edges: no target is registered that no figure opens, and every filter carries a
dimension that exists.

`told_facts` is one target for every figure over what connected sources tell: the facts are found by the
figure's own rule, so the address takes `figure` beside the companies and the days.

The five legal targets are the ones no metric names. A legal record is this platform's own and not
a row of the mirror, so the metric registry has nothing to say about it, and the legal reports in
the one report catalogue name these targets instead. Two of them carry `under`: a paper and a case
are read under their company's address and nowhere else, and the route names that company. None has
a period, because a register says how things stand now.

## 3. What a target deliberately does not carry

§20 asks each drilldown to declare its company and connection scope. It does not, and the reason is
that scope is not a drilldown's to declare. Every one of these endpoints reads a model carrying
`CompanyScoped`, whose global scope fails closed when a caller has no companies, and every
controller re-checks the resolved scope besides. A drilldown carrying its own scope would be a
second answer to a question already answered structurally — and a second answer is a second thing to
get wrong. `IsolationGateTest` proves the first answer holds, including §49's rule that a drilldown
cannot leave the scope it started in.

Status filters are also absent. `state` on orders and `payment_state` on invoices take a list rather
than a scalar, and mapping a dimension onto them would hand a client a parameter whose encoding this
registry has not stated and no test has exercised. The counterparty, the company and the product are
what a drilldown needs to preserve its context, and those are all scalars.

`product` is declared on orders, invoices and purchase orders, and deliberately not on payments or
transfers, because neither records one. A payment settles a document rather than a line, and a
transfer's lines live in `stock.move.line`, which this mirror does not read. Declaring the filter
there and having it ignored would be worse than leaving it out: a product page would show every
payment the customer ever made under a heading saying they were for that product.

Stock is the one target with no record page and no period. A quant is not a document an owner opens,
and a balance has no from and to — `FactSource::INVENTORY` ignores the reporting range for the same
reason. Declaring a period for it would return a list answering a different question from the figure
that was clicked.

## 4. The filters, which is where this was actually broken

A customer page is keyed on the **commercial partner**. The routes file says so and `PartnerIdentity`
is the machinery for it: a hospital ordering to three wards is one customer with one page, one row
in every figure, one receivables balance.

Every record list disagreed with that.

| List | Counterparty filter before | What it meant |
|---|---|---|
| Sales orders | **none** | — |
| Invoices | **none** | — |
| Payments | `partner_id` | one contact, by local row id |
| Purchase orders | `partner_odoo_id` | one contact, by Odoo id |
| Transfers | `partner_id` | one contact, by local row id |

So a customer page could not open its own orders or invoices at all, and pointing it at the other
three with the id it is keyed on would have returned the group's head record and silently dropped
every document addressed to a branch. On a transfer list that is most of them: a delivery is
addressed to a ward or a depot far more often than to a group's registered office. The figure would
say eleven and the drilldown would show two, with nothing on screen saying why — the same class of
fault as the collections dimension that filed a company's payments under one of its branches, which
§16's work found and fixed.

Each of the five now takes `commercial_partner_odoo_id`, meaning the counterparty as the customer
and supplier pages are keyed, by the two routes the mirror allows:

- `sales_orders` and `invoices` carry their own `commercial_partner_odoo_id`, so the filter is
  `PartnerIdentity::onDocument()` — the identity every other surface already groups those tables by.
- `purchase_orders`, `payments` and `shipments` carry no such column, because Odoo's own models have
  none. The identity goes in as the set of contacts under it, through
  `PartnerIdentity::contactsUnder()`, which is the route `SupplierDirectory` already takes and
  documents for exactly this reason.

The contact-level filters are untouched. `partner_odoo_id` on purchase orders and `partner_id` on
payments and transfers still mean one contact, which is a real question a contact page asks;
redefining them would have moved every existing caller's answer.

`DrilldownFilterTest` asks all five the same question against a group with a branch: does the
group's page show the branch's documents? It also asks every filter the registry declares to be
accepted by the endpoint it names — a parameter name no endpoint accepts is worse than no name,
because the client sends it, the request is rejected, and the figure that offered the link looks
broken. Nothing static can check that, since the parameter lives in a validation array, so it is
checked by asking.

## 5. How a client reads it

`GET /api/v1/analytics/metrics` serves the map under `meta.drilldowns`, beside the metric
definitions whose `drilldown` ids it resolves. Each entry carries the route, the record route, the
permission, the filters and whether it takes a period.

It is **filtered by the target's own permission** — which, because `DrilldownRegistryTest` holds the
registry to the router, is the permission the route enforces. A reader who may see revenue but not
invoices gets the figure, and the target it names is simply absent from the map, so an interface
renders the figure without a link.

That is the deliberate shape, and the alternative is worse in two ways. A link that 403s on click
makes the figure look broken rather than the permission look intentional, and it tells the reader
there is something behind it that they are not allowed — which is a disclosure in itself. The metric
definition keeps naming its target either way: nothing is hidden from the reader, and nothing is
promised to them.

## 6. Opening a product's own documents

§25 asks a product profile to show its orders, invoices and supplier purchases. None of the three
lists could be narrowed to a product, so each now takes `product_id`, as an `EXISTS` over its line
table rather than a join.

The join is the obvious way and it is wrong twice over. A document carrying four lines of one
product is one document, and a join lists it four times — a page of twenty results that is mostly
one order, with a total to match. And a join changes the shape of the query the paginator counts,
which is how a list quietly starts reporting a different number of pages than it has.

Removed lines are excluded, so a product taken off a document stops putting that document in the
product's list. The subquery adds no company scope of its own: it matches on the parent document's
id, and the parent has already been narrowed by the model's global scope, so the subquery cannot
reach a document the caller may not see and cannot widen the set.

## 7. The documents beside a document

§22 asks an order's page for its shipments and §23 asks an invoice's page for its credit notes.
Both qualify the link rather than just asking for it: §22 forbids inventing an order-to-payment
relationship "based only on a matching customer or amount", and §23 admits related documents
"where verified". So `RelatedDocuments` answers from three columns and no heuristic:

| Question | Column read | Nature |
|---|---|---|
| Which transfers came from this order? | `shipments.sale_order_odoo_id` | Odoo wrote the order's id |
| Which receipts came from this purchase order? | `shipments.purchase_order_odoo_id` | Odoo wrote the order's id |
| What reverses this invoice, and what does it reverse? | `invoices.reversed_entry_odoo_id` | Odoo wrote the reversed document's id |

`invoices.invoice_origin` is deliberately not read. Odoo writes the source document's *name* into
it as text, and several comma-separated names when documents are merged, so matching on it is
string work with its own failure modes — it belongs in its own change with its own tests rather
than mixed in with three exact id links.

Two things the walk gets wrong, and what stops each.

**The collision.** Odoo numbers each database from one, so two connected accounts hold the same ids
for different documents. Every lookup carries the source record's `odoo_connection_id`; the company
scope does not substitute for it, because a caller holding `reports.view_combined` may see companies
from several accounts, which is the reader §9 exists for. This is the same fault
`CrossConnectionLinkTest` was written for — four walks that resolved on the id alone — and the
fixtures here hold the clashing id in both accounts, so a missing predicate fails rather than passes
by luck. Reverting any one of the three predicates fails a test.

**The silent empty list.** "There are no shipments" and "you may not see shipments" are different
answers, and a page that returns the first when it means the second tells the reader their order was
never delivered. Each answer carries a `state` — `ok` or `not_permitted` — with a bilingual reason,
so an order's shipments refused for want of `inventory.view` say so. Three further states exist for
the same reason: a credit note whose original is not mirrored yet reports `unavailable` rather than
reversing nothing; one whose original is a supplier bill the reader may not see reports
`not_permitted` rather than borrowing that wording; and a count of documents `withheld` for want of
`finance.view_payables` travels with the list, so a figure is never quietly short.

A supplier document's reversals need the payables permission the document itself needs. That check
lives in the resolver and not only in the controller: the controller already 404s a supplier bill
without it, so the guard is unreachable from there today — and a walk that is safe only because of
where it happens to be called from is one refactor away from not being safe.

### What settled an invoice

§23 also asks an invoice for its "actual reconciliations" and "related payments", and §24 asks that
one invoice settled by three payments work as readily as one payment settling three. The forward
direction has existed since V2 in `PaymentAllocations`; `settlementsOf()` is the same four hops run
backwards — the invoice's journal items, the reconciliations touching them, the item on the other
side of each, and the payment that item's entry belongs to.

It starts from `move_odoo_id` and not from the `invoice_id` foreign key. That key is a cache:
`AccountingEntryLineMapper` fills it only when the invoice landed before the lines, and
`PostSyncPasses` backfills the rest afterwards on exactly `v.odoo_id = l.move_odoo_id`. A reader
asking why a paid invoice shows no payments is most likely asking during a partial sync, which is
precisely when the cache is empty and the raw fact is not.

Three things the walk keeps straight, each pinned by reverting it.

**The amount is the reconciliation's, not the payment's.** A customer paying one cheque against four
invoices has one payment of 4,000 and four settlements of 1,000. `allocated_company` carries the
reconciliation's own figure in the company's currency, spelled to the same six decimals
`PaymentAllocations` has used since V2 — the same number read from either end has to be spelled the
same way, or a client comparing them sees a mismatch where there is none.

**Not every counterpart is a payment.** An invoice cancelled by a credit note reconciles against
another document's journal item and no cash moves at all, so each row carries a `kind` —
`payment`, `document`, `ledger_only` or `unavailable`. Counting a credit note as a payment would
overstate collections.

**An empty answer has three meanings.** Nothing settled it; the mirror has not reached the journal
items; or Odoo records it as settled and the mirror holds no reconciliation. §58 forbids treating
missing data as zero, and from outside those three look identical, so the last two report
`unavailable` with a reason. `reversed` counts as settled for this purpose, because an invoice
cancelled by a credit note is settled through a reconciliation against that note rather than left
unpaid.

| Endpoint | Field | Permission |
|---|---|---|
| `GET /api/v1/orders/{order}` | `shipments` | `inventory.view` |
| `GET /api/v1/purchase-orders/{purchaseOrder}` | `receipts` | `inventory.view` |
| `GET /api/v1/invoices/{invoice}` | `reversals` | `finance.view`, plus `finance.view_payables` for supplier documents |
| `GET /api/v1/invoices/{invoice}` | `settlements` | `finance.view`, plus `finance.view_payables` for supplier documents |
| `GET /api/v1/orders/{order}` | `invoices` | `finance.view` |
| `GET /api/v1/purchase-orders/{purchaseOrder}` | `bills` | `finance.view_payables` |
| `GET /api/v1/invoices/{invoice}` | `source_documents` | `sales.view`, or `purchases.view` for a supplier document |

### The one link Odoo wrote as a name

§22 also asks an order for its related invoices, and §23 for the "related sales or purchase
documents where verified". That link is the one Odoo did not record as an id. `account.move`
carries `invoice_origin`, a text field holding the source document's *name*, comma-separated when
one invoice covers several orders, and the mirror has no line-level link to fall back on —
`invoice_items` has no sale-order-line column, because Odoo's own link is a many-to-many between
lines that the sync does not read.

So these four answers carry `basis: "document_name"`, to say they rest on weaker evidence than the
rest of this page. Three things follow from matching a name instead of an id.

**Whole tokens only.** The origin is split on commas, each token trimmed, and compared for
equality. `SO0012` is a substring of `SO00120`, and an order book numbered past nine thousand is
where a business starts noticing. The exact test is
`exists (select 1 from unnest(string_to_array(invoice_origin, ',')) … where btrim(token) = ?)`.

**Same company, which the id walks did not need.** Odoo numbers documents per company, so
`INV/2026/0001` exists once in every company of one account. An Odoo id is unique within an
account; a document name is not. The connection predicate is also present but, unlike on the id
walks, it is *not* load-bearing here and the tests say so: dropping it changes no answer, because
`companies.odoo_connection_id` is NOT NULL and a query already narrowed by the local `company_id`
cannot reach a second account. It is kept as a statement of intent, not claimed as the boundary.

**A name that resolves to nothing is reported as itself.** An invoice naming an order the mirror
has not reached gets a row with `state: "unresolved"` and the name Odoo wrote. Returning fewer
documents than the invoice claims, silently, would hide a data-quality fact behind a short list.

The prefilter in front of the exact test is `LIKE '%name%'`, deliberately, and not the tidier
`position(? in invoice_origin) > 0` that this code was first written with. Measured on 200,000
rows of realistic origin text, filtered to one company:

| | |
|---|---|
| token test alone, no prefilter | 47.27 ms, Seq Scan |
| `position()` prefilter, trigram index present | 11.31 ms, Seq Scan — index unused |
| `LIKE` prefilter, trigram index present | 0.81 ms, Bitmap Index Scan |

`pg_trgm` teaches the planner about `LIKE`, `ILIKE` and the match operators only; `position` is an
ordinary function call it cannot see into, so the tidier spelling silently cost the whole index.
The index is added in `2026_12_17_200000_make_an_invoices_origin_searchable_by_document_name`.

The name is escaped for `LIKE` before interpolation, and that escaping cannot change the answer —
reverting it leaves the tests green, because an unescaped pattern matches a superset and the token
test rejects the extras. It is kept so that a number full of wildcards does not hand most of the
table to the 47 ms test.

## 8. Figures that explain themselves

§20 asks that a figure with no record list explain its derivation instead. This half of §20 was the
one that failed silently: a reader clicking a ratio got nothing, and nothing told them why nothing.

Working through it found that most of those figures could be opened perfectly well and simply had
no target declared. Sixteen now do. Ten same-source ratios — `margin_percent`,
`average_order_value`, `discount_rate`, `return_rate`, `collection_rate` and the rest — trace to the
records of their own source and now name them, and six additive figures that had been written as
helper denominators (`gross_sales`, `cost_of_sales`, `revenue_with_cost`, `line_count`,
`invoiced_revenue_gross_of_returns`, `settled_amount`) name `orders` or `invoices`.

That leaves exactly one figure in the registry that cannot be opened, and for a specific reason
rather than an oversight: `expense_to_revenue`'s numerator is journal lines on expense accounts and
its denominator is customer invoice lines, so there is no single list whose rows are the figure —
the ledger list is half of it and the invoice list the other half. `DerivationCoverageTest` asserts
it is the only one, so a second silent figure arriving is a failing test rather than a figure nobody
can follow.

**The sentence is built, not written.** Every derived figure here is derived one of two ways: a
ratio of two metrics or the difference of two. So `MetricDefinition::derivation()` composes the
sentence from the components' own labels — "Gross profit (orders) divided by Revenue of costed lines
(orders), as a percentage" — rather than carrying a hand-written one beside the arithmetic it
restates. A written one would part company with the formula the first time a numerator was renamed;
this one cannot. It is served on every metric as `derivation` and `derivation_ar`.

The scale is the part a reader cannot infer from the component names, so each of the three gets its
own clause rather than a multiplier: a percentage says so, a plain ratio says nothing, and
`SCALE_DAYS` — the reporting period's own length, which is what turns a balance over a period's
consumption into a number of days — says "multiplied by the number of days in the period".

**A figure may offer both, and thirteen do.** Writing the guard test first assumed a figure should
offer a link or a sentence and not both, which would have stripped the link off thirteen shipped
ratios to satisfy a rule nobody asked for. A derived figure over a single source traces to that
source's records perfectly well: `delivery_on_time_rate` is two counts of transfers over one
another, and the transfers list is exactly what a reader clicking it wants. The link says which
records; the sentence says what was done to them. The test now asserts that some figures offer both,
so removing the link would be the failure.

## 9. What is not built

- **The client does not navigate by this yet.** The map is served and nothing reads it: the web and
  handset navigation is M8's. What exists today is the declaration, validated, the filters that make
  it true, and the payload — in that order deliberately, because a registry published before its
  filters worked would have been the same broken promise in a tidier shape.
- ~~An account filter on the ledger.~~ Built: `GET /api/v1/ledger/entry-lines`, registered as the
  target `ledger-lines`, which `operating_expenses` and `expense_entry_count` now declare. Its rows
  are narrowed by `LedgerDisclosure` to the account segments the reader's finance permissions open,
  rather than merely gated — see `docs/v3/EXPENSE_CENTER.md` §3. The classification layer is built
  too, which added a sixth segment: `payroll`, behind `finance.view_payroll_expenses`, narrowed out
  of `expenses` rather than sitting beside it. What remains of §26 is the sources the mirror does
  not hold — analytic distributions and `hr.expense` — each of which needs capability discovery
  first.
- **The rest of the 360 views.** §7 above covers every link the mirror holds: the ids Odoo wrote,
  both directions of the reconciliation walk, and the origin names. Returns are now covered too, and
  not where this list expected them: Odoo marks a return on the *movement* rather than on the
  transfer, in `inventory_movements.is_return`, which `StockMoveMapper` has written since V2. The
  target `returns` opens them, sharing the transfers route and differing only by the `returns=1` it
  always sends — see `docs/v3/SERVICE_AND_COMMERCE.md` §8, which also covers the permission
  exception a customer return needs, being the one transfer whose direction and counterparty
  disagree. Still unbuilt: Product 360 and Supplier 360's related-record tabs, whose lists are now
  openable because §6's filters exist but which have no tab to open them from. The tabs themselves
  are client work, M8's.
