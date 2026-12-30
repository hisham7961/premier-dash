# Adaptive company business profiles — V3 §15

What kind of business each company does, what that changes, and — at greater length, because it
is the part that could go wrong — what it is not allowed to change.

This describes the part of M3 that is **built and proved by tests**. §9 at the end says what is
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

Every filter in `BusinessProfile` takes ids the caller already holds and returns a subset of them,
and there is exactly one of them: `metricIds()`, which narrows a list of already-permitted metric
ids against the groups the enabled activities declare. The dimensions, sections, forecast metrics
and specialists are declared rather than applied — published for a caller to narrow with, and
narrowing nothing by themselves. There is no path through the class that adds an id its caller did
not have. `BusinessProfileTest::narrowing_can_only_ever_return_a_subset` asserts it for every one
of the eight activities at once, and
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

- The four counts the suggestion turns on are taken over present records only (`removed_at` is
  null), so a company whose stock was archived in Odoo last year does not still read as a warehouse
  operation.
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
| `metricGroups` | Which of the eleven metric groups this business cares about |
| `sections` | Which parts of the navigation are relevant |
| `dimensions` | Which analytical cuts mean something here |
| `forecastMetrics` | Which figures are worth projecting |
| `agents` | Which AI specialists to reach for first |
| `terminology` | What this business calls an order, a customer, a product — read by both clients, §8 |

Every id in those lists but the sections belongs to another registry, and a file of hand-written
lists drifts: a group gets renamed, a specialist is dropped, and the profile quietly starts
filtering against a name nothing answers to — which looks exactly like an activity that is simply
not interested in anything. `Tests\Architecture\ActivityRegistryTest` resolves all of those: metric
groups against `MetricRegistry`, dimensions against `DimensionRegistry`, specialists against
`AgentRegistry`, forecast metrics against the metric ids, and each forecast metric against its own
activity's groups, so no activity projects a figure it also hides. The section ids have no registry
of their own, and nothing resolves them.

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

## 8. Terminology on the two clients

The words are read. Both clients hold one resolver and both obey the same four rules:
`backend/resources/js/stores/terminology.js` (`resolveTerm`, with the Pinia store that fetches
the profile off `GET /analytics/metrics`) and `mobile/lib/state/terminology.dart`
(`BusinessTerminology.term`, with the controller hung off `AuthController`). Each has its own
test — `stores/terminology.test.mjs` and `mobile/test/terminology_test.dart` — asserting the same
cases against the same registry tables.

**The rule is "default, unless".** A label changes only when the profile has a word for that
exact thing. The default stands when nobody has classified the business, when the request was
refused or has not arrived, when the activity declares no word for that key (`trading`,
`wholesale` and `ecommerce` declare none at all), when the enabled activities disagree about it
(`disputed_terms` — the interface declines to pick a side the owner did not), and when the reader
is on Arabic and only an English word exists, in which case the **Arabic default** stands rather
than the English word. No path returns an empty label: a blank nav item is worse than a retail
owner reading "الطلبات".

**Which labels change.** Fourteen dictionary entries on the web. The list below is *derived*,
not asserted: `backend/resources/js/pages/terminologyCoverage.test.mjs` takes every entry whose
English **and** Arabic both read one of these words, scans every `.vue` file for its call sites,
and fails unless the three tables in this section are exactly what it found — fourteen
substituted, five left at the ordinary word, eleven reached only through a built key. One entry is
held out of that scan by name, `suppliers.orders`, for the reason given below the second table;
because the exclusion is applied before the scan, every other assertion in the file is blind to it,
so a test of its own asserts it is still rendered at the default and fails the day it is wrapped.
Thirty-one entries in all: fourteen, five, eleven, and that one. Pairing the two
languages is what separates a label that names the thing from one that merely shares an English
word with it — `orders.title` is "Orders" / "الطلبات", while `dashboard.order_count` is "Orders"
/ "عدد الطلبات" and `ranking.order` is "Order" / "الاتجاه".

