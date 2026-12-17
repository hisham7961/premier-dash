# Subscription intelligence: finding the source first

**V3 §17.** Status: discovery, normalisation, the external seam, the **mirror for the Odoo 17+
shape** and **five recurring-revenue figures** over it are built and tested. Two of Odoo's three
shapes are recognised without being read, and five of §17's figures are deliberately absent rather
than approximated — both, and the reasons for both, are the whole point of this document.

Tested by `SubscriptionSourceTest` (the question), `SubscriptionMirrorTest` (the answer being read,
against a database with Odoo's subscription module, one without it, and one on 16.4's field names),
`BillingPeriodTest` (restating a cycle per month), `RecurringRevenueQueryTest` (the figures) and
`DrilldownFilterTest` (the record list they open into).

## 1. The requirement that rules out the obvious implementation

> Discover whether the connected Odoo deployment exposes subscription, recurring revenue, sales
> plan, contract, or equivalent models. Model names and fields differ by version and installed
> modules. Discover the actual source rather than hardcoding assumptions.
>
> — §17

And, two paragraphs later:

> Do not infer active subscriptions merely from repeated invoices without appropriate source
> evidence.
>
> If Odoo does not contain the required subscription data, provide a future connector interface
> for authorized external billing systems. Do not invent subscription records.

Those three sentences describe the same failure from three sides. This platform already mirrors
`account.move` and `sale.order`, so an MRR figure could be assembled this afternoon out of
customers who happen to invoice monthly — and it would be wrong in a way nobody could see, because
it would have the right shape, move in the right direction, and be a number.

So the first question is not *what is the MRR*. It is *does this database record subscriptions at
all*, and that question has no single answer to hardcode.

## 2. Odoo has moved subscriptions three times

| Where the records are | Which deployments | What proves it |
| --- | --- | --- |
| `sale.order` carrying `is_subscription`, `subscription_state`, `plan_id`; plans in `sale.subscription.plan` | Odoo 17, 18, 19 | the field `is_subscription` exists on `sale.order` |
| `sale.subscription`, with `sale.subscription.template` for plans | Odoo 16 and older, enterprise | the model `sale.subscription` answers `fields_get` |
| `contract.contract` and `contract.line` | any version with the community `contract` module | the model `contract.contract` answers `fields_get` |
| somewhere that is not Odoo | a company that bills through its own platform | an authorised connector, configured |

`app/Domain/Odoo/SubscriptionSource.php` holds that table as `SHAPES`, with the evidence each one
needs, and decides between them from what the capability probes found — never from the version
string. A database upgraded from 16 to 17 can carry both; the newest shape wins, because reading
the leftovers as well would count one subscription business twice.

## 3. Four answers, not two

The state machine is the part worth arguing about, so it is spelled out:

- **`discovered`** — a shape is installed, readable, and has the field it cannot work without.
- **`absent`** — every candidate was asked and this database has none of them. **Not a failure.**
  Most Odoo databases are not subscription businesses, and a trading company's dashboard must not
  carry an MRR tile reading zero.
- **`not_readable`** — the model is installed and the integration user may not read it. This is
  the one answer the owner can act on, in Odoo, by granting the read right. Reporting it as
  "you have no subscriptions" would send them looking in the wrong place.
- **`not_probed`** — nobody has asked yet. This is the answer that must never be dressed up as one
  of the other three. "We found no subscriptions" and "we never looked" are different sentences,
  and only one of them is evidence.

`SubscriptionSourceTest` holds that distinction open with a mutation-checked pair of tests:
collapsing `not_probed` into `absent` fails `a_connection_that_has_never_been_probed_says_so_rather_than_saying_no`
and `never_asked_and_asked_and_absent_are_different_reports`, and nothing else.

## 4. How the probe is possible at all

Two existing guards had to be satisfied, and neither was weakened:

- **The transport refuses any model `ModelRegistry` does not name** (layer 2 of the read-only
  guarantee). So the five candidates — `sale.subscription`, `sale.subscription.template`,
  `sale.subscription.plan`, `contract.contract`, `contract.line` — are registered, under a new
  tier, `discovery`. Registering a model makes it *reachable*; it must not make it *synced*, and
  `the_discovery_models_are_not_mirrored_by_any_sync_step` holds that line: no mapper names them,
  they are not in `ModelRegistry::syncOrder()`, and no sync step reads them.
- **`MethodAllowlist` permits only side-effect-free methods.** The probe is `fields_get` plus a
  `search_count` of `id = 0`, which reads no record. Both were already on the allowlist; nothing
  was added to it.

Required fields for the five are kept to `id` and `name` on purpose. The probe asks whether the
model is *there*, and a field renamed between versions must not make the answer "no".

A model this database does not have answers 404, and `CapabilityDiscovery` already records a 404
as an answer rather than an error — so a stock Odoo 19 database records five clean absences and
one `sale.order` whose field list decides the question.

### Who asks, and when

- **The nightly capability refresh** covers all five, because they are registered models.
- **`POST /api/v1/admin/odoo/{connection}/subscriptions/probe`** asks now, because an owner who has
  just installed the subscriptions module should not have to wait a day. It requires
  `confirm: true`, the `admin.manage_odoo` permission and 2FA, and it writes an audit entry
  (`odoo.subscription_source_probed`) recording the state and shape it found.
- **`GET /api/v1/admin/odoo/{connection}/subscriptions`** reports what is known and reaches no
  host at all.

### Where the answer is kept

Both writers call `SubscriptionSource::record()`, which stores the conclusion on the account:
`odoo_connections.subscription_state`, `subscription_shape`, `subscription_probed_at`. **Null
state means nobody has asked** — the fourth answer, kept distinct in the schema and not only in
the code.

That indirection is not bookkeeping. `LayeringTest`'s third rule says a screen reads the mirror
and only the mirror reads Odoo, and the first version of this work broke it: `AnalyticsController`
imported `Odoo\SubscriptionSource` to work the answer out per request. The rule was right, so the
code moved rather than the rule. Now:

- `App\Domain\Odoo\SubscriptionSource` owns the Odoo knowledge — which model, which field, which
  version — and writes the conclusion down.
- `App\Domain\Business\Subscriptions\SubscriptionAvailability` owns the conclusion's
  vocabulary and its sentences, reads the three recorded columns, and imports nothing from the
  Odoo layer. Every screen reads this one.
- The states and shape keys are declared once, in `SubscriptionAvailability`, and aliased by
  `SubscriptionSource`, so there is a single spelling of each in the codebase.

`the_screen_reports_the_recorded_answer_and_does_not_recompute_it` pins it from the other side:
capability rows that *would* discover a shape change nothing on the screen until the account is
asked again.

## 5. Normalising the billing period

`app/Domain/Business/Subscriptions/BillingPeriod.php` turns either of Odoo's two vocabularies —
`recurring_rule_type` + `recurring_interval`, or `billing_period_unit` + `billing_period_value` —
into months per cycle, and restates an amount per month and per year.

Half of that arithmetic is exact and half is a convention, and the class says which on every
figure it produces:

| Cycle | One month of 1,200 per cycle | Exact? |
| --- | --- | --- |
| yearly | 100.00 | yes — a month is a defined part of a year |
| quarterly | 400.00 | yes — three months |
| monthly | 1,200.00 | yes |
| weekly | 5,217.75 | **no** — 7 ÷ 30.436875 of a month |
| daily | 36,524.25 | **no** — 1 ÷ 30.436875 of a month |

The convention is the mean Gregorian month, 365.2425 ÷ 12 = **30.436875 days**. Thirty days would
understate a weekly plan by 1.4%, which on a book of recurring revenue is not a rounding error.
`isExactInMonths()` and the `exact` key in `toArray()` carry that distinction out to the API, and
the admin endpoint publishes the four cycles with it so the owner can see which figures rest on a
calendar convention *before* reading one.

