# Implementation tracker

The single place a later session looks to find out where this work stands. One row per
milestone, one section per specification. Authoritative requirements live in
[`docs/specifications/MASTER_V2_1.md`](specifications/MASTER_V2_1.md) and
[`docs/specifications/MASTER_V3.md`](specifications/MASTER_V3.md).

**Rule for this file: a row says "done" only when a command was run in this repository and
its output was read.** Anything asserted from reading code alone says `code-only`. Anything
that needs the owner, a device or a paid provider says `blocked`.

Last updated: 2026-12-16. Branch `claude/affectionate-cray-1vk336`.

---

## 1. Environment this session measured in

| Fact | Value |
|---|---|
| Container | Linux 6.18.44, x86-64, PHP 8.3.6 (bcmath installed this session), PostgreSQL 16.15, Redis 7.0.15, Node 22.23.5 |
| Flutter | **not installed in this container** — `flutter` is not on PATH, so no Dart analysis, test or build ran here |
| Backend suite at session start | `php artisan test` → 1702 passed, 12 failed, 1 skipped (344.76 s) |
| Cause of those 12 | `bcmath` absent from the container. CI installs it; `php-bcmath` was installed and all 12 pass. Effective baseline **1714 passed, 1 skipped, 0 failed** |
| Backend suite now | `php artisan test` → **2024 passed, 1 skipped, 0 failed**, 27,413 assertions (280.17 s) |

## 2. Milestones

