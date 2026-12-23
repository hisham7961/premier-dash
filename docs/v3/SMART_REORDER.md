# Smart reorder

> V3 §34. This document grows with the engine; §1 says what is built and what is not, and every
> row of that table is a claim a test holds or a gap named out loud.

---

## 1. What §34 asks for, and where each part is

| §34 asks for | Where it is | State |
|---|---|---|
| A documented inventory position definition | `InventoryPosition`, `PositionReader` | Done — §2 |
| Reservations and open demand not subtracted twice | `InventoryPosition::position()` | Done — §2 |
| Compatible unit conversions | `UnitBasis` decides the scale across all three readings — one unit in its own name, several in the category reference | Done — §2 |
| On hand, available, reserved | `inventory_balances` | Done — §2 |
| Incoming purchase quantities and expected dates | `purchase_order_items`, `date_planned` | Done — §2 |
| Outstanding demand | `sales_order_items`, undelivered on confirmed orders | Done — §2 |
| Forecast demand | `ForecastEngine`, through `DemandRate` — [`DEMAND_FORECASTING.md`](DEMAND_FORECASTING.md) | Done — §5 |
| ABC class | `AbcEngine` — [`ABC_ANALYSIS.md`](ABC_ANALYSIS.md) | Built, not yet read here — §8 |
| Product expiration | `inventory_lots.expiration_date` | Mirrored, not yet read here — §8 |
| Supplier lead time, and its variability | `LeadTime`, `LeadTimeReader` | Done — §3 |
| Safety stock method, service level, coverage days, review frequency | `inventory_thresholds`, `PolicyReader` | Done — §4 |
| Minimum order quantity, order multiples, supplier constraints, purchase budget | `inventory_thresholds`, `PolicyReader` | Done — §4 |
| Reorder point, forecast shortage, recommended quantity, depletion date, risk, explanation | `ReorderCalculator`, `ReorderRecommendation`, `ReorderEngine` | Done — §5 |
| Estimated purchase cost where reliable | `ReorderEngine::lastPurchasePrices()` | Done — §5 |
| Uncertainty warnings where lead times or demand are insufficiently measured | `ReorderCalculator::warnings()` — nine of them | Done — §5 |
| Supplier-grouped recommendation reports | `GET \|POST /api/v1/analytics/reorder?group_by=supplier` | Done — §5 |
| Local approval, rejection, notes | `ReorderDecision`, `Decision`, `DecisionLog`, `POST /api/v1/analytics/reorder/decisions` | Done — §6 |
| A recommendation not marked as ordered without evidence or an explicit local status | `ReorderDecision::ORDERED`, set by a person and never inferred | Done — §6 |
| Export | `ReorderView`, `POST /api/v1/analytics/reorder/export` | Done — §6 |
| Never create purchase orders inside Odoo | Nothing here writes to Odoo; the mirror is read-only by construction | Holds |

Per company and product, all three of them: the position of §2, the lead time of §3 and the policy
of §4 each resolve per company, because §34 asks for recommendations *"per company, product, and
warehouse"* and §58 forbids combining companies by default. **Not per warehouse**, and that is a
limit of the mirror rather than a
decision: `inventory_balances` carries a warehouse, but `sales_orders`, `purchase_orders` and
`shipments` do not, so a per-warehouse position could divide the stock and not the promises
against it. Splitting the demand across warehouses by any rule this engine could invent would
produce a confident per-warehouse shortage that no record supports.

---

## 2. The inventory position

One line, and §34 names the mistake it is guarding against in the same breath it asks for the
definition — *"Avoid subtracting reservations and open demand twice."*

```
position  =  on hand  −  outstanding demand  +  incoming
```

- **On hand** — every unit in an internal location, reserved or not. A quant in a customer or
  supplier location records goods that have left or have not yet arrived, and both are counted
  elsewhere in this same line.
- **Outstanding demand** — every unit promised to a customer on a confirmed order (state Sale or
  Done, as `SalesOrder::ELIGIBLE_STATES` has it) and not yet delivered. A quotation is not a
  promise.
- **Incoming** — every unit ordered from a supplier on a confirmed order and not yet received,
  with the nearest date anything is still expected on. A purchase request is not an arrival.

### Why Odoo's available quantity is shown and never used

Odoo's `available_quantity` is `quantity − reserved_quantity`, and a reservation exists *because
of* an open sales order: it is where a commitment is being held, not a second commitment.
Computing `available − outstanding demand` subtracts the reserved part of the promise twice, and
the position comes out short by exactly the quantity the warehouse has been most careful about.

On the test's own fixture — 100 on hand, 40 reserved against a 40-unit order, nothing else
outstanding — the position is **85** with 25 on the way, and the double-subtracted answer is
**45**: a shortfall that reads as a reason to buy 40 more of something the business already has.

The figure is reported all the same, named `odoo_available`, because a reader comparing this
screen with Odoo's will see Odoo's number and is owed the reconciliation rather than left to
guess which of the two is wrong.

### One company's position, and never a scope's

A measurement may be added across the companies in view — that is what a scope is for — but a
recommendation to buy cannot be, because the buying is done by one company, from one supplier,
under one policy. Two companies selling the same product, one holding five hundred units and one
holding none, have a combined position that says *do nothing* and a real answer that says one of
them is out of stock today.

So all three readings group by company as well as by product and each company in view gets its own
position out of one pass over each table. A company with no record of a product gets a position of
nought rather than no entry: nothing on hand, nothing promised and nothing coming is an answer, and
it is a different answer from *this product is not in your scope*, which is an absence.

### When the reservation says something the demand does not

A reservation can also be held by a manufacturing order, an internal transfer or a scrap, none of
which this mirror holds. Where `reserved` runs past `outstanding demand`, the excess is stock
spoken for by something the position cannot see, so the position is optimistic by that much. It
is reported as `reserved_beyond_demand` and **not netted**: netting it would subtract every
ordinary sales reservation along with it, which is the double subtraction above wearing a
different hat.

### Three details that each cost a figure if got wrong

- **`max(0, ordered − delivered)` line by line, not on the total.** An over-delivered line leaves
  a negative outstanding, and summed as it stands that lifts the position of a product which is
  genuinely short. What went out beyond the order is already off the shelf and in the on-hand
  figure; it is not owed back. The same on the purchase side, where a wholesaler shipping a full
  carton against a part-carton order is ordinary.
