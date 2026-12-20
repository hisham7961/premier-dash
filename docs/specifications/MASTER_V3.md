# PREMIER DASHBOARD V3
## Adaptive Enterprise Intelligence Platform
### Master Development, Architecture, Implementation and Delivery Prompt (authoritative)

> **Status of this document.** This is the V3 specification as supplied by the owner,
> recorded so that any later session can resume from the same requirements without
> re-deriving them from conversation history. It is authoritative for V3 acceptance.
> Progress lives in [`docs/IMPLEMENTATION_TRACKER.md`](../IMPLEMENTATION_TRACKER.md).
>
> Recorded 2026-12-16 on branch `claude/affectionate-cray-1vk336`.
> The predecessor specification is [`MASTER_V2_1.md`](MASTER_V2_1.md), whose completion
> gate is evaluated before V3 feature expansion begins.

---

## 1. Mission

Transform the existing Premier Dashboard into a comprehensive, adaptive, multi-connection,
multi-company business intelligence platform. Preserve and improve all existing
functionality.

The platform must support different business activities, different Odoo versions, multiple
independent Odoo accounts, advanced analytics, financial intelligence, artificial
intelligence, intelligent inventory planning, and customizable executive dashboards.

This is an actual implementation assignment. Research, architect, implement, test, verify,
optimize, commit, and push working software. Do not stop at planning or recommendations.

The owner requires a professional, deeply interconnected business management experience
across Web, iOS, and Android.

Odoo remains a read-only data source. Premier must never create, modify, confirm, cancel,
or delete business records in Odoo. Local configurations, user preferences, reports,
simulations, recommendations, dashboards, budgets, and conversations may be stored in
Premier.

## 2. Repository and Existing Work

Repository: <https://github.com/hisham7961/premier-dash>
Existing integration branch: `claude/affectionate-cray-1vk336`
Existing draft PR: <https://github.com/hisham7961/premier-dash/pull/1>

Fetch and verify the latest remote state. The owner explicitly requires the repository to
remain PUBLIC. Do not treat public repository visibility as a blocker. All source code,
sanitized documentation, and implementation changes may be pushed. Never publish
credentials, actual business data, customer information, confidential financial records,
private conversations, or sensitive configuration.

Previous work includes: the original Master Development Prompt; the Executive Review Board;
the V2 Master Prompt; the V2.1 Completion and Optimization Prompt; the Odoo live
connectivity hotfix; the Odoo 19 synchronization compatibility hotfix; the data
completeness and missing-record investigation.

Read all previous requirements and implementation evidence. Do not assume they are
complete. Do not overwrite work from another Claude session. Coordinate branch ownership,
preserve existing commits, and do not force-push shared history.

## 3. Complete V2.1 Before V3

Before beginning the V3 feature expansion, verify and complete all independently actionable
V2.1 requirements. Specifically verify: optimized historical currency conversion; financial
equivalence between old and optimized calculations; previously refused product analytics;
customer directory performance; report performance; AI specialist runtime agents; automatic
AI model routing; AI-generated actual reports; PDF, XLSX, and CSV generation; AI
conversation memory; protected AI privacy; voice integration; OCR and document
intelligence; Web and Flutter parity; remaining mandatory original and V2 requirements.

Review the Odoo connectivity and synchronization hotfixes already pushed. The owner
successfully connected to Odoo Online after removing the database name from the connection
configuration. Preserve this working behavior.

Investigate the reported discrepancy between successful synchronization and missing
business records. A green synchronization status is not evidence that the complete history
was imported. Do not carry unresolved data completeness problems into V3. Do not claim live
reconciliation from fictional fixtures. External prerequisites must be reported separately.

## 4. Architectural Priority: Absolute Data Isolation

This is the highest-priority architectural requirement of V3.

The owner observed that multiple companies from one Odoo account were mixed together
throughout the application. This is unacceptable. Implement structural isolation, not
merely frontend filtering.

Define an explicit scope hierarchy:

1. Premier workspace or installation.
2. Independent Odoo connection.
3. Odoo database identity.
4. Authorized company.
5. Business entity and record.
6. User permissions.
7. Selected analytical context.

A company must belong to an identified connection. Two Odoo databases may contain the same
numeric model IDs. They must never overwrite, merge, or expose each other's records. The
identity of a source record must be namespaced by its source connection and database
identity, in addition to its model and Odoo record ID. Company-scoped records must
additionally preserve their authoritative company relationship.

Do not use a globally unique assumption for Odoo IDs. Inspect every existing primary key,
unique index, foreign key, mapper, upsert key, lookup, relationship, and query. Migrate
unsafe identities without losing existing records. Use safe migration procedures, backups,
collision detection, and rollback plans. Never silently assign an existing record to
another connection or company.

## 5. Database Isolation Requirements

Audit all relevant tables, including: companies; partners; products; brands and categories;
sales orders; sales order items; invoices; invoice items; payments; accounting entries;
accounting entry lines; chart of accounts; reconciliation records; currency rates; taxes;
fiscal positions; warehouses; inventory locations; inventory balances; inventory movements;
suppliers; purchase orders; purchase order items; subscriptions; expenses; forecasts; saved
reports; dashboard configurations; AI conversations; AI messages; AI memories; AI
attachments; AI evidence; notifications; export files; synchronization checkpoints.

Ensure every record has the correct scope. Use composite uniqueness where appropriate.
Ensure relational joins include the correct source identity. Prevent joins based only on
`odoo_id`. Ensure account codes, product SKUs, barcodes, customer names, and document
numbers are never treated as globally unique.

Shared Odoo contacts and products must remain correctly shareable within their authorized
source scope. Do not assign all shared records to every company indiscriminately. Resolve
company ownership through actual source relationships and permissions.

No automatic cross-connection customer deduplication. No automatic cross-connection product
deduplication. Any cross-source identity mapping must be an explicit, reviewed local mapping
with evidence and an undo mechanism.

## 6. Universal Business Context Engine

Create one authoritative server-side context engine. Every business query must resolve:
current authenticated user; authorized workspace; authorized connection IDs; authorized
company IDs; selected connection; selected company or company group; date range; reporting
currency; tax presentation; business profile; feature permissions.

Use this context consistently across the entire application. Apply scope to: Dashboard;
Sales; Customers; Products; Invoices; Payments; Finance; Expenses; Inventory; Purchasing;
Subscriptions; Statistics; Reports; Data Explorer; Search; AI tools; AI memory; Forecasts;
Smart Reorder; ABC Analysis; Simulations; saved dashboards; Notifications; scheduled
reports; file attachments; PDF/XLSX/CSV exports; background jobs; cache keys; WebSocket or
streaming events.