| # | Milestone | Spec | State | Evidence |
|---|---|---|---|---|
| M0 | Baseline, specifications, tracker | V3 §2, §55 | **done** | This file; `docs/specifications/*`; suite baseline above |
| M0b | Verify V2.1 status and the three Odoo hotfixes | V2.1 §3–§6, V3 §3 | **gate evaluated** | `docs/v2.1/REQUIREMENT_COMPLETION_MATRIX.md` — 52 open findings re-checked: 10 closed, 3 re-confirmed open, 39 not re-checked (13 of them blocked on a device or the owner's Odoo) |
| M1 | Isolation foundation | V3 §4–§8, §49, §52 | **done** | `docs/v3/DATA_ISOLATION_ARCHITECTURE.md`, `docs/v3/ISOLATION_TEST_MATRIX.md` (18 of 20 §49 proofs green, 2 recorded as not proven and why), `docs/v3/MIGRATION_AND_ROLLBACK.md`; suite 1739 passed |
| M2 | Multi-Odoo integration | V3 §9–§14 | **done, with two §9 fields and §11's flow stated as not built** | `docs/v3/MULTI_CONNECTION.md` — four defects found and fixed, §9's operations complete, §10's version awareness built and its adapters honestly not; the companies Premier shows are the owner's choice and sync-proof; §14's queue lanes, cadence and concurrency connected to something at last, §12's per-account host approval built; the §11 wizard exists as endpoints rather than a flow; §9's authentication configuration is API key only because that is what JSON-2 accepts, and company mappings do not exist, which is the safe state rather than a gap — with no mapping layer nothing merges; suite 1855 passed |
| M3 | Adaptive business profiles | V3 §15–§19 | **§15 done; §17's source discovery done, its figures deliberately not** | `docs/v3/BUSINESS_PROFILES.md` — eight activity modules and nine presets, several enabled per company, the owner's declaration which no sync writes, detection that suggests with its evidence and decides nothing, and a filter that is proved to narrow only. `docs/v3/SUBSCRIPTION_SOURCE.md` — §17 starts by asking the database which of Odoo's three subscription shapes it has, because the answer differs by version and installed module: five candidate models registered for probing and mirrored by nothing, four states kept apart (`discovered`, `absent`, `not_readable`, and `not_probed`, which must never read as absence), the answer recorded on the account so a screen reads a fact instead of reaching through the Odoo layer, billing periods normalised with the mean Gregorian month and every figure saying whether it is exact, and the external billing connector registered empty. No subscription record is mirrored and no MRR is derived from invoices, which §17 forbids. `docs/v3/TRADING_ANALYTICS.md` — §16 audited item by item: most of its list already answered, and the five that did not were a gap in the engine rather than in the analysis, because `purchase_orders` and `purchase_order_items` had synced since V2 with no fact source able to read them. Two purchase sources, twelve purchasing metrics, a supplier dimension keyed on the commercial partner, and the unit price agreed with a supplier put behind the permission that existed for it and had never been used. Fixed a shipped mislabel the same work uncovered: a dimension keyed on a commercial parent and labelled from the contact filed a company's collections under one of its branches. `docs/v3/TRANSFER_PERFORMANCE.md` — §16's supplier performance and §19's delivery performance, which are one question asked of the two directions of `shipments`: the deliveries screen could say what was outstanding against today and nothing could say whether a completed transfer met the day it was promised for, though both dates had been mirrored since V2. Two sources rather than one with a direction column, so that a sales reader cannot read the supplier list out of a delivery report. On time is the same calendar day in the business timezone, because Odoo's time of day on a promise is mostly a default; lateness never offset by earliness; a period with nothing completed reports no figure rather than nought. Fourteen metrics, two rates kept apart so that a period still in flight does not read as a punctuality crisis, a `transfer_status` dimension deliberately distinct from the sales order's `delivery_status`. Expiry answered as a dimension and not a source, because `inventory_balances` already carries the lot: every stock figure becomes expiry-aware at once, the bands are a labelled presentation rather than a threshold hidden inside a figure, stock with no date on its lot is never reported as expired, and today comes from the database so the expression does not freeze on the day a worker started. Turnover and coverage closed §16's named list: both span a period and a snapshot, and the engine already merged sources by dimension key, so neither needed SQL — what they needed was saying out loud that the denominator is closing stock and not the average stock the accounting ratio uses, which this mirror does not hold. Coverage is the one figure needing the period's own length, as a named ratio scale resolved from the context, and is measured in money because the quantity form would divide boxes by dozens. `permitted()` now checks a derived figure's components, which its own contract always promised. `docs/v3/SERVICE_AND_COMMERCE.md` — §18 and §19 audited item by item before anything was written: most of §19 was already answered, revenue by channel stays registered-and-unavailable with its reason because no channel field is imported, and marketing attribution is not a gap but something §19 forbids inventing from Odoo sales. Two dimensions were missing and both came off columns mirrored since V2: `product_type`, the only field that tells a service from a good and so the whole of §18's revenue by service type, labelling both the pre-19 and the 19 word and never filing an unlabelled product as goods; and `payment_journal` for §19's payment methods where available, named for the journal because two methods can share one and a column headed "Payment method" would claim a distinction the records do not hold. §16 complete but for ABC, forecasting and reorder, which §51 puts in M5. That audit then made an error worth keeping on the record: it named operating expenses and repeat customers as §18 and §19's largest gaps, and both are shipped — in the *ledger* engine, which the audit had read past. `operating_expenses` and `payables` have been on the finance response since V2 behind the two permissions this work had thought unused, computed from posted journal lines with cost of sales excluded so that net profit subtracts nothing twice, and `new_vs_returning` answers repeat customers by parent company with "new" meaning first order ever. None was rebuilt in the BI engine: a vendor-bill expenses figure would publish a second number under one name — bills are dated when they arrive, journal lines when they post, and a bank charge has a line and no bill — which is what `MetricBasisLabelTest` exists to forbid. What the BI engine's silence actually costs is grouping, not the figure: expenses are a single total, so an owner can see what was spent and not what it was spent on. That gap is now closed: `FactSource::OPERATING_EXPENSE_LINES` reads `accounting_entry_lines` clause for clause as `FinanceMetrics::operatingExpenses()` reads it — same scope, posted only, expense group, cost of revenue excluded through the same `AccountingEntryLine::COGS_TYPES`, accounting date, company currency — so the breakdown totals to the figure on the dashboard instead of arguing with it, and a test asserts the two engines agree on real lines rather than trusting the copy. Cost of revenue is excluded in the source and not in the metric, which keeps a cost-of-goods row reading nought out of the groups, and the source is narrowed to expense accounts as a disclosure boundary: a group's rows come from the source, so a ledger-wide source would let an expenses reader list the bank and receivable accounts by grouping a report by account. The `account` dimension is keyed on the mirror's own row id, because two companies keep two charts and code 6100 in one is not code 6100 in the other. `operating_expenses` keeps one id and one label across both engines, which `MetricBasisLabelTest` forbids by default and exempts here on the named condition that the agreement test exists — the answer to a figure published twice is not a second wording but a test that it stays the same number. Bills were the obvious source and the wrong one: `InvoiceLineMapper` drops every line with no product, which is rent, utilities and professional fees. Named as not built with what each needs: expenses cut by supplier, project or department, repeat customers as a figure inside a filtered report, cohorts, project revenue. Widgets, reports and client navigation filtering wait on M8. Suite 2024 passed |
| M4 | Deep business details | V3 §20–§26 | **§20 registry and filters done, §22–§25 related records and returns done, §26 records, disclosure and classification done; client navigation and the remaining §26 sources not** | `docs/v3/DRILLDOWN_ARCHITECTURE.md` — §20 was half-built since V2 and the missing half was the half that fails silently. `MetricDefinition` and `ReportDefinition` have each carried a `drilldown` string since V2, both serialised into the API, neither validated and neither read: the web client never navigated by them, so the strings had no consequence and drifted into two vocabularies — 62 metrics saying `purchase-orders` and `invoices`, 11 reports saying `purchase_order` and `invoice`, and seven metrics naming `stock`, which was neither a route nor a page. The first client to navigate by them would have found a third of its links dead, on the owner's screen rather than in a test. `DrilldownRegistry` now names nine targets once each with the route, the record route, the permission, the filters and whether the list has a period; reports took the metrics' spelling. The architecture test checks the three ways the promise breaks — an unregistered target, a route that does not exist, and a permission the route does not actually enforce, which is the one that fails at the click rather than in CI. Scope is deliberately not declared per target: every endpoint reads a `CompanyScoped` model that fails closed and every controller re-checks, and a second answer to that is a second thing to get wrong. The filters were where it was really broken: a customer page is keyed on the commercial partner, and the orders and invoices lists took no counterparty filter at all while payments, purchase orders and transfers each meant a different contact by theirs — so a group's page would have shown its head office's documents and silently dropped every one addressed to a branch, which on a transfer list is most of them. All five now take `commercial_partner_odoo_id`, by `PartnerIdentity::onDocument()` where the table carries the column and `contactsUnder()` where Odoo's model has none, with the contact-level filters left meaning the contact. The map is served under `meta.drilldowns` on the metric catalogue, filtered by each target's own permission — which, because the architecture test holds the registry to the router, is the permission the route enforces: a reader who may see revenue and not invoices gets the figure with no link, rather than a link that 403s on click and makes the figure look broken instead of the permission look deliberate. §25's product filter added to orders, invoices and purchase orders as an `EXISTS` over the line table, because a join lists a document once per matching line — four lines of one product would be four rows of one order — and changes the shape the paginator counts; removed lines excluded, and the subquery matches on the parent id so it adds no scope and cannot widen one. `product` deliberately not declared on payments or transfers, neither of which records a product. Named as not built: client navigation (M8), the derivation sentence for figures that trace to no records, a journal-line endpoint for the expense breakdown to open (there is no such list to open, which is §26's), and the 360 related-record tabs of §22–§25. Building that registry then found a shipped isolation fault, recorded in `docs/v3/DATA_ISOLATION_ARCHITECTURE.md` §2 as the fifth thing V3 found keyed too loosely: four link walks on the detail pages resolved a document by Odoo id and nothing else. A transfer named whichever connected account held an order of that number and linked to it, and `PaymentAllocations` walked three hops by Odoo id — the payment's journal items by `move_odoo_id`, the reconciliations touching those ids, and the item on the other side — so a payment could report a settlement carrying another account's reconciliation and another account's amount. The company scope catches none of it: it narrows to the companies a caller may see, and a caller with `reports.view_combined` may see companies from several accounts, which is the reader §9 exists for. All four now carry the source record's connection; `CrossConnectionLinkTest` pins each by reverting it to its own failure. With that pattern established, §22 and §23's related records followed in `RelatedDocuments`, and only the links Odoo recorded by id: `shipments.sale_order_odoo_id` for an order's transfers, `shipments.purchase_order_odoo_id` for a purchase order's receipts, and `invoices.reversed_entry_odoo_id` read both ways for credit notes — §22 forbids inventing an order-to-payment relationship from a matching customer or amount and §23 admits related documents only where verified, so no heuristic answers any of the three. `invoice_origin` is held back deliberately: Odoo writes the source document's name into it as text, several comma-separated names when documents are merged, so matching on it is string work that wants its own tests rather than riding along with three exact id links. Every lookup carries the source record's connection from the start rather than as a later fix. The other half of the work is the difference between "there are none" and "you may not see them": each answer carries a state with a bilingual reason, a credit note whose original is unmirrored reports `unavailable` rather than reversing nothing, one whose original is a supplier bill the reader may not see reports `not_permitted` rather than borrowing that wording, and documents withheld for want of `finance.view_payables` travel as a count so a list is never quietly short. The payables guard sits in the resolver though the controller already 404s a supplier bill without it, because a walk that is safe only because of where it is called from is one refactor away from not being safe. Six mutations checked: each of the three connection predicates dropped, shipments served without the permission, the purchase question reading the sales column, and the payables guard disabled — all six failed, all six restored. `docs/v3/DRILLDOWN.md` renamed to `DRILLDOWN_ARCHITECTURE.md`, the name §55 gives it. Then §23's "actual reconciliations" and §24's one invoice settled by several payments: `settlementsOf()` runs `PaymentAllocations`' four hops backwards — the invoice's journal items, the reconciliations touching them, the item on the other side, the payment that item's entry belongs to. It starts from `move_odoo_id` rather than the `invoice_id` foreign key because that key is a cache the mapper fills only when the invoice landed before its lines and `PostSyncPasses` backfills afterwards on exactly that equality; a reader asking why a paid invoice shows no payments is most likely asking mid-sync, when the cache is empty and the raw fact is not. Three things it keeps straight: the amount is the reconciliation's own and not the payment's, spelled to the same six decimals the forward walk has used since V2 so the same figure reads identically from either end; a counterpart that is a credit note is marked `document` and not `payment`, since no cash moved; and an empty answer is split three ways, because nothing-settled-it, items-not-synced and Odoo-says-settled-but-no-reconciliation look identical from outside and §58 forbids the fabricated zero. `reversed` counts as settled, an invoice cancelled by a credit note being settled through reconciliation against it. Then the last link the mirror holds and the only one Odoo did not record as an id: `invoice_origin`, a text field naming the source document, comma-separated when one invoice covers several orders, with no line-level link to fall back on because Odoo's own link is a many-to-many between lines the sync does not read. Matched on whole tokens — `SO0012` is a substring of `SO00120` — and narrowed to the same company, which the id walks never needed: an Odoo id is unique within an account, a document name is not, Odoo numbering documents per company. A name resolving to nothing is returned as itself with `state: unresolved`, since an invoice naming an order the mirror has not reached is a data-quality fact and a silently shorter list hides it. All four answers carry `basis: document_name` so a client can say the evidence is weaker here. The prefilter is spelled `LIKE` and not the tidier `position(? in invoice_origin) > 0` it was first written with, because measurement showed `pg_trgm` teaches the planner about `LIKE` and the match operators only and cannot see into a function call: on 200,000 rows, one company, the token test alone is 47.27 ms, with a `position()` prefilter and the index present 11.31 ms and still a seq scan, with a `LIKE` prefilter 0.81 ms on a bitmap index scan. The index earns its write cost, unlike the two the earlier trigram migration measured and refused, and ships in `2026_12_17_200000_make_an_invoices_origin_searchable_by_document_name`. Twenty mutations checked across the three commits, and three of them corrected a claim rather than the code: the connection predicate on the name lookups is not load-bearing, because `companies.odoo_connection_id` is NOT NULL so a company-filtered query cannot reach a second account, and the `LIKE` escaping cannot change an answer either, because an unescaped pattern matches a superset the token test then rejects. Both are kept and both are now documented as what they are rather than as the boundary. Seven mutations checked on the reconciliation walk, and two of them exposed fixtures too weak to see their own fault: dropping the predicate on the invoice's own journal items passed until Alpha held a reconciliation naming Beta's item id, and dropping it on the payment lookup passed until Alpha held the counterpart item itself with only Beta holding a payment behind it — the same trap this walk's forward direction set earlier, where a leak is masked by whichever filter runs next. Both strengthened, and the document hop needed a third. Then §26's first half. The audit §26 asks for first was already done and had already corrected a wrong claim of this repository's own (`9bf63ee`): operating expenses was never missing, it ships in the ledger engine since V2, and what was missing around it was grouping, records and classification. Grouping landed in `d0d440d`. Records land here: `GET /api/v1/ledger/entry-lines`, the journal-line list the ledger never had — it was served as totals only, so the expense breakdown could say rent was 1,200 and had nowhere to send a reader who wanted the four postings. Registered as the drilldown target `ledger-lines`, which `operating_expenses` and `expense_entry_count` now declare; the registry's own test caught the reverse dead link and refused a target nothing opens. It is the widest read in the application, so `LedgerDisclosure` narrows the ROWS by permission rather than gating the door: expenses, income, receivables, payables and bank are five grants and a reader sees the union of their own, with equity, fixed assets, non-payable liabilities and off-balance accounts listed under no permission at all because none names them and §27's default is deny. Income sits behind `finance.view_profit`, the one judgement call, because expenses and income at line level subtract to profit and letting a list grant that implicitly would make the narrower permission decorative. Search and sorting are both tested against the boundary, since narrowing a sort order can defeat is not narrowing. `meta.segments` names what was covered in both languages, because a bounded list that looks unbounded invites a total wrong by everything it omits. Posted only by default, or the four postings behind 1,200 come to 2,100 and the reader concludes the figure is wrong rather than the list. Scopes are written against `internal_group` and `account_type`, Odoo's portable classification, never against account codes, which §26 forbids hardcoding across companies. Six mutations checked and five caught through HTTP; the sixth — the fail-closed `default` arm of the segment match — is unreachable by two separate accidents of validation, so it got a direct unit test rather than a weaker claim, the difference between `where 1 = 0` and a no-op there being the whole general ledger. `docs/v3/EXPENSE_CENTER.md` records what is built and names what is not, each with its reason: the per-company category mapping, analytic accounts (not in the mirror at all, and the distribution field changed shape between Odoo 16 and 17, so it needs capability discovery first), `hr.expense` (a module that may not be installed, which §26 qualifies as "where installed"), and the capex/depreciation split, whose data the ledger already carries as a distinct account type. Then §26's classification, which is the half that turns a chart of accounts into categories an owner recognises. It has to be a per-company mapping and cannot be derived: Odoo gives an account type of its own to exactly two of §26's categories, cost of revenue and depreciation, and calls payroll, rent, marketing, utilities and hosting all `expense` with no further field to separate them. Name matching was considered and rejected — a chart saying "Staff costs" and one saying "رواتب" are the same category, "Salary advances" is a receivable, and a bilingual chart answering confidently from a keyword is worse than one that says it does not know. So `ExpenseCategory` names twelve categories with a bilingual label and description each, `expense_account_categories` holds one row per account saying what it is and whether a person or the discovery pass said so, `discover()` classifies only what Odoo identifies for itself and never overwrites a person's own choice, and `GET/PATCH/POST /api/v1/admin/expense-categories` is the screen, behind `admin.manage_settings`. The screen asks `isGranted()` and not `allows()`, the distinction `CompanyContext`'s own docblock draws for exactly this case: being on company A's dashboard is not a reason to be unable to classify company B's chart. That also found a real fault in the service — `updateOrCreate` ran through `CompanyScope`, so the lookup half missed whenever an administrator classified a granted company they were not looking at and the insert then collided with the composite unique; a test caught it before a person did. The part that is not a label is payroll. §27 asks for a permission over payroll-related expenses and the catalogue had none, so `finance.view_payroll_expenses` was added and granted to Owner and Accountant, and a reader without it is not shown those journal lines through the ledger list, through `segment=payroll`, through search, through a sort order reaching towards them, or in a report grouped by category — total included, since rows that omit payroll under a total that does not hand the figure to anyone who subtracts. Both engines enforce it with the same `constrain()` call, for the reason `FactSource`'s own docblock gives: the rows a group is built from are the source's and not the metric's, so withholding a figure while leaving its rows groupable closes one door and leaves the rest open. `PayrollDisclosureTest` asserts the ledger list and the grouped report describe the same postings for the same reader, because the difference between them would be the withheld figure. An unclassified account stays visible, deliberately the opposite of failing closed and the one place here where that is right: an account nobody classified is not payroll, it is an account nobody has spoken about, and withholding every unclassified expense would hide most of a new company's book behind a permission nobody granted. It is also the opposite of the §18 figure decision, where the three-valued behaviour matches the dashboard's — there it defines a number, here it decides what a reader may see. The honest limitation is stated as a test rather than a caveat: a company that has classified nothing withholds nothing, so the screen reports an unclassified count. Seven mutations checked, every one caught, and one of them found a real gap rather than confirming the code. The classification was first matched on the account *and* the company, which reads as the careful spelling and is the wrong one: `AccountMapper` resolves Odoo 19's multi-company `company_ids` down to "the first entry we can resolve", so a chart shared between companies is mirrored as one account row owned by whichever company the sync resolved first, with the siblings' lines pointing at it. Matching the company as well would have withheld the owner's salaries and disclosed the sibling's identical ones, by an accident of sync order. It now matches the account alone, which is already connection-safe because a local account id names one account on one connection, and `assign()` allows at most one classification row per account. A sibling-company fixture pins it in both engines. Then returns, which this tracker had named as needing "their own reading of `shipments`" and which turned out to need nothing of the sort: Odoo marks a return on the MOVEMENT, in `inventory_movements.is_return`, which `StockMoveMapper` has written since V2 from `origin_returned_move_id` where Odoo exposes it and from the customer-to-internal direction where it does not. The column was read by exactly one line of one controller. What the audit actually found was a mislabel of this repository's own: §19's returns were answered from V2 by `returned_qty`, `returned_value` and `return_rate`, all three off credit-note lines — the right answer to the money question in the vocabulary of goods, when `StockMoveMapper`'s own docblock had said since V2 that "a credit note may be a price correction with no goods returned, and goods may come back without one". The three are now Credit-noted quantity, Credit-noted value and Credit-note rate, ids unchanged, and `FactSource::RETURNED_GOODS` answers the goods question beside them: completed movements Odoo marked as customer returns, measured on the day the goods moved, with `returned_goods_qty` and `returned_goods_movements` over it. An owner comparing the two families sees something real, a gap being unrefunded returns or refunds with nothing sent back, which only works because each says which it is. A source of its own and not a filter on a movements source, for the reason that has governed every source in this engine: `inventory_movements` holds internal transfers, scrap, adjustments and supplier receipts, and a group's rows come from the source, so a movements source would have let a sales reader read the warehouse's internal structure and the supplier list out of a returns report. The five dimensions it offers are asserted exactly, because nothing else would notice a `location` arm being added. Done returns only — a return in any other state is an intention, and counting it would put the figure in the period a customer changed their mind in and take it out again if they never did; the transfer sources include drafts for the opposite reason and it is the same reason. No money metric: the value of a return is on its credit note, and a second return figure valued at cost or at list depending on who was asked is how an owner comes to have two answers to one question, so the source refuses a currency column with a message naming where the amount lives. That left one thing to fix in the endpoint. A customer return is the one transfer whose direction and counterparty disagree: `allowedKinds()` maps incoming to purchases, which is right for every ordinary transfer and wrong for the tail of a sale, so a sales reader was refused their own returns and could have them only by also holding the supplier list. `returns=1` is the exception, written so the widening and the narrowing cannot be separated — it adds `incoming` for a `sales.view` holder and narrows the rows to transfers carrying a return movement, and `is_return` is set only for the customer-to-internal direction, so what it opens is customer returns and not incoming transfers at large. The same exception in `show()`, because a list that offers a reader their returns and a record route that 404s on every one of them is a working list of broken links. `DrilldownTarget` gained a `fixed` field for the target that shares the transfers route and differs only by that parameter. Six mutations checked, every one caught. Suite 2213 passed |
| M5 | Advanced analytics | V3 §32–§37, §39 | not started | |
| M6 | Data quality and reconciliation | V3 §30–§31 | not started | |
| M7 | AI V3 | V3 §40–§42 | not started | |
| M8 | Product experience | V3 §27–§29, §38, §43–§47 | not started | |
| M9 | Final verification and delivery | V3 §54–§57 | not started | |