Two deliberate properties:

- **ARR is the annualised monthly figure**, not revenue billed in a calendar year. A plan billed
  1,200 yearly and one billed 100 monthly are the same ARR, which is the definition §17 needs.
- **`tryFrom()` returns null for anything it cannot read**, and that null is load bearing. A line
  with no recurrence is a one-time purchase, and §17 excludes those from recurring revenue. A line
  this class cannot place is never counted as recurring, never guessed at, and never treated as
  monthly.

All amounts go through `brick/math`; no money passes through a float.

## 6. Reading the one shape, and not the other three

The probe recognises four sources. **The mirror reads one of them**, and the report says which,
per candidate (`candidates[...].mirrored`) and for the account as a whole (`mirrored`).

| Shape | Recognised | Mirrored | Why |
| --- | --- | --- | --- |
| `sale_order_subscription` (Odoo 17+) | yes | **yes** | the field names are on `sale.order`, a model this platform already mirrors, and they can be checked against published documentation and community code |
| `sale_subscription` (Odoo 16 and older) | yes | no | the enterprise `sale_subscription` module is not in the public Odoo source, so its field list cannot be verified against anything |
| `contract_contract` (community module) | yes | no | the contract module's field names move between its own releases |
| `external_connector` | yes | no | there is no implementation, by design — §8 below |

The three unread shapes are not silently absent. An account on one of them is told which shape it
has and that this platform does not read it. That is a different sentence from "you have no
subscriptions", and it is the one that is true; the alternative — a mapper written from memory of a
module nobody can read — produces a figure nobody can trace to a record, which §58 forbids in so
many words ("Never invent unsupported Odoo capabilities").

### What the mirror holds

There is no `subscriptions` table, because on this shape there is no subscription record. A
subscription **is** a sales order, so the subscription facts are columns on `sales_orders`, and the
plans they point at are a small master table of their own.

| Where | Column | From |
| --- | --- | --- |
| `sales_orders` | `is_subscription` | `is_subscription` — **nullable** |
| | `subscription_state` | `subscription_state`, verbatim (`3_progress`, `6_churn`, …) |
| | `subscription_plan_id` | resolved from `plan_id` |
| | `subscription_plan_odoo_id`, `subscription_plan_name` | `plan_id`, or 16.4's `recurrence_id` |
| | `recurring_monthly` | Odoo's own monthly figure, in the order's currency |
| | `next_invoice_date`, `subscription_start_date`, `subscription_end_date` | `next_invoice_date`, `start_date`, `end_date` |
| | `first_contract_date` | `first_contract_date` — what a cohort is cut on |
| `subscription_plans` | `billing_period_value`, `billing_period_unit` | the plan's cycle, as Odoo wrote it; §5 restates it |
| | `auto_close_limit`, `user_closable` | the plan's own churn settings |

Four things are deliberate.

**`is_subscription` is nullable, and null is not false.** A database without the enterprise module
does not have the field, so the mirror has no answer — and a row written `false` would state a fact
nobody read. Null also covers an order mirrored before this platform started asking. Every figure
built on these columns must therefore test whether `is_subscription` **is true**, never whether it
is not false. This is "never treat missing data as zero" (§58) one column down.

**Every field is capability-detected.** They are all `optional` in `ModelRegistry`, so
`CapabilityDiscovery::fieldsFor` asks for a field only when `fields_get` returned it. On a database
without the module the request is byte-for-byte the request made before any of this existed — which
also means a field name that proves wrong degrades to a null column with a reason, not to a wrong
number. That is what discovery-first buys.

**The plans are their own table, keyed by connection and not by company.** A plan is configuration
on the Odoo database, shared by every company in it, as currencies and units are; the company is on
the order, which is where isolation is enforced and where every subscription figure is scoped. Two
Odoo databases number their plans from one alike, so the key is `(connection, odoo_id)` — and an id
read out of 16.4's `recurrence_id` is not looked up among plans at all, because the model behind
that field (`sale.temporal.recurrence`) is a different model that also numbers from one.