A request without a valid scope must fail safely. Do not interpret missing company scope as
unrestricted access. Do not trust a company ID supplied by the frontend without
authorization. Do not allow owner or administrator roles to accidentally execute unscoped
business queries.

Consider PostgreSQL row-level security where it provides demonstrable additional protection
and is compatible with the application's architecture. Document the actual isolation
guarantees.

## 7. Global Company and Connection Switcher

Build a persistent global selector on Web and Flutter. Allow selection of: one Odoo
connection; one company; multiple authorized companies; an authorized company group; all
companies within a selected connection; all authorized companies across connections, only
with explicit combined-report permission.

Default to a selected individual company. Remember the user's previous valid selection. Do
not default to combining all businesses. Show the current scope clearly on every page.

When switching companies: refresh affected business data; clear or revalidate stale
selections; cancel or isolate requests belonging to the previous scope; prevent delayed
responses from populating another company's screen; revalidate reports and saved
dashboards; update contextual AI scope; update reporting currency preferences where
appropriate.

Preserve the selected scope during navigation and drilldowns. Display company and source
connection labels wherever ambiguity is possible. Use consistent company identifiers and
display labels across Web and Flutter.

## 8. Combined Management Reporting

Combined company reporting is an explicit feature, not the default behavior. Require
dedicated permission.

Support: single company reports; single connection reports; selected-company comparisons;
selected-connection comparisons; combined management summaries.

Keep legal company accounting distinct. Currency conversion must use verified historical
rates. Do not sum balances, ratios, inventory snapshots, subscription metrics, or customer
counts incorrectly. Detect potential intercompany transactions where evidence permits. Do
not claim consolidated statutory financial statements unless proper elimination and
consolidation rules have been implemented and verified.

Distinguish: management aggregation; company comparison; accounting consolidation. Clearly
label the participating companies and the conversion methodology.

## 9. Multi-Odoo Connection Manager

Replace any single-connection assumption. The owner must be able to connect multiple
independent Odoo accounts. Create a dedicated Integration Center.

Each connection must have independent: connection name; source identity; base URL; hosting
type; edition; detected version; API transport; optional database name where supported;
authentication configuration; encrypted credentials; selected companies; company mappings;
capabilities; synchronization schedules; health status; rate limits; historical coverage;
error history; data quality status; credential expiry information.

Support adding, editing, testing, disabling, and rotating credentials independently.
Disabling one connection must not interrupt other connections. Deleting a connection must
not silently delete its data. Provide a separate explicit local-data retention or deletion
workflow with safeguards.

## 10. Odoo Version and Edition Compatibility

Build a version-aware adapter architecture. Target compatibility: Odoo 14, 15, 16, 17, 18,
19, and newer releases when their actual API and model compatibility have been verified.

Support: Community; Enterprise; Odoo Online; Odoo.sh; self-hosted Odoo; approved custom
domains.

Use JSON-2 where supported. Use official XML-RPC or JSON-RPC interfaces where appropriate
for older versions. Do not claim support for an untested version. Do not assume Community
and Enterprise expose identical models. Do not assume an edition or hosting choice
determines actual installed modules.

Create version-specific transport adapters and reusable normalization mappings. Discover
actual capabilities. Use official documentation:

- <https://www.odoo.com/documentation/19.0/developer/reference/external_api.html>
- <https://www.odoo.com/documentation/19.0/developer/reference/external_rpc_api.html>
- <https://www.odoo.com/documentation/18.0/developer/reference/external_api.html>

The Odoo Online external API may be unavailable under Standard or One App Free plans. Do
not bypass subscription restrictions or access controls. If direct API access is
unavailable, explain the limitation. Offer an optional controlled CSV/XLSX import path for
supported datasets if practical. Mark file-based data sources as such; do not describe them
as live synchronization.

## 11. Intelligent Connection Setup Wizard

Build a step-by-step onboarding wizard.

1. Name the connection.
2. Select hosting type: Odoo Online; Odoo.sh; self-hosted; other supported deployment.
3. Select or automatically detect: edition; version; available API transport.
4. Enter source URL and database name only where required.
5. Enter the appropriate authentication credentials.
6. Perform an explicitly authorized minimal read-only connection probe.
7. Discover available companies.
8. Select the companies to import.
9. Discover available models and fields.
10. Select each company's business profile.
11. Configure synchronization and historical import.
12. Review permissions, capabilities, and data coverage.
13. Start initial import.

Provide understandable diagnostic messages in Arabic and English. Never expose credentials
after saving. Do not silently fall back to demo data. Do not require a database name for
JSON-2 when the hostname already resolves it.

## 12. Secure Custom Domain Support

Allow authorized owners to configure custom Odoo domains. Preserve and strengthen SSRF
protections.

Implement: HTTPS by default; TLS certificate validation; restricted outbound destinations;
explicit approval of custom hosts; DNS and redirect safety; prevention of credential
leakage between hosts; safe handling of DNS rebinding; blocking cloud metadata and
unauthorized internal services; request timeouts; connection-specific rate limits.

For privately hosted ERP instances, use explicitly approved private destinations, a
controlled internal connector, or a secure network configuration. Do not remove SSRF
defenses merely to support a local server. Do not allow runtime AI agents to choose
arbitrary connection URLs.

## 13. Canonical Business Data Model

Introduce or improve a normalized canonical data layer. Version-specific Odoo adapters must
map their source records into common Premier business entities.

Normalize: Company; commercial partner; contact; customer; supplier; product; service; unit
of measure; order; order line; invoice; invoice line; payment; accounting transaction;
expense; warehouse; inventory; purchase order; subscription where available; contract where
available.

Preserve original source IDs and source provenance. Do not discard necessary
version-specific facts. Maintain a capability registry per connection. Every canonical
metric must declare which source models and fields it requires. Missing fields must result
in a clearly identified unavailable metric, not fictional data.

## 14. Multi-Connection Synchronization Engine

Each connection must have independent synchronization state. Support: full initial import;
incremental synchronization; historical backfill; retry failed models; capability refresh;
data reconciliation; targeted model synchronization; company-specific synchronization where
safe.

Provide per-connection scheduling, queue isolation, locking, and rate controls. Prevent
conflicting sync jobs for the same scope. One failed connection must not stop other
connections.