| Web key | Default label | Registry word | Where it is written |
|---|---|---|---|
| `nav.orders` | Orders / الطلبات | `orders` | side navigation |
| `orders.title` | Orders / الطلبات | `orders` | the Orders register: its page heading, the name it answers to for a screen reader, the word over its count, the name of its list, and the way back to it from an order that cannot be shown |
| `customers.recentOrders` | Orders / الطلبات | `orders` | a customer's orders tab |
| `customers.orders` | Orders / الطلبات | `orders` | the order-count column on Customers and on a segment's member list |
| `orders.number` | Order / الطلب | `order` | the order record's heading, the window's name at its address, a customer's orders table |
| `orders.customer` | Customer / العميل | `customer` | what the name on a row of the Orders register is, said to a screen reader where a column heading used to say it |
| `invoices.customer` | Customer / العميل | `customer` | what the name on a row of the Invoices register is, the choice of what the list is ordered by, and the direction picker above it |
| `customers.name` | Customer / العميل | `customer` | Customers table, a customer record's heading and the name of the window it stands in, a segment's member list, the payment-behaviour table on Finance |
| `subscriptions.column.customer` | Customer / العميل | `customer` | the renewals table on Subscriptions |
| `nav.products` | Products / المنتجات | `products` | side navigation |
| `products.title` | Products / المنتجات | `products` | the Products register: its page heading, the name it answers to, the word over its count; a customer's products tab; and the way back from a product that cannot be shown |
| `products.name` | Product / المنتج | `product` | Products table, stock balances, lots |
| `orders.product` | Product / المنتج | `product` | order lines, invoice lines, delivery lines — written once in each record part, which stands both at the record's own address and beside its register |
| `legal.products.product` | Product / المنتج | `product` | the market files, recalls, reports of harm and kinds of supply of the legal center |

A register writes its own plural more than once. The page's heading, the name the register answers
to for whoever cannot see it, the word over its count and the name of the list inside it are four
readers of the same word, not one repeated by accident; `terminologyCoverage.test.mjs` counts them,
so dropping one fails this section rather than passing quietly.

Grammatical number is most of the work on the screens that write both: the Products heading
takes `products` and the name column under it `product`; a customer's orders tab takes `orders`
and the order number ten lines below it `order`. An earlier pass renamed one of each pair and
left the other, which is how a services install came to head "الخدمات" over a column reading
"المنتج" while this section described the substitution as finished.

Flutter substitutes six of the same labels: `nav.orders` and `nav.products` on the More sheet
(`shell_screen.dart`), `orders.title` and `products.title` on the two list screens
(`list_screens.dart`), and `orders.customer` and `invoices.customer` through one helper on the
record screens (`record_detail_screens.dart`), so an order and an invoice cannot disagree about
the word. The customer on those two rows is the only singular word it substitutes: no singular half
of a grammatical pair is rendered there, because `orders.number` and `products.name` sit in
`strings.dart` with nothing reading them. Flutter's call sites are not pinned by a test — its
`terminology_test.dart` covers the resolver, as the web's `stores/terminology.test.mjs` does.

**Which labels keep the ordinary word.** Five are written out in full on the web and stay:

| Web key | Default label | Why |
|---|---|---|
| `nav.customers` | Customers / العملاء | plural |
| `customers.title` | Customers / العملاء | plural |
| `current.ordersWord` | Orders / الطلبات | how many a customer placed, under the pointer of a drawing: the name of a count |
| `subscriptions.renewalsCustomers` | Customers / العملاء | plural |
| `admin.brands.products` | Products / المنتجات | rendered as `{count} {label}` beside a number: the unit of a count, not the name of the thing |

**Plural** means this: the registry names a customer in the singular only — "Shopper" /
"المتسوّق", "Subscriber" / "المشترك" — and pluralising an Arabic noun from its singular is
guesswork rather than translation. The cost is visible and is accepted: a SaaS install's
renewals card heads one column "المشترك" and the count beside it "العملاء". Adding a plural key
is a change to `ActivityRegistry`, where the Arabic belongs, not to a client;
`terminologyCoverage.test.mjs` asserts that the web resolver's key list carries no plural customer
— it carries the plurals of an order and a product, and those are substituted — so it fails the day
one arrives and these four rows are revisited.

