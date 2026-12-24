# Subscription intelligence

V3 §17: recurring revenue, new recurring revenue, expansion, contraction, churned recurring
revenue, renewals, churn rate, retention, cohorts and subscription lifetime.

This file is about the **figures**. Where they come from — which of Odoo's three subscription
shapes this database has, how it is probed, and what is mirrored — is
[`SUBSCRIPTION_SOURCE.md`](SUBSCRIPTION_SOURCE.md), and nothing here repeats it.

**The one rule everything below obeys:** §58 — *never fabricate forecasts, never treat missing
data as zero*. Odoo does not record what a subscription was worth last March. So this platform
**observes** rather than reconstructs, and every answer says which part of its window was
actually observed.

Last checked 2026-12-18.

---

## 1. The problem, stated plainly

A recurring-revenue figure is a **snapshot**: what the book is worth right now. Every other
figure §17 asks for is a **change** between two snapshots — and a change needs two moments, of
which Odoo keeps only the latest.

`sale.order.recurring_monthly` is today's amount. Change it and yesterday's is gone. There is no
history table in Odoo to read, and `subscription_start_date` is not a substitute: an amount
dated to a start date is a measurement nobody took, and the amount may have changed many times
since.

Three ways out, and only one of them is honest:

| Approach | Verdict |
|---|---|
| Reconstruct history from start dates and current amounts | **Refused.** It invents figures. §58. |
| Read an Odoo audit trail | There is not one for this field. |
| Start observing, and say when the observation began | **Built.** |

---

## 2. The observation architecture

Two tables, written by `App\Domain\Sync\SubscriptionObserver` as a post-sync pass after
`sales_orders` has landed:

| Table | Holds |
|---|---|
| `subscription_observations` | What each subscription was worth, and in what state, on each day it was seen to differ. |
| `subscription_observation_runs` | Which days the observer ran at all. |

The second table is the one that makes the first trustworthy. Without it, a fortnight in which
this platform was switched off is indistinguishable from a fortnight in which nothing changed.

**A row is written when one of four things differs** from the last observation of that
subscription: its stage, its monthly amount, its currency, or its plan. Those are exactly the
fields a recurring-revenue figure reads. The order's other columns — delivery status, invoice
status — move constantly, and recording those would fill the table with rows no figure can see.

**It is idempotent within a day.** Running twice on the same day updates that day's row rather
than adding a second measurement of the same moment.

**It never writes to Odoo and reads only the mirror.**

### Two things it deliberately does not do

- **No backfill.** The first observation of a subscription is dated the day it was first seen
  and is flagged `first_sighting`, so no figure can mistake it for the contract beginning.
- **No gap filling.** A fortnight this platform did not run is not observed, and the runs table
  records the absence so a figure can refuse the window rather than interpolate across it.

---

## 3. Coverage — the gate every change figure passes through

`SubscriptionCoverage` answers one question: *did we look?* Three answers, and the distinction
between them is what a reader is owed:

| Answer | Means | What a figure does |
|---|---|---|
| **Covered** | the observer ran on both endpoints and enough of the days between | answers |
| **Partially covered** | the window starts before the first observation, or has gaps | answers over the observed part, and says so |
| **Not covered** | no observation inside the window at all | **refuses**, and names the first observed day so the reader knows what to ask instead |

A bridge computed across an unobserved window would show no change where there may have been a
great deal. "They all left" and "we were not watching" are different sentences, and this
platform is not allowed to confuse them.

---

## 4. The movement bridge

`SubscriptionMovement` is §17's bridge, and it guarantees an identity rather than merely
reporting five numbers:

```
closing = opening + new + expansion − contraction − churned
```

| Component | Read as |
|---|---|
| **opening** | the book's value the evening before the first day of the window |
| **new** | subscriptions observed for the first time inside the window, excluding `first_sighting` rows |
| **expansion** | an existing subscription observed at a higher monthly amount |
| **contraction** | an existing subscription observed at a lower monthly amount |
| **churned** | a subscription whose stage left the billing state inside the window |
| **closing** | the book's value at the window's last observed date |

**The opening is the book as it was the evening before the first day** (`opened_on`), so the opening of
one period is the closing of the one before it and what ended on the first day is churn of this period.
Where nothing was observed before, it is the first observation. Contracts no rate converts are in none of
the amounts and rates: `is_complete` is false and `incomplete` names their currencies.

If the identity does not hold, that is a defect and not a rounding note; it is asserted rather
than assumed.

`series()` returns the same observations as a line — the growth chart §45 asks for — with a cap
of 60 points, past which a line is a texture rather than a series of measurements. **Every point
is a date this platform actually looked at.** None is interpolated between two observations.

---

## 5. Which stages count, and why

`SubscriptionState` holds the single judgement a money figure cannot do without: **monthly
recurring revenue is the money a business is contracted to receive each month, and only
`3_progress` means running and billing.** Every exclusion is a decision:

| Odoo stage | Counted in recurring revenue? | Why |
|---|---|---|
| `1_draft` | no | A quotation. Nobody has agreed to anything. |
| `2_renewal` | no | A *separate* renewal quotation. The subscription it renews is still running and still counted; counting both counts the same revenue twice, once before it was agreed. |
| `3_progress` | **yes** | Running and billing. |
| `4_paused` | no | A live contract that is not billing. It belongs in a *count* of subscriptions — `active_subscriptions` includes it — and not in a sum of monthly revenue. |
| `5_renewed` | no | Its successor now carries the revenue. |
| `6_churn` | no | Ended. |
| `7_upsell` | no | Odoo folds an upsell's amount into the parent's own `recurring_monthly`; counting the upsell order too would count it twice. |