Track: actual unique local records; source record counts where available; records read;
records inserted; records updated; records skipped; failed records; historical coverage;
last successful full import; last incremental update; current progress; checkpoint status.

Prevent incomplete runs from being marked as complete. Do not confuse cumulative write
counters with unique record counts. Verify idempotent upserts and correct checkpoint
advancement. Ensure initial synchronization is not silently replaced by incremental
synchronization. Maintain strict separation between demo and live data.

## 15. Adaptive Company Business Profiles

Create configurable business profiles per company. Supported initial profiles:

1. Product trading and distribution.
2. Retail.
3. Wholesale.
4. E-commerce.
5. Services.
6. SaaS and subscriptions.
7. Software and application businesses.
8. Projects and contracts.
9. Mixed business activities.

Allow multiple enabled activity modules within the same company. Do not permanently bind a
company to one preset.

Each profile defines: suggested dashboard widgets; suggested KPIs; default reports; relevant
navigation; relevant filters; applicable business terminology; applicable analytical
dimensions; forecast types; intelligent insights; AI specialist priorities.

The profile changes presentation and feature availability. It must not change accounting
facts. Require user confirmation of detected business types. Allow the administrator to
enable or disable business modules independently. Display only metrics supported by actual
data.

## 16. Product and Trading Business Profile

Enhance the existing trading functionality. Include: sales revenue; quantities; delivered
quantities; returns; gross profit; product profitability; brand performance; customer
performance; warehouse stock; inventory value; inventory turnover; stock coverage;
expiration analysis; supplier performance; purchasing costs; Demand Forecasting; ABC
Analysis; Smart Reorder.

Support multiple warehouses and companies without pooling stock by default. Preserve
compatible units of measure.

## 17. SaaS and Subscription Intelligence

Create an adaptive subscription intelligence module. Discover whether the connected Odoo
deployment exposes subscription, recurring revenue, sales plan, contract, or equivalent
models. Model names and fields differ by version and installed modules. Discover the actual
source rather than hardcoding assumptions.

Support where evidence permits: active subscriptions; trial subscriptions; new
subscriptions; renewals; expired subscriptions; cancelled subscriptions; subscription plans;
monthly recurring revenue (MRR); annual recurring revenue (ARR); new recurring revenue;
expansion revenue; contraction revenue; churned recurring revenue; customer churn; revenue
churn; net revenue retention; gross revenue retention; average revenue per account; upcoming
renewals; subscription lifetime; cohort retention; revenue by plan; revenue by billing
cycle; subscription profitability where attributable.

Normalize recurring billing periods correctly. Distinguish contractual recurring revenue
from recognized revenue, invoices, and cash collections. Exclude one-time purchases from
recurring revenue calculations. Do not infer active subscriptions merely from repeated
invoices without appropriate source evidence.

If Odoo does not contain the required subscription data, provide a future connector
interface for authorized external billing systems. Do not invent subscription records.

## 18. Service and Software Business Profiles

Support service-oriented companies with: service revenue; contract revenue; project revenue;
billable services; recurring service income; service profitability; outstanding customer
balances; operating expenses; project costs where available; revenue by service type;
revenue by customer; contract expiration where available.

For application businesses, support relevant financial and subscription metrics. Do not
equate accounting records with application telemetry. Downloads, active application users,
usage events, conversion funnels, and acquisition costs require their own verified data
sources. Prepare extensible source adapters without introducing unrelated live integrations.

## 19. E-Commerce Intelligence

Enhance e-commerce business profiles with: orders; order value; units; average order value;
repeat customers; returns; refunds; discounts; revenue by channel; product rankings;
customer cohorts; geographic sales; delivery performance; payment methods where available.

Support marketing costs, ROAS, CAC, abandoned carts, and conversion rates only when
corresponding reliable source data exists. Do not fabricate marketing attribution from Odoo
sales alone. Keep future integration capability open for authorized commerce and advertising
platforms.

## 20. Deep Drilldown Architecture

Every important figure, chart, table row, customer, product, invoice, order, payment, or
report result must support meaningful navigation into underlying authorized details.

Create a shared Drilldown Registry. Each drilldown declares: source metric; source entity;
target entity; company and connection scope; applicable filters; required permissions;
source record identifiers; supported navigation behavior.

Support consistent browser navigation, mobile navigation, breadcrumbs, back behavior, and
deep links. Preserve the original analytical context. Do not create clickable elements that
have no meaningful destination. Where a metric cannot be traced to individual records,
explain its derivation.

## 21. Customer 360

Create a comprehensive customer profile. Tabs should include where supported: Overview;
sales orders; invoices; payments; purchased products; subscriptions; returns; outstanding
balances; financial statement; historical performance; activity timeline; AI analysis.

When opening a customer: display identity, company, connection, first activity, last
activity, commercial relationship, and relevant KPIs.

Every order must open its actual detail page. Every invoice must open its actual detail page.
Every payment must open its actual detail page. Every product must open its actual product
profile.

Display all authorized historical records with pagination, filters, and sorting. Support
customers who have invoices but no sales orders. Support customers who did not trade in the
current date range. Do not exclude legitimate inactive customers from the entire directory.
Keep commercial partner grouping correct. Maintain independent data across Odoo connections.

## 22. Order 360

Build or enhance the full order detail experience. Display: order number; source company;
source connection; customer; order date; order status; salesperson; currency; products and
services; SKU; quantity and unit of measure; unit price; discount; tax; line subtotal; line
total; order total; invoiced quantities; delivered quantities; related invoices; related
payments where actual allocations establish the relationship; shipments; returns.

Allow navigation to the related entities. Do not invent an order-to-payment relationship
based only on a matching customer or amount.

## 23. Invoice 360

Build complete invoice details. Display: invoice number; company; connection; customer or
supplier; invoice date; due date; document type; accounting status; payment status; original
currency; company currency where available; invoice lines; product or service; quantity; unit
price; discounts; tax breakdown; untaxed total; tax total; gross total; paid amount;
outstanding amount; credit notes; actual reconciliations; related payments; related sales or
purchase documents where verified; authorized accounting entry details.

Allow opening the linked payment, product, order, credit note, and customer or supplier.
Provide an original Odoo link only where safely constructed and supported. Do not embed
authentication credentials in links. If offering a Premier-generated invoice preview or PDF,
distinguish it from the original legal invoice issued by Odoo.

## 24. Payment 360

Display: payment reference; company; connection; customer or supplier; payment date; payment
direction; currency; amount; payment journal; payment method where available; recorded state;
allocated amount; unallocated amount; related invoices; partial settlements; reconciliation
details.