One more is written out in full and is **a different thing** rather than a plural:
`suppliers.orders` ("Orders" / "الطلبات") heads the count of purchase orders raised *with* a
supplier on the Suppliers page. The registry renames the sales record; putting retail's
"عمليات البيع" over what this company bought would be wrong rather than merely plain. It is the
one entry the coverage test excludes by name (`NOT_THE_SAME_THING`), and its case
`the label this file holds out of scope is still rendered at the default` is what keeps the
exclusion honest: it names `pages/SuppliersPage.vue` as the one call site and fails if the label
is ever substituted there, or disappears.

Thirteen further entries are reached only through a key the code builds at run time, so there is
no written label at the call site to wrap. Two of them — the order and the product search result
groups — are nonetheless substituted, by mapping the id before it becomes a key; the rest are not,
for the reason under the table:

| Web keys | Built in | What the key is |
|---|---|---|
| `dashboard.customers` | `DashboardPage.vue`, `TargetsPage.vue` | the key of a figure of the home page; plural |
| `dimension.customer`, `dimension.product` | `AnalysisView.vue`, `DashboardWidget.vue`, `ReportsPage.vue` | a dimension id |
| `metricGroup.customers`, `metricGroup.products` | `ExplorerPage.vue`, `builder/WidgetSettings.vue`, `CustomReportForm.vue` | a metric group id |
| `insights.figure.customer`, `insights.figure.product` | `insights/FindingReading.vue`, `DashboardPage.vue` | a figure name chosen by the detector that measured it |
| `insights.group.customers` | `InsightsPage.vue` | the heading over what was found of the customers |
| `search.groups.order`, `search.groups.customer`, `search.groups.product` | `SearchBox.vue` | a search result group's type — *the order and the product are mapped and substituted, the customer is not, see below* |
| `admin.sync.steps.products` | `SyncPage.vue`, `insights/FindingReading.vue` | a sync step's key |
| `permissions.group.products` | `RoleRecord.vue`, `PermissionCenterPage.vue`, `RolesPage.vue` | a permission group's name |
| `strategy.guard.names.customer` | `strategy/guard/IncidentsPage.vue` | the key of the guardian that watches the customers; its name is a plural |
| `enterprise.ground.filter.customer`, `enterprise.ground.filter.order`, `enterprise.ground.filter.product` | `enterprise/ViewFilters.vue` | what a view of the connectivity center is narrowed by; the center has companies of its own in view, and the words of a business follow the switcher of the application |

An earlier draft of this section said `dimension.customer` and `insights.figure.customer` had no
call site at all and were spare entries. Both render: the first heads the grouped column of any
analysis cut by customer, the second appears on the concentration, customer-inactivity and
upcoming-renewals findings, each of which publishes a `customer` figure. What is true of them is
narrower — the key arrives as an id, and for the dimension and metric catalogues that id is the
name the server publishes, which §29 makes the single source of truth for a figure's name, so a
client substituting it would be a second one.

`search.groups.*` was the one row in that table where a bare label really was being rendered for
the thing the registry renames: a retail install's search headed its sales orders "الطلبات". That
is now closed. `SearchBox.vue` holds the mapping from a result type to a term key —
`{ order: 'orders', product: 'products' }` — and draws every group heading through
`terminology.term(...)`, so the same install now heads them "عمليات البيع" and a services install
heads its product group "الخدمات". The key still arrives as an id, which is why the three rows
stay in the table above: what changed is that the id is translated into a term key before it
becomes a dictionary key, not that a literal label appeared to wrap.

`search.groups.customer` is deliberately not in that mapping. The heading counts customers, and
the registry renames the singular ("Shopper", "Subscriber") without declaring a plural — so
substituting it would put a singular word over a plural heading. It keeps the default for exactly
the reason the four plural rows above do, and `terminologyCoverage.test.mjs` asserts both the
mapping's contents and that `customers` is still absent from the registry, so the day a plural
arrives the test fails and this paragraph is revisited.

### What terminology still does not reach

