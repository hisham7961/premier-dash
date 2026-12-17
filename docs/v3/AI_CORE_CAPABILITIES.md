# AI Core V3 — what the assistant can reach, and what it is not allowed to do with it

V3 §41. What follows is the whole surface: every specialist the running application answers with,
every tool each one may reach, and the rule each tool carries about how its figures may be
described. It is the authoritative account for `app/Domain/Ai/Agents/` and
`app/Domain/Ai/Tools/Definitions/`.

Two sentences from §41 shape all of it:

> Reuse the existing agent registry and orchestration. Do not create separate duplicate
> calculation engines.

Nothing in this layer computes anything. Each tool is a window onto a class the screens already
call, so the Subscription Intelligence screen and the assistant cannot report a different churn for
the same month, and a reorder quantity in a chat is the same quantity the inventory screen shows.
Where this document says *the engine*, it means exactly the class named beside it.

---

## 1. The twenty-one specialists

A specialist is **a configuration of one model call**, never a model call of its own: the system
prompt it carries, the subset of tools it may reach, the capabilities it demands of the model, the
privacy ceiling it cannot exceed, and the turn, time and budget limits it runs under.
`TaskClassifier` picks exactly one, deterministically, in PHP, before anything leaves the building.
A question costs the same number of model calls as it did before any of them existed.

V2.1 §15 named fourteen. V3 §41 names ten more, three of which §41 asks to *improve* rather than
add — so seven are new and the list is twenty-one.

| Specialist | Key | Task(s) | Needs | Tools beyond the common four |
|---|---|---|---|---|
| Executive | `executive` | overview, comparison, unclassified | `dashboard.view` | `business_insights`, `read_attachment` |
| CFO | `cfo` | profitability, cash | + `finance.view` | `business_insights` |
| Accounting | `accounting` | receivables, invoicing | + `finance.view` | `financial_audit` |
| Sales | `sales` | sales, ranking | + `sales.view` | `business_insights` |
| Product | `product` | product | + `products.view` | — |
| Customer | `customer` | customer | + `sales.view_customers` | `business_insights` |
| Inventory | `inventory` | inventory | + `inventory.view` | `business_insights` |
| **Supplier intelligence** | `purchasing` | purchasing | + `purchases.view` | `business_insights`, `concentration_analysis` |
| Tax | `tax` | tax | + `finance.view` | — |
| Statistics | `statistics` | statistics | `dashboard.view` | — |
| **Demand forecasting** | `forecasting` | forecast | `dashboard.view` | `forecast`, `business_insights` |
| **Data quality** | `data_quality` | freshness, **completeness** | `dashboard.view` | `data_quality` |
| Audit | `audit` | audit | + `finance.view` | `financial_audit` |
| Report | `report` | report | + `reports.view` | `list_reports`, `run_report` |
| **Subscription intelligence** | `subscription` | subscription | + `sales.view` | `subscription_intelligence` |
| **Expense analysis** | `expense` | expense | + `finance.view_expenses` | `business_insights`, `list_reports`, `run_report` |
| **Smart reorder** | `reorder` | reorder | + `inventory.view` | `reorder_suggestions`, `forecast` |
| **Cash flow planning** | `cash_planning` | cash_planning | + `finance.view` | `cash_flow_plan`, `business_insights` |
| **Scenario planning** | `scenario` | scenario | + `finance.view` | `simulate_scenario` |
| **Concentration analysis** | `concentration` | concentration | `dashboard.view` | `concentration_analysis` |
| **Executive decisions** | `decisions` | decisions | `dashboard.view` | `business_insights`, `reorder_suggestions`, `cash_flow_plan` |

The common four are `list_metrics`, `query_metrics`, `data_freshness` and — for everything that
reads a figure — nothing else. Bold rows are V3's; the three in bold that are not new are the ones
§41 asked to improve.

### Why three were improved rather than added

Adding a *Supplier Intelligence* specialist beside `purchasing` would have produced two specialists
claiming the same questions, and the answer would have depended on declaration order. §41's own
rule about duplicate calculation engines is the same argument one layer up, so `purchasing` became
Supplier Intelligence — the label, the purpose and the instructions are its, and it gained the two
tools the supplier questions need. `forecasting` is Demand Forecasting under another name already.
`data_quality` gained §30's twenty-four conditions and a **second task**, which is the one
interesting part:

> *"How old is the data"* and *"is the data complete"* are different questions with different
> answers. A mirror written an hour ago can still be missing a year of product costs, every tax
> line on a month of invoices, or a currency rate. So `freshness` and `completeness` are separate
> tasks answered by one specialist with a different tool for each, and the specialist is told never
> to answer a completeness question with a synchronisation time.

---

## 2. The six tools V3 adds

Each is one window onto one engine. The **ceiling** is the most sensitive thing the tool can
return; the privacy policy narrows it further per reader.

| Tool | Engine | Permission | Ceiling |
|---|---|---|---|
| `subscription_intelligence` | `SubscriptionMovement`, `SubscriptionCohorts`, `RenewalSchedule`, `SubscriptionCoverage` | `sales.view` (+ `sales.view_customers` for cohorts) | confidential |
| `data_quality` | `QualityCenter` — §30's twenty-four conditions | `admin.view_sync_health` | internal |
| `concentration_analysis` | `AbcEngine` | `dashboard.view` | confidential |
| `reorder_suggestions` | `ReorderEngine` | `inventory.view` | confidential |
| `cash_flow_plan` | `CashFlowEngine` | `finance.view` | confidential |
| `simulate_scenario` | `SimulationEngine` | `finance.view` | internal |

### What each one refuses to let the model do

**`subscription_intelligence`** — four views: the MRR bridge with its four retention rates,
renewals inside a forward window, cohort retention and lifetime, and the observation coverage. The
history is *observed by this platform*, not supplied by Odoo, so a window reaching back before the
first observation narrows and says so: `measured_from` and `measured_to` travel with every figure
and the direction requires the answer to name them. A period before the first observation is
refused rather than reported as no change. Churn and contraction may not be added together. A
renewal date is Odoo's own next invoice date, not a promise that the contract renews, and a list of
monthly amounts is not expected revenue for the window — a contract that bills annually appears
once, with a monthly figure.

The cohort view re-authorises against `sales.view_customers`, because the route behind it does. A
tool declares one permission; the extra one is checked inside and refused by name, so a narrower
view never stands in for the one that was asked for.

**`data_quality`** — the four states stay four. A confirmed finding is a measured defect; a warning
is correct behaviour reported honestly, such as a field this Odoo does not expose; an *unknown* is a
condition that could not be evaluated at all. The direction forbids the summary that collapses
them, because summarising a report with four unknowns as "the data is clean" is exactly what §30's
*"Do not convert a failed check into a healthy result"* exists to stop. `score` is null on purpose,
`why_no_score` says why, and the model is forbidden from computing a percentage of its own.

It is behind `admin.view_sync_health`, the permission its own page is behind. §27's rule is that
hiding a menu is not authorisation; the converse holds too, and the assistant is not a second door
into a permissioned page.

**`concentration_analysis`** — a question about share is not a question about rank. The engine
ranks every entity in scope, accumulates each one's share of the positive total and cuts the list at
the thresholds, so "the customers who make up 80% of revenue" is a measured set rather than an
eyeballed top ten. The classification is always over the whole set and the page is taken afterwards:
the first page of a catalogue ordered by revenue is class A by construction, so a tool that
classified a page would report perfect concentration every time. The direction forbids answering a
share question by adding up the rows that were sent. A negative contributor — a customer whose
refunds exceeded their orders — has no class, because a share of a total cannot be negative.

**`reorder_suggestions`** — nothing here writes anywhere, and the payload says so in both languages
rather than only in this document. The quantity is built from measured demand, the supplier's
measured wait, a safety stock taken from the variability of that demand and the supplier's
packaging; the direction requires those parts to be named rather than a bare number given. Where an
input is missing the answer must say which: a quantity computed as though nothing were selling is
worse than no quantity. With no products named it reads the low-stock watch list, which needs a
threshold somebody typed — so the answer says which set it read, and an empty watch list is reported
as an empty watch list and never as a healthy shelf.

**`cash_flow_plan`** — every balance after the opening one is a projection from documents that exist
today. It is not a bank balance and not a forecast of the business, and the direction requires that
sentence before any figure from it. The two chains stay apart: closing cash counts only what is on a
document, while recurring costs inferred from the ledger and planning assumptions entered by hand
are a second chain beside it. A model that adds them has invented a balance; one that reports only
the first has hidden the shortfall. The case that matters most —
`shortfall_only_with_assumptions`, a business solvent on its documents and short once the rent and
the payroll it always pays are counted — must be led with.