Support opening related invoices. Support a single payment allocated to multiple invoices.
Support multiple payments applied to one invoice. Do not claim allocations when evidence is
missing. Keep internal transfers separate from operating cash collections and supplier
payments.

## 25. Product 360 and Supplier 360

Enhance product profiles with: product identity; source; selling companies; brand; category;
sales; units; revenue; profit; price history; cost history; customers; orders; invoices;
supplier purchases; current inventory; warehouse breakdown; inventory movements; returns;
expiration; demand forecasts; reorder recommendations.

Enhance supplier profiles with: purchase orders; purchase lines; supplier invoices; payments;
outstanding balances; supplied products; historical purchase prices; lead times; delivery
performance; minimum order quantities where available; supplier comparisons.

All linked records must open actual authorized detail views.

## 26. Expense Management and Financial Intelligence

The existing application contains operating-expense metrics and expense permissions. Do not
assume the expense module is complete. Audit the current accounting implementation. Build a
dedicated Expense Center.

Discover relevant source models, including: `account.account`; `account.move`;
`account.move.line`; `account.analytic.account` where available; analytic distributions where
available; `hr.expense` where installed; expense reports and reimbursement relationships
where available.

Verify version-specific schemas before importing.

Support: operating expenses; administrative expenses; selling and marketing expenses;
payroll-related accounting expenses where authorized; hosting and software expenses; rent;
logistics expenses; utilities; financial expenses; other expenses; direct costs; employee
expense claims where available.

Allow customizable mappings based on actual chart of accounts and analytic classifications.
Do not hardcode account numbers across companies.

Distinguish: expense recognized in accounting; supplier bill; employee expense claim; cash
paid; outstanding expense liability; cost of goods sold; capital expenditure; depreciation;
taxes.

Avoid double counting an expense represented by several related records. Provide drilldowns
into source transactions. Support expense reports, comparisons, historical trends, and
expense-to-revenue ratios.

## 27. Advanced Permission Management

Upgrade the existing role and permission system. The owner must have fine-grained control
over every meaningful area.

Support permissions by: workspace; connection; company; module; page; sensitive metric;
business record type; report category; export format where meaningful; AI capability.

Example independent permissions: view sales; view orders; view customers; view customer
financial balances; view products; view product costs; view gross profit; view net profit;
view expenses; view payroll-related expenses; view payments; view receivables; view payables;
view tax reports; view bank balances; view inventory quantities; view inventory financial
values; view subscriptions; view reports; export reports; view combined company reports; use
AI; use financial AI tools; generate AI reports; use AI attachments; use AI voice; view
forecasts; view simulations; manage dashboards; manage integrations; manage users.

Allow flexible custom roles. Support permission templates. Support company-specific roles
where practical. Default to deny unless authorized. Enforce permissions on the server. Hiding
a menu is not authorization.

Prevent exposure through: direct URLs; API calls; search; sorting; aggregates; chart datasets;
export files; notifications; cached values; saved dashboards; AI tools; AI memory; uploaded
attachments; historical conversations; related-record drilldowns.

Ensure permissions revoked after report creation also prevent subsequent unauthorized report
access.

## 28. Permission Center User Experience

Build a clear administrative permission matrix. Allow administrators to: select a user;
assign roles; choose permitted connections; choose permitted companies; enable or disable
modules; enable or disable sensitive financial fields; enable or disable AI; restrict reports
and exports; preview effective permissions; identify conflicting or inherited grants.

Provide understandable permission descriptions. Support appropriate administrator safeguards.
Avoid accidental owner lockout. Audit every sensitive permission change. Invalidate affected
sessions, authorization caches, and AI contexts when required. Test effective permission
behavior rather than only testing stored role values.

## 29. Universal Metric Explanations and KPI Dictionary

The owner wants non-accountants to understand every important number. Create a central
bilingual Metric Dictionary.

Every metric must have: plain-language Arabic label; plain-language English label; short
explanation; calculation formula or derivation; data source; relevant date basis; currency
basis; tax treatment; included record states; excluded record states; data freshness;
availability limitations; link to detailed methodology.

Display concise explanatory hints beneath relevant cards, charts, and tables. Examples:

- "Sales excluding tax: the value of confirmed sales orders before recorded taxes, within the
  selected period."
- "Collected payments: amounts actually received, according to the selected payment and
  reconciliation definition."
- "Gross profit: revenue less the attributable cost of sales, where reliable historical cost
  is available."
- "MRR: normalized monthly value of supported active recurring contracts, excluding one-time
  charges."

Use small but readable typography. Offer a tooltip or expandable explanation for additional
detail. Do not overload the interface. Use the same explanations on Web, Flutter, reports,
exports, and AI-generated results. Do not display a formula that differs from the
implementation.

## 30. Data Quality Center

Build a complete Data Quality Center. Provide global and per-connection views. Provide
independent company views.

Monitor: synchronization completeness; missing models; missing required fields; missing
optional fields; missing historical periods; missing currency rates; invalid currency
mappings; missing product costs; unresolved customer relationships; unresolved company
relationships; unresolved document relationships; duplicate source identities; unexpected
local records; incomplete invoice lines; incomplete order lines; unavailable tax data;
invalid unit conversions; missing warehouse mappings; stale records; unsupported
subscription data; skipped synchronization records; mapper failures; source schema changes;
Odoo reconciliation discrepancies.

For each finding show: connection; company; affected dataset; severity; evidence; affected
metrics; suggested remediation; whether retry is available; last verification date.

Separate warnings, unknowns, confirmed discrepancies, and healthy checks. Do not convert a
failed check into a healthy result. Do not use misleading quality percentages. If providing a
quality score, publish its weighted methodology, denominator, unknown coverage, and
limitations. The AI must consume relevant data quality warnings.

## 31. Odoo Reconciliation Center

Implement a safe read-only reconciliation mechanism. Compare equivalent source and local
scopes.

Support: model record counts; distinct source IDs; missing IDs; unexpected local IDs;
historical date coverage; sales totals; invoiced revenue; payments; receivables; payables;
taxes; inventory quantities; inventory value where supported.

Reconcile per connection and company. Compare like-for-like document types, states, dates,
currencies, and tax bases. Use bounded and resumable operations. Avoid overloading Odoo. Do
not claim financial reconciliation merely because row counts match. Allow exporting a
discrepancy report. Provide safe retry actions. Never modify Odoo to make reconciliation
pass.

## 32. ABC Analysis

