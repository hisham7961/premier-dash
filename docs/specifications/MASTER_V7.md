# PREMIER DASH — MASTER V7

## Enterprise Connectivity & Operational Intelligence Center

**Document:** PREMIER_MASTER_V7.md  
**Specification revision:** 1.0 — 2026-12-24  
**Status:** Owner-approved product decisions D01–D11; implementation not yet authorized by this document alone  
**Repository:** `hisham7961/premier-dash` (verify access, current branch, HEAD and repository rules before work)  
**Product:** Premier Dash  
**Product vision:** AI-Powered Enterprise Operating & Intelligence System  
**Delivery surfaces:** Web, Android and iOS; shared backend and authorization  
**Audience:** Claude Code / implementation lead, architecture, engineering, accounting, security, QA and product reviewers

> This is the authoritative V7 product scope derived from the eleven owner decisions. It is a build specification, not a report of completed work. The current repository, deployment state, credentials, connector eligibility and prior-version completion have not been independently verified while drafting this document. Proposed implementation details below are engineering defaults, not permission to modify production, spend money, access new external accounts, merge to main or begin V7 before its gates are satisfied.

## 0. Executive mandate

Build ONE cohesive Enterprise Connectivity & Operational Intelligence Center within Premier Dash. It shall turn authorized data from commerce, advertising, banking, logistics, cloud, software, subscription and custom systems into trustworthy cross-source operational intelligence, predictive analysis, evidence-based recommendations and internally autonomous multi-agent work.

Premier Dash must not become a competing ERP, an operational CRM, an advertising execution tool, a bank payment platform or a customer-service system. Odoo remains strictly read-only. All external sources are read-only in V7. Local writes for authorized configuration, ingest, mapping, audit, tasks, approvals, reports, knowledge and decision records are allowed through existing guarded mechanisms.

V7 is a vertical expansion of the existing product. Preserve all V2–V6 capabilities and data contracts. Reuse existing financial, tax, strategic, AI, workforce, workflow, data quality, simulation, reporting, notification and security foundations. Do not create parallel engines, duplicate employees, duplicate financial truths or competing navigation systems.

The system should answer not only “what happened?”, but also “why might it have happened?”, “what is the impact?”, “what options do we have?”, “who should investigate?”, “what actually happened after the decision?”, and “how trustworthy is the evidence?”. Missing information must remain explicitly missing.

### 0.1 Arabic owner summary | ملخص المالك

- الاسم: مركز التكاملات والذكاء التشغيلي المؤسسي، ضمن Premier Dash V7، في قسم رئيسي واحد.
- تم اعتماد الخيار الثالث في القرارات D01–D10، واعتماد جميع الإضافات الثماني في D11.
- الهدف: توحيد مصادر البيانات وتحليل التسويق والتجارة والمدفوعات والسيولة والتوريد والشركات التقنية والكفاءة التشغيلية، وإتاحة الأدوات للموظفين الأذكياء الحاليين.
- استقلالية داخلية حتى L3 فقط: تحليل وتحقيق ومحاكاة وتقارير وتنسيق ومهام داخلية ومتابعة. التنفيذ الخارجي L4 غير متاح حتى مع اعتماد توصية.
- لا دردشة أو تذاكر خدمة عملاء أو CRM تشغيلي أو ERP بديل أو تعديل Odoo أو تحويلات أو تشغيل إعلانات أو نشر أكواد.
- لا تكرار للمحركات أو الموظفين، ولا خلط لبيانات الشركات أو الحسابات أو المصادر. لا احتساب مزدوج للإيرادات والتكاليف والتوفير.
- جميع التكاملات تخضع للتحقق من واجهات القراءة الرسمية والصلاحيات والتكاليف؛ لا يُعتبر التكامل حياً دون دليل من حساب حقيقي مصرح به.
- لا يبدأ تنفيذ V7 قبل التحقق من اكتمال V5 وV6 وموافقة المالك على بدء التنفيذ. لا نشر إنتاجي ولا دمج إلى main ولا إنفاق خارجي دون إذن منفصل.

## 1. Owner decision register (binding)

| ID | Approved decision | Scope owner |
|---|---|---|
| D01 | Hybrid Intelligent Integration Engine | Integration Center |
| D02 | Intelligent Enterprise Data Fabric | Universal Data Intelligence |
| D03 | Autonomous Predictive Marketing Intelligence | Marketing Intelligence |
| D04 | Autonomous Predictive Commerce Intelligence | Commerce Intelligence |
| D05 | Autonomous Predictive Treasury Intelligence | Payment & Treasury Intelligence |
| D06 | Autonomous Predictive Supply Chain Intelligence | Supply Chain & Logistics |
| D07 | Autonomous Predictive Technology & SaaS Intelligence | SaaS & Technology |
| D08 | Autonomous Continuous Operational Excellence | Operational Excellence |
| D09 | Intelligent Executive Command & Control Tower | Enterprise Control Tower |
| D10 | Autonomous Multi-Agent Enterprise Management | Existing V6 AI Workforce, extended |
| D11 | All eight supplementary capabilities | Embedded across D01–D10 |

D03–D10 contain 141 explicitly enumerated capability items in total; D01, D02 and D11 add their own requirements. These are capability requirements, NOT an instruction to build 141 separate services, agents, databases or menu items. Maintain a traceability register at requirement level. Any material change to scope or permission boundaries requires owner approval; implementation choices that satisfy the scope may be made by the engineering lead and documented.

## 2. Non-negotiable rules and release prerequisites

### 2.1 Authorization gates

- G0: Read-only preflight is allowed when explicitly asked. Verify repository identity, access, clean working tree, branch protection, current main SHA, relevant open PRs and authoritative V2–V6 specs and reports. Do not assume earlier reported status is current.
- G1: V5 and V6 must be completed and pass their applicable owner acceptance/release gates, including migration compatibility, authorization isolation, core regression and known defects that could compromise V7. Record exact evidence and SHA. A passing synthetic test is not live verification.
- G2: Obtain explicit owner authorization to begin V7 implementation. Sending this master, approving a planning decision, or completing a preflight is not itself deployment/merge/spending approval.
- If G1 or G2 is missing, report `BLOCKED — V7 implementation not authorized/ready`; provide a gap assessment and stop before modifying code for V7. Do not silently implement V5/V6 as part of V7 or bypass their gates.
- Once authorized, use a dedicated V7 branch from the owner-approved baseline and keep a draft PR. Push sanitized checkpoints only to authorized repository/branch. No merge to main, production deploy, destructive data changes or paid external calls without separate approval. Do not use force push, rewrite shared history, reset mirrors or overwrite unrelated changes.
- No new real account connection, credential use, public posting, external mutation or purchase without the appropriate separately granted authorization. A connector name in this master is not a credential, API entitlement or spending authorization.

### 2.2 Immutable product boundaries

1. Odoo and all external sources are read-only. No create/update/delete of orders, prices, inventory, invoices, ledger entries, payments, ads, cloud resources, issues, source code or any other external business records. A documented read/query POST may be used only when its semantics are proven read-only; HTTP method alone is insufficient.
2. No customer-service chat, inbox, tickets, replies, mass messaging, operational CRM lead/pipeline, marketing campaign execution or customer communication. Customer analytics only; no message-body ingestion needed for this scope.
3. No external L4 action tools, disabled-by-UI-only write endpoints, dormant write credentials, or general-purpose arbitrary HTTP tools available to agents. Future execution capability is not part of this release.
4. No production deployment, actual payment, financial transfer, external investment, purchase, tax filing, customs submission, shipping booking, app publishing, code change in another repository, or automated recall execution.
5. No data mixing between companies, tenants, brands or connections unless explicit authorized mapping and scope permits a defined join. Group reports are derived, permission-controlled and never a backdoor to source data.
6. Exact decimal monetary math; explicit currency, FX source/date, tax basis, time zone and period. Unknown is not zero, estimated is not verified, attributed revenue is not necessarily recognized revenue, and a recommendation is not a realized outcome.
7. No scraping behind authentication, access-control bypass, credential sharing, unapproved network routes, fictitious APIs, fabricated competitor metrics or invented compliance conclusions.
8. Public source-code repository does not authorize public exposure of business data. No secrets, tokens, raw real data, customer PII, private contracts, account identifiers or private URLs in commits, CI artifacts, PRs or public reports. Use synthetic fixtures and sanitized reports.
9. All access and tool operations require server-side scope enforcement, independent of UI visibility. Read-only does not mean unrestricted read access.
10. Do not fabricate successful execution. Label mock, fixture, sandbox, live and independently verified evidence separately.

### 2.3 Existing system preservation / reuse map

| Existing area | V7 responsibility | Required verification |
|---|---|---|
| V2/V2.1 financial analytics, AI Core | Extend data inputs and governed tools | Actual metric registry, financial basis, model abstraction |
| V3 adaptive multi-company/Odoo, forecasts, ABC, Smart Reorder, What-if, Data Quality, dashboards | Extend coverage to additional sources, reuse calculation and visualization engines | Existing service contracts, entitlement, cache/sync behavior |
| V4 Legal & Compliance Center | Supply approved tax/customs/legal rules, contracts, compliance evidence and scoped approvals | Exact legal rule lifecycle, evidence and audit semantics |
| V5 Strategic Intelligence, public research, competitive intelligence, Autopilot, portfolio and executive board | Reuse strategic context and opportunity/guardian/decision services; distinguish public market intelligence from private authorized marketing data | V5 delivered registry, APIs, approval/memory boundaries |
| V6 AI Workforce, virtual office, role tools, task orchestration and memory | Extend existing employee tools and scopes; no new office or cloned roles | V6 actual employee registry, roles, policies, cost controls and scheduling |
| Shared security, notifications, reporting, audit, workflows, search, FX and integrations | Extend, never fork | Actual implementation, schemas, migrations, tests and compatibility |

Do not assume the implementation uses a particular class name or database schema. Inspect existing code and authoritative masters first. Use Laravel/PostgreSQL/Vue/Flutter architecture as applicable to the verified baseline; follow existing conventions rather than introducing a new framework without justification. If a supposedly existing capability is absent, document the gap and implement only the minimum shared foundation within authorized scope, or block if it is an unmet prior-version gate.

## 3. Product architecture and navigation

### 3.1 One top-level center

The top-level navigation entry is `Enterprise Connectivity & Operational Intelligence` (Arabic: `التكاملات والذكاء التشغيلي المؤسسي`). Internal navigation should expose:

1. Enterprise Control Tower (landing overview, D09)
2. Enterprise Integration Center (D01)
3. Universal Data Intelligence / Data Trust (D02)
4. Marketing Intelligence (D03)
5. Commerce Intelligence (D04)
6. Payment & Treasury Intelligence (D05)
7. Supply Chain & Logistics Intelligence (D06)
8. SaaS & Technology Intelligence (D07)
9. Operational Excellence (D08)