**`simulate_scenario`** — the levers are a closed list and the model supplies nothing but which one
and what percentage. A ten per cent rise in purchase cost does not take ten per cent off profit; it
moves the part of cost that was purchased, which depends on what share of the period's revenue had a
cost basis at all, and only the engine knows that share. What comes back is a simulation of a
*measured* period: never next month's and never next quarter's. A lever that is listed but not
modelled is reported as changing nothing, with the reason — inventing an effect for an assumption
the engine does not model is the mirror image of fabricating a forecast.

---

## 3. Routing: how §41's eight questions reach the right specialist

§41 lists eight questions the assistant must be able to answer. Five of them used to reach a
specialist that could not, and in each case the reason was a word that was in the sentence but was
not what the sentence was about.

| Question | Used to read as | Now | Because |
|---|---|---|---|
| Compare the recurring revenue of my SaaS companies | `comparison` → generalist | `subscription` | `compare` is in the sentence; recurring revenue is what it is about |
| Why are operating expenses higher this month? | unplaced | `expense` | a topic vocabulary of its own |
| Which products should I reorder? | `product` | `reorder` | an explicit ask |
| Generate a cash flow forecast for the next 90 days | `report` (`generate a`) | `cash_planning` | declared ahead of `report` and `forecast` |
| Which customers represent 80% of revenue? | `customer` | `concentration` | `% of revenue` is an explicit ask |
| What happens to profit if supplier prices rise by 10%? | `profitability` | `scenario` | `what happens to` is an explicit ask |
| Create a report showing every invoice and payment for this customer | `report` | `report` | unchanged, and correct |
| Check whether the sales data imported from Odoo is complete | `sales` | `data_quality` | the new `completeness` task |

The five new explicit groups are declared **before** `report`, `forecast` and `comparison`, which is
the whole mechanism: `firstMatch` returns the first group with any match, so the specific phrase has
to be read before the general word. Both the English and the Arabic sentences are pinned in
`TaskClassifierTest`.

One trap is pinned with them. The evaluation corpus asks for *"the last three completed months"*
(`الأشهر الثلاثة المكتملة`), and a completeness vocabulary wide enough to catch `مكتملة` on its own
reads that as a data quality question and answers it with a list of conditions instead of a revenue
figure. The Arabic phrases are therefore `اكتمال البيانات`, `البيانات مكتملة`, `هل البيانات` and
`المستوردة من` — about the data, never about a period.

---

## 4. What did not change, and must not

- **Company scope comes from the context the server built.** No tool declares a company or a
  connection argument, and `AiControlStatusTest` asserts that over the whole registry. A
  model-supplied `company_id` is dropped before a tool sees it, because no tool has a parameter for
  it to land in.
- **A profile only ever narrows.** It cannot raise the reader's privacy ceiling and cannot grant a
  tool their permissions do not already allow: `ToolRegistry::definitions()` re-filters by
  permission after the subset is applied, and `invoke()` re-authorises on every call. A specialist
  is a smaller door into the same room, never a second door.
- **Nothing writes.** None of the six tools writes to Odoo, raises a purchase order, records a
  reorder decision or files a planning assumption. Those are permissioned human acts on their own
  screens.

---

## 5. Tests

| File | What it holds |
|---|---|
| `tests/Feature/Ai/SpecialistToolsTest` | 17 tests. Each new tool's boundary (the health permission, the customer permission on cohorts), each refusal (no observed history, a ratio with no parts to apportion, an unknown basis, lever or condition), and each caveat (the two cash chains, the simulated period, the share that is not a sum, the shelf that is not healthy) |
| `tests/Feature/Ai/TaskClassifierTest` | §41's eight questions in English and in Arabic, and the completed-period trap |
| `tests/Feature/Ai/AgentRegistryTest` | §15's fourteen and §41's ten, each against the key that answers it; every declaration checked for meaning — a tool that exists, a permission that exists, no two specialists claiming one task |
| `tests/Feature/Ai/AiControlStatusTest` | The capability list a reader is actually offered, tool by tool, and that no tool takes a company argument |
| `tests/Feature/Ai/EvaluationCorpusTest` | Every corpus case routed to the specialist that should answer it |