Create a dedicated ABC Analysis module. Support classification of: products; product
variants; brands; customers; suppliers where meaningful; inventory categories.

Allow classification by: revenue; gross profit; units sold; inventory value; purchase
expenditure; other appropriate additive metrics.

Calculate ranked cumulative contribution. Provide configurable thresholds. Suggested default
contribution thresholds: Class A approximately the first 80% of contribution; Class B the
following 15%; Class C the remaining 5%. These thresholds must be editable. Explain boundary
handling. Handle ties, zero values, negative contributions, returns, and missing costs
correctly. Do not force an invalid classification when the chosen metric cannot support
cumulative contribution.

Show: ranked entities; contribution percentage; cumulative contribution; ABC class; company;
period; currency; relevant quantity; linked source details.

Add Pareto charts. Allow comparison between periods. Add optional XYZ demand variability
analysis where historical data supports it. Never classify missing historical data as stable
or low demand. Integrate ABC results with Smart Reorder.

## 33. Advanced Demand Forecasting

Extend the existing forecasting engine into product-level and inventory-level demand
forecasting. Support forecasting by: product; company; warehouse where movement data supports
it; product category; brand; compatible units of measure.

Consider: historical sales; delivered quantities; demand patterns; returns; seasonality;
promotions where available; stock-out periods; intermittent demand; product launch dates;
supply constraints.

Do not confuse historical sales with unconstrained demand. Flag stock-out periods where they
may suppress observed sales.

Evaluate methods such as: moving averages; exponential smoothing; seasonal naive forecasts;
trend models; intermittent-demand methods such as Croston variants where appropriate.

Select methods using time-series backtesting. Prevent future data leakage.

Report: selected method; forecast horizon; data coverage; historical errors; prediction
intervals where justified; expected demand; relevant caveats; insufficient-data states.

Do not fabricate forecasts. If available evidence is weak but usable, clearly label a
low-confidence estimate. If insufficient, refuse to produce a numeric forecast.

## 34. Smart Reorder Engine

Build a comprehensive intelligent inventory replenishment system. Calculate recommendations
per company, product, and warehouse.

Use: on-hand inventory; available inventory; reserved inventory; incoming purchase
quantities; expected incoming dates; outstanding demand; forecast demand; supplier lead time;
lead time variability where available; safety stock; minimum order quantity; order multiples;
target inventory coverage; product expiration; ABC class; supplier constraints; configured
purchase budget.

Avoid subtracting reservations and open demand twice. Support compatible unit conversions.
Use a documented inventory position definition. Provide transparent calculation of reorder
points, forecast shortages, and recommended order quantities.

Allow configurable: service level targets; safety stock method; minimum coverage days;
maximum coverage days; review frequency; supplier lead times; purchase budgets; packaging
multiples.

Display: current stock; expected demand; estimated depletion date; reorder point; incoming
stock; suggested reorder quantity; recommended order date; estimated purchase cost where
reliable; risk level; calculation explanation.

Support supplier-grouped recommendation reports. Support local recommendation approval,
rejection, notes, and export. Never create purchase orders inside Odoo. Do not mark a
recommendation as ordered without evidence or an explicit local status. Provide uncertainty
warnings where lead times or demand are insufficiently measured.

## 35. Cash Flow Forecasting Center

Build an advanced Cash Flow Forecast module. Support company-specific forecasting. Start from
verified available cash and bank balances where authorized.

Consider: open customer receivables; expected customer payment dates; historical collection
delays; supplier payables; due dates; recurring expenses; confirmed commitments; subscription
collections; expected purchasing obligations where available; local approved planning
assumptions.

Distinguish: actual cash balance; confirmed future cash obligation; expected cash flow;
assumed cash flow. Prevent double counting invoices, payments, and commitments.

Support: daily forecasts; weekly forecasts; monthly forecasts; 30-day horizon; 60-day
horizon; 90-day horizon; longer horizons where data quality permits.

Provide: opening cash; expected inflows; expected outflows; closing cash; minimum expected
cash; shortfall dates; liquidity warnings; scenario ranges.

Support optimistic, base, and conservative scenarios. Expose assumptions and underlying
records. Never present projected cash as actual cash. Do not use current exchange rates for
historical accounting values.

## 36. What-If Analysis and Scenario Planning

Create a dedicated business simulation module. Allow owners to model: selling price changes;
discount changes; sales volume changes; purchase cost changes; exchange-rate assumptions;
operating expense changes; tax assumptions; inventory purchasing changes; subscription price
changes; subscription growth; subscription churn; customer payment delays; supplier payment
changes.

Support company-specific scenarios. Use deterministic calculation services.

Provide: baseline; user-defined assumptions; modified scenario; revenue impact; gross profit
impact; margin impact; net profit impact where supported; cash flow impact; break-even
estimates where supported.

Clearly identify assumptions. Allow saving, comparing, editing, and exporting scenarios. Do
not assume sales volume remains unchanged unless explicitly selected. Support sensitivity
ranges. Do not modify historical data. Do not modify Odoo. Do not combine simulated numbers
with actual business metrics without clear labeling.

## 37. Budget and Target Management

Extend existing target management. Support local budgets by: company; period; expense
category; revenue category; brand; product category; business activity.

Provide: actual versus budget; variance; percentage achievement; budget consumption;
remaining budget; forecast year-end performance; overspending alerts.

Support recurring monthly budgets and annual plans. Keep management budgets separate from
authoritative accounting records. Enforce company and sensitive-financial permissions.

## 38. Dashboard Builder

Create a comprehensive customizable Dashboard Builder. Support: multiple dashboards per user;
company-specific dashboards; connection-specific dashboards; business-profile templates;
role-specific dashboards; authorized shared dashboards.

Provide a reusable Widget Registry. Widgets may include: KPI; line chart; bar chart; area
chart; donut chart; ranking; data table; comparative scorecard; financial summary;
subscription metrics; forecast; cash flow forecast; ABC Analysis; Smart Reorder; data quality
status; insights; expense analysis; target achievement.

Allow users to: add widgets; remove widgets; reorder widgets; resize widgets on supported
layouts; change metrics; change dimensions; change chart type; change date ranges; configure
comparison periods; configure currency; configure tax presentation; save dashboards;
duplicate dashboards; rename dashboards; reset dashboards; select a default dashboard.

Use structured validated configuration. No executable custom JavaScript or SQL. Revalidate
authorization for every widget execution. Prevent shared dashboards from granting access to
restricted companies or metrics.

On Flutter, adapt layouts to mobile and allow appropriate editing and reordering. Do not
simply reproduce a desktop grid on a small screen.