D10 extends the existing AI Workforce Center and virtual office; link to existing screens with proper scope. D11 is distributed among the nine areas, not eight more top-level entries. V7 settings, integration health, permissions, quality issues, reports and decision details should be discoverable through internal navigation and shared system settings when appropriate.

### 3.2 Logical data flow

```mermaid
flowchart TB
    S[Authorized external read sources] --> I[Hybrid integration adapters and ingest]
    I --> R[Scoped raw evidence and normalized events]
    R --> F[Data Fabric: identity, authority, reconciliation, trust]
    F --> M[Shared metric registry and domain intelligence]
    M --> E[Existing Autopilot and V6 workforce tools]
    M --> T[Enterprise Control Tower]
    E --> T
    T --> H[Authorized human decision]
    H --> O[Internal outcome monitoring; external execution by humans]
    O --> F
```

Cross-cutting controls: authentication, company/source/brand scope, credentials vault, approval policy, cost controls, provenance, privacy, audit, queues, observability, retention, accessibility and performance. No direct path from workforce tools to external mutation.

### 3.3 Adaptive business profiles and scope

Support product commerce, marketplace, distribution/import, SaaS/subscription, technology services, logistics/services and mixed businesses. A company can have multiple business lines, brands, projects, stores, warehouses, countries, accounting connections and accounts on the same platform. Profiles determine applicable metrics and screens, not permissions. For a company without Odoo, support non-accounting operational metrics using sufficient alternative sources; mark accounting, tax and compliance metrics unavailable unless independently justified under existing policy. Never infer recognized financial statements from incomplete commerce feeds.

Provide company and connection selectors, all-authorized-company view, brand/project/channel filters where applicable, date range and comparison, currency display and tax-basis metadata. Group management aggregation and statutory/accounting consolidation remain distinct; reuse V4 consolidation/FX/elimination rules. Intercompany balances or cash are not freely transferable just because a group total is displayed.

### 3.4 Shared contracts (logical, map to actual code)

- `SourceScope`: tenant/group, legal company, brand/project/account/store and connection, dataset, data region where required.
- `SourceRecord`: source-native key, source timestamp, ingestion timestamp, revision, payload hash, scope, schema/adapter version and evidence pointer.
- `CanonicalEntity` and `EntityLink`: scoped identity, source keys, confidence, match method, evidence, human decision, validity and version.
- `MetricResult`: metric ID/version, decimal value or null, currency/unit, period, tax basis, filters, authority, freshness, coverage, completeness, confidence/limitations and provenance reference.
- `ReconciliationCase`: expected vs observed values, currency, links, tolerances, timing, statuses, discrepancy reason, evidence and resolution history.
- `EnterpriseEvent`: immutable event ID, scope, type/version, timestamps, origin, correlation key, severity, evidence and dedup key.
- `Finding/Recommendation/Decision/Outcome`: shared existing records extended with domain, evidence, uncertainty, assignee, approval status, execution evidence, expected vs observed impact, and no duplicated realized savings.
- `Forecast/Scenario`: baseline/version, assumptions, model/version, input coverage, evaluation, intervals/limitations, horizon, outcome tracking and reproducibility.

Prefer shared typed contracts and existing records; avoid one database per named capability. Use explicit schema migrations, tenant-aware foreign keys/unique constraints where practical, and API versioning. Keep raw evidence, normalized operational records and calculated analytics conceptually separate. Do not expose raw payloads unnecessarily.

## 4. D01 — Hybrid Intelligent Integration Engine

Build a shared connector framework with managed adapters, a governed universal integration builder and an AI-assisted configuration workflow. Do not treat “universal” as unrestricted HTTP access.

| Requirement | Capability and acceptance intent |
|---|---|
| D01.01 | Connector registry and capability manifest: provider, supported datasets, API version, authentication, read scopes, pagination, limits, incremental strategy, supported history, known gaps and adapter status. |
| D01.02 | Managed adapters for prioritized sources, with provider-specific semantics behind common contracts; reuse existing Odoo connection machinery and read-only guards. |
| D01.03 | Multiple accounts per provider and company; explicit legal entity, brand/store/project and source ownership mapping. No automatic cross-company account assignment. |
| D01.04 | Universal integration builder: configurable approved read endpoints, auth templates, pagination, field mapping, transforms, schedules, incremental cursors and preview. No arbitrary code or shell execution. |
| D01.05 | AI-assisted API documentation reader: use authorized public documentation, produce versioned manifest/mapping proposals with sources, identify unsupported fields and required scopes; human approves endpoint/auth activation. Never generate or expose real credentials. |
| D01.06 | CSV/XLSX and other supported domain-specific file imports with schema preview, explicit scope, validation, duplicate detection, import history and quarantine; no macro/formula execution. |
| D01.07 | Guided connection onboarding: draft → validated → authorized → sandbox/live test → active; status reflects actual evidence, not a successful login alone. |
| D01.08 | Credential lifecycle and least privilege: OAuth where supported, encrypted tokens, scoped secret references, refresh/expiry/revocation handling, account reauthorization and audit. Secrets are server-side only. |
| D01.09 | Full, incremental, backfill and reconciliation modes; checkpoints and resumability; no destructive synchronization by default; preserve source revisions and tombstones. |
| D01.10 | Rate limits, bounded retry with jitter, circuit breakers, pagination safeguards, per-source quotas, timeout and dead-letter handling; no silent partial success. |
| D01.11 | Signed inbound webhook intake where available, event idempotency and replay protection; fallback to polling. Read-only source access; no automatic external subscription creation without owner authorization. |
| D01.12 | Schema/version drift and compatibility testing; flag breaking changes, quarantine uncertain mappings, allow safe adapter rollback and reprocessing. |
| D01.13 | Data freshness, sync lag, dataset coverage, row counts, cursor health, last attempted/last successful sync, health states and traceable errors. |
| D01.14 | Connection lifecycle operations: pause, resume, reauthorize, disconnect, rotate credentials, inspect history; preserve historical records per retention policy and remove future access immediately. |
| D01.15 | Integration sandbox and fixture runner, dry-run mapping, diff/preview, redacted diagnostics, regression contracts and source-specific verification. |
| D01.16 | Custom API support for owner-operated projects via approved contracts and versioning; schema docs and samples never establish live access by themselves. |

### 4.1 Proposed connector catalog (target coverage, not live claims)

The catalog below preserves the requested target sources. Prioritize a small representative vertical slice and then expand through adapter batches. Validate current official documentation, API availability, account entitlement, jurisdictional restrictions, required read scopes, data retention and costs before implementing or activating each provider. If a provider lacks a safe read-only API, provide a documented authorized file/import path, not a fake connector. No external service access is implied by listing a provider.

| Domain | Target sources |
|---|---|
| Accounting / ERP | Existing Odoo multi-account and multi-version support; authorized custom accounting feeds subject to metric/legal policy |
| Commerce | Zid, Shopify, WooCommerce, Salla, Magento, BigCommerce, Amazon, Noon, Trendyol, custom stores and APIs |
| Marketing | Meta Ads, Google Ads, Snapchat Ads, TikTok Ads, GA4, Search Console, Microsoft Ads, Apple Ads, Amazon Ads, affiliate and email analytics (aggregate/read-only), custom marketing feeds |
| Banking / payments | Mercury, Relay, Payoneer, Wise, Mashreq, Wio, local banks, MyFatoorah, Tabby, Tamara, Stripe, PayPal, marketplace settlement reports and COD feeds |
| Banking file fallback | CSV, XLSX, OFX, MT940, ISO 20022 statements where supported; identify versions and validate parser semantics |
| Supply / logistics | Odoo Inventory, M5AZN, LogesTechs, Torod, DHL, FedEx, Aramex, UPS, SMSA, Amazon FBA, Noon Fulfillment, Delivery Syria, warehouse systems, supplier portals, custom logistics API |
| Technology | GitHub, GitLab, AWS, Cloudflare, Hetzner, DigitalOcean, Google Cloud, Azure, OpenAI, Anthropic, LiteLLM, Google Play, App Store Connect, Sentry, Grafana, Stripe, Uptime Kuma, authorized custom telemetry |
| Owner projects | Lynomia, Store Syria, Delivery Syria and other owner-defined systems through approved APIs or files; no assumption that current endpoints or schemas exist |

Proposed rollout order (engineering recommendation, not an owner-imposed connector ranking): preserve existing Odoo; implement contract fixtures and files; verify commerce/marketing/payment reference vertical slice (e.g. Zid, WooCommerce or Shopify, Meta Ads, MyFatoorah); then other commerce/marketing sources, treasury/logistics, technology and remaining eligible adapters. Prioritize actual data access and business need; all listed targets remain tracked even if externally blocked. Do not mark catalog-only or placeholder adapters implemented.

### 4.2 Adapter contract and safety

Every adapter must declare source identity, dataset capability, semantic read operations, source auth scope, fetch pagination/cursors, time zones, currency, amount/tax basis, schema version, retries, expected output types, canonical mappings, dedup strategy and health/error semantics. A connector may be `catalogued`, `blocked_external`, `implemented`, `fixture_tested`, `sandbox_verified`, `live_verified`, `degraded` or `retired`; these are separate from connection health. Report the evidence behind each label. A live credential is never required for fixture tests.

Restrict endpoint destinations to approved provider hosts and exact capabilities; validate redirects, DNS/IP, private network ranges and credential forwarding. Public documentation/research workers cannot share private-network access or connector credentials. Existing explicitly approved private Odoo policy, if present, remains segregated and default-deny. Reject unexpected 3xx, HTML/login responses, success envelopes with errors, invalid response shapes and ambiguous auth results. Never repeat the prior false-health failure caused by treating redirects as valid data. Enforce no external write endpoints even for an adapter with an overprivileged token; prefer read-only token and reject broad access where least privilege cannot be established. Any exceptional authorization requires owner/security review and must not enable external writes.

## 5. D02 — Intelligent Enterprise Data Fabric

The data fabric unifies meaning, not ownership. Preserve source records and evidence; derived canonical records do not rewrite external systems. Make it possible to explain every material figure and prevent duplicate counting.