- **An unset line unit resolves to the product's unit, not to the factor 1.** A line that names
  no unit of its own is written in the product's, so the join reads
  `u.id = coalesce(f.uom_id, p.uom_id)` and the whole of `UnitBasis` sits behind the fallback.
  Coalescing the *factor* to 1 instead put the line on the product's scale while the reading it
  joined was on the category reference: on a product stocked in boxes of ten, 100 boxes read as
  1,000 pieces and 4 boxes were then subtracted from it, so 996 were reported free where 96 are.
  A null factor is worse still — null multiplies the quantity away and the line leaves the sum
  without appearing anywhere as missing, a promise to a customer silently worth nothing.
- **Three queries, not one join.** On hand is one row per product per location per lot, the
  promise is one per order line, the arrival another: joined, each would multiply by the others
  and every sum would be wrong by whatever the row counts happen to be. The hardest kind of wrong
  to see, because every figure stays plausible.

Quantities written in units that do not convert — a promise in kilograms against a shelf counted
in pieces — refuse the position outright, in both languages. Boxes against pieces convert.

---

## 3. Supplier lead time

Odoo keeps a supplier's quoted lead time on `product.supplierinfo.delay`, which this mirror does
not hold — and which is in any case what the supplier says rather than what the supplier does.
What the mirror holds is every purchase order and every receipt against it, which is the same
question answered by the evidence.

The measurement is the days from a purchase order's own date to the day the **last** of its
receipts completed, in whole days, in business time. The last and not the first, because a reorder
asks for a quantity and needs all of it: a supplier who ships a tenth in two days and the rest in
twelve waited twelve, and reading the first receipt would put the reorder point at a sixth of
where it belongs. Whole days because `date_done` is when somebody in the warehouse pressed the
button, and a lead time to the hour is precision this question does not have.

An order with no completed receipt contributes nothing. Reading an unfinished wait as finished
today would measure the calendar rather than the supplier.

Neither does an order whose quantity has not all arrived. Odoo raises a backorder picking on every
partial validation, so a part-received order ordinarily *does* have a completed receipt: reading
completeness off that receipt counts a ten-unit order with one unit in the warehouse as a finished
two-day wait, and three of them publish a two-day lead time with no deviation at all over three
waits that are still running. An order is measured once its received quantity has reached the
quantity ordered; the rest are set aside, counted in `ignored_partly_received`, and named in the
basis sentence. Where every order is still part-received the figure is refused, and the refusal
says that the goods have not yet arrived in full rather than that no receipt has completed — which
is the other refusal, and a different fact.

### Which supplier, and which orders

**The supplier this product was most recently bought from**, named as that and not as "the
preferred supplier": a preference is a field on `product.supplierinfo` that this mirror cannot
see, and calling a recency a preference would put a claim on the screen no record supports.

Then, in order:

| Source | When | Label |
|---|---|---|
| `measured_for_this_product` | three or more completed orders of this product from that supplier | *"Measured over N completed purchase orders for this product"* |
| `measured_across_this_supplier` | fewer, and the supplier's wider history has more | *"…for this supplier's orders, this product among them"* |
| `configured` | nothing measured and the owner entered a figure | *"This lead time was entered, not measured."* |
| refused | neither | the reason, naming what would answer it |

The supplier-wide fallback is a real answer rather than a worse one — a wholesaler who takes nine
days takes nine days — and it is labelled so a reader is not told a figure is about this product
when it is not. A measured wait always beats an entered one: the owner's figure is a stand-in for
evidence, not an override of it.

### Measured from the company's own orders

A wait is measured from one company's own purchase history, and a company that has never bought a
product is told so rather than handed its sister company's answer. The same supplier can hold a
stocking agreement with one company and none with the other, and the wait is what sets the reorder
point that decides when each of them buys — the combination is not a rounding difference. Measured
across a scope, a company that waits five days and one that waits a month average to a figure that
is right for neither.

The fallback that reads a supplier's orders of *anything* reads only that company's orders of
anything, for the same reason and more sharply: folded together it would answer a five-day company
with a figure of twenty and still label it *measured across this supplier*, which would be true of
the supplier and false of the company.

It costs evidence — ten orders split five and five are two measurements of five rather than one of
ten — and that cost is the right way round. A figure says how many orders it rests on, and below
three it refuses a spread and says why, so a thinner measurement is visible as one rather than
borrowed from a company that is not the one buying.

The supplier's local `partners.id` travels with the wait beside its Odoo id. An Odoo partner id is
unique within one connection and not across them, so a setting keyed on it would let two servers'
partner 900 mean each other's wholesaler; the local row is the identity a supplier-scoped rule
matches on, and the configured wait on such a rule is read where the product's own chain is silent.

### Variability, and the warning §34 asks for

Mean, median, shortest and longest from the first observation. **A spread only from the third.**
A standard deviation from two observations is one subtraction wearing a statistic's name, and a
safety stock built on it would carry the confidence of one built on twenty; below three the answer
says so in both languages, and `hasSpread()` is false, so nothing downstream can quietly use a
spread that was never measured.

The deviation is the **population** form. These are not a sample of some larger population of
orders: they are every order the mirror holds, and the spread wanted is the spread of what
happened. Bessel's correction would widen it on the assumption that more orders exist to be
drawn, which is a claim about the business rather than about the data. It is computed with
`BigDecimal::sqrt()` rather than PHP's, so no float is involved — the float form worked and would
have needed an entry on `FinancialEngineTest`'s list of floats that are not money, and the rule is
better served by one fewer exception than by a well-worded one.

Where the longest wait is at least double the shortest, the answer says so with both figures,
because a mean of nine across three, three and twenty days is arithmetically correct and would
send a reader away believing the supplier is reliable.

### Two things left out

- **A receipt dated before its order** is excluded and counted, not clamped to nought. A negative
  wait is evidence that one of the two dates is not what this engine reads it as, and clamping
  would fold it into the average as a very fast supplier — the direction that lowers a reorder
  point.
- **Outgoing shipments**, even on a purchase order. Returning goods to a supplier creates an
  outgoing picking against the same order, usually dated long after the receipt: read as a receipt
  it would make the wait as long as the time the warehouse took to notice the problem.