## 39. Executive Decision Center

Create or enhance the existing Insights Center into an executive decision workspace. Provide
evidence-based observations concerning: revenue changes; margin compression; unusual
expenses; customer inactivity; overdue collections; supplier price increases; inventory
shortages; excess inventory; upcoming subscription renewals; increasing churn; declining
recurring revenue; forecast cash shortages; budget variance; data quality issues.

Each insight must include: company; connection; relevant period; measured evidence; severity;
possible management action; linked source report; data quality limitations.

The assistant may interpret verified signals. Do not invent causes. Allow owners to dismiss,
save, or mark insights for follow-up. Provide an optional daily executive brief inside the
application. Respect permissions, budgets, and data scope during scheduled generation.

## 40. AI Model Benchmark Center

Build an actual AI model evaluation and comparison center. Integrate it with the existing
independent LiteLLM Gateway. Allow owners to compare configured eligible models using the
same approved evaluation datasets.

Measure: numerical accuracy; tool selection accuracy; evidence grounding; report generation
success; Arabic language quality; English language quality; financial reasoning; context
understanding; follow-up understanding; privacy compliance; authorization compliance; response
latency; token usage; cost; structured output reliability; error recovery.

Separate deterministic fixture tests from real-model benchmark runs. Create evaluation
categories for: sales; accounting; customers; products; tax; inventory; SaaS subscriptions;
expenses; forecasts; cash flow; what-if scenarios; reporting; data quality.

Use independently calculated expected answers. Do not score correctness based solely on
another LLM's opinion. Use versioned evaluation cases, prompts, tool schemas, provider
settings, and model identifiers. Report sample sizes, failed cases, and uncertainty.

Allow viewing benchmark history. Allow comparing models side by side. Permit the owner to
approve routing profile changes based on benchmark results. Do not automatically promote an
unverified model into sensitive production use. Actual paid benchmark execution requires
explicit authorization and a configured budget.

## 41. AI Core V3 Integration

Extend Premier AI with all new authorized business capabilities. Add or improve runtime
specialist profiles for: Subscription Intelligence; Expense Analysis; Data Quality; Demand
Forecasting; Smart Reorder; Cash Flow Planning; Scenario Planning; ABC Analysis; Executive
Decisions; Supplier Intelligence.

Reuse the existing agent registry and orchestration. Do not create separate duplicate
calculation engines.

The AI must be able to answer requests such as:

- "Compare the recurring revenue of my SaaS companies."
- "Why are operating expenses higher this month?"
- "Which products should I reorder?"
- "Generate a cash flow forecast for the next 90 days."
- "Which customers represent 80% of revenue?"
- "What happens to profit if supplier prices rise by 10%?"
- "Create a report showing every invoice and payment for this customer."
- "Check whether the sales data imported from Odoo is complete."

Every answer must use the selected authorized company scope. Require explicit authorized
expansion before analyzing other companies. Do not use another company's data merely because
it exists in conversation history. Generate actual reports through the shared Report Engine.

## 42. AI Isolation and Memory Security

AI isolation must be reviewed independently. Every conversation and stored message must
retain: workspace scope; user identity; authorized connection scope; company scope; relevant
entity scope; data classification; tool evidence scope.

Revalidate current permissions when retrieving historical content.

When a user changes company: make the context change visible; prevent accidental reuse of the
previous company's financial figures; separate contextual conversation state; revalidate
stored memories and summaries.

Long-term user preferences may be reused only when safe. Do not carry sensitive business
facts across company scopes automatically.

Prevent leakage through: retrieval; embeddings; summaries; cached answers; tool arguments;
source links; reports; uploaded files; model fallback; streaming events; logs.

Protected privacy mode remains mandatory by default. External providers must not receive
unauthorized company information.

## 43. Professional Web and Mobile Design System

The owner specifically requests a more beautiful, intuitive, polished application. Do not make
the product look like a generic AI-generated dashboard.

Inspect the existing design system and rendering. Use the official Anthropic frontend-design
skill where supported. Official plugin:
<https://github.com/anthropics/claude-plugins-official/tree/main/plugins/frontend-design>
Installation where supported: `/plugin install frontend-design@claude-plugins-official`.
Verify the current supported installation procedure.

Improve the existing project skill: `.claude/skills/premier-ui-excellence/SKILL.md`. Use it
for both Web and Flutter design.

Research high-quality executive analytics, merchant dashboards, financial applications, and
subscription intelligence products. Use references as inspiration, not direct copies.

Create consistent: typography; financial number formatting; spacing; colors; chart palettes;
icons; component hierarchy; navigation; loading states; error states; empty states;
interactive details; responsive behavior; accessibility.

Preserve a distinctive Premier visual identity.

## 44. Light, Dark and System Themes

Implement a clearly accessible appearance control on Web and Flutter. Options: Light; Dark;
Follow system.

The owner must be able to find the setting easily. Place it in appropriate profile or
appearance settings and provide a convenient access point. Persist the preference. Support
cross-device account preference synchronization where appropriate. Provide immediate visual
feedback.

Ensure complete theme coverage for: Dashboard; Statistics; Reports; charts; tables; forms;
dialogs; AI chat; document previews; Settings; Notifications; navigation; loading states.

Avoid invisible text, unreadable graph labels, or inconsistent hardcoded colors. Verify Arabic
RTL and English LTR in all themes.

## 45. Graphics, Charts and Motion

Improve graphical presentation without sacrificing performance. Reuse existing chart libraries
where suitable. Evaluate suitable maintained Vue/ECharts and Flutter chart and animation
components. Do not add large dependencies solely for decorative effects.

Implement meaningful motion for: metric changes; chart transitions; company switching; filter
updates; dashboard editing; loading; drilldowns; report switching; AI execution progress;
navigation transitions.

Support: interactive line charts; grouped and stacked bars; sparklines; Pareto charts;
heatmaps; waterfall charts where useful; forecast uncertainty bands; cash flow timelines;
subscription growth charts; comparative charts; product contribution charts.

Keep exact values readable. Use transitions that communicate a change in data, not distracting
decoration. Respect reduced-motion preferences. Do not animate misleading intermediate
financial values. Maintain responsive performance on ordinary mobile devices.

## 46. Mobile Experience V3

The Flutter application must provide the full business experience, not a reduced companion
application.

