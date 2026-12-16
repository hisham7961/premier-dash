# Subscription intelligence: finding the source first

**V3 §17.** Status: discovery, normalisation and the external seam are built and tested. No
subscription record is mirrored and no recurring-revenue figure is produced yet — deliberately,
and the reason is the whole point of this document.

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

## 6. The external seam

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

## 7. What the owner is told, and where

| Surface | What it says |
| --- | --- |
| `GET admin/odoo/{id}/subscriptions` | the full report: state, shape, every candidate considered, which fields of it this database has, which it lacks, and the billing cycles the platform can restate |
| `POST admin/odoo/{id}/subscriptions/probe` | the same, after asking Odoo now |
| `GET analytics/metrics` | `meta.subscriptions` — for the **saas** and **software** profiles only, the recorded state, shape, label, probe time and message per connection in scope |
| any unavailable figure | the reason code `no_subscription_source`, with a sentence in English and Arabic on the web and on both handset tables |

A trading profile is asked no subscription question and gets `meta.subscriptions: null`. An answer
nobody asked for is noise on the only screen that matters.

## 8. What is not built

- **No subscription record is mirrored.** There is no `subscriptions` table, no mapper and no sync
  step for any of the three shapes, so `reports_figures` is `false` in every report and no figure
  from §17's list — MRR, ARR, expansion, contraction, churn, retention, ARPA, cohorts, revenue by
  plan or by billing cycle — is produced yet. The discovery layer below them is what decides
  whether they *can* be, and it is the half that could not be skipped: a metric written first
  would have had to assume a shape.
- **No subscription figure is derived from invoices.** Not as a fallback, not as an estimate, not
  behind a badge. §17 forbids it and the mirror is full of invoices, so this is stated here rather
  than left to be noticed.
- **The connector interface has no implementation**, by design (§6 above).
- **Trial, renewal and churn vocabularies are not mapped.** Odoo's `subscription_state` and
  `stage_category` carry them, and which values mean what differs by deployment; mapping them is
  work for the mirror, against a database that has them.