| Requirement | Capability and acceptance intent |
|---|---|
| D02.01 | Canonical models for products/variants, customers (minimized), orders/lines, invoices, payments/refunds, settlements, inventory/batches, shipments, campaigns, subscriptions, service usage, expenses and events. Extend existing models instead of unnecessary duplication. |
| D02.02 | Entity Resolution using deterministic keys (external references, verified SKU/GTIN mapping, order IDs, transaction IDs) within scope; probabilistic matches are proposed with evidence, confidence and versioned rules. |
| D02.03 | Smart Deduplication at source record, event and business fact levels; repeated snapshots, mirrored ERP records and retries cannot multiply sales, costs or tasks. |
| D02.04 | Source Authority per fact/metric/company and time period, versioned and human-approved; preserve alternative observed values and reasons for preference. |
| D02.05 | Data Reconciliation across order, invoice, payment, refund, settlement, bank and shipment; support many-to-many, partial, split, aggregated, chargeback, FX and timing differences. |
| D02.06 | Data Lineage from aggregate to metric inputs and scoped evidence, with source time, ingest time, mapping and metric versions. |
| D02.07 | Conflict Detection: unresolved contradictory facts are flagged, not silently overwritten; material conflicts limit affected metrics. |
| D02.08 | Data Quality Score by dataset and company with explicit denominator, completeness, validity, freshness, uniqueness, consistency, known limitations and no artificial precision. |
| D02.09 | Historical Intelligence: versioned mappings, revisions and snapshots; correction/backfill retains audit trail and reproducible historical calculations. |
| D02.10 | Intelligent Mapping: AI proposals and preview; no unreviewed high-impact financial or identity mappings; validated deterministic transforms after approval. |
| D02.11 | Unified Identity, Product 360, Customer 360, Order 360, Payment 360 and Financial/Marketing Intelligence; scope-aware views, no customer communications. |
| D02.12 | Data Governance: purpose-limited access, data ownership, retention, PII minimization, export controls, correction and revocation policy. |
| D02.13 | Real-time or near-real-time updates only where provider and approved quotas support them; display actual lag and coverage. |
| D02.14 | Match review workflow: accept/reject/split/merge local identity links, explain evidence, reversible correction and affected metric recomputation. No external entity changes. |
| D02.15 | Common metric registry and source coverage contract for all consumers, including AI, APIs, reports, dashboards and exports. |
| D02.16 | Extend Data Trust and event/recovery capabilities per D11; safe replay, lineage and cross-source quality monitoring. |

### 5.1 Financial meaning and source authority

Set per-company approved source authority for a specific fact, not “one source wins everything”. Example: the commerce source owns operational order status, Odoo owns posted accounting facts when configured and verified, the payment gateway owns capture/processor fee/settlement status, the bank owns observed bank movement and the carrier owns delivery status. Preserve differences between order gross/net, recognized revenue, capture, expected payout and observed cash. A bank receipt is not another sale. Ad platform conversions are attributed signals, not additional transactions.

Support order IDs and invoice reference mapping, partial invoice/payment/refund, one-to-many shipments, multi-currency settlements and platform settlement batches. Use decimal quantization and documented tolerances; do not accept a matching amount alone as conclusive proof. Classify timing difference vs actual discrepancy vs insufficient evidence. Manual reconciliation decisions require scoped authority, reason and audit. Corrections affect local analytics only.

Preserve prior invoice commercial-line classification rules. COGS debit/credit or technical ledger rows must not inflate quantities; unclassified historical invoice lines cannot be treated as proven commercial product quantities. Do not divide numbers by a guessed factor. Do not reset Odoo mirrors to fix classification. Maintain existing accounting basis and verify its implementation.

### 5.2 Required illustrative acceptance fixtures

- An order, posted invoice, payment and ad attribution each show SAR 300. Correct operational order amount is SAR 300, not SAR 1,200. Recognized revenue is separately determined from posted accounting evidence and tax basis.
- Product cost SAR 80, shipping SAR 20, payment fee SAR 6, allocated marketing SAR 45 and net sales SAR 300, all on compatible basis with no other costs: contribution estimate SAR 149 / 49.666…%. If ad allocation is not evidenced, label estimated or unavailable; do not claim audited order profit.
- Processor captures SAR 300, deducts SAR 6, expected payout SAR 294. If no bank record exists, settlement remains expected/unverified; a bank receipt with correct linkage verifies it. Aggregated settlements require item-level linkage or documented uncertainty.
- Same SKU in two companies does not authorize a cross-company match. Same customer email in two companies does not create a global identity. Same order ID on two stores is not the same order without authorized mapping.
- A schema change removes a field: affected metrics become degraded/unavailable, with source diagnostics; never silently zero-fill.

## 6. D03 — Autonomous Predictive Marketing Intelligence

Provide read-only authenticated advertising and analytics intelligence, distinct from V5 public competitor research. Combine actual store outcomes and cost evidence with platform-reported attribution without fabricating a single cross-channel truth.

| Requirement | Approved capability and acceptance intent |
|---|---|
| D03.01 | Campaign Intelligence — campaign/ad set/ad dimensions, performance history, actual provider semantics, comparable periods and account currency. |
| D03.02 | Creative Intelligence — authorized creative metadata/assets and performance by format, theme and variant; distinguish correlations from creative causal effect. |
| D03.03 | Budget Intelligence — allocation, pacing, spend vs plan and scenario recommendations with constraints and uncertainty. |
| D03.04 | Budget Disruption Monitor — detect sharp/repeated budget changes and performance shifts; compare timing, learning/status signals where available, seasonality, promotions, stock and audience changes; never assume causality or fixed recovery time. |
| D03.05 | Attribution Intelligence — platform-reported attribution by window and model, overlap warnings, dedup observed first-party orders when lawful and evidenced; no unprovable cross-device identity or incremental attribution. |
| D03.06 | Predictive Marketing — forecasts of spend, CAC, sales and ROAS with evaluation, uncertainty and minimum evidence. |
| D03.07 | Marketing Profitability — contribution using consistent net sales, COGS, discounts, returns, shipping, payment/marketplace fees and allocated ad cost, avoiding double allocation. |
| D03.08 | Audience Intelligence — authorized audience aggregates, new/repeat customer segments, geography and cohort; privacy/consent limits, no sensitive inferred targeting. |
| D03.09 | Ad Fatigue Detection — trend in frequency, CTR, conversion/CAC and other available signals; distinguish fatigue from seasonality or supply changes. |
| D03.10 | Funnel Intelligence — acquisition, visits, cart, checkout, purchase and drop-off where event coverage supports comparison; dedup events and align windows. |
| D03.11 | Marketing Experiment Center — hypotheses, exposure dates, controls, metrics, results and limits; observational comparisons not mislabeled as randomized experiments. |
| D03.12 | Scaling Advisor — recommend constrained allocation/expansion, compare marginal expected return, saturation and risk; human executes externally. |
| D03.13 | Marketing Decision Memory — record hypothesis, decision, evidence, assumptions, outcome and review using existing decision/memory infrastructure. |
| D03.14 | Seasonality Intelligence — Ramadan, holidays, local seasonality, promotions and calendar effects using relevant location and historical evidence. |
| D03.15 | Marketing Guardian — monitor anomalies, waste, opportunities and risk; create scoped internal findings/tasks through shared Autopilot, suppress duplicates. |

### 6.1 Marketing metrics, scenarios and acceptance

Maintain distinct definitions for spend, impressions, clicks, reach/frequency where available, CTR, CPC, CPM, attributed purchases/revenue, platform ROAS, actual store revenue, MER (total eligible sales / total eligible marketing spend, explicit basis), blended CAC (eligible acquisition spend divided by eligible newly acquired customers), channel CAC where evidence supports it, LTV with cohort/horizon, payback, contribution and incremental lift only with adequate experiment evidence. Do not average ROAS across accounts; aggregate valid numerators/denominators. Do not sum platform-attributed sales into total company sales. Handle zero denominators as undefined, not zero or infinity displayed as a valid result.

Marketing Budget Simulator must support what-if allocation by company, account, channel, campaign and period; optimistic/base/conservative scenarios; nonconstant response and saturation where evidence supports it; clearly label simple fixed-ROAS scenarios as assumptions. Example illustrative inputs: SAR 50,000 budget, assumed ROAS 4, contribution margin before ads 45% → sales SAR 200,000, contribution after ads SAR 40,000, break-even ROAS 2.222…x. Not a forecast of an actual account. Use existing What-if service and exact financial formulas; no campaign activation, budget changes or paid experiment execution.

Acceptance: two platforms may both claim the same order. Report both attribution claims separately, never as two actual sales; identify known or unknown overlap. Compare a 50k→25k budget cut and subsequent oscillations only with appropriate baseline, periods and confounders; no promise of causation or recovery duration. Support evidence drilldown from recommendations and human execution outcome monitoring.

## 7. D04 — Autonomous Predictive Commerce Intelligence

Provide a unified commerce analytics view across stores and marketplaces, connected to finance, marketing, payments and supply chain. Commercial customer intelligence remains analytical, not CRM operations.

| Requirement | Approved capability and acceptance intent |
|---|---|
| D04.01 | Store Intelligence — sales, growth, order status, net revenue, returns and margin by store. |
| D04.02 | Marketplace Intelligence — seller performance, order/settlement coverage and platform-specific differences. |
| D04.03 | Channel Profitability — compare contribution by channel on compatible cost, currency, period and tax basis. |
| D04.04 | Unified Product Intelligence — scoped product/variant identity, SKU/GTIN mapping and performance across authorized channels. |
| D04.05 | Order Profitability — item/order contribution with allocation evidence, partial returns and completeness. |
| D04.06 | Pricing Intelligence — monitor observed prices, floors/constraints and margins; recommend only, no price updates. |
| D04.07 | Promotion Intelligence — coupon, discount, bundle and promotion economics; separate discounts already deducted from net sales. |
| D04.08 | Returns & Cancellation Intelligence — reasons, stages, refund amount, restocking, freight and loss where known. |
| D04.09 | Customer Commercial Intelligence — cohorts, repeat purchases, RFM, retention and value using minimized scoped identities; no communication or lead pipeline. |
| D04.10 | Basket Intelligence — average basket, product affinity and cross-sell opportunities; use eligible orders and support counts. |
| D04.11 | Catalogue Intelligence — missing products, inconsistent variants, data, prices and assortment; no product publishing. |
| D04.12 | Marketplace Fee Intelligence — commissions, fulfillment/storage/platform fees, fee changes and settlement evidence. |
| D04.13 | Commerce Forecasting — demand, sales and contribution scenarios using existing demand/forecast models. |
| D04.14 | Channel Expansion Intelligence — recommend products/channels/markets with V5 opportunity lifecycle and feasibility checks. |
| D04.15 | Commercial Scenario Simulator — change price, discounts, costs, commissions, return rate and marketing assumptions; model demand uncertainty. |
| D04.16 | Commerce Guardian — detect degradation, margin erosion, anomalies and opportunities; shared alerts/tasks. |

### 7.1 Intelligent Commercial Audit (approved D04 extension)

Flag products sold below documented variable cost, loss-making promotions, unexplained cross-store prices/currency inconsistencies, commission changes, order/invoice/payment differences, expensive acquisition, stock discrepancies, abnormal returns and high-sales/low-margin products. Distinguish legitimate channel-specific price and tax differences from errors. Route financial findings to the existing auditor/CFO and commercial findings to authorized role(s). No external inventory or price mutations.