Improve: home navigation; company switching; connection switching; business profiles; customer
details; order details; invoice details; payment details; product details; expense screens;
subscriptions; reports; statistics; Smart Reorder; ABC Analysis; Demand Forecasting; Cash Flow
Forecasting; What-if Analysis; Dashboard Builder; Data Quality; AI Chat; Insights.

Provide intuitive drilldowns. Use mobile-appropriate layouts. Avoid cramped desktop tables. Use
meaningful charts and compact financial summaries. Support search, date filters, sorting,
export, saved reports, and contextual AI actions. Make the AI icon easily accessible. Respect
safe areas, large text, accessibility, and network failures.

Sensitive administration such as credential management may remain web-only. Document this
intended exception.

## 47. Reports Center V3

Extend the existing Report Engine with the new business capabilities. Add relevant report
families: multi-connection overview; company comparison; company-specific sales;
company-specific financial statements where supported; expense reports; budget variance;
subscription revenue; subscription renewals; churn; retention; ABC Analysis; demand forecasts;
Smart Reorder; supplier performance; cash flow forecasts; scenario comparisons; data quality;
synchronization completeness; Odoo reconciliation; AI benchmark results.

Maintain dynamic report selection. Changing report type must update filters, metrics, columns,
charts, and sorting. Maintain drilldown links. Provide PDF, XLSX, and CSV where appropriate.
Ensure exports preserve the actual company scope and filters. Label forecasts and simulations
clearly.

## 48. Performance and Reliability

Preserve V2.1 performance improvements. Benchmark V3 with multiple Odoo connections and
companies. Use synthetic datasets containing overlapping Odoo IDs between connections.

Test: company switching; concurrent connection synchronization; large historical queries;
customer profiles; invoice drilldowns; product analytics; expense analytics; subscription
analytics; forecasting; Smart Reorder; cash flow forecasting; Dashboard Builder; AI tool
queries.

Use indexed database queries, appropriate aggregation, and safe caching. Do not introduce
unnecessary infrastructure. Prevent long analytical workloads from blocking normal application
requests. Preserve exact decimal financial arithmetic. Never sacrifice data isolation for
performance.

## 49. Mandatory Isolation Regression Suite

This suite is a release gate.

Create realistic fixtures involving: two independent Odoo connections; multiple companies
within each connection; identical Odoo company IDs across connections; identical customer IDs;
identical product IDs; identical invoice IDs; identical order IDs; identical account codes;
identical SKUs; shared contacts within one connection; different currencies; different tax
configurations; different business profiles.

Create users with varying permissions. Prove that:

1. Importing connection B cannot overwrite connection A.
2. Viewing company A cannot reveal company B.
3. Users cannot access unauthorized records through direct URLs.
4. Search returns only authorized results.
5. Sorting does not leak restricted financial values.
6. Report totals include only selected authorized companies.
7. Exports cannot reveal another company's data.
8. Saved dashboards cannot bypass permissions.
9. Cached results cannot cross scopes.
10. AI tools cannot query unauthorized companies.
11. AI memory cannot expose revoked data.
12. Notifications cannot leak another company's figures.
13. Switching companies cannot display stale responses.
14. Synchronizing one connection cannot alter another connection.
15. Related record drilldowns remain within authorized scope.
16. Combined reports require explicit permission.
17. Cross-connection identity collisions remain isolated.
18. Failed synchronization cannot corrupt another company's checkpoint.
19. User and company permission changes affect all access paths.
20. Different business profiles cannot accidentally expose unrelated company metrics.

Do not mark V3 complete while a confirmed critical isolation defect remains.

## 50. Specialized Verification

Use targeted Claude Code reviewer contexts and subagents where available. Required
disciplines: multi-company architecture; database isolation; Odoo integration; accounting;
tax; subscription analytics; statistics and forecasting; inventory replenishment; financial
planning; AI architecture and privacy; application security; Web UI/UX; Flutter UI/UX; QA and
release engineering.

Separate implementation and verification contexts. Use isolated test databases where
appropriate. Require actual file inspection, executed tests, and reproducible evidence. Do not
invent findings or citations. Do not launch repeated unrestricted review cycles. Previously
fixed findings must not be reopened unless an affected change requires regression verification.
Correct verified defects immediately. Clearly disclose that Claude specialist contexts are AI
review roles, not independent human auditors.

## 51. Implementation Roadmap

**Milestone 0 — Finish V2.1.** Complete existing approved work. Verify existing hotfixes.
Resolve mandatory incomplete requirements. Preserve current working deployment compatibility.

**Milestone 1 — Isolation Foundation.** Audit source identities. Correct database constraints.
Implement connection and company scope. Migrate existing data safely. Add isolation regression
tests. *Do not proceed with new business modules until structural isolation is established.*

**Milestone 2 — Multi-Odoo Integration.** Implement connection manager. Version-aware adapters.
Authentication compatibility. Company selection. Capability discovery. Multi-connection
synchronization. Custom domain security.

**Milestone 3 — Adaptive Business Profiles.** Trading. E-commerce. Services. SaaS. Software.
Mixed activities. Capability-aware navigation and metrics.

**Milestone 4 — Deep Business Details.** Customer 360. Order 360. Invoice 360. Payment 360.
Product 360. Supplier 360. Expense Center. Shared drilldown architecture.

**Milestone 5 — Advanced Analytics.** ABC Analysis. Demand Forecasting. Smart Reorder. Cash
Flow Forecast. What-if Analysis. Budgets. Decision Center.

**Milestone 6 — Data Quality and Reconciliation.** Data Quality Center. Source-to-mirror
reconciliation. Coverage tracking. Data integrity reports. Safe recovery actions.

**Milestone 7 — AI V3.** Expanded AI tools. Specialist profiles. AI Model Benchmark Center.
Company-scoped memory. New reports and forecasts. Protected privacy verification.

**Milestone 8 — Product Experience.** Dashboard Builder. Global scope switcher. KPI Dictionary.
Advanced permissions UI. Web design. Flutter design. Light and dark themes. Charts and motion.
Full functional parity.

**Milestone 9 — Final Verification and Delivery.** Financial tests. Isolation tests.
Integration tests. Statistical tests. AI tests. Web tests. Flutter tests. Performance
benchmarks. Rendered interface verification. GitHub CI. Final report.

Push verified milestones throughout execution. Do not wait until the end to preserve completed
work.

## 52. Migration and Existing Live Data Protection

The owner already has a working Odoo connection and imported live business data. Treat
migration safety as critical.

Before changing schema or synchronization architecture: inspect existing data model; prepare a
migration plan; identify conflicting source identities; identify required database backfills;
identify potentially mixed demo and live records; define backup and rollback procedures; test
migration against synthetic and representative sanitized fixtures.