## 3. What was already built before this session

Read from the branch's 181 commits and verified by running the suite, not assumed:

- Laravel 13 backend, Vue 3 dashboard, Flutter client; ~74k lines of application code,
  ~54k lines of backend tests, ~29k lines of Vue, ~30k lines of Dart.
- Company-scoped security boundary (`CompanyContext`, `CompanyScope`, `CompanyScoped`)
  already enforced server-side on every scoped model, failing closed on an empty scope.
- **Every mirrored table is already keyed `(odoo_connection_id, odoo_id)`** — 27 composite
  unique indexes. V3 §4's "do not use a globally unique assumption for Odoo IDs" was
  largely satisfied before V3 began. The exceptions found this session are in
  `docs/v3/DATA_ISOLATION_ARCHITECTURE.md`.
- Exact decimal money (`brick/math`), historical rate selection with refusal semantics, and
  a SQL conversion path proven equal to the PHP converter cell by cell.
- AI Core: LiteLLM gateway, 14 runtime specialists, task classifier, routing with privacy
  constraints, typed business tools, report generation, a deterministic financial audit
  step, protected-mode privacy, and a 216-case evaluation corpus.
- Three Odoo hotfixes: live connectivity (`confirm: true`), Odoo 19 sync compatibility
  (capability discovery before every step), and data completeness (checkpoint/latch
  correctness, sync control centre, read-only completeness verification).