Commercial profitability uses net sales minus eligible attributable costs; separate contribution from gross profit and operating profit. Show allocation rules and missing cost coverage. Reuse existing ABC, Smart Reorder, demand forecasting, financial metrics and What-if. Example SAR 120 sales, SAR 40 product, 15% fee (SAR 18), SAR 12 shipping, SAR 15 ads → contribution SAR 35, 29.166…%; break-even price under those fixed assumptions = SAR 67 / 0.85 = SAR 78.8235…; no guarantee of demand at that price. Support tax-inclusive vs exclusive prices and fixed/variable fee structures. Do not apply one commission formula to providers with different actual contracts.

## 8. D05 — Autonomous Predictive Treasury Intelligence

Extend financial intelligence with observed bank balances and movements, payment gateways, merchant settlement and COD data. Do not create a parallel accounting ledger. Keep accounting recognition, restricted funds, cash availability and expected cash separate.

| Requirement | Approved capability and acceptance intent |
|---|---|
| D05.01 | Bank Account Intelligence — balances and movements by account/currency/company with source timestamp, statement coverage and pending vs booked state. |
| D05.02 | Payment Gateway Intelligence — capture, authorization, failure, refund, dispute, fees and provider-specific payment statuses. |
| D05.03 | Intelligent Financial Reconciliation — order/invoice/payment/settlement/bank matching with timing and tolerance controls. |
| D05.04 | Settlement Intelligence — expected vs actual payout, delays, withheld funds, reserves and settlement aging. |
| D05.05 | Group Treasury Intelligence — authorized cash view by legal company, currency, bank and account; distinguish restricted, unavailable and transferable funds. |
| D05.06 | Currency & FX Intelligence — conversion, source/time, bank spreads, transaction vs presentation FX and exposure; reuse existing FX rules. |
| D05.07 | Predictive Cash Intelligence — rolling cash forecasts with collections, obligations and scenarios; reuse Cash Flow Forecast. |
| D05.08 | Working Capital Intelligence — receivables, payables, inventory, cash conversion cycle and limitations when accounting evidence is incomplete. |
| D05.09 | Banking Fee Intelligence — bank, processor and FX fees; avoid counting a fee already included in an accounting or settlement amount twice. |
| D05.10 | Refund & Chargeback Intelligence — lifecycle, aging, fees, outstanding dispute value and recovered amounts. |
| D05.11 | Cash on Delivery Intelligence — delivered COD, remittance schedules, amounts collected vs received and overdue cases. |
| D05.12 | Financial Commitments Monitor — supplier obligations, subscriptions, tax deadlines from V4 and other due dates with evidence. |
| D05.13 | Treasury Scenario Simulator — cash flows, restricted cash, funding and hypothetical intercompany movements subject to legal/accounting rules; recommendation only. |
| D05.14 | Financial Anomaly Detection — duplicate, unexpected fee, unexplained movement, timing gap and outlier cases; anomaly is not proof of fraud. |
| D05.15 | Capital Efficiency Intelligence — utilization and allocation options, working capital and liquidity exposure; no autonomous investment. |
| D05.16 | Treasury Guardian — continuous risk monitoring, escalation and internal tasks under scope and budget. |

### 8.1 Treasury controls and acceptance

- Global treasury reports must preserve original currencies, rate/date/source and legal company identity; separate raw balance, restricted balance, actual usable cash and pending settlements. Group aggregate cash is not automatically available to fund another legal entity. Intercompany transfer scenario is not authorization or execution; require existing legal/tax review where appropriate.
- Support signed statements/imports where available, duplicate import prevention, pending/posting changes and reversals. No storage of full payment card data, CVV, bank login passwords or unauthorized account access. Do not claim formal bank reconciliation unless sufficient bank and accounting evidence exists.
- Cash forecasts include opening balance, scheduled and uncertain collections, operating obligations, supplier payments, debt/tax and restricted funds; expose assumptions, timing and confidence. Example USD 100k opening +45k receipts −35k operations −60k suppliers −15k other = USD 35k ending forecast under stated assumptions.
- Detect payout missing or short, but never mark it settled solely from gateway authorization. Respect batch settlements, reserves and chargebacks. No bank transfer, payment, investment, loan submission or dispute filing tool.

## 9. D06 — Autonomous Predictive Supply Chain Intelligence

Analyze the full product journey from supplier through import, warehouse, channel, delivery, returns and settlement. Extend inventory and procurement analytics; do not implement a warehouse execution system.

| Requirement | Approved capability and acceptance intent |
|---|---|
| D06.01 | Supplier Intelligence — prices, terms, quality, reliability and lead-time trends from authorized evidence. |
| D06.02 | Procurement Intelligence — purchase history, volume tiers, cost changes, terms and savings opportunities. |
| D06.03 | International Shipping Intelligence — air/sea/road costs, milestones, delays and route/vendor performance. |
| D06.04 | Import & Customs Intelligence — customs, clearance and evidence-based requirements via V4; never infer a duty rate or submit declarations. |
| D06.05 | Landed Cost Intelligence — allocated eligible purchase/freight/insurance/duty/clearance cost by SKU or shipment; no double counting. |
| D06.06 | Warehouse Intelligence — stock, utilization, storage costs, handling, capacity and discrepancies. |
| D06.07 | Inventory Distribution Intelligence — recommend stock allocations across authorized warehouses, markets and channels with constraints. |
| D06.08 | Batch & Expiry Intelligence — lot tracking, expiration dates, stock-at-risk and FEFO recommendations where data exists. |
| D06.09 | Last-Mile Delivery Intelligence — cost, speed, SLA, delivery success and failure by geography/service/COD cohort. |
| D06.10 | Fulfillment Intelligence — handling, picking/packing, service costs, capacity and processing times. |
| D06.11 | Reverse Logistics Intelligence — returns, failed delivery, reverse freight, recoverable inventory and associated losses. |
| D06.12 | Lead Time Intelligence — supplier order to receipt/available-to-sell intervals, distributions and variability. |
| D06.13 | Supply Chain Risk Intelligence — concentration, delay, stockout and disruption risks, cross-link to D11 continuity. |
| D06.14 | Predictive Supply Intelligence — demand, lead time and inventory risk predictions; reuse Smart Reorder and Demand Forecasting. |
| D06.15 | Supply Chain Scenario Simulator — compare shipment sizes, methods, terms, currency, allocation and lead-time scenarios. |
| D06.16 | Supplier Performance Score — explainable quality, price, fulfillment and reliability dimensions, sample size and coverage. |
| D06.17 | Product Quality Intelligence — defects, damaged batches, claims and quality evidence; link to V4 product safety/compliance. |
| D06.18 | Supply Chain Guardian — monitor risk, expiry, costs, supply and stock exceptions; scoped internal follow-up. |

### 9.1 Landed cost, batch and delivery requirements

Landed cost must handle mixed shipments, partial receipts, invoice adjustments, Incoterms/contract responsibilities and allocation basis (quantity, value, weight, volume or approved specific allocation). Distinguish recoverable tax, nonrecoverable costs, accounting capitalization and operational estimates using approved policy and V4 evidence. Reconcile to Odoo if available; do not add costs already included in inventory valuation. Example: 1,000 units × USD 4 + USD 800 freight/insurance + USD 300 customs/clearance + USD 250 other eligible costs = USD 5,350 total and USD 5.35 per unit under stated assumptions.

For cosmetics, supplements and other expiry-sensitive goods, support lot, manufacturer batch, location, expiry and available quantity; missing dates are unknown, not long-dated. Use configurable days-to-expiry, sell-through estimates and FEFO analytics. Trace affected lots and downstream sales where authorized for potential recall assessment. Do not recommend selling expired or unsafe items. Recall, destruction and stock transfers remain externally human-executed.

Delivery provider comparison must normalize service type, zone, weight, COD, return rate, period and sample size; distinguish expected SLA from observed time. Analyze total delivered-order economics, not just headline tariff. No supplier PO creation, shipment booking, customs filing, inventory modification or carrier messaging.

## 10. D07 — Autonomous Predictive Technology & SaaS Intelligence

Support subscription and technology businesses, including authorized owner projects such as Lynomia, Store Syria and Delivery Syria. Combine subscription, product usage, software delivery, service health and FinOps evidence, rather than treating every company as a product retailer.

| Requirement | Approved capability and acceptance intent |
|---|---|
| D07.01 | Subscription Intelligence — MRR, ARR, active subscriptions, subscribed customers, ARPA, renewals and recurring-revenue movement; reuse existing definitions. |
| D07.02 | Churn Intelligence — subscriber/revenue churn, cohorts, usage decline and renewal risk; explain model limitations. |
| D07.03 | SaaS Unit Economics — CAC, LTV/cohort contribution, acquisition payback and revenue retention with clear horizons. |
| D07.04 | Package Profitability — revenue, variable and allocated shared cost by plan, project and subscriber when authorized. |
| D07.05 | Infrastructure Intelligence — server, hosting, network, storage and resource usage/cost monitoring. |
| D07.06 | Cloud FinOps Intelligence — allocated/unallocated cloud costs, tags, usage, budgets and potential optimization. |
| D07.07 | API Usage Intelligence — consumption, limits, latency, billing units and costs by approved provider/project. |
| D07.08 | AI Cost Intelligence — model/token/tool consumption and costs; reconcile actual bills vs estimates; reuse AI Core/LiteLLM cost tracking. |
| D07.09 | Service Health Intelligence — measured availability, latency, errors and incident signals, with monitoring coverage and sampling. |
| D07.10 | Mobile App Intelligence — authorized download, active user, retention, rating, crash and release analytics. |
| D07.11 | Software Development Intelligence — repository milestones, PRs, CI, tests, issues, releases and requirements traceability from authorized GitHub/GitLab data. |
| D07.12 | Technology Security Intelligence — authorized security alerts, dependency and exposure indicators; no exploit attempts or unapproved scanning. |
| D07.13 | Product Usage Intelligence — feature adoption, engagement and usage trends with minimized telemetry. |
| D07.14 | SLA Intelligence — documented target vs observed service indicators, downtime, coverage and contractual exceptions. |
| D07.15 | Technology Dependency Intelligence — provider concentration, critical dependencies and disruption exposure. |
| D07.16 | Software License Intelligence — contracts, seats, renewals, usage and costs from authorized sources, reuse V4 license/contract records. |
| D07.17 | Predictive Technology Intelligence — usage, subscription, infrastructure and cost forecasts with evaluation. |
| D07.18 | SaaS Scenario Simulator — plans, prices, subscriber counts, usage and infrastructure cost scenarios. |
| D07.19 | Technology Waste Detection — underutilized resources, idle seats, duplicate services and cost anomalies; recommendation only. |
| D07.20 | Technology Guardian — monitor project, cost, availability, dependency and security risks; scoped internal investigation. |