Do not reset the mirror automatically. Do not delete production records. Do not regenerate demo
data over live data. Do not change the installed API key. Preserve the existing working
connection and imported companies.

Provide explicit instructions for production migration, worker restarts, cache invalidation,
capability refresh, and safe synchronization recovery. Do not execute destructive production
operations without authorization.

## 53. Version Compatibility Test Matrix

For each supported Odoo version and adapter report: transport implemented; authentication
behavior; model mapping; field discovery; company discovery; multi-company handling;
synchronization; units of measure; tax mapping; financial semantics; subscription support;
expense support; known limitations; fixture-test status; actual-instance verification status.

Use official source code and realistic response fixtures. Where practical, use isolated local
Odoo test instances for representative older and newer versions. Do not connect to the owner's
actual Odoo installations from the development environment without authorization. Never claim
universal compatibility solely because an adapter class exists.

## 54. Final Quality Gates

V3 completion requires evidence that:

- V2.1 mandatory functionality is complete or explicitly blocked externally.
- Existing Odoo integration is not regressed.
- Multiple independent Odoo accounts can be configured.
- Source identities cannot collide across databases.
- Company isolation is enforced throughout the system.
- Global company filtering works on all applicable screens.
- Combined reports are explicit and authorized.
- Business profiles actually change appropriate functionality.
- Customer and document drilldowns work.
- Expense details are available where supported.
- Fine-grained permissions are enforced on the backend.
- ABC Analysis produces correct classifications.
- Demand Forecasting uses validated historical data.
- Smart Reorder produces explainable recommendations.
- Cash Flow Forecast distinguishes actual and expected cash.
- What-if Analysis remains separate from actual accounting.
- Data Quality Center identifies incomplete data.
- Dashboard Builder works on both clients.
- AI Model Benchmark records meaningful evaluations.
- AI tools respect connection and company isolation.
- Light, dark, and system themes are accessible and complete.
- Web and Flutter feature parity is verified.
- Critical and high-priority confirmed defects are addressed.
- CI is green at the exact final remote SHA.

Report actual remaining limitations. Do not conceal software defects as owner-only
prerequisites.

## 55. Documentation

Create or update:

- `docs/v3/REQUIREMENTS.md`
- `docs/v3/DATA_ISOLATION_ARCHITECTURE.md`
- `docs/v3/ISOLATION_TEST_MATRIX.md`
- `docs/v3/MULTI_ODOO_ARCHITECTURE.md`
- `docs/v3/ODOO_COMPATIBILITY_MATRIX.md`
- `docs/v3/MIGRATION_AND_ROLLBACK.md`
- `docs/v3/BUSINESS_PROFILES.md`
- `docs/v3/PERMISSION_MATRIX.md`
- `docs/v3/DRILLDOWN_ARCHITECTURE.md`
- `docs/v3/EXPENSE_CENTER.md`
- `docs/v3/SUBSCRIPTION_INTELLIGENCE.md`
- `docs/v3/ABC_ANALYSIS.md`
- `docs/v3/DEMAND_FORECASTING.md`
- `docs/v3/SMART_REORDER.md`
- `docs/v3/CASH_FLOW_FORECAST.md`
- `docs/v3/WHAT_IF_ANALYSIS.md`
- `docs/v3/DASHBOARD_BUILDER.md`
- `docs/v3/DATA_QUALITY_CENTER.md`
- `docs/v3/AI_MODEL_BENCHMARK.md`
- `docs/v3/FEATURE_PARITY_MATRIX.md`
- `docs/v3/PERFORMANCE_RESULTS.md`
- `docs/v3/FINAL_OWNER_REPORT_AR.md`

Keep documentation accurate and concise. Maintain one authoritative metric dictionary. Do not
create conflicting specifications. Do not spend more time writing audit documents than
implementing working software.

## 56. GitHub Delivery

Continue using the existing repository and agreed integration branch. Keep the repository
PUBLIC. Commit and push verified milestones.

For each milestone: run relevant tests; verify actual remote SHA; inspect CI results; correct
regressions; update the implementation tracker; preserve completed work.

Never fabricate a green CI result. Never weaken financial or security tests to make CI pass. Do
not merge into main without authorization. Do not deploy to the owner's production server
without authorization. Do not publish applications to Apple or Google without authorization.

## 57. Final Arabic Owner Report

Provide a complete final owner report in Arabic. Include: V2.1 completion status; V3
implementation summary; multi-Odoo capabilities; supported and tested versions; connection
isolation; company isolation; migration safety; isolation regression results; business
profiles; subscription functionality; Expense Center; permission improvements; customer and
document drilldowns; ABC Analysis; Demand Forecasting; Smart Reorder; Cash Flow Forecast;
What-if Analysis; Data Quality Center; Dashboard Builder; AI Model Benchmark; AI security and
memory isolation; Web UI improvements; mobile UI improvements; theme settings; chart and motion
improvements; feature parity; performance; tests; Android build status; iOS build status;
remaining real-device verification; remaining actual Odoo compatibility verification; GitHub
branch; latest SHA; CI status; exact safe deployment instructions; remaining owner actions.

Provide before-and-after comparisons with supporting evidence. Clearly distinguish implemented,
tested, verified, partial, and externally blocked.

## 58. Non-Negotiable Rules

- Finish V2.1.
- Preserve existing working software.
- Preserve live imported business data.
- Keep GitHub public.
- Never expose credentials or business records in Git.
- Support multiple independent Odoo connections.
- Enforce structural company and connection isolation.
- Never rely on frontend filters as a security boundary.
- Never merge records based solely on overlapping Odoo IDs.
- Never expose unauthorized financial metrics.
- Never combine companies by default.
- Never bypass scope through AI, reports, exports, or caching.
- Never fabricate financial results.
- Never fabricate forecasts.
- Never treat missing data as zero.
- Never invent unsupported Odoo capabilities.
- Never bypass Odoo subscription restrictions.
- Never write to Odoo.
- Never automatically create purchase orders.
- Never incur paid AI charges without authorization.
- Never delete live data without authorization.
- Never claim device-level verification without actual device evidence.
- Never introduce endless audit cycles.
- Never stop at planning when implementation is possible.

The owner wants a powerful, flexible, visually polished, secure, and deeply interconnected
executive business platform. Data integrity and company isolation take priority over every
cosmetic improvement. Implement the complete approved scope. Test it. Verify it. Push it.
Deliver the final Arabic report.