## 4. M1 — what the isolation foundation changed

Four cross-connection defects were found by writing a failing test first, and each was
confirmed reproducibly before anything was changed. All four were latent in a
single-connection installation and would have become real on the second connection — which is
what M2 installs, so they were fixed before it rather than after.

| Defect | Reached by | Fix |
|---|---|---|
| Shared (null-company) partners, products, locations, lots and balances were readable from any connection | `CompanyScope`'s nullable-company branch matched `company_id IS NULL` with no connection predicate | the branch now requires the row's `odoo_connection_id` to be one the reader's companies belong to, and fails closed when that list is empty |
| A second account's rate sync failed outright on a unique violation | `currency_rates_unique` covered `(currency_code, company_key, rate_date)` with no connection | key widened; migration `2026_12_16_230000` |
| `CurrencyConverter` mixed two accounts' shared rate series | `series()` filtered on company but not on connection | `?int $connectionId` threaded through `convert()`, `convertRaw()`, `canConvert()`, `rateOn()`; memo and series keys gained the dimension |
| The SQL fold and the PHP fold would silently disagree about which rate governs a day | `currency_rate_days`'s zero key meant "whichever account was rebuilt last" | `connection_key` added to the primary key; migration `2026_12_16_234500`; `DatabaseConversion` joins on it |