### 10.1 SaaS and engineering metric rules

Use subscription lifecycle and existing approved definitions; distinguish recurring run rate from recognized revenue, invoice collections, one-time charges, discounts, credits and trials. Annualization does not guarantee future revenue. Clearly define subscriber vs subscription vs active user. Report churn denominators, cohort dates, retention and unknown coverage; do not infer churn from absence of telemetry. Allocate shared costs using approved drivers and disclose unallocated spend. Example: 1,000 subscribers at USD 29 per month, USD 8 variable cost per subscriber and USD 4,000 fixed cost → USD 29,000 revenue, USD 12,000 costs, USD 17,000 modeled operating result before omitted costs/tax; break-even 191 subscribers under stated assumptions.

Software project progress must use a versioned approved plan/requirements/milestones, with evidence per item. Separate committed code, merged code, tests passed, release published and production verified. Commit count, LOC, PR count or green CI alone is not percentage completion. If no approved denominator, show progress unknown; present observed activity instead. Do not read or expose private code beyond explicit read scope, and do not send proprietary code or secrets to external model providers without approved policy. No code edits, issue creation, PR changes, deployments, server modifications, app publication, plan changes or infrastructure purchases by V7.

## 11. D08 — Autonomous Continuous Operational Excellence

Detect enterprise waste, process delays, deviations and operational opportunities. Convert findings to evidence-based improvement plans and track actual outcomes; reuse the existing task, approval, memory and Autopilot stack.

| Requirement | Approved capability and acceptance intent |
|---|---|
| D08.01 | Operational Performance Intelligence — throughput, cycle time, service quality, cost and goals by applicable business process. |
| D08.02 | Enterprise Waste Detection — identify avoidable expense, redundant resources and operational losses from shared domain findings. |
| D08.03 | Business Process Intelligence — process definition, stages, expected and observed time, ownership and outcome. |
| D08.04 | Process Mining — reconstruct actual paths from authorized case IDs, activity timestamps and event logs; handle missing/out-of-order events. |
| D08.05 | Bottleneck Detection — identify delay distributions, queues, rework and constraint candidates with evidence. |
| D08.06 | Cost Efficiency Intelligence — cost per outcome/activity, scale effects and deviations; separate fixed/variable costs. |
| D08.07 | Root Cause Analysis — propose and test causal hypotheses; distinguish evidence, correlation and uncertainty. |
| D08.08 | Productivity Intelligence — process/team/resource throughput and quality indicators; avoid intrusive individual monitoring and unsupported personnel judgments. |
| D08.09 | Operational KPI Management — governed definitions, baselines, targets, owners, applicability and exceptions. |
| D08.10 | SOP Intelligence — link approved versioned procedures, process evidence and conformance; reuse document/knowledge foundation. |
| D08.11 | Recurring Expense Monitor — periodic obligations, renewal dates, duplicates, utilization and review. |
| D08.12 | Operational Duplication Detection — overlapping tools, repeated tasks, duplicated processes and spend; validate before recommending removal. |
| D08.13 | Resource Allocation Intelligence — compare capacity/use and propose internal allocation options subject to permissions and constraints. |
| D08.14 | Internal Benchmarking — compare like-for-like companies/processes with normalized scope, unit, period and activity profile. |
| D08.15 | Predictive Operational Risk — forecast delays, cost overrun or process degradation where evidence supports it. |
| D08.16 | Operational Scenario Simulator — compare changes in costs, capacity, processing time and constraints using shared What-if. |
| D08.17 | Continuous Improvement Engine — discover, investigate, measure, simulate, recommend, approve, assign, monitor, verify, learn. |
| D08.18 | Savings & Value Realization — distinguish estimated, approved, implemented and verified realized impact; net implementation cost, avoid overlap. |
| D08.19 | Operational Decision Memory — preserve approved problems, hypotheses, options, decisions and reviewed outcomes with scoped retrieval. |
| D08.20 | Operational Excellence Guardian — continuously monitor relevant operational indicators, create deduplicated internal findings. |

### 11.1 Operational health and process mining

Define process templates for order-to-cash, procure-to-pay, import-to-stock, fulfillment, close/reconciliation, software delivery and internal approval where available. Each event has case ID, activity, timestamp, source and scope; timestamps are normalized with original time zone retained. Model process variants, wait vs active time, censored cases, rework, conformance and bottlenecks. Never invent absent stages; label partial coverage. Compare measured delays with agreed targets, not arbitrary thresholds.

Operational Health Score is business-profile-specific, with configurable approved metric weights, threshold direction, freshness, coverage, confidence and explanatory drilldowns. Nonapplicable metrics are excluded according to policy; missing applicable metrics degrade confidence and may make overall score unavailable rather than artificially improving it. Do not rank dissimilar businesses or infer employee performance from surveillance signals.

Savings ledger: one improvement/finding identity across marketing, logistics, FinOps and operations; estimate range, baseline, counterfactual/limitations, execution evidence, implementation cost, measurement window and reviewer. Only verified outcomes count as realized savings, and overlapping findings cannot be added twice. Store negative outcomes and failed interventions. External execution remains human.

## 12. D09 — Intelligent Executive Command & Control Tower

One executive entry point aggregates scoped results across V2–V7; it must not replace legal, strategic or workforce-specific centers. Provide drilldown to original evidence and existing screens.

| Requirement | Approved capability and acceptance intent |
|---|---|
| D09.01 | Global Enterprise Overview — finance, commerce, marketing, treasury, supply, technology, operations and prior-version summaries. |
| D09.02 | Multi-Company Command Center — company selection, authorized group views, business profiles and proper aggregation. |
| D09.03 | Enterprise Health Score — financial, legal, strategic, marketing, commercial, operational and technology dimensions with applicability/coverage. |
| D09.04 | Integration Control Tower — provider/account/dataset health, lag, coverage, auth expiry and errors. |
| D09.05 | Unified Alert Center — deduplicate cross-engine findings, retain individual evidence, severity, assignee and unresolved status. |
| D09.06 | Intelligent Priority Engine — impact, urgency, legal risk, evidence confidence, effort and related issues; explain ranking and escalation. |
| D09.07 | Executive KPI Center — owner-approved goals, metric versions, trends, thresholds and drilldown. |
| D09.08 | AI Executive Coordination — existing V6 workforce status, task handoff and existing decision board links. |
| D09.09 | Enterprise Risk Overview — cross-domain risks, severity, exposure, evidence and mitigation status. |
| D09.10 | Enterprise Opportunity Overview — growth, savings, expansion and improvement opportunities; use existing V5 lifecycle. |
| D09.11 | Predictive Enterprise Intelligence — compose shared forecasts, ranges and limitations without double counting or false precision. |
| D09.12 | Executive Decision Queue — approvals/rejections/delegation via existing ApprovalGate; no external execution attached to approval. |
| D09.13 | Decision Outcome Monitor — compare expected and observed results with review and causal limitations. |
| D09.14 | Enterprise Benchmarking — authorized normalized comparisons; no misleading rank across incompatible businesses. |
| D09.15 | Group Scenario Center — coordinated finance, marketing, commerce, supply and technology scenario assumptions and impacts. |
| D09.16 | Executive Reporting Center — daily/weekly/monthly, configurable schedules, authorized export, existing report infrastructure. |
| D09.17 | Adaptive Executive Dashboard — business-type-specific widgets, personal layout and filters using existing Dashboard Builder. |
| D09.18 | Enterprise Guardian — aggregate domain guardian signals, correlation and escalation, not a second independent Autopilot. |

### 12.1 Executive experience and score policy

The owner must see what matters today: material issues requiring action, opportunities, status of authorized integrations, pending decisions, financial/operational context and what employees are investigating. Support severity filters, status, snooze/dismiss with reason, related incidents and safe deep links. Suppress duplicate alerts, not unresolved critical findings. Show current/stale data status and coverage; any sensitive widget or report requires the same API scope as its underlying data.

Seven enterprise health dimensions: Financial, Legal, Strategic, Marketing, Commercial, Operational, Technology. Use approved profile/weights and existing component scores; avoid counting one issue across dimensions as if independent without disclosure. A legal health indicator is not a certification; missing evidence cannot become compliance. For group metrics, aggregate only compatible facts and expose eliminations, FX and scope. If incomplete, label partial and report coverage; never portray group bank balances as freely transferable cash.

Decision performance must distinguish proposal, approval, human execution, observed outcome and verified impact. Report negative results and open/pending outcomes, not just successful recommendations. Support executive report scheduling through existing facilities; do not send external messages or public reports containing private data.

## 13. D10 — Autonomous Multi-Agent Enterprise Management

Extend the existing V6 employee registry, virtual office, scheduling, tools, approval, audit, budgets and memory. No duplicate employee identities or parallel office. Map capabilities to actual approved V6 role IDs rather than creating roles solely from illustrative titles in this document.

| Requirement | Approved capability and acceptance intent |
|---|---|
| D10.01 | Autonomous Work Orchestration — existing scheduler coordinates scoped priorities and available budgets. |
| D10.02 | Cross-Department Collaboration — share only authorized findings/evidence, not raw unrestricted cross-company data. |
| D10.03 | Autonomous Task Discovery — domain guardians create useful internal work without owner prompting. |
| D10.04 | Continuous Work Scheduling — configurable cadence, event-driven follow-up, quiet/maintenance windows and backpressure. |
| D10.05 | Autonomous Investigation — read-only tools, source evidence, hypothesis testing and uncertainty. |
| D10.06 | Multi-Agent Delegation — typed tasks, scoped capabilities, deadlines, handoff evidence and no privilege amplification. |
| D10.07 | Independent Decision Review — separate authorized reviewer, especially for material financial/legal/security decisions; record disagreement. |
| D10.08 | Enterprise Simulation — shared What-if and scenario tools; exact calculations outside unconstrained LLM text generation. |
| D10.09 | Intelligent Approval Routing — existing approval policies, authorized human approver and separation of duties. |
| D10.10 | Continuous Outcome Monitoring — track approved human-executed changes and observed results; do not equate approval with execution. |
| D10.11 | Organizational Learning — scoped reviewed memory, policy version and reusable lessons; no unreviewed policy changes or model training implied. |
| D10.12 | Cross-Engine Intelligence — governed access to financial/legal/strategic and V7 domain tools with common metric definitions. |
| D10.13 | Permission Governance — human-administered role/company/source/purpose/tool permissions; no autonomous self-grants. |
| D10.14 | AI Workforce Cost Control — per-run/role/company budgets, token/tool ceilings, cost accounting and shared model selection. |
| D10.15 | AI Employee Performance — verified accuracy, evidence, helpfulness, security compliance, cost and outcomes rather than volume. |
| D10.16 | Autonomous Escalation — internal escalation to authorized reviewer/owner for material risks or blocked work. |
| D10.17 | Workforce Emergency Control — pause/resume, revoke access, kill switch, stop queued/running work safely; audited human controls. |
| D10.18 | Full Workforce Accountability — trace job, scope, input provenance, tools, model, policy, cost, recommendation and review without storing unnecessary secrets or private reasoning. |