The join carries the connection as well as the company, because `odoo_id` is unique per connection
and not across them: two Odoo accounts can each hold a purchase order 4001, and joining on the
number alone would pair one account's order with another's receipt and measure a wait that never
happened.

---

## 4. The policy a recommendation is made under

§34 asks for nine things to be configurable — service level, safety stock method, minimum and
maximum coverage days, review frequency, supplier lead times, purchase budgets, packaging
multiples, minimum order quantity — and, in a separate sentence, for a *"calculation explanation"*
beside every figure shown. The two are the same requirement read twice: a reader looking at a
reorder point of 480 is owed the answer to *who decided that*, and for half the inputs the honest
answer is *nobody, this is the default*.

### Why this extends the rule table rather than standing beside it

`inventory_thresholds` already is the shape these settings need. It carries a company, a product, a
brand, a warehouse, a priority and an active flag, with a nullable `company_id` that means *every
company the owner holds*, an admin screen that writes them, and authorisation that decides who may
touch a rule naming no company. A second table would duplicate all of that — the scope columns, the
precedence rule, the company condition on every read, the authorisation — and give the two four
chances to disagree about which company a rule belongs to. That is the one thing §4 of the V3
specification says must never be in doubt.

So the policy is eleven new columns on that table, plus a `supplier_id` scope, and `PolicyReader`
resolves them.

### Every column is nullable with no default

A row written before this change says one thing: warn me below this quantity, and this many days
before expiry. It goes on saying exactly that. A column with a default would make every existing
row assert a service level its author never chose, and then *nobody configured this* and *somebody
configured it to the default* would be the same state in the database — indistinguishable on the
screen and in the explanation.

Null means the rule is silent on that field. The fallbacks live in the resolver instead, where each
one is labelled as a default rather than presented as a decision.

One existing column changed with them: `low_stock_qty` is now nullable too. A rule may now say only
*order in boxes of twelve* and nothing about low stock, and the column's old default was nought —
a level a product crosses the day its shelf empties. The three queries that read it already
coalesce across the widths and treat an unmatched join as *this width is silent*, which is exactly
what a policy-only row means, so a null needed no change to them.

### Precedence

Most specific first: **the product, then its supplier, then its brand, then the company, then a
rule naming no company at all.** At the same width, a rule naming a company beats one naming none,
because a null company is the broader claim; then the lower `priority`; then the rule written last.

Supplier sits above brand deliberately. The three fields a supplier rule may carry — the wait, a
minimum order, an order multiple — are facts about that supplier's trade, and a brand says nothing
about them. `supplier_id` is a local `partners.id` and not an Odoo partner id, so two connected
servers cannot have their partner 42 mean each other's supplier.

### Fields resolve one at a time

The most specific rule that *says something* about a field wins that field; a rule silent on it is
passed over for that field alone. Resolving the whole policy from one winning rule would mean that
setting an order multiple on a product dropped it out of its company's service level without saying
so. A setting that quietly unsets four others is a trap, not a setting.

So a company rule setting a 99% service level and a product rule setting only a box size give a
product with both, and the explanation names a different rule for each.

### A setting is refused at a width where it would mean nothing

Stored and ignored is the worst of the three available answers: an administrator who sets a service
level on a supplier rule and sees it saved has been told it will be used. The other two are to
honour it — which would apply one product's risk decision to every product that supplier sells — or
to refuse it and say why. The API refuses it and says why, and `PolicyReader` ignores it at the
width as well, so a row written around the API cannot change an answer either.

Two restrictions:

- A **supplier** rule carries the wait, a minimum order, an order multiple and a budget. Not a
  service level and not coverage days, which are decisions about a product's own risk.
- A **purchase budget** is written only against a named company or one of its suppliers. Against a
  single product it would not be a budget, and against *every company the owner holds* it would be
  an amount with no currency — those companies have no single currency between them.

The width is read from the row the request will leave behind rather than from the request alone,
because a `PATCH` adding a budget to an existing supplier rule names no scope column at all.

### The safety factor, and no floats

A service level becomes a safety factor through the inverse of the normal distribution's cumulative
function, which has no closed form: every implementation of it is an approximation in floating
point. `Domain/Intelligence` holds no floats by construction — `FinancialEngineTest` fails the
build over one — because a quantity about to be multiplied by a price and shown as money should not
pick up a binary rounding error on the way.

So `ServiceLevel` is a table of seventeen exact decimals, each the inverse normal at that
probability to six places, and the levels that may be configured are the levels in the table. That
is not a restriction in practice: a service level is picked off a short list, and offering 0.9637
would imply a precision the demand measurement behind it does not have. A level outside the table
yields null rather than an interpolation.

The factor assumes demand over the wait is normally distributed around the forecast. It very often
is not — the intermittent demand of [`DEMAND_FORECASTING.md`](DEMAND_FORECASTING.md) is the clearest
case, where a normal curve around a small mean has a left tail below zero that means nothing.
Anything that shows a figure resting on this has to say so.

### The defaults, and why each one is the least that could be assumed

| Setting | Default | Why |
|---|---|---|
| Service level | 95% | One cycle in twenty expected to run short. A common choice, and named as this platform's rather than the owner's. |
| Safety stock method | measured | Rests on the forecast's own published error and the measured spread of the wait, so it refuses where neither exists rather than inventing a cushion. |
| Review frequency | continuous (0 days) | A frequency of seven raises every reorder point by a week of demand. That is a real change to how much stock the business holds and should be a decision somebody made. |
| Coverage bounds | none | A ceiling changes recommended quantities; a floor raises them. Neither is implied by any record. |
| Minimum order | 0 | |
| Order multiple | 1 | |
| Entered lead time | none | What a supplier does outranks what anybody says it does; §3 measures it. |

### Per company, and why that is not optional

A policy resolves per **(company, product)** even where the rules happen to be identical. §34 asks
for recommendations *"per company, product, and warehouse"* and §58 forbids combining companies by
default, and the reason shows in one example: two companies selling the same product, one holding
five hundred units and one holding none, have a combined position that says *do nothing* and a real
answer that says one of them is out of stock today. A measurement may be added across the companies
in view — that is what a scope is for — but a recommendation to buy cannot be, because the buying is
done by one company, from one supplier, under one policy.

---

## 5. The recommendation