Verified as already sound before any change, by tests that passed first time: the
`(odoo_connection_id, odoo_id)` composite keys on 27 mirrored tables; the same SKU in two
accounts staying two products; an unauthorised company being dropped from a requested scope.

**The owner's reported defect** — several companies from one Odoo account mixed together
throughout the application — was `CompanyContext::resolve()` reading "no companies requested"
as "every company I may see". `Domain\Access\ScopeSelection` now answers that question: one
company unless more are asked for explicitly, combining requires
`reports.view_combined`, and the choice is remembered per user and re-validated against the
grant on every request. 27 existing tests had to say which companies they cover; each was
updated rather than relaxed.

Configuration is not viewing: an administrative screen whose subject *is* a company now asks
`isGranted()` rather than `allows()`. That distinction was found by `TaxScreenFixtureTest`
failing — a user granted two companies could not configure the one they were not currently
looking at.

Documents: `docs/v3/DATA_ISOLATION_ARCHITECTURE.md`, `docs/v3/ISOLATION_TEST_MATRIX.md`,
`docs/v3/MIGRATION_AND_ROLLBACK.md`.

Not proven, and recorded as such in the matrix: §49.13 (stale responses after a company
switch) is a client property whose server half is proven and whose client half is M8; §49.20
(business profiles) concerns a feature that does not exist until M3.