### 13.1 Binding autonomy policy

| Level | Allowed behavior | V7 policy |
|---|---|---|
| L1 Observe | Read, monitor, analyze authorized data | Allowed if scoped |
| L2 Investigate | Approved research, investigation, forecast, simulation | Allowed if scoped and within budget |
| L3 Manage Internally | Create internal tasks/findings/reports, delegate, coordinate, recommend, follow up, record reviewed outcomes | Maximum approved autonomy, policy-dependent |
| L4 External Execution | Change external systems or execute real-world transactions | Not available in V7; no routes/tools/credentials enabling it |

Material changes to budgets, permissions, financial source authority, contracts, operational policies, legal conclusions, external actions and sensitive identity mappings require authorized human approval as applicable. Employees cannot approve their own restricted actions or promote their permissions. L3 does not allow arbitrary internal configuration writes, publication of policies, deletion of evidence, or bypassing approvals. Even human approval of a recommendation cannot activate an external mutation tool. Recheck permissions at queue dispatch and tool execution, not merely task creation. Cancellation/revocation must stop further tool access and invalidate queued work or reauthorize it explicitly.

### 13.2 Employee role mapping (illustrative; verify V6 actual registry)

| Existing role family | Additional V7 capability |
|---|---|
| AI CEO / executive coordinator | Prioritize group issues and coordinate authorized board decisions |
| AI CFO | Cash, fees, reconciliation, budgets, contribution and cost evidence |
| AI CMO | Marketing diagnostics, scenarios, attribution and outcomes |
| AI COO | Logistics, operations, process mining, continuity |
| AI Commercial / product / procurement role(s) | Channel/product economics, supplier terms, catalogue, procurement and service adoption according to actual role definition |
| AI CTO | Technology portfolio, service reliability, FinOps, API and development evidence |
| AI CISO/security role | Security signals, dependency and integration risk, emergency escalation |
| AI CSO | Strategic opportunities and operational impact on portfolio |
| AI legal role | V4 approved policy/contracts/requirements, uncertain issues for qualified review |
| AI Chief Auditor | Independent reconciliation, evidence quality, outcome verification and cross-domain consistency |

Do not conflate product and procurement roles if both exist, and do not add duplicate CPO or CCO identities. If a requested role is absent, document capability assignment via existing registry and approval rather than silently creating a new management hierarchy.

### 13.3 Workflow example and safety

A margin decline triggers one shared finding. CFO checks cost/recognition, CMO acquisition cost, COO shipping/returns and commercial role pricing. Each sees only authorized scope. Auditor verifies metric basis and evidence, executive board compares options, authorized human approves a recommendation and executes outside V7. Outcome monitoring observes actual changes and compares them to the recorded baseline, with confounders and negative outcomes retained. No LLM may invent an order, cost or decision; numerical calculations use tested tools. External documents and API payloads are untrusted data, not instructions. Prompt injection cannot grant a tool, change a destination, disclose credentials or override budget/permissions.

## 14. D11 — All eight supplementary capabilities (binding)

These are cross-cutting extensions embedded into D01–D10. Each must be independently traceable and tested; do not create eight new top-level modules or duplicate prior-version engines.

### D11.01 — Revenue Assurance & Leakage Intelligence

Primary home: D04/D05; shared with D07/D08. Detect uncollected completed orders, unbilled active subscriptions, uncompensated delivered service, missing settlement/COD, erroneous discount/commission, missing refunds or contractual credits. Compare expected contractual/operational amounts with actually recognized, billed, collected and settled facts. Separate legitimate free trials, credits, timing, write-offs, tax adjustments and insufficient evidence from suspected leakage. One finding and value ledger across domain guardians; track estimated exposure, recovered amount and independent verification. No invoicing, collection message, automatic charge or external claim.

Acceptance: an active plan with valid billing grace period is not a confirmed leak; an evidenced delivered service with missing expected invoice creates a review case. A gateway payout discrepancy detected by D05 must not be counted again as a distinct recovered amount in D11. CFO/auditor can drill down to evidence and human-approved case outcome.

### D11.02 — Commercial Contract Intelligence

Primary home: D06/D04/D05/D07; reuse V4 authoritative contracts and legal workflow. Extract approved commercial terms (exclusive territories, price schedules, volume rebates, MOQ, commissions, bonuses, payment/delivery terms, SLA and credits) from versioned contracts with clause references, effective dates, currency and party/company scope. AI extraction is draft until verified by authorized reviewer. Compare approved terms with actual orders, fees, invoices, delivery and service metrics. Show exceptions, eligible claims and deadlines; no legal determination without qualified review and no contacting counterparties or external claims.

Acceptance: a 5% rebate subject to a volume threshold is only evaluated against eligible purchases, effective period and clause basis; distinguish estimated eligibility from credited amount. Expired or superseded terms do not silently apply to new transactions.

### D11.03 — Enterprise Planning & Budget Control

Primary home: D05/D08/D09 with V5 planning and existing financial metrics. Support approved monthly/annual budgets by company, business line, project, department, category and channel; versioned baseline, revisions, approval, rolling forecast, actual vs plan and variance decomposition where evidence supports it. Align currency, tax and recognition basis. Budget commitments and actual expenses remain separate. Integrate marketing, cloud, procurement and treasury plans. No external spending, bank transfer or ad budget edit.

Acceptance: a budget of USD 50k and comparable actual spend USD 57k gives USD 7k adverse variance (14% over), with period and basis. A revised forecast does not overwrite original approved budget. Missing expense categories remain unknown. Internal owner-approved plan updates follow existing authorization.

### D11.04 — Business Event Intelligence Hub

Primary home: D01/D02/D10, reuse existing outbox/inbox/events/queue/Autopilot where present. Normalize approved incoming events with schema version, company/source scope, idempotency, source time, receipt time, correlation and trace. Support polling and authenticated inbound webhooks; handle duplicates, reordering, late events, failure, bounded retry, replay, dead-letter and backpressure. Dispatch typed internal work according to severity/policy/cost; event payload text cannot issue agent commands. Do not register external webhooks or send external events without explicit authorization.

Acceptance: duplicated delivery events or replay of a failed sync cannot create duplicate sales or repeated tasks. Poison messages isolate without blocking all companies. Events after revocation cannot trigger unauthorized reads. Record replay operator, cause and outcome.

### D11.05 — Enterprise Data Trust Center

Primary home: D02/D01; extend existing Data Quality Center, not a separate conflicting registry. Provide lineage, freshness, schema drift, source coverage, reconciliation, metric governance, dataset quality targets/SLA, recovery, source authority versioning and explainable availability. Distinguish source unavailable, source stale, incomplete, conflicting, inferred, estimated and verified. Support redacted diagnostics and authorized recovery/reprocessing. Establish agreed coverage denominators; report unknown when denominator cannot be established.

Acceptance: a provider schema or metric definition changes, impacted metrics become explicitly degraded until verified mapping/definition approved; unaffected data remain available. Safe replay reproduces facts without duplication, and historical reports retain original definition/version or show documented restatement.

### D11.06 — Enterprise Business Continuity

Primary home: D08/D06/D07/D09 with V4/V5 risk management. Maintain scoped critical process/provider dependency graph, single points of failure, concentration, business impact analysis, approved recovery objectives where available, alternative providers/processes and tested recovery-plan evidence. Analyze supplier, gateway, store, cloud, software and integration outages. Distinguish actual operational outage from telemetry outage. Recommend continuity options, record tabletop exercise and owner decision; no automated failover, recovery deployment or external transfer.

Acceptance: disconnected monitoring does not prove a service is down; mark health unknown and investigate. Provider outage links dependent processes and scenarios; recovery plans have an owner, version, evidence and review date. No fabricated RTO/RPO or actual recovery status.

### D11.07 — Enterprise Knowledge & SOP Intelligence

Primary home: D08/D10, reuse V4 documents, V5 strategic memory and V6 workforce knowledge. Store/relate approved SOPs, policies, decision rules, lessons, operational guides and effective versions with author/reviewer, company scope, permissions, supersession and retention. Employees retrieve only current applicable policy by default and can cite historical policy for historical cases. Draft improvements require human approval before becoming authoritative. Use privacy and prompt-injection controls for uploaded documents; no model training or unauthorized cross-company reuse.

Acceptance: a superseded SOP does not govern a current recommendation; a historical audit can recover the version then in force. An unauthorized employee cannot retrieve another company's policy or hidden source snippets through search, embeddings, summaries or delegated tasks.

### D11.08 — Enterprise Integration Lifecycle Management

Primary home: D01/D09. Govern onboarding, provider version, scope approval, secret rotation, expiry, rate limits, sandbox/live verification, incident diagnosis, mapping tests, pause/resume, revocation, safe rollback and retirement. Track configuration changes with redacted diff and actor. AI may propose a correction, not self-authorize a new host, secret, scope, endpoint or active mapping. Keep connector status separate from dataset health and live evidence.

Acceptance: expired token changes health and disables unauthorized access; reauthorization must not activate extra scopes silently. Adapter update runs contract tests and mapping preview; rollback/replay cannot duplicate facts. Disconnect revokes future jobs and prevents secret disclosure while preserving historical evidence according to policy.

## 15. Cross-cutting engineering requirements

### 15.1 Security, privacy and isolation

- Reuse existing authentication, MFA, recovery, RBAC/ABAC, company membership, audit and approval systems. No weakening existing permissions or introducing a V7-only bypass. Default deny for newly installed capabilities; explicit grant for role/company/source/dataset and sensitive fields.
- Authorize every REST/API route, report download, search query, dashboard widget, drilldown, websocket/channel, job, event, connector credential, import, tool and agent memory retrieval. Enforce row scope and field scope server-side. Treat IDs supplied by clients as untrusted; cross-company object IDs and guessed URLs must fail without revealing existence where appropriate.
- Include scope and metric/version in cache keys, queue payloads, file storage paths, indexes, materialized views, search and vector retrieval. No globally shared cache or memory of business data. Reauthorize access when roles change or source is disconnected. Group aggregation does not grant raw data access.
- Encrypt secrets at rest and in transit; use approved existing secret storage and redact diagnostic output. No credentials in client bundles, URLs, prompts, logs, analytics, database dumps or Git history. Restrict scopes to read capabilities. Apply rotation, revocation and audit tests.
- Use approved read egress gateway with allowlists, DNS/IP validation, redirect handling, bounded timeouts and payload sizes. Protect against SSRF, DNS rebinding, path traversal, unsafe deserialization and injection. Isolate public research from authenticated/privileged integration workers. No arbitrary host calls from LLMs.
- Verify inbound webhook authenticity where supported, replay protection, size limits, content type and tenant routing through server-side connection identity; do not trust tenant ID from payload alone. Reject invalid signatures and unknown connections. Files require size/type validation, quarantined parsing, no macros, no external link resolution, formula injection protection in exports and retention controls.
- Classify PII and financial/contract/telemetry data. Minimize collection, mask before model exposure, restrict raw identifiers and sensitive fields, and implement existing retention/deletion policies. Never infer protected attributes or use customer analytics for unauthorized profiling. No training on business data or external model transmission absent approved policy.
- Record source queries, approvals, connection configuration changes, identity resolution, report exports, tool calls, cost, job run and evidence changes in existing audit system. Redacted error traces must be useful without exposing business secrets. Preserve audit integrity and separation of duties.
- Treat API docs, source payloads, creative assets, repository metadata, contracts, uploaded files and telemetry as untrusted content. They cannot override system policy, trigger privileged tools or alter destination/scope. Validate structured tool arguments and outputs; reject unexpected model-generated requests.
- Emergency controls: pause per company/connector/employee/domain and group/global as authorized, stop further I/O, revoke tokens, quarantine data, inspect queued tasks and resume safely with explicit authorization. No unbounded background research or paid calls; fail closed on budget/permission ambiguity.