Four inputs — the position of §2, the wait of §3, the policy of §4 and a demand rate — and one
answer. `ReorderCalculator` holds the arithmetic and knows nothing about the database;
`ReorderEngine` reads the four and hands them over, per company and product.

### The policy, in one paragraph

A reorder point and an order-up-to level: the classic (s, S).

- **Cover** is `ceil(wait) + review days`, at least one day. Rounded **up**, because a day short of
  cover is a day of stock-out, and a wait measured at 10.4 days is a wait of eleven as often as it
  is a wait of ten.
- **Expected demand** is the daily rate walked over the cover window, bucket by bucket: a month of
  three hundred is 300/31 a day in August and 300/30 in September, and ten days from the fifteenth
  does not cross a month boundary by accident.
- **Safety stock** is `z × √(σ_demand² + (rate × σ_wait)²)` — the service level's factor times the
  combined spread of the two things that can go wrong. σ_demand is the forecast's **own published
  RMSE**, scaled from its measurement span to the cover window by `√(days / span)`; σ_wait is the
  **measured** spread of this supplier's deliveries. Both are measurements. Where either was not
  measured its term is left out rather than set to nought, and a warning says so.
- **The reorder point** is expected demand plus safety stock. Crossing it is what says *buy now*.
- **The order-up-to level** is the demand expected over the **target** window plus the same safety
  stock, where the target is the cover window raised to any configured minimum coverage and then
  capped by any configured maximum.
- **The suggested quantity** is the level less the position, lifted to the minimum order quantity
  and rounded up to the packaging multiple, in that order.

With nothing configured the target window *is* the cover window, so the level equals the point and
the suggestion is small and frequent — the policy that holds the least stock. §34's coverage
settings are how an owner changes that, and the difference is not marginal: on a product selling ten
a day with a ten-day wait, nothing configured asks for 18 units and thirty days of coverage asks for
228.

### Where a safety stock cannot be measured

A forecast publishes an error figure only where the backtest had at least two held-out windows to
measure one from, which takes sixteen observations. Below that there is no σ_demand, and there are
only three things to do about it: invent one, hold none, or say so. Inventing one — a fortnight's
cover, a flat twenty per cent — would be an assumption wearing an exact decimal, and §33 forbids
exactly that. So the safety stock is **null**, its basis reads `unmeasurable`, the reorder point is
published as the expected demand alone, and the warning calls it *a floor rather than a target*.

The owner has a third option the platform will not take for them: `safety_stock_method` set to
`coverage_days` holds a flat number of days of demand, which is an assumption they chose and can see.

### The demand rate

One `QueryEngine` query — `qty_ordered`, grouped by company, by product and by month over the last
twenty-four months — sliced into a series per company and product and projected by the same
`ForecastEngine` the forecast screen uses. Not a second average written here: §16 forbids a duplicate
calculation engine, and two engines answering *how much of this sells* is how two screens come to
disagree about one product.

Demand is what customers **asked for**, not what was delivered: a line ordered and not yet shipped is
demand that happened. Two things are dropped rather than read as nought — a month the engine could
not measure, and the month still being lived through. The second is the expensive one: half of July
read as a finished July is a fifty per cent collapse, and a forecast fitted to it recommends half of
what the business needs. It produces an ordinary-looking figure, which is what makes it dangerous.

### A reorder question is about today

The period picker does not move any of this. What is on the shelf is on the shelf now, the wait
starts now, and a recommendation measured against a window that closed in March answers a question
nobody asked. The caller's date range is read for nothing; its companies decide which shelves are
looked at.

### The estimated purchase cost

The **last price actually paid** for that product in that company, on a confirmed order, excluding
free lines — in the currency that order was agreed in, with the date it was placed. Not
`products.standard_price`, which is Odoo's own valuation under a costing method this mirror does not
reproduce, and not an average, which is a price no order was ever placed at. No cost is attached
where nothing needs ordering: a figure beside the word *none* is noise.

Totals are reported **per currency and never converted**. Adding dinars to dollars needs a rate, a
rate belongs to a date, and §35's rule is that a historical figure is not restated at today's rate.

### Risk, and the refusals

`out_of_stock`, `critical`, `at_risk`, `adequate` — and `not_assessable`, which is a refusal naming
the term that could not be measured. The refusal is ordered **last** on the list rather than first:
it is not a safe product, nobody knows what it is, but putting the unknown above the demonstrably
empty buries what an owner can still act on this morning.

The refusals are checked in order — position, then wait, then demand — and each names what would
answer it. A reader holding `inventory.view` but not `sales.view` is answered this way too: the shelf
and the supplier's wait are theirs to see, and the quantity is refused by the name of the permission
it needed. Not a 403 on the whole screen, which hides figures that reader is entitled to; and not a
quantity computed as though nothing were selling, which is the §27 disclosure dressed as a service.

### Why the policy is read twice

`LeadTimeReader` is what discovers which supplier a product is bought from, and a supplier's own rule
cannot be matched to a product before that supplier is known. So the policy is resolved once to learn
the waits entered against products, the reader is given those and the waits entered against
suppliers, and the policy is resolved again with the suppliers the reader found. Two reads of a
settings table of tens of rows, both indexed, deliberately — the alternative is deciding a wait in
two places.

### The budget is reported, not enforced

§34 lists a purchase budget among the inputs, and this is as far as one can honestly be taken:
`inventory_thresholds.purchase_budget` carries no currency, while a cost is in the currency its last
purchase order was agreed in. So the budget and the per-currency totals are reported side by side and
never subtracted, and **no recommendation is withheld to fit one**. Dropping lines to fit a budget
would be the platform deciding what not to buy, which is the owner's decision and needs the whole
list in front of them. The envelope says so in both languages.

### What the route is, and what it will never do

`GET | POST /api/v1/analytics/reorder`, behind `dashboard.view` and `inventory.view`, throttled with
the rest of analytics because an answer runs a forecast per product. Name products to ask about any
of them, up to a hundred; name none and the configured low-stock list is used — whose limitation is
stated rather than hidden, since that list needs a threshold somebody typed and §34's whole argument
is that a reorder point should be computed instead. `group_by=supplier` gives the report the buying
is actually done from, with a product nobody has ever bought grouped under *unknown* rather than
dropped: a line with no purchase history is exactly the one worth noticing on a buying list.