**An account that newly gains subscriptions re-reads its orders, once.** Incremental
synchronisation reads by `write_date`, so an order untouched since the module was installed would
keep a null `is_subscription` for ever — indistinguishable from a database that has none. When the
recorded shape changes into one the mirror reads, `RefreshOdooCapabilities` clears the cursor for
the `sales_orders` step alone (`SyncCursors::resetStep`). Nothing is deleted, nothing is issued to
Odoo by the reset itself, the account's own first-import latch is left alone, and a nightly refresh
that finds yesterday's answer does nothing.

## 7. The figures, and the five that are not here

Five figures read the mirror, all in the `subscriptions` metric group, all permissioned, all
opening into the subscriptions themselves:

| Figure | What it is | Over which stages |
| --- | --- | --- |
| `recurring_revenue` | `SUM(recurring_monthly)` — Odoo's own monthly amount | running |
| `annual_recurring_revenue` | twelve months of it | running |
| `active_subscriptions` | how many contracts are live | running, paused |
| `subscribed_customers` | distinct commercial partners holding one | running, paused |
| `revenue_per_subscribed_customer` | ARPA — the first divided by the fourth | running / live |

Cut by `subscription_plan` (§17's revenue by plan), `billing_cycle` (its revenue by billing cycle),
`subscription_state`, and by every dimension a sales order already answers: company, customer,
salesperson, sales team, country, city and transaction currency.

### Five decisions, each a decision not to publish a plausible number

**The amount is Odoo's own, never derived from the order total.** A subscription order can carry a
one-off line beside its recurring ones — a setup fee, a year of hardware — and nothing in this
mirror distinguishes them. Dividing `amount_untaxed` by the plan's cycle would produce a figure of
the right shape, moving in the right direction, and wrong by however much of the order was not
recurring. §17 forbids inferring subscriptions from repeated invoices; inferring the *amount* from
an order total is the same mistake one level down. `BillingPeriod` is still what normalises a
cycle — it is what `billing_cycle_key` is computed with, and what the admin screen publishes — but
it is not used to reconstruct an amount Odoo already states.

**A database that records no amount says so.** `recurring_monthly` arrives with Odoo's subscription
module and a deployment can hold the contracts without it. Two companion aggregates count the
running subscriptions that carry an amount and the ones that do not, and the figure is downgraded
on them: none measured is `recurring_amount_not_recorded`, naming how many contracts are excluded;
some measured is `estimated`, naming the coverage as a percentage in both languages. This is the
rule `inventory_value` already followed for stock Odoo never valued, and §58's "never treat missing
data as zero" one column further down.

**Only a running subscription bills.** `SubscriptionState` holds Odoo's seven stages and the
reasoning for each exclusion: a renewal quotation is not yet revenue, a renewed contract would
count its successor's revenue twice, an upsell is already inside the amount on the contract it
upsells. `BILLING` is the money's stage set and `LIVE` the count's, and they differ by exactly one
stage — a paused contract is still a subscription and is billing nothing. The stage is also a
dimension, so an owner can see that the figure fell because four contracts churned rather than
because one was renewed.

**They are snapshots, and refuse to be compared.** The mirror holds each subscription's current
state and no history of it. `FactSource::isSnapshot` therefore includes `subscriptions`, so
`ComparisonEngine` refuses a period comparison rather than running the same query twice and
reporting that March's recurring revenue was today's. The drilldown is `ranged: false` for the same
reason: carrying a figure's month into the record list would show the subscriptions *ordered* that
month, which excludes every contract signed earlier and still running.

**Conversion is dated to the day it next bills.** `coalesce(next_invoice_date, date_order)` — money
not yet received, converted at the day the mirror says it next will be. A future date resolves to
the latest rate held, which is the only rate there is.

### The five figures §17 names that are not here

| Figure | Why not |
| --- | --- |
| expansion | needs a history of each contract's amount; the mirror holds today's |
| contraction | the same |
| churn as a rate of revenue | the same — a count of churned contracts is derivable, the revenue they took with them is not |
| net revenue retention | both of the above, so neither |
| cohort retention over time | `first_contract_date` is mirrored, so cohort *membership* is available; retention *over time* needs the history again |

Each would be a number this platform could compute and could not defend. Keeping a history of
subscription amounts is a mirror change — a slowly-changing dimension over
`sales_orders.recurring_monthly` — not a figure change, and it is listed in §9 rather than
attempted here.

Three things §17 asks for *are* now derivable from mirrored columns and are not yet built:
renewals due in a window (`next_invoice_date`), churn dated by `subscription_end_date`, and new
subscriptions by `subscription_start_date`. They are detectors and reports rather than metrics,
which is why they are not in the table above.

## 8. The external seam

`App\Domain\Odoo\Contracts\SubscriptionBillingProvider` is the interface §17 asks for, and
`SubscriptionConnectors` is where one would be registered. **It is registered empty, on every
installation.** No implementation ships, the container binds none, and
`no_external_billing_connector_is_registered_by_default` pins that.

Two rules the tests hold:

- A connector that is **registered but not configured is not a source.** The owner has named a
  system without connecting it, and a figure built on that would have nothing behind it.
- **Odoo's own records win.** A company with both a configured connector and `is_subscription` on
  its orders is read from the database it accounts in.

Writing an implementation needs a credential, a host on that connection's approval record (§12),
and the owner's authorisation. None of those may be assumed, so none of them is.

## 9. What the owner is told, and where

| Surface | What it says |
| --- | --- |
| `GET admin/odoo/{id}/subscriptions` | the full report: state, shape, every candidate considered, which fields of it this database has, which it lacks, and the billing cycles the platform can restate |
| `POST admin/odoo/{id}/subscriptions/probe` | the same, after asking Odoo now |
| `GET analytics/metrics` | `meta.subscriptions` — for the **saas** and **software** profiles only, the recorded state, shape, label, probe time and message per connection in scope |
| any unavailable figure | the reason code `no_subscription_source`, with a sentence in English and Arabic on the web and on both handset tables |

A trading profile is asked no subscription question and gets `meta.subscriptions: null`. An answer
nobody asked for is noise on the only screen that matters.

## 10. What is not built

- **No history of a subscription's amount is kept**, so expansion, contraction, revenue churn and
  retention are absent rather than approximated — §7 says which and why. The mirror change that
  would make them possible is a slowly-changing dimension over `sales_orders.recurring_monthly`,
  written on each sync where the amount differs from the last one read. It is not attempted here
  because a partial history is worse than none: a figure that measures growth from the day the
  table was created reads as a business that started growing that day.
- **Renewals due, churn by end date, and new subscriptions by start date are not built**, though
  all three are derivable from columns already mirrored (§7). They belong with the insight
  detectors and the report catalogue rather than with the metric registry.
- **`reports_figures` is now true for the one mirrored shape**, and is still a separate key from
  `mirrored`: mirroring a second shape would make the second true before any figure read it, and
  that is the moment a screen must not offer an MRR tile.
- **Two of the three Odoo shapes are not mirrored**, and the external one has no implementation.
  §6 says which, and why each is recognised rather than read.
- **No subscription figure is derived from invoices.** Not as a fallback, not as an estimate, not
  behind a badge. §17 forbids it and the mirror is full of invoices, so this is stated here rather
  than left to be noticed.
- **The connector interface has no implementation**, by design (§7 above).
- **Trial and churn vocabularies are not mapped beyond the stage itself.** `subscription_state` is
  mirrored verbatim and `SubscriptionState` names Odoo's seven stages in both languages, which is
  as far as the vocabulary goes. Which stage counts as a trial is a per-deployment convention and
  is not guessed at. `auto_close_limit` and `user_closable` are mirrored and unread for the same
  reason — they are the plan's own churn settings, available to a figure that needs them rather
  than interpreted by the mapper that stores them.