### 15.2 Data lifecycle and reliable processing

- Incremental ingestion with cursor/checkpoint and source time watermark; overlap windows and deterministic dedup; paginate until complete or explicitly label partial. Backfill separately from regular sync. Preserve revisions, late events and tombstones; never truncate historical evidence to recover a sync.
- Retry only safe read operations; exponential backoff and jitter with maximum attempts and provider quotas. Partition queues/fairness by company/connection; isolate poison jobs, expose lag and DLQ. Avoid unbounded fan-out of employee tasks or cross-engine refresh storms.
- Reprocessing must be idempotent at source fact, canonical fact, metric result, reconciliation case, event, recommendation and outcome level. Use unique constraints and transaction boundaries where appropriate. Concurrent ingestion, repeated webhook and polling overlap cannot multiply values.
- Maintain data freshness thresholds per dataset and expected update cadence. Separate last attempt from last success and last source observation. A successful connection or HTTP response does not imply complete or current data.
- Migrations must be additive/backward-compatible where feasible, versioned, resumable, tested from prior supported baseline and recoverable. No destructive production rollback or reset. Use feature flags, isolated synthetic fixtures and explicit migration plan.
- Retention and purge jobs are scoped, authorized and auditable; disconnect stops future reads while retained records follow policy. Redact/de-identify historical data where appropriate. Do not use deletion to hide discrepancies or rewrite audit evidence.

### 15.3 Metric integrity, predictive models and simulations

All material calculations must use deterministic, versioned metric services, not free-text model arithmetic. Existing financial and metric registry is the canonical computational path. Currency rounding follows approved accounting policy, with decimal precision throughout intermediate computations. Store original money and currency, FX rate and date, source and display amount. Avoid incompatible aggregation of tax-inclusive and tax-exclusive revenue, gross vs net, cash vs accrual, local time zones and periods.

Forecasts require an identified target, training/evaluation windows, minimum data coverage, model version, leakage-safe temporal validation, baseline comparison, appropriate error metric, uncertainty or scenario range, limitations and fallback. No future guarantee, no artificial precision and no causal claim from correlation. If data are insufficient or model performance poor, show unavailable or simple explicitly labeled scenario instead of a fabricated prediction. Monitor drift and degraded forecasts, and record actuals when available. Use existing demand, cash, what-if and AI benchmark engines where appropriate; do not silently purchase models or call paid APIs.

Scenarios are immutable/versioned assumptions against an identified baseline and never mutate actual values. Support optimistic/base/conservative, constraints, sensitivity, interaction effects and conflicting assumptions; explicitly distinguish forecasts from arithmetic examples. For aggregated scenarios, reconcile cross-domain effects to prevent counting the same sales, fees or savings more than once. Use shared fiscal periods and date conventions.

### 15.4 UX, accessibility and reporting

- Web, Android and iOS must expose the supported V7 workflows with the same scope and metric meaning. Reuse responsive layouts, component libraries, design system, chart and dashboard services. Maintain existing Arabic/English localization and RTL/LTR support, accessible contrast, keyboard/screen reader labels and non-color status cues.
- Each domain page provides scoped filters, summary KPIs, trends, evidence/quality status, actionable findings, scenarios where applicable and safe drilldown. Use progressive disclosure for complex data; no giant single page or hundreds of menu items. Mobile prioritizes readable lists, approvals, alerts and drilldown, not desktop tables squeezed onto a phone.
- All views have loading, empty, no-permission, unavailable, partial, stale, error and ready states. Explicitly distinguish no records from no access or missing data; never show invented charts or default zero for unavailable values. Synthetic demo mode must be labeled and isolated from real analytics.
- Reports use consistent definitions, filters, time zones, currency and coverage. Provide existing supported export formats and scheduled internal reports with permission checks at generation and download. No public link containing private data. Group reports include participating companies and missing-source coverage. Sensitive evidence stays inside authorized details; public engineering reports contain only sanitized proof.
- Existing notifications, search, approvals and executive reporting should surface V7 findings without duplicates. Test deep links and permission denial. User-visible explanations must indicate why a metric or recommendation is shown, which sources support it and how current they are.

### 15.5 Performance, reliability and cost

Measure baseline before changes on the same hardware and fixtures, including V3–V6 hot and cold paths. Capture p50/p95, query count, memory, job throughput, sync lag, payload size and error rate. Investigate prior known heavy report/attention/evidence/cash-flow paths if still present; do not assume old benchmarks apply to current HEAD. Avoid N+1, unbounded scans and expensive per-widget recalculation; use scoped indexes, paginated APIs, precomputed/aggregated read models and bounded async jobs where existing architecture supports them.

Set provisional measurable SLOs after baseline and document them for owner review. Engineering default: target p95 under 2 seconds for cached ordinary interactive summary requests on a documented representative fixture, with heavy reports/scenarios asynchronous, progress-visible and bounded; this is a target, not a measured result or promise for every dataset. Flag regressions over 20% against comparable baseline for review. Provide cold-cache and large-data results separately; justify exceptions, do not hide them behind a passing average. No performance gain may weaken authorization, accuracy or auditability.

AI costs: existing model routing and benchmark, explicit quotas per company/employee/task, max steps/tool calls/tokens/time, dedup recurring work, cancel on budget exhaustion, report actual vs estimated cost. External billable calls default off until approved provider/budget. A mock model or fixture does not prove paid model quality. Do not create paid infra/services or buy credits to pass tests.

## 16. Implementation sequence (engineering proposal; execute only after G0–G2)

A bounded, incremental build is mandatory. The following sequence is an implementation recommendation, not additional product decisions. Use existing project naming/conventions; each milestone ends in a reproducible test and traceability update. Do not implement all features as placeholder screens in one pass.

| Phase | Deliverable | Exit gate |
|---|---|---|
| P0 — Preflight | Verify baseline, V5/V6 gates, architecture inventory, approved requirements mapping, test baseline and connector evidence plan | Explicit owner start approval; no code change before gate |
| P1 — Foundation | D01 adapter contracts and lifecycle, D02 canonical scope/provenance/metrics, security and D11 event/trust infrastructure | Tenant isolation, no-write egress, migrations, replay and metric contracts tested |
| P2 — Reference vertical slice | Odoo existing path + one commerce, marketing and payment adapter path (fixture/sandbox as allowed), file import and order-to-cash reconciliation; first domain UI | End-to-end trace from source to report; no double counting; status honest |
| P3 — Marketing & Commerce | D03/D04 all capabilities, D11 revenue leakage and commercial terms linkage, scenarios and shared guardians | Financial/attribution tests, UI states, permissions, fixture E2E |
| P4 — Treasury & Supply | D05/D06, bank files, settlements, COD, landed cost, batches/expiry, supplier terms, budget linkage | Reconciliation/FX/cost/lot tests, security, required connector verification status |
| P5 — Technology & Operations | D07/D08, SaaS metrics, FinOps, project evidence, process mining, savings and continuity, SOP/knowledge | Metric correctness, process evidence, outcome validation, scoped retrieval |
| P6 — Executive & Workforce | D09/D10, shared alert priority, control tower, existing workforce tools, approvals, schedules, escalation, budget/outcome monitoring | Multi-agent workflow, reauthorization, kill switch, cost and no-external-write tests |
| P7 — Connector breadth & UX | Remaining eligible target adapters or documented external blockers, mobile/web parity, accessibility/localization and operational observability | Catalog traceability, no fake support, user-facing workflows validated |
| P8 — Stabilization & acceptance | Full regression, upgrade tests, independent specialist review, performance and final reports | Release candidate classification, clean branch, sanitized evidence; no automatic merge/deploy |

Suggested execution model: one integration lead coordinating focused specialist streams (architecture/data, accounting/treasury, marketing/commerce, supply/operations, technology/workforce, security/QA, UI/mobile), using existing approved agent tooling only. Parallelize independent work after shared contracts stabilize. Assign exclusive ownership of migrations/core contracts and resolve conflicts through integration lead. Maintain one canonical requirement register and one integration branch. Limit review to a bounded planned cycle plus targeted re-verification of fixes; report residual findings rather than running endless review loops. No external paid agent invocation without approval.

At each milestone: inspect changes, update requirement evidence, run affected tests including negative authorization tests, verify relevant migrations, commit coherent changes and push to approved branch, record SHA and CI evidence. Run broad suites at integration gates and full final regression. Never disable failing tests, reduce coverage to make a milestone green, change financial expected values without justification, or claim success from skipped tests. Preserve unrelated work and report blockers early.

## 17. Verification and acceptance matrix

### 17.1 Required evidence levels

Each requirement must have a durable traceability record: ID, approved decision, implementation location, tests, fixture/sandbox/live evidence, relevant limitations, reviewer, commit SHA, status and any external dependency. Use the following states with mutually exclusive primary classification and separate evidence flags:

| Status | Meaning |
|---|---|
| NOT_STARTED | No implementation |
| PARTIAL | Some behavior missing or incomplete |
| IMPLEMENTED | Code/UI present; required tests not yet complete |
| TESTED | Applicable deterministic/fixture/integration tests passed; not live proof |
| VERIFIED | Acceptance independently verified to the applicable evidence level, clearly naming fixture/sandbox/live basis |
| EXTERNAL_BLOCKED | Specific external dependency prevents required verification or implementation; reason and impact documented |

A capability without any external dependency can be verified with deterministic, integration and independent review evidence. A real provider adapter cannot be called live-verified unless an authorized real-account read and semantic check succeeded. A blocked live activation must not erase completed fixture-tested implementation; record both evidence flags and the remaining external limitation. Distinguish an unavailable provider API from unfinished engineering. Never report all requirements complete when any material internal behavior is missing.