Nothing on this route writes anything, here or in Odoo. §34 and §58 both forbid it, and this is the
one screen in the platform where a reader might reasonably assume otherwise — so the promise is on
the payload, in both languages, and not only in this file. Each row also carries whatever stands
decided about it, and whether that decision still matches the figure: §6.

The module's five routes, all under `/api/v1/analytics` and all behind `dashboard.view`:

| Route | Also needs | What it is |
|---|---|---|
| `GET \| POST reorder` | `inventory.view` | the list, with each row's standing decision |
| `GET reorder/decisions` | `inventory.view` | what stands, per company and product |
| `GET reorder/decisions/history` | `inventory.view` | one product's log, newest first |
| `POST reorder/decisions` | `inventory.decide_reorder`, and the password again | ask for a decision, answer one, or take one back |
| `POST reorder/export` | `inventory.view` + `reports.export` | the list as a file |

The three decision routes are the only ones in the module that write, and they write to this
platform's own append-only log. Nothing writes to Odoo and nothing raises a purchase order
anywhere.

---

## 6. The local decision

§34 asks for *"local recommendation approval, rejection, notes, and export"*, and in the same
breath: *"Never create purchase orders inside Odoo. Do not mark a recommendation as ordered without
evidence or an explicit local status."* Those two sentences decide the whole design. The state has
to exist, it has to be this platform's own, and it has to have been set by a person — which rules
out the obvious shortcut of watching for a purchase order to appear in the mirror and ticking the
line when one does.

### Why a decision keeps the figure it was taken against

A recommendation is a read. Ask the same question tomorrow and you get tomorrow's answer: the shelf
has moved, the forecast has been refitted on one more month, the supplier's wait has one more
observation behind it. A decision stored as a flag against a product therefore decays the moment it
is written. Three days later a screen shows a green tick beside a quantity, and the quantity is not
the one anybody approved.

So each decision records the quantity, the reorder point, the cost and the risk as they stood when
it was taken, and `Decision::movedSince()` compares that to what the recommendation says now:

```
This was approved against 46.774 units. The recommendation now asks for 86.774 — an increase of
40.000. The decision stands for the figure it was taken against, not for this one.
```

In both languages, with `was`, `now` and `difference` beside the sentence so a client can draw it
without parsing prose. Null where nothing has moved, which is the common case and reads as silence —
a warning that fires on every row is a warning nobody reads.

The comparison happens at three decimal places, which is the scale the figure is *published* at. The
decision stores six and the engine recomputes to eight, so comparing the stored values finds a
difference in the seventh decimal of a figure nobody has touched and reports *"a decrease of
0.000"* on every line. The first version of this did exactly that, and the test that caught it is in
§7. The controller's own staleness check uses the same constant, `Decision::SHOWN`, for a reason
worth naming: two comparisons at different scales would accept a decision at the door and then
report it as stale on the very next read.

### Refusing a decision whose figure has already moved

A client may send `against_quantity`: the figure it had on screen. Where it disagrees with what the
engine says at the moment of the decision, the decision is **refused** — 409, with both numbers and
a sentence asking the reader to look again — rather than recorded against the new one.

This is the case the rest of the design cannot cover. `movedSince()` tells a reader that a standing
decision has aged. It cannot help with a page that was rendered at nine o'clock, left open, and
clicked at eleven: there the owner is looking at 200 and the server would file 240 under their name,
and a decision nobody took is worse than no decision at all. Where the client sends nothing the
server's own figure stands, which is what a client that has just loaded the list is doing anyway.

The figures themselves are never taken from the request. They are recomputed here, for the one
product, because a quantity a caller supplies is a quantity a caller can invent and the entire value
of storing the figure is that the arithmetic produced it.

### Decided where every other approval is

From version 4 on, a decision is a request at the platform's one approval gate, under the name
`inventory.reorder.approve`. What is asked is exactly what stands above: the company, the product, the
quantity, the reorder point, the cost and the stock behind them, held by a fingerprint.

- **One person still decides alone**, in one act, with the permission it always took. What is new for
  them is that the password is asked for again.
- **A second person is asked only where the business says so**, under Legal, Settings. Then the request
  waits, nothing stands in the log before somebody else has answered, and a refusal answers the same request.
- **The request does not move with the recommendation.** Whoever approves two hundred has approved two
  hundred, and the page says beside it what is recommended now. Asking again over other figures replaces
  what waited.
- **An answer to other figures than were shown is refused** with both fingerprints, the one that was
  sent and the one that stands.
- **An approval is used once**, by marking what was approved as ordered, and for its own quantity only.
- **Older decisions stand as they did.** They have no approval behind them and are read, compared and
  exported like the others. One that is marked as ordered now goes through the gate at the figures it had.

It is answered on the page of what to buy or in the list of approvals of the legal centre, and both
answer the one request. Taking a decision back stays one person's act and stores no figures.

### Append-only

`reorder_decisions` has no unique key on (company, product) and nothing updates a row. A change of
mind is a new entry, so the sequence survives:

> approved at 200 · cleared · approved again at 240