## 5. M2 — several Odoo accounts, read independently

Four defects, each reproduced before it was changed, and one gap with nothing behind it at
all. `docs/v3/MULTI_CONNECTION.md` carries the probe output, the schema evidence and the
clause-by-clause state of §9–§14.

| Finding | What it did | Fix |
|---|---|---|
| A sync read the wrong account's server | three jobs carried the id they were queued for and then asked the container for "the" provider, which was built from `active()` | `ProviderFactory::for($connection)`; the probe row `(connection 2, odoo_id 1) = "Company read from Test"` is in the document |
| A connection test tested another account | the connection came from the URL, the provider from the container | same factory; the endpoint names its account |
| A second connected account was never synchronised | the scheduler read one id and queued one cycle | `dispatchForEveryActiveConnection`, which logs a failed dispatch and carries on |
| The demo badge spoke for one account | `describe()` read `active()` | every active account is folded; a demo account beside a live one reads `mixed` |
| Nothing recorded what the server is | `version_info` held a JSON transcript, not a field | `server_series`, `server_major`, `server_detected_at`, `hosting_type`, `edition`, `source_identity`; `ServerIdentity` says whether this platform has been tested against the series |
| The owner could not say which companies belong in Premier | every company Odoo had was mirrored, scoped and folded into every total; the only flag that looked like a choice, `is_active`, is Odoo's own and is rewritten by every sync | `companies.is_selected`, written by nothing in the sync path, applied once in the resolved scope |
| Three §14 controls governed nothing | one worker process for every account, so a second account's cycle waited behind 29 chained steps at 1800s each; `sync_checkpoints.interval_seconds` had no writer anywhere; `max_concurrency` was validated, stored, displayed and read by nothing | a queue lane per account with Horizon reading all four, a cadence floor on the account and a per-step cadence endpoint, and `max_concurrency` limiting the one thing it can limit |
| §12's host approval was the one clause with nothing behind it | the allowlist is one environment variable shared by every connection, so adding a host for one account made it reachable by all of them, and nothing recorded who widened it or for which account | `odoo_host_approvals`, checked in `OdooClient` after `HostGuard` and on every request; it narrows only, and adds nothing to any allowlist |