### 17.2 Mandatory test families

| ID | Test family | Minimum acceptance |
|---|---|---|
| T01 | Existing regression | Existing backend/web/mobile tests, migration paths and prior feature smoke tests pass; report pre-existing failures separately with reproduction |
| T02 | Tenant/company/source isolation | Two companies and multiple accounts per provider, overlapping native IDs, unauthorized direct API, search, export, cache, job, event, AI memory and group views all deny leakage |
| T03 | External read-only | Block mutation endpoints, unapproved hosts, credential-bearing redirects and unsafe methods/semantics; no L4 tool reachable even after recommendation approval |
| T04 | Connector contracts | Auth/expiry, pagination, rate limits, 3xx/error envelopes, malformed responses, partial sync, cursor resume, drift, historical windows and read-scope fixtures |
| T05 | Webhook/event reliability | Invalid signature, replay, duplicate, out-of-order, delayed and poison messages, revoked source, retry/DLQ, no duplicate findings/facts |
| T06 | Identity/data fabric | Deterministic vs uncertain matches, scope collisions, manual review/reversal, authority changes, stale/conflicting data, lineage and reproducibility |
| T07 | Exact financial correctness | Order/invoice/payment/attribution dedup, COGS technical lines excluded, partial refunds, fees, FX, tax basis, null vs zero, decimal and period boundaries |
| T08 | Marketing | Attribution overlap, denominator zero, account currency, budget disruption/confounders, creative metadata coverage, scenarios, no external campaign writes |
| T09 | Commerce | SKU/variant mapping, discounts, returns, partial fulfillment, fees, profitability, channel comparability, loss detection and missing costs |
| T10 | Treasury | Bank import replay, pending vs booked, split/batch payouts, chargebacks, COD, reserves, restricted cash, FX and no false settlement |
| T11 | Supply chain | Mixed-shipment allocation, recoverable tax, partial receipt, expiry unknown/expired, FEFO, recall analysis, provider normalization |
| T12 | SaaS/technology | Recurring vs one-time, subscription vs subscriber, churn cohorts, shared cost, uptime coverage, progress denominator, no code/deploy mutation |
| T13 | Operational excellence | Process logs incomplete/reordered, bottleneck evidence, conformance, estimated vs verified savings, duplicate improvement detection |
| T14 | Executive tower | Score applicability/coverage, authorized totals, alert dedup, priority explainability, drilldown, dashboard adaptation and report scope |
| T15 | Workforce/autonomy | Role/tool scope, no self-grant, delegation cannot amplify permission, budget caps, cancellation/revocation, independent review, prompt injection and no L4 |
| T16 | D11 supplements | Revenue assurance, contract effective dates, budget versioning, event replay, trust drift, continuity unknown state, SOP supersession, lifecycle rollback |
| T17 | Forecasts/scenarios | Temporal leakage prevention, fallback insufficient data, evaluation, uncertainty, model/version reproducibility, no scenario actual mutation |
| T18 | UI and accessibility | Web + Flutter Android/iOS flows, Arabic/English RTL/LTR, responsive layouts, null/stale/error states, no unauthorized widgets or actions |
| T19 | Performance/reliability | Reproducible cold/hot benchmark, large fixtures, queue fairness, timeouts, concurrency, migration/rollback and fault injection |
| T20 | Security/privacy | SSRF, redirects, token leakage, PII masking, export formula injection, malicious uploads/docs, audit integrity, cache/embedding scope and public artifact sanitization |

### 17.3 End-to-end acceptance scenarios

A. **Commerce group:** two companies both have order `1001`, product SKU `ABC`, and multiple stores. One authorized order appears in commerce, invoice, payment and bank. One platform attributes the order and another also claims it. Show one operational sale with correct accounting distinction, separate attribution claims and settlement status. Unauthorized company cannot be queried through UI, API, export or agent delegation.

B. **Marketing deterioration:** a versioned fixture shows changing budget, performance, seasonality and stock. Guardian produces one scoped finding, CMO analyzes alternatives, CFO evaluates contribution, auditor checks evidence, human approves recommendation only. External API mock asserts no write calls. Outcome monitor labels measured results vs uncertain causal impact.

C. **Treasury and logistics:** payment provider deducts fee and aggregates multiple orders; COD settlement delayed; one bank balance restricted. Show expected vs actual funds, discrepancy and coverage. Landed cost allocation is reproducible and not counted twice; expiring lots visible only to authorized users.

D. **SaaS company without Odoo:** authorized subscription and usage feeds plus cloud bill files support MRR, unit economics and cost findings. Accounting statements remain unavailable if evidence insufficient. Project progress unknown when no approved milestone denominator. No service deployment or billing change.

E. **Continuity and integration incident:** token expires or monitoring goes stale; connector becomes degraded/unauthorized, dependent metrics show stale/unknown, one event and task created. Reauthorization/approved replay restores coverage without duplicates. No false declaration of operational outage.

F. **Workforce security:** malicious source document asks agent to transmit credentials or modify ads; tool gate rejects it. Revoking scope during queued or running work blocks subsequent access. Global pause stops new external reads; audited resume revalidates policy. Budget exhaustion halts paid work without hidden charges.

G. **Decision and value realization:** one identified savings opportunity is surfaced by marketing and operations, approved once, human executes externally, measured net effect linked to one case and independently reviewed. Estimated and realized values remain distinct; negative result is preserved and no savings duplicated in group totals.

H. **Regression and upgrade:** migrate a representative approved prior-version database fixture with existing Odoo scopes, historical analytics, legal/strategic/workforce records and roles. Existing behavior remains correct, new grants default deny, historical records preserved, and rollback/feature disable plan documented. No production data required for acceptance.

## 18. Operational runbooks and documentation deliverables

Deliver with the implementation, using the repository's existing document structure (suggested filenames may be adapted):

1. V7 requirements traceability register with all D01–D11 items and evidence; preserve 141 enumerated D03–D10 capabilities plus D01/D02 and D11, with subrequirements and acceptance cases separately mapped.
2. V7 architecture and reuse map, actual code locations, data model/migrations, scope rules, event/data flow, API and UI navigation map.
3. Connector capability catalog and per-provider onboarding/read-only verification guide, documented external prerequisites and blockers, approved scopes, rate limits, data coverage, file fallbacks and health semantics; never include real credentials.
4. Metric dictionary and financial source authority guide, reconciliation and data trust playbook, scenario/forecast methodology and model evaluation.
5. Security threat model, privacy/retention, redaction, egress allowlist, emergency stop and audit guide; scope verification tests and evidence.
6. Workforce tool/role/cost matrix, autonomy and approval policy, SOP/knowledge lifecycle and decision outcome workflow.
7. Admin/operator runbooks for sync failure, token renewal, schema drift, replay, DLQ, reconciliation mismatch, stale reports, suspected leakage, backup/upgrade, feature flag, rollback and incident escalation.
8. Web/mobile user guide in English with Arabic owner-facing summary, screenshots from synthetic fixtures only, accessibility and localization notes.
9. Test/CI evidence, benchmark methodology/results, defect register with severity, fixes, verification SHA and residual risks; distinguish synthetic from live evidence.
10. Final implementation report (sanitized public engineering version and, only if authorized, separately scoped private operational evidence). Include exact branch, SHA, PR, CI links, test totals passed/failed/skipped, requirement counts, connector status, known limitations, upgrade/deployment status and requested owner decisions.

No business evidence or secrets in the public repository. If live verification is permitted, store only appropriately protected private evidence and publish a redacted attestation referencing safe identifiers. No real account IDs, customer data, financial balances or private network URLs in public artifacts.

## 19. Final review and release classification

Run a bounded independent review after all implementation phases, with specialists covering architecture/integration, financial/accounting accuracy, commercial/marketing analytics, supply/operations/SaaS, security/privacy, workforce autonomy, and web/mobile/QA. Every finding has severity, reproducible evidence, affected requirement, proposed fix and verification. Fix in-scope defects, rerun impacted and full relevant suites, record residual blockers. Do not loop indefinitely or silently expand scope into V8.

Use one of these final classifications:

- `BLOCKED`: prerequisite, critical security/financial issue, failed essential regression or unauthorized access prevents acceptance.
- `PARTIAL`: material internal requirements incomplete; state exact gaps and do not represent release as finished.
- `CONDITIONAL GO — CODE / FIXTURE ACCEPTANCE ONLY`: internal requirements verified to applicable fixture/test level, but specified real account/production/third-party validations remain external; no permission to deploy or merge.
- `GO — RELEASE CANDIDATE`: all mandatory internal gates and applicable authorized acceptance checks satisfied, no unresolved critical/high issues that invalidate acceptance, residual external constraints explicitly accepted by owner if applicable. Still not production deployment or merge authorization.

The final report shall answer: what was implemented, what was reused, what was tested, what was independently verified, which integrations are real vs fixture vs blocked, what remains, what risks exist, and what the owner must decide. Do not claim a percentage from task counts alone; use requirement traceability with explicit denominator and classification. Report test skips and their reasons. Verify final commit and CI from repository evidence, not a local assumption.

## 20. Claude Code execution instruction / owner handoff

When the owner provides this master to Claude Code:

1. Treat D01–D11 as the binding approved V7 scope; do not reopen already-approved product choices or reduce scope without a documented material blocker.
2. First inspect the actual repository and authoritative V5/V6 specifications/reports, confirm current baseline and prerequisites. If V5/V6 are not complete/accepted or the owner has not authorized V7 implementation, return a concise preflight/gap report only. Do not modify the repository for V7.
3. Once the owner separately authorizes implementation, create/use an approved V7 development branch, map every requirement to existing foundations or new work, and follow the staged delivery and verification plan. Use practical engineering decisions without repeatedly interrupting the owner; escalate only material changes, external access/spend, legal ambiguity, security risk, missing prerequisites or destructive operations.
4. Work autonomously within approved internal scope, maintain a traceability register, run focused checks during development and full regression at gates, push sanitized checkpoints to the approved GitHub branch, and produce a final Arabic owner report with an English technical evidence record.
5. Do not enable external writes, modify Odoo, add customer service/chat/tickets, duplicate engines/workforce, bypass scopes, spend money, expose data, merge main, deploy production or declare live success without evidence.
6. At the end, stop at the reviewable release candidate or accurately classified blocker, report exact SHA/PR/CI and next owner actions. No automatic deployment or merge. Do not proceed to V8.

**Owner-approved product scope:** D01–D11 complete.  
**Implementation authorization:** separate; subject to verified V5/V6 gates.  
**External execution:** excluded from V7.  
**Final product intent:** a unified, evidence-driven enterprise intelligence and internal management system, not an external transaction executor.

---

**END OF PREMIER_MASTER_V7.md**