The leading digits are Odoo's own, part of the stored string, there so its views sort.

Which of these an owner would *call* churn, a renewal or a trial differs by how the business
runs its Odoo. So the value is mirrored exactly as Odoo wrote it, the states are offered as a
dimension the owner can cut by, and the only rule fixed in code is the one above.

---

## 6. Renewals

`RenewalSchedule` answers "which subscriptions bill next, and when" from
`sale.order.next_invoice_date`, mirrored verbatim.

**No renewal date is computed here** from a start date and a billing cycle. Odoo's own scheduler
moves that field for pauses, manual postponements and plan changes, and a date this platform
worked out for itself would disagree with the one the customer is actually invoiced on.

This is deliberately **not** a metric in the registry. `FactSource::SUBSCRIPTIONS` is a snapshot
and takes no date filter, so the engine cannot be asked "which renew in the next thirty days" —
that would mean filtering a snapshot by a date, which its semantics forbid. It is a forward
window rather than a period of history, and it has an endpoint of its own.

§39's upcoming-renewal insight reads this schedule.

**An amount to come in another currency is converted at today's rate**, for no rate exists for a day that
has not come; `converted_on` and `notes` say so. A date already past keeps the rate of that day. Where
there is no rate the amount is named in its own currency (`unconvertible`), a contract Odoo gives no amount
for is counted in `without_amount`, and in both cases `is_complete` is false and the total says it.

---

## 7. Cohorts and lifetime

`SubscriptionCohorts` splits a question that wears one name:

- **Who is in a cohort** comes from **Odoo**. `first_contract_date` is the day the customer
  first signed anything — exactly what a cohort is cut on — with `subscription_start_date`
  standing in where Odoo did not fill it. No observation needed, and none used.
- **What happened to a cohort since** comes from **this platform's observations**, because Odoo
  does not record what a subscription was worth last March. Retention is reported only for the
  month ends actually observed; earlier months are reported as *unobserved*, never as nought
  retention.

Cohorts are followed for 12 month ends (`HORIZON_MONTHS`), over a window of 1–24 months.

**Lifetime is two figures, not one average**, because mixing them understates the answer badly:
a book of contracts that are all still running has an average *completed* lifetime of nothing at
all, and an average *elapsed* lifetime of however long they have run — and only the second is
informative. Both are read from Odoo's own dates, so neither needs an observation. A lifetime is
completed only once the end date has passed and Odoo no longer has the contract running: the planned end
of a contract that runs is no end.

---

## 8. The API

All under `/api/v1/analytics/subscriptions`:

Every one of them is behind `sales.view_subscriptions`, declared on the route prefix — before
`group()`, which is the only ordering that enforces anything — and each route keeps its own grant on
top. **Both gates open or the door stays shut.**

| Endpoint | Permission | Answers |
|---|---|---|
| `GET coverage` | `sales.view_subscriptions` + `sales.view` | Which periods were observed, and therefore which questions have answers. |
| `GET renewals` | `sales.view_subscriptions` + `sales.view` | What bills next, and when. |
| `GET movement` | `sales.view_subscriptions` + `sales.view` + analytics throttle | The bridge. |
| `GET series` | `sales.view_subscriptions` + `sales.view` + analytics throttle | The book's value at every observed date. |
| `GET cohorts` | `sales.view_subscriptions` + `sales.view_customers` + analytics throttle | Retention by month of first contract, and lifetime. |

`cohorts` takes the stricter inner permission because a cohort is a group of named customers.

`sales.view_subscriptions` is §27's "view subscriptions" and it **refines** `sales.view` rather than
replacing it: it was added as a narrower key over the same surface, so no role that could open these
endpoints before loses them, and a role holding only `sales.view` can no longer reach the recurring
book without being granted it. The table above was written before §27 and named only the inner
grant; the detectors (`UpcomingRenewals`, `RecurringRevenueShift`, `ChurnRising`) and the
subscription metrics moved to the narrower key at the same time, which is why §9's figures and these
endpoints agree about who may read them.

Snapshot figures — `recurring_revenue`, `active_subscriptions`, average contract value — come
through the ordinary metric registry with `FactSource::SUBSCRIPTIONS`, and carry its snapshot
semantics: no date filter, and the figure is "as at now".

---

## 9. Both clients

| Surface | Screen |
|---|---|
| Web | `/subscriptions` — `backend/resources/js/pages/SubscriptionsPage.vue` |
| Handset | Subscriptions — `mobile/lib/ui/screens/subscriptions_screen.dart` |

Both are gated on `sales.view`, both print the coverage sentence beside every change figure, and
both refuse a window the observations do not cover rather than drawing a flat line across it.

---

## 10. What this means for a new installation

Said plainly, because it is the question an owner will ask:

**On the day this platform is first connected, the change figures have nothing to report.** The
snapshot figures — what the book is worth today, how many subscriptions are running, what the
average contract is worth — are available immediately, because they are read from Odoo. The
bridge, the growth series, churn, expansion, contraction and cohort retention all begin
accumulating from the first observation and are honest about it: the coverage sentence names the
first observed day, and a window before it is refused.

That is a cost of not fabricating history, and it is the right cost. A month after connection
there is a month of real movement; a year after, a year of it.