A further defect, not from the single-connection assumption but from the schema: every one of the 35
foreign keys to `odoo_connections.id` is `ON DELETE CASCADE`, and `companies` is one of them
with 33 more of its own, so one `delete()` would have taken the whole mirror **and** the
owner's own targets, thresholds, notification rules, tax settings and per-company staff
access. There is now a `deleting` guard, an inventory that reports the owner's own work as its
own category, and a two-step purge-then-remove workflow needing the password and the
connection's name typed back.

Two things the work uncovered rather than built: binding `OdooConnection::class` in the
container broke route-model binding for every `/admin/odoo/{connection}` route whenever no
account was active — which the Integration Center exists to handle, since a newly added
account starts disabled; and `LayeringTest` refused the delete guard inside the model, because
a model may not import the Odoo layer.

§12's "explicit approval of custom hosts" now exists as a record rather than as a deployment
variable. Each account carries the host it was approved for, with who approved it and why;
`OdooClient` checks it immediately after `HostGuard`, on every request, so a revocation reaches
a synchronisation already in flight. It can only narrow — approving adds nothing to any
allowlist, and a host the deployment refuses stays refused — and only the host a connection
currently names can be approved, so it cannot be used to authorise a destination in advance.
Connections that predate the record were written as `grandfathered` rather than `approved`:
the guard honours them so the live mirror never stopped, and the screen says plainly that
nobody approved them, because a null approver on a row marked approved would be a false entry
in a security record.

§14's three controls are now connected to something. Each Odoo account synchronises on its own
queue lane, so a long import on one no longer holds up another — what kept one account's steps
in order was `Bus::chain`, not the single worker, and the chain still does it inside each lane.
A lane is only ever one Horizon reads, which an architecture test enforces, because a job on an
unread queue neither runs nor fails. The cadence column that had existed since the first
migration with no writer now has two: a per-step endpoint and an account-level floor, and the
status page says which of the three possible sources decided each interval. `max_concurrency`,
which described a parallelism the serial page reader has never had, now limits how many sync
jobs may work on one account at once, and a job that cannot get a slot is skipped rather than
failed — `tries = 1` would have turned "busy" into "failed".

