# Adaptive company business profiles — V3 §15

What kind of business each company does, what that changes, and — at greater length, because it
is the part that could go wrong — what it is not allowed to change.

This describes the part of M3 that is **built and proved by tests**. §8 at the end says what is
not built.

---

## 1. What §15 asks for

> Create configurable business profiles per company. … Allow multiple enabled activity modules
> within the same company. Do not permanently bind a company to one preset. … The profile changes
> presentation and feature availability. It must not change accounting facts. Require user
> confirmation of detected business types. … Display only metrics supported by actual data.

Nine profiles are listed. Eight of them are kinds of business; the ninth, "mixed business
activities", is the state of having several of the other eight, which is why
`ActivityRegistry` holds eight modules and offers nine presets. A company that is "mixed" and
nothing else describes nothing.

## 2. The one rule everything here is built around

**A profile can only narrow.**

Every filter in `BusinessProfile` takes ids the caller already holds — permitted metrics,
available dimensions — and returns a subset of them. There is no path through the class that adds
an id its caller did not have. `BusinessProfileTest::narrowing_can_only_ever_return_a_subset`
asserts it for every one of the eight activities at once, and
`a_profile_cannot_offer_a_figure_the_reader_may_not_see` asserts it where it would matter most: a
reader holding only `sales.view`, under `trading`, which is the activity that filters nothing, is
still not offered `gross_profit`.

That is §15's "must not change accounting facts" and §58's "never invent unsupported Odoo
capabilities", as they apply to this layer. A filter cannot conjure. The figures are computed by
the same engine from the same mirror whatever is enabled; what changes is which of them the
interface puts in front of the owner.

## 3. What an unclassified company sees

Everything — which is exactly what every install showed before this existed.

This is worth stating because the natural implementation does the opposite. A company with no
activities enabled has an empty set of relevant metric groups, and filtering by an empty set
yields an empty catalogue: a dashboard with nothing on it, for every company in every existing
installation, the moment this shipped. `isConfigured()` is the distinction between "this business
has been classified as not needing stock figures" and "nobody has said what this business is", and
only the first of those narrows anything.

## 4. Relevance is not permission

A reader who asks for a figure outside their company's profile **is answered**.

A saved report built in March must not stop working in April because the owner reclassified the
business, and a dashboard an employee relies on must not empty itself because an administrator
chose "services" in a wizard. The boundary is `Permissions` and `CompanyContext`, and a profile
touches neither.

So `GET /api/v1/analytics/metrics` narrows `data` and names what it set aside in
`meta.off_profile`, with `meta.permitted` beside `meta.total` so the two filters are legible
separately. An interface can put the rest behind "everything else"; what it must not do is pretend
they are unavailable, because they are not.

## 5. The profile is the owner's, and no sync writes it

`companies.is_active` is mirrored from `res.company.active` by `CompanyMapper` on every run. Any
answer an owner gave in that column would stand until the next sync and then be overwritten, at
whatever hour the scheduler happened to run, with nothing on screen to say it had happened. The
same trap was waiting here: Odoo knows which modules are installed, and deriving a profile on
every sync would have been easy and wrong.

`company_business_activities` and `companies.profile_confirmed_at` are written by the endpoint and
by nothing else. `BusinessProfileTest::a_sync_does_not_overwrite_what_the_owner_said_the_business_is`
sets a profile, runs a company sync, and checks the profile stood.

## 6. Detection suggests; it does not decide

§15 asks for detection and, in the same paragraph, for the owner to confirm it. `ActivityDetector`
reads the mirror and returns a suggestion with the counts it was made from. It writes nothing, and
`the_suggestion_endpoint_reads_and_decides_nothing` asserts that reading a suggestion leaves the
activity table empty and the confirmation null.

What it can tell apart:

| Evidence in the mirror | Suggestion |
|---|---|
| Holds stock, or moves goods | `trading` — this business handles physical products |
| Sells and invoices, holds no stock | `services` — this business sells work |
| Nothing mirrored at all | None, and it says so |

What it deliberately cannot: **retail from wholesale from e-commerce**. All three raise orders
against partners and ship from warehouses; the difference lives in how the business sells rather
than in anything Odoo records. Guessing between them from average order value or customer count
would be inventing a finding, which §58 forbids and which the owner would then have to notice and
undo. Where the evidence stops, the suggestion stops and the `ask` field names the choices.

Two details that each prevent a wrong answer:

- Counted over present records only (`removed_at` is null), so a company whose stock was archived
  in Odoo last year does not still read as a warehouse operation.
- A company with nothing mirrored gets no suggestion rather than `services`. Otherwise every
  company whose first sync had not finished would be classified as a services business for having
  no stock yet — and classified at the exact moment the owner is most likely to accept whatever
  Premier suggests.

Counts are capped at five. The question is "does this company do this at all", which five rows
answer as well as five million, and a full count per company is a table scan on a page the owner
opens while waiting.

## 7. What an activity declares

| Field | What it is for |
|---|---|
| `metricGroups` | Which of the eight metric groups this business cares about |
| `sections` | Which parts of the navigation are relevant |
| `dimensions` | Which analytical cuts mean something here |
| `forecastMetrics` | Which figures are worth projecting |
| `agents` | Which AI specialists to reach for first |
| `terminology` | What this business calls an order, a customer, a product |

Every id in those lists belongs to another registry, and a file of hand-written lists drifts: a
group gets renamed, a specialist is dropped, and the profile quietly starts filtering against a
name nothing answers to — which looks exactly like an activity that is simply not interested in
anything. `Tests\Architecture\ActivityRegistryTest` resolves all of them: metric groups against
`MetricRegistry`, dimensions against `DimensionRegistry`, specialists against `AgentRegistry`,
forecast metrics against the metric ids, and each forecast metric against its own activity's
groups, so no activity projects a figure it also hides.

Two further invariants it holds:

- **No activity may hide the dashboard, the statistics centre or the reports centre.** An activity
  that filtered out the way in would hide the product from its own owner.
- **`trading` covers every metric group there is.** It is the business Premier was built for, so an
  install that classifies itself as trading must see exactly what it saw before profiles existed,
  or this feature has taken something away from the people it was meant to help.

### Where two activities disagree

A company that is both retail and services has two answers for what an order is called: a Sale and
an Engagement. Registry order gives one of them the word, and `disputedTerms()` names it, so an
interface can leave that term alone rather than pick a side the owner did not. Specialists are
ordered by how many of the enabled activities ask for each, so a company that is both wholesale
and services reaches first for the specialists both agree on.

## 8. What is not built

- **Suggested dashboard widgets and default reports.** §15 lists both among what a profile
  defines. The Dashboard Builder is M8 and the Reports Centre's saved reports are the owner's own;
  until a profile has somewhere to suggest *into*, a list of suggestions would be a list nothing
  reads.
- **Intelligent insights per profile.** The insights engine exists and is not yet profile-aware.
- **Navigation filtering in the web and mobile clients.** The server declares each activity's
  relevant sections and the clients do not read it yet. The declaration is tested; the consumption
  is M8.
- **§16–§23's per-profile analytics** — ABC analysis, demand forecasting, smart reorder, the SaaS
  and services metric families. Those are M5 and the sections after §16, not §15.

The first of those sections is now under way: §17's subscription intelligence begins with finding
out whether the connected Odoo records subscriptions at all, which is
[SUBSCRIPTION_SOURCE.md](SUBSCRIPTION_SOURCE.md). A company that picks the **saas** or **software**
profile is told, on `analytics/metrics`, whether recurring revenue is possible from its own
database — rather than being shown a subscription module full of zeros.