That sequence is the readable thing, and it is why §34's note is worth storing at all: a note is
only worth writing if it can be read back, and a note written three months ago still reads as what
was thought at the time rather than as a comment on today's figure. `GET
/analytics/reorder/decisions/history` returns it, newest first, one product in one company at a
time — a log read across a catalogue is a feed, not an answer.

What stands for a product is therefore the latest row, not a column. That is computed in SQL, with
`row_number() over (partition by company_id, product_id order by decided_at desc, id desc)`, because
a product decided about weekly for two years has a hundred rows and only the last one is an answer.
The rows are then read **in rank order, first one per pair kept**, which is one belt more than it
looks: a result set is unordered unless something orders it, a join re-orders freely, and a read
that overwrote the key as rows arrived would be taking "the latest decision" from whichever row the
planner happened to emit last. It passed every test it was given while doing so, and §7 records how
that was found.

### Four statuses, and what each one is not

| Status | Means | Does not mean |
|---|---|---|
| `approved` | somebody intends to buy this | an order exists |
| `rejected` | somebody has decided not to | the recommendation was wrong |
| `ordered` | somebody placed the order, in their own purchasing system | anything in Odoo |
| `cleared` | the decision is withdrawn | the row was deleted |

`ordered` is §34's *"explicit local status"*: a person set it, on this row, with their name on it.
It is never inferred from a purchase order turning up in the mirror, because a purchase order in
Odoo for the same product in the same week is not evidence that *this* recommendation was acted on —
and a figure that quietly marks itself done is the one nobody checks.

A `cleared` decision stores **no figures at all**. A withdrawal is not a decision about a number,
and keeping the quantity would leave a row reading as though forty-six units had been cleared, which
is not a thing that happened. The guard sits in `DecisionLog` rather than only in the controller,
because the log is the boundary the next caller will come through.

### Local, said on every payload

Every decision carries `source: "local"` and a sentence in both languages:

> Recorded in this platform by the person named. Nothing was written to Odoo, and no status here was
> inferred from a purchase order found there.

On the payload rather than only in this file, because `ordered` is the single field in the whole
platform a reader is most likely to take for a fact about Odoo. The row itself carries no
`odoo_connection_id`, no `odoo_id` and no `synced_at` — the three columns every mirror table has —
so it cannot be mistaken for a mirrored record or swept up by a sync. A test asserts all three are
absent.

### Deciding is its own permission

`inventory.decide_reorder`, on top of `inventory.view`. Looking at a recommendation and committing
somebody's money to one are different acts, and in most businesses different people: a buyer
prepares the list, an owner signs it off. §27's rule is to deny unless authorised rather than to
read one permission as implying another, so it is granted to **no system role but the owner's** —
handing every existing Manager a new authority over spending on the morning this ships is not a
default anybody chose. `meta.can_decide` tells a client whether to draw the buttons, and the server
refuses regardless of what the client drew.

### The export

`POST /analytics/reorder/export`, behind `inventory.view` **and** `reports.export`, through the same
`ReportRunner` as every other file this platform writes — same audit row, same single-use token,
same expiry. Being allowed to look at a stock figure and being allowed to carry it out of the
building are separate grants, and the audit row records the question rather than the act:
`{view: reorder, companies, products, products_from, risk, actionable_only}`. *"Somebody exported a
reorder list"* is not an answer to *"which stock levels left the building"*.

The body is the reorder body plus a format, re-run rather than re-specified, so a file cannot
disagree with the table it came from. Thirty-one columns, which is every term §34 names plus the
decision and the explanation: a file carrying a suggested quantity and nothing else is a figure with
no argument behind it, and the reader of a spreadsheet three weeks from now has no screen to go back
to.

Three things about the shape are deliberate:

- **The refusals are in it.** A product the engine would not size is a row with its reason, not a
  gap. Eleven products quietly dropped leave a file that looks complete, which is the one failure
  mode a buying list cannot have. The notes say how many could not be sized.
- **The decision is in it, labelled.** A column headed *Local decision* reading `approved`, in a
  spreadsheet opened by somebody who was not in the room, is otherwise taken for a purchase order.
  The notes say, in both languages, that the decision columns are this platform's own record and do
  not mean anything was actually ordered from a supplier.
- **Nothing is added across products or converted.** Quantities stay in each product's own unit;
  costs stay in the currency the last purchase was agreed in. Both are stated in the notes, because
  a spreadsheet invites a reader to put `=SUM()` under a column.

---

## 7. Verification

| Claim | Where |
|---|---|
| Reserved stock is counted once: 85, not 45 | `tests/Feature/Intelligence/InventoryPositionTest.php` |
| The definition travels with the figure in both languages | Same file |
| A part-delivered order owes only what is left | Same file |
| An over-delivered line, and an over-received one, lend nothing | Same file |
| A received purchase line stops being incoming and has no date | Same file |
| Only a confirmed order is a promise or an arrival | Same file |
| The nearest date still owing anything, not the nearest date | Same file |
| Excess reservation is reported and not netted | Same file |
| Units that do not convert refuse; boxes convert to pieces | Same file |
| Another company's stock, promises and arrivals stay out | Same file |
| Each company gets its own position; one with no record of the product reads as nought | Same file |
| Stock outside an internal location is not on the shelf | Same file |
| A line whose unit Odoo never set keeps its quantity | Same file |
| The wait is measured to the day the last receipt completed | `tests/Feature/Intelligence/LeadTimeTest.php` |
| One order, and two, give a figure and no spread; the third gives one | Same file |
| Three orders give mean 8, median 9, population deviation 2.16 | Same file |
| A wait that doubles says the average is a poor single answer | Same file |
| The supplier's other orders answer for a product bought once, and say so | Same file |
| The product's own orders are preferred once there are enough | Same file |
| The supplier is the one last bought from | Same file |
| An order still waiting, and a product never bought, are refused | Same file |
| An entered lead time is used only where nothing was measured | Same file |
| A receipt dated before its order is left out and counted | Same file |
| Goods returned to the supplier are not the wait for them to arrive | Same file |
| Another company's purchase history, and another connection's order of the same number | Same file |
| Each company measures its own wait; one that has never bought it is told so | Same file |
| The supplier's wider history is that company's own history | Same file |
| A wait entered against the supplier answers where the product's own chain is silent | Same file |
| The supplier's local id travels with the wait, on both measured paths | Same file |

Eleven mutations were applied and all eleven caught: the position built on Odoo's available
quantity; `greatest()` dropped from each of the two readings; unconfirmed sales orders and
unconfirmed purchases counted; all three company clauses removed; the internal-location filter
widened; the null factor left to multiply lines away; mixed unit categories allowed; the excess
reservation netted off; and the next-incoming date taken from every line rather than from the
lines still owing something. One survived the first pass — over-receipt — and the test for it
was added.

Twelve more were applied to the lead time and all twelve were caught: the first receipt read
instead of the last; negative waits clamped rather than dropped; the supplier taken as the first
bought from; one order treated as enough for the product; the connection dropped from the receipt
join; the company dropped from the wait; an unfinished receipt counted; a spread published from
two observations; the sample deviation used in place of the population one; an entered lead time
preferred over a measured one; outgoing shipments counted; and the doubling warning removed. Two
survived the first pass — the two-observation boundary and the outgoing shipment — and both were
fixtures that had no such row in them.

| Nothing configured: every figure is a default and the explanation says so | `tests/Feature/Intelligence/ReorderPolicyTest.php` |
| Product beats brand beats company, and the source names the rule | Same file |
| At one width, naming a company beats naming none; priority, then recency | Same file |
| A rule naming one company sets nothing in another | Same file |
| Each field takes the most specific rule that mentions it | Same file |
| A supplier's rule sets the wait and the packaging, and outranks the brand for them | Same file |
| A product rule still outranks its supplier's, field by field | Same file |
| A service level or a method this platform cannot use, written onto a row, is not read | Same file |
| An inactive rule, and a rule scoped to a warehouse, are left alone | Same file |
| Packaging answers the smallest whole number of packs that meets the minimum | Same file |
| A budget is read for a company and a supplier, nowhere else, and only in scope | Same file |
| The safety factor is an exact decimal from the table; an unknown level yields null | Same file |
| A rule may say only how a product is packaged, and keeps no low-stock level | `tests/Feature/Admin/ThresholdPolicyApiTest.php` |
| A rule that says nothing at all, and a service level the table lacks, are refused | Same file |
| A supplier rule carrying a product decision is refused and names the fields | Same file |
| The width is read from the row the request will leave behind | Same file |
| A budget against a product, or against every company, is refused | Same file |
| A coverage ceiling below its floor, and a flat cover with no days, are refused | Same file |
| A supplier the caller cannot see, and a partner who is not a supplier, are refused | Same file |
| Writing a policy needs the permission to manage thresholds | Same file |
| The point is demand over the wait plus a measured safety stock: 90 + 28.285 = 118.285 | `tests/Unit/Intelligence/ReorderCalculatorTest.php` |
| A position above the point orders nothing and says when it will need to | Same file |
| A part-day of waiting is a whole day of cover | Same file |
| The days until the list is read again are covered too | Same file |
| A shelf with nothing free on it is out of stock whatever is on its way | Same file |
| Stock that will not last until a new order arrives is critical | Same file |
| Units that do not convert, a wait never measured, a demand never projected: each refused by name | Same file |
| A forecast that published no error gets no safety stock and a warning | Same file |
| A flat cover of days is a safety stock that needs no measurement | Same file |
| None by choice reads differently from none for want of evidence | Same file |
| A wait with no measured spread leaves that term out and says so | Same file |
| A cover window running past the forecast says the rest is an extension | Same file |
| A coverage ceiling shorter than the wait is obeyed and reported | Same file |
| A coverage floor is what stops the order being the reorder point | Same file |
| Packaging rounds the order up and the sentence says it did | Same file |
| Stock reserved beyond any open order makes the position optimistic | Same file |
| A history with a stock-out in it makes every figure a floor | Same file |
| An entered wait and a supplier-wide wait each say what they are | Same file |
| A service level the table cannot answer gets no safety stock | Same file |
| Days before the first projected bucket take its rate | Same file |
| An error measured over three buckets is not an error over one | Same file |
| A product with no projected demand has no depletion date | Same file |
| Ten days of cover at 300 a month is 96.774; the shelf of 50 is short by 46.774 | `tests/Feature/Intelligence/ReorderEngineTest.php` |
| The wait, the supplier and the observation count come from the purchase history | Same file |
| A depletion date and a recommended order date are published | Same file |
| Thirty days of coverage moves the quantity and not the point: 240.323, not 46.774 | Same file |
| A supplier's own minimum order lifts the quantity, and the raw figure is kept beside it | Same file |
| A wait an owner entered answers where nothing could be measured | Same file |
| The cost is the last price paid, with its currency and the date it was paid | Same file |
| A free line and a draft order are not what a product costs | Same file |
| A product nobody needs to order carries no cost at all | Same file |
| A product never bought in this company has no cost and no quantity | Same file |
| Each company is answered on its own stock and its own sales | Same file |
| A sister company's full shelf does not hide this one's empty one | Same file |
| A month the engine cannot measure is a hole the forecast refuses, not a month of nought | Same file |
| The month still being lived through is not a month of collapsed demand | Same file |
| A history too short to measure an error publishes a floor and says so | Same file |
| A month the shelf was empty is published as a floor | Same file |
| The explanation names every figure, in both languages | Same file |
| A reader without the sales permission is told which permission the quantity needed | Same file |
| More products than one answer holds are cut rather than half-answered | Same file |
| A reader without the inventory permission is refused the route | `tests/Feature/Intelligence/ReorderApiTest.php` |
| Every figure §34 asks to be shown is on the payload | Same file |
| The envelope says it never creates a purchase order, and never enforces a budget | Same file |
| Naming no products asks about the watch list, and says that is what it did | Same file |
| A supplier-grouped report totals per currency and names the budget | Same file |
| The list is read worst first, and narrows by risk and by what can be acted on | Same file |
| A reader who may see stock but not sales is answered rather than refused | Same file |
| Another company's shelf is not in this answer | Same file |
| Asking about more products than the limit is refused with the limit | Same file |
| A reader who may look at the list may not decide on it | `tests/Feature/Intelligence/ReorderDecisionTest.php` |
| A reader who may decide is told so, and the statuses are named | Same file |
| A decision keeps the quantity, point, cost and risk it was taken against | Same file |
| A decision says on its face that it is local and not Odoo | Same file |
| Nothing about a decision reaches any mirrored table, and the row has none of the three mirror columns | Same file |
| A withdrawal records no figures at all | Same file |
| A decision against a figure that has already moved is refused with both numbers | Same file |
| A decision against the figure actually on screen goes through | Same file |
| A standing decision whose figure has since moved says so beside the row, in both languages | Same file |
| A standing decision that still matches says nothing | Same file |
| The log is append-only and the latest entry is what stands | Same file |
| What stands is the latest by when it was taken, not by what was written last | Same file |
| A decision names the person who took it | Same file |
| A decision cannot be filed against a company the reader was not granted | Same file |
| Another company's decision is in none of the three reads | Same file |
| A decision cannot be filed about a product outside the reader's data | Same file |
| The log refuses an out-of-scope company with no controller in the way | Same file |
| The log strips the figures off a withdrawal whatever it is handed | Same file |
| The log refuses a status it does not hold with no validator in the way | Same file |
| A status this platform does not hold is refused | Same file |
| A log is read one product in one company at a time | Same file |
| The export carries every term, the decision, and the warning that it is local | Same file |
| A product the engine would not size is a row in the file and not a gap | Same file |
| Carrying the list out of the building is its own permission | Same file |
| The export is filed with the question it answered | Same file |

Nine more were applied to the per-company keying and all nine caught: the companies collapsed into
one bucket; the unit-group check emptied; the supplier looked up without the company; the pair key,
the supplier-wide waits and the out-of-order count each stripped of it; an entered supplier wait
never read; that wait allowed to outrank the product's own; and the local supplier id dropped from
each of the two measured paths. Three of the nine first ran as no-ops — two rewrites that were
equivalent to the original and one unreachable branch — which is worth recording, because a mutation
that cannot change behaviour reports as survived and reads exactly like a test gap.

Sixteen mutations were applied to the resolver and all sixteen caught: the company condition
ignored; a broader rule allowed to overwrite a narrower one; warehouse rules read as company rules;
inactive rules read; brand placed above supplier; a supplier rule allowed to set anything; naming a
company no longer narrowing; priority ignored; a tie broken by age rather than recency; packaging
rounded down; the minimum applied before the multiple; a budget read off a product row; budgets read
beyond the companies in view; a product's brand not looked up; the review default set to a week
nobody chose; and an unimplemented safety method acted on. Three survived the first pass — the two
tie-breaking terms, each because the test's rules happened to agree with the mutation, and the
unimplemented method, which no test wrote — and a test was added or rewritten for each.

Thirteen mutations were applied to the engine and all thirteen caught: the inventory permission no
longer checked; the product cap dropped; the month still filling up kept; a month the engine could
not measure read as nought; the waits an owner entered never passed to the reader; the suppliers the
reader found never passed back to the policy; the caller's own date range used as the demand history;
free lines and draft orders priced; the oldest purchase taken as the cost basis; a cost attached to a
surplus; the stock-out walk run across the scope instead of per company; and the sales permission
checked only by the exception the query would have thrown. Two survived the first pass — the
cross-company walk and the unmeasured month — and both were fixtures, not code: a combined balance
can only hide a stock-out where a *sister* company held stock, and no test had a bucket the engine
could not measure. A test was written for each.

Seventeen mutations were applied to the calculator and all seventeen caught: the wait rounded down
rather than up; the review days dropped from the cover; the safety stock dropped from the point, and
from the level; the position compared against the level instead of the point; the order-up-to window
left at the cover window; the coverage floor and the ceiling each ignored; the minimum order quantity
and the packaging multiple each ignored; the demand variance term and the wait variance term each
dropped from the square root; the service level factor replaced by one; `out_of_stock` judged on the
position rather than on free stock; the depletion date measured from the position rather than from
free stock; and the order date set to the depletion date rather than to the depletion date less the
wait. Four survived the first pass — the fractional wait, the review days, the raw quantity on a
surplus, and one mutation that was behaviour-preserving — and three tests were added and one mutation
corrected.

Nineteen mutations were applied to the decision surface and seventeen caught: the log filing against
a company out of scope and reading a company out of scope; the ranked rows read first-rank-last; the
latest decision taken by insertion order rather than by when it was decided; `current()` reading
every company; a withdrawal keeping the quantity it withdrew; the two figures compared at full
internal precision, and the comparison disabled altogether; a rejected or already-placed order
reading as still to be bought; the staleness check disabled; the product check dropped; the standing
decision not attached to the row; the file dropping the products the engine would not size, losing
its decision column, losing the figure each decision was taken against, and no longer saying the
decision columns are local; the export no longer needing `reports.export`; and the list telling
every reader they may decide.

Two findings came out of it, and both were real.

The first: `movedSince()` compared the stored six-decimal quantity against the recomputed eight-
decimal one, so every standing decision reported *"a decrease of 0.000"* — a warning on every row,
about nothing, which is the fastest way to teach a reader to ignore the warning that matters. Both
comparisons now reduce to `Decision::SHOWN`, the scale the figure is published at.

The second was found by a mutation that **survived**. Dropping `where rn = 1` from `current()`
changed nothing the tests could see, because the answer is keyed by company and product and a second
row for the same pair simply overwrote the first. The read was therefore taking "the latest
decision" from whichever row the planner happened to emit last — a subquery's output is unordered,
and a join re-orders freely. A test was written that inserts the superseding decision *first* and
dates it later, and `current()` now reads in rank order and keeps the first row per pair, so the
answer no longer depends on arrival order at all. Two of the nineteen mutations survive after that
fix and should: with the filter and the rank-ordered read each sufficient on its own, neither can be
observed while the other holds. The compound mutation — the naive read, every row with the last one
winning — is caught.

---

## 8. What is not built

- **ABC class.** §34 asks for the class to be among the inputs and §32 asks for the two to be
  integrated. `AbcEngine` is built and tested and nothing here reads it. The honest use is narrow —
  a class is a ranking of contribution, not a service level, so the useful thing is to *suggest* a
  service level per class and let an owner save it as a rule, rather than to let a letter silently
  change a quantity.
- **Product expiration.** `inventory_lots.expiration_date` is mirrored and unread here. A reorder
  that ignores a shelf about to expire recommends too little; one that writes off everything near
  its date recommends too much. What is missing is the position's own split by remaining life,
  which the lot table can support and the position deliberately does not yet attempt.
- **Per warehouse.** §34 asks for it and the mirror cannot answer it: `inventory_balances` carries a
  warehouse, but `sales_orders`, `purchase_orders` and `shipments` do not, so a per-warehouse
  position would divide the stock and not the promises against it. Rules scoped to a warehouse are
  skipped rather than read as company rules, so none of them is applied more widely than its own row
  says.
- **A candidate set that does not need a threshold.** Naming no products falls back to the
  configured low-stock list, which needs a quantity somebody typed — and §34's whole argument is
  that a reorder point should be computed instead. A product nobody has configured has to be named.
  Scanning a whole catalogue through the forecast is not a synchronous answer, so this wants a
  background pass that keeps the computed points warm.
- **The admin screen for the new settings, and the decision buttons.** The API writes the
  replenishment settings and the list reads them back; the Vue screen still offers only the
  low-stock quantity and the expiry days. The decision routes have no client either: approving,
  rejecting and annotating are server-side and tested, and nothing on the web or the handset calls
  them yet. `meta.can_decide` is there for whoever draws them. Client work, M8.
- **The AI tool.** The assistant can reach the forecast and the metric catalogue and not this. The
  framework for it exists — `ToolRegistry`, `AiTool` — and the tool is M7 work.