Which companies Premier shows is now the owner's to decide and the sync's to leave alone. The
choice lives in a column no mapper writes, and it is applied in one place — the resolved
company scope — so it reaches every scoped query, export, AI answer and cache fingerprint at
once, including a staff member who holds an explicit grant to a company the owner removed.
Deselecting hides and excludes; the Integration Center's purge is still the only thing that
deletes. §11 step 8 asks for the choice to be made before the first import, narrowing the
reads themselves; that part is not built and is recorded as not built.

§10's version *awareness* is built: the connection test reads the series out of whatever shape
Odoo reported it in, records it as a field, and `ServerIdentity` compares it against a registry
of what has actually been tested here — `['json2' => ['19.0']]`, because Odoo introduced the
JSON-2 endpoint in 19 and it does not exist on 18 or earlier. Switching to live on anything
else is stated in English and Arabic first and takes a second acknowledgement; it is not
refused, because it is the owner's server, and the acknowledgement goes in the audit trail. A
probe Odoo refused reads as `unknown`, deliberately not as `unverified` — `ir.module.module` is
restricted to the system group, so a correctly minimal integration user being refused is the
expected state, and folding it in would stop every properly configured installation from going
live. `hosting_type` and `edition` are declared by the owner and labelled as declared, because
Odoo will not tell a read-only user either and §10 says not to rely on them regardless.

**Not built, and recorded as not built:** §10's version-aware *adapters* (one transport exists;
an XML-RPC or JSON-RPC transport for 14–18 cannot be exercised by any test here, and shipping
one unexercised is itself the claim §10 forbids), §11's thirteen-step wizard
(the steps exist as separate endpoints, not a flow; the companies a connection shows can now
be chosen, but after the first sync rather than before it, so the reads are not narrowed, and
each company's business profile still has nothing behind it), §12's per-connection host approval
record (`HostGuard` itself already enforces HTTPS, the allowlist, DNS and rebinding checks and
the metadata/private-range blocks, and now runs on add as well as on change), and §14's queue
isolation (locking, uniqueness, checkpoints, errors and breakers are per account; the `sync`
queue itself is shared).

## 6. M0b — the V2.1 completion gate

`docs/v2.1/REQUIREMENT_COMPLETION_MATRIX.md` is the evaluation V2.1 §29 requires before V3
begins. Short version: **V2.1 is not complete**, and what stands between here and complete is
mostly the evaluation corpus (216 of the 300 cases §24 asks for, five of its named categories
with no cases at all) plus thirteen findings that need a device or the owner's own Odoo.

Two things worth carrying forward on their own:

**A financial-correctness defect the register does not name.** `reconciledAmountAsOfSql()`
built raw SQL, so it never saw `PresentInOdooScope`, and a reconciliation Odoo had removed — a
reversed payment, an undone matching — kept settling its invoice for good. A 10,000 KWD invoice
121 days overdue read as `0.000` in the 90+ bucket. Reproduced first, then fixed with
`removed_at IS NULL` and an explicit connection match;
`ReceivablesAgeingTest::a_reconciliation_odoo_has_removed_stops_settling_the_invoice` holds it.

**One of the register's own remedies is refuted.** `reconciliations-no-composite-index`
prescribed two composite indexes. They were built and measured: 86.1 ms with them, 79.7 ms
without, and in both plans the planner read the single-column index that was already there.
They were removed rather than shipped. The underlying slowness is real and is the per-row
subquery (`SubPlan 1 … loops=20000`), which only a pre-aggregated join removes — the matrix
carries the baseline for whoever does it.

The trigram indexes global search needed are in, measured at 243.3 ms by sequential scan
against 0.13 ms by bitmap index scan on 200,000 rows, with the write cost measured too and
written down rather than glossed.

## 7. Open V2.1 findings carried in

`docs/v2.1/VERIFICATION_GAP_REGISTER.md` is the register of record: 70 findings from the
Phase A pass, of which 21 were closed during V2.1 and 49 stood at `046b0ac`. Several more
closed in the commits after that pass. M0b re-checks which remain actionable against the
current tree rather than trusting either count.

## 8. Rules this session is held to

From V3 §58 and V2.1 §29, the ones that constrain day-to-day choices here:

- Never write to Odoo; never connect to the owner's live Odoo from this container.
- Never reduce the benchmark dataset or relax a performance target to report success.
- Never treat a missing exchange rate as 1.0, and never use today's rate for a historical
  document.
- Never combine companies by default; combined reporting is explicit and permissioned.
- Never claim device-level verification without device evidence. **No Flutter toolchain
  exists in this container**, so every mobile claim in this session is code-only.
- Never fabricate a CI result; record the SHA the result belongs to.