- **`qty_undelivered`.** The projects profile renames it to "Uninvoiced commitment". It is a
  *metric* label, and metric labels come from the server's own dictionary
  (`GET /analytics/metrics` → `data[].label`, read through `useMetricDictionary` and
  `MetricInfo`), not from either client's string table. Renaming it belongs where that label is
  produced; a client substituting it would be a second source of truth for a figure's name, which
  §29 forbids by name.
- **Counted nouns.** "{n} orders", "3 customers" and their Arabic plural forms are written as
  plural tables (`tn` on the web, `Strings.plural` on Flutter). A profile word cannot be dropped
  into one: Arabic needs six forms of each noun and the registry declares one. These keep the
  default.
- **Composite phrases.** "Confirmed orders", "Top customers", "No orders in this period", "Your
  role does not include order line detail" — the word is inside a sentence rather than being the
  label. Substituting inside them needs each phrase re-templated in both languages. Flutter's
  `customers.recentOrders` is one of these ("Recent orders" / "أحدث الطلبات"); the web key of the
  same name is the bare noun "Orders" / "الطلبات" and is substituted, which is why the two
  clients treat the same key differently.
- **The AI layer.** Nothing under `app/Domain/Ai` reads `terminology`, so an answer the assistant
  writes says "order" to a retail owner whose screens say "Sale".
- **Reports and exports.** Column headings in generated reports and exported files come from the
  report catalogue and are not profile-aware.

### A collision the SaaS profile creates

`saas` renames an order to "Subscription" / "اشتراك" and orders to "Subscriptions" / "الاشتراكات",
and the plural is exactly what §17's recurring-revenue screen is called (`nav.subscriptions`).
Since the side navigation takes the plural, a SaaS install shows two navigation entries reading
"الاشتراكات": the recurring-revenue analytics and the sales-order list. Both words are right on
their own and the duplication is a product-naming decision, not a resolver bug: resolving it means
renaming the §17 screen (to "Recurring revenue", say) for every profile, which is a change to the
shared label rather than to §15's terminology.

## 9. What is not built

- **Suggested dashboard widgets and default reports.** §15 lists both among what a profile
  defines. The first half has somewhere to go now that M8 has shipped the Dashboard Builder, and
  it is half-made: `DashboardTemplates` tags each starter layout with the activities it suits —
  the inventory template with the four that handle goods, the subscription one with `saas` — and
  `DashboardBuilderController` publishes that list beside every template. No client reads it, so
  the suggestion is declared and not yet acted on, which is the same state as the sections below.
  Default reports are not started: nothing under `app/Domain/Reporting` names an activity, and the
  Reports Centre's saved reports are the owner's own.
- **Intelligent insights per profile.** The insights engine exists and is not yet profile-aware.
- **Navigation filtering in the web and mobile clients.** The server declares each activity's
  relevant sections and neither client reads them. The declaration is tested only for the three
  sections no activity may drop; M8 came and went without the consumption.
- **§16–§23's per-profile analytics, which are not built *here*** — ABC analysis, demand
  forecasting, smart reorder, the SaaS and services metric families. Those were M5 and the sections
  after §16 rather than §15, and they are built:
  [ABC_ANALYSIS.md](ABC_ANALYSIS.md), [DEMAND_FORECASTING.md](DEMAND_FORECASTING.md),
  [SMART_REORDER.md](SMART_REORDER.md),
  [SUBSCRIPTION_INTELLIGENCE.md](SUBSCRIPTION_INTELLIGENCE.md),
  [TRADING_ANALYTICS.md](TRADING_ANALYTICS.md) and
  [SERVICE_AND_COMMERCE.md](SERVICE_AND_COMMERCE.md) each name what is there and what is still
  missing. None of it is selected by a profile, which is why none of it is claimed here.

§17 is the one of those that reaches back into this layer. Its figures are
[SUBSCRIPTION_INTELLIGENCE.md](SUBSCRIPTION_INTELLIGENCE.md) and the question of whether the
connected Odoo records subscriptions at all is
[SUBSCRIPTION_SOURCE.md](SUBSCRIPTION_SOURCE.md). A company that picks the **saas** or **software**
profile is told, on `analytics/metrics`, whether recurring revenue is possible from its own
database — rather than being shown a subscription module full of zeros.
