<!--
  Canonical copy of the owner's V4 specification, saved per spec section 0 and section 34.
  Source document SHA-256 (as supplied by the owner): 5ec6279ec7751171cfb45658148d12c92ce1e95abb592b8ef2fb3546ca3264c7
  Two owner-supplied company identifiers in Appendix A section 1 have been replaced with
  synthetic placeholders, as spec section 0 requires for the public repository. The
  jurisdiction (Wyoming / New Jersey) and entity form (LLC) requirements are retained
  verbatim, because those — not the names — are what the Country Builder and the US tax
  modules must satisfy. The owner retains the unredacted original privately.
  No other character of the specification has been altered.
-->

# PREMIER DASH V4 — LEGAL & COMPLIANCE CENTER
## Master development, architecture, implementation and acceptance specification

**Status:** Future V4 specification; an additive extension to the existing Premier Dash project, not a replacement, rename, standalone product or parallel system. Complete the V2.1 and V3 gates before beginning V4. Saving this specification does not authorize implementation, deployment, external legal actions or paid services.

**Repository:** https://github.com/hisham7961/premier-dash  
**Existing integration branch:** `claude/affectionate-cray-1vk336` (verify the active branch and latest remote state before work)  
**Existing draft PR:** https://github.com/hisham7961/premier-dash/pull/1  
**Canonical specification path:** `docs/specifications/MASTER_V4.md`

The English execution specification below and the corrected Arabic owner requirements in Appendix A together define V4. Every one of the 35 owner sections is mandatory in scope; external prerequisites are explicitly tracked, not disguised as completed features. The accidental name Dinyar Dash has been corrected to Premier Dash. The owner requirements take precedence over illustrative implementation choices. If a new design decision conflicts with prior approved requirements, preserve the stricter security and read-only boundary and document the conflict for owner resolution.

## 0. Handoff and activation gate

- Save the V4 specification and a planned V4 entry in the existing implementation tracker. While V3 is still being implemented, do not interrupt it or start a competing implementation branch without coordination. Only begin V4 when the owner authorizes that phase and the V2.1/V3 acceptance gates have been evaluated, all independently actionable mandatory blockers closed, and externally blocked items identified with evidence.
- Fetch the exact latest remote state. Read `docs/specifications/MASTER_V2_1.md`, `docs/specifications/MASTER_V3.md`, `docs/IMPLEMENTATION_TRACKER.md`, architecture, security, deployment, design, metric, tax, AI, sync, isolation and permission documentation. Inspect actual code and test results; do not assume a service exists merely because it is in a plan.
- Preserve all existing business functionality, live Odoo connections, optional database-name behavior, imported records, company permissions and user settings. Never regenerate demo data over live data. Coordinate branch ownership, do not force-push, and never overwrite concurrent commits.
- Keep the repository public as requested. Do not commit credentials, real financial records, private legal documents, actual company-specific compliance records, prompts containing confidential business facts, or private company configuration. The Arabic appendix includes owner-supplied company examples for onboarding context: retain the jurisdiction and entity-type requirements but replace actual company identifiers with synthetic equivalents in the public repository specification unless explicitly authorized to publish them. Retain the original owner copy privately.
- The application remains a private internal executive tool, not a public SaaS offering. Do not introduce public self-registration, billing or a separate legal tenant platform. Limited invited advisor access is permitted through the existing authorization architecture.
- No main merge, production deployment, app-store publication, live Odoo calls from development, external filing, payment, message sending, or paid AI/search calls without the applicable explicit authorization.

## 1. Vision and scope — owner §§1–3

Implement one new first-class business module: **Legal & Compliance Center**, integrated into Premier Dash. Preserve the existing project name, product purpose, stack, main navigation and all previously approved features. This addition is not a project-wide transformation or an alternative accounting system.

Introduce an AI Chief Legal & Compliance Officer (AI CLCO) capability using Governance, Risk & Compliance (GRC) concepts. It is a runtime specialist that coordinates approved shared services and scheduled jobs, not merely a chat persona. Use Level 3 autonomy as defined by the owner: research, monitor, analyze, discover obligations, draft reports/forms/contracts/correspondence, create local tasks, propose remediation and track progress. It does not confer authority to perform external actions or render binding legal determinations.

Any official correspondence, government submission, tax or fee payment, signature, external data disclosure, legally consequential transaction or accounting change requires an authorized human approval and a supported separately authorized connector. Approval is necessary but not sufficient: it must be specific to recipient, payload, company, jurisdiction, version, expiry and operation. Bind approvals to exact immutable payload hashes; changes invalidate approval. Never claim filing/acceptance/payment without verified official evidence. Never write to Odoo, even with approval; accounting corrections are recommendations for authorized humans to perform in the source system. New legal rules and sensitive interpretations require qualified human review before activation.

## 2. Shared architecture, no parallel system — owner §§2, 30, 31, 34

Retain the existing Laravel modular monolith, PostgreSQL, Redis/Horizon, Sanctum, Vue/Vite and Flutter architecture. Do not introduce a second backend, duplicate user directory, duplicate Odoo mirror, duplicate financial engine, separate AI gateway, redundant document store, or independent permissions implementation. Add bounded domain modules to the existing backend and shared API contracts. Names and exact directories below are proposed conventions; adapt them to actual repository conventions rather than creating competing layers.

At the start of implementation, produce a reuse inventory with the actual classes, tables, contracts, dependencies, tests and missing capabilities. Extend the current services in place where appropriate, preserving their callers. Reuse:

| Existing or approved shared capability | V4 usage |
|---|---|
| V3 CompanyContext/CompanyScope/ScopeSelection and connection identities | All legal records, authorization and global selectors; extend for non-Odoo legal companies without fake source IDs |
| Odoo adapters, canonical mirror, reconciliation and sync | Read-only evidence, financial transactions, products, stock, partners, tax lines |
| Money, historical FX, metric/dimension registry, BI and tax services | Exact accounting evidence, financial reporting, tax working papers and explained metrics |
| Cash Flow Forecast, What-if, budgets | Tax/legal liabilities, timing, estimated compliance costs and legal scenarios |
| Data Quality Center | Missing evidence, source coverage, reconciliation and legal readiness diagnostics |
| AI Core, LiteLLM, specialist registry, typed tools, privacy, memory, evaluations and benchmark | CLCO coordination, research, document analysis, evidence-grounded drafting and routing |
| Existing document/file/OCR infrastructure | Scoped documents, extraction and legal evidence; extend for immutable versions and retention |
| Reporting engine and export lifecycle | Financial statements, compliance reports, filing drafts and audit packages |
| Notifications, audit logs, scheduler, job queues | Deadline and change monitoring, deduplication, escalation, observability |
| Workflow/approval capability (if absent or incomplete, implement shared reusable primitives) | Legal review, obligation execution and approvals; never build a legal-only competing workflow engine |
| Dashboard Builder, global design system and mobile navigation | Control Tower, authorized cross-links, shared widget and chart components |
| V3 trading, subscriptions, services, products, supplier and other intelligence | Applicable facts and industry-specific evidence; no duplicate business calculations |

Use the existing business analytics engine for recorded facts. Keep the approved legal rules engine distinct from accounting facts: modeled statutory liability must never overwrite posted Odoo tax amounts. Introduce one legal rule-evaluation service and versioned calculation artifacts that reference the shared money and analytical services. Legal modules may share a common domain registry and event contracts; do not collapse every legal function into one giant class or service. Keep controllers thin, migrations additive and tested, queues idempotent and all business queries server-authorized. Add architecture tests to prohibit Odoo writes and dependency violations from legal modules.

## 3. Unified Legal Center navigation — owner §35 (binding)

**One Main Menu Entry — One Unified Legal Workspace — Multiple Internal Modules — Strict Company Isolation.**

There must be precisely one main navigation destination for legal, regulatory, tax-compliance and governance functions: `Legal & Compliance Center`. Its landing view is the `Global Legal Control Tower`. Do not scatter new legal links across the main sidebar or create duplicated tax/compliance modules elsewhere. Organize all capabilities of owner §§1–34 as internal pages, tabs or routes inside the center. Proposed grouping: Overview & actions; Companies & governance; Jurisdictions & legal rules; Tax & filings; Financial audit & closing; Industry, product & technology compliance; Cross-border & expansion; Risks & cases; Documents, correspondence & evidence; Calendar, workflows & approvals; Advisors & data room; AI Legal Workspace; Settings.

Reuse existing tax routes and services. Make the center the canonical destination for tax-compliance workflows and reports; migrate navigation/deep links with compatibility redirects rather than removing existing tax functionality. Sales/finance/reporting dashboards may retain tax facts, authorized summary widgets or alerts with deep links into the center. They must not implement duplicate legal workflows. The existing general reporting/AI centers remain available and can link to the legal artifacts through the shared permission system.

Implement a persistent shared company/connection selector, with a company-specific default; group view only by explicit selection and permission. Include country, sub-jurisdiction and relevant activity filters, scoped search, unified notifications, tasks and approvals, legal settings and one AI Legal Workspace. Preserve company, jurisdiction, date/as-of and return navigation context across all internal pages and detail links. A direct route must revalidate permissions; saved URLs do not grant access. Cancel or segregate stale requests after scope switches. Support responsive Vue and Flutter layouts, Arabic RTL/English LTR, accessible light/dark/system themes, small readable explanations, and mobile-friendly grouped navigation. Sensitive source/credential administration may be web-only with an explicit parity exception; do not omit end-user legal capabilities on mobile. Every module gets a navigation and feature-parity entry; prove that none of the 34 earlier sections is lost because of UI consolidation.

## 4. Legal Control Tower — owner §4

Build group and company views over the same legal data services: group/company compliance scores, audit readiness, legal health, data completeness, coverage, active/overdue/upcoming obligations, critical risks, estimated tax liability, potential penalty exposure, pending approvals, renewals, regulatory changes, legal cost forecast and cases. Link every indicator to the jurisdiction, obligation, evidence, relevant transaction and rule version, where authorized. Separate confirmed amounts, estimates, ranges and potential penalties; preserve currencies, date and conversion basis. Do not average opaque scores or add mutually exclusive penalties. Publish scoring weights, denominators, coverage, exclusions and unknowns; a critical confirmed violation must remain visible regardless of score. No coverage means unknown, not 100% compliance.

## 5. Legal entity onboarding and digital twin — owner §5

Extend canonical company identity to accommodate existing Odoo-linked companies, multiple-source companies, standalone legal entities and Planned Company records (without requiring Odoo). Do not duplicate a real company or use dummy Odoo IDs. Use explicit verified linking/unlinking with audit history. Distinguish legal entity, ERP connection/company, branch, establishment, warehouse, tax registration, and planned scenario. Keep the same access framework for all entities and ensure legacy company mappings remain correct.

Build onboarding/editing for country, state/emirate/free zone, entity form, tax classification/residency, formation date, shareholders and dated ownership percentages, UBO, licensed and actual activities, markets, customer/supplier countries, employees, branches, warehouses, bank/accounting sources, tax registrations, fiscal periods, licenses/certificates and assigned advisors. Validate changes with effective dates, evidence and version history. Keep observed facts, user assertions, AI-extracted proposals, and verified facts distinct. Re-evaluate applicable obligations when relevant facts change. Define minimum evidence requirements and missing-fact workflow. Protect beneficial owner, bank and advisor data with field-level access and masking.

## 6. Dynamic Global Country Builder — owner §6

Use a data-driven jurisdiction registry with parent-child hierarchy, overlapping jurisdictions where appropriate (federal, state, local, emirate, free zone, regional), currency, local timezone, fiscal calendar and approved holiday/deadline adjustment rules. No country-specific hardcoded business branches. Support versioned Country Compliance Packs, import/export, review, testing, activation, supersession, rollback and coverage status. Approved rules must use a restricted, validated declarative DSL or equivalent typed structured rule representation; no arbitrary code, SQL, eval or model-generated executable scripts.

Represent authorities, entity forms, incorporation/ownership constraints, tax types, thresholds, rates, exemptions, applicability, due-date rules, periodic/event-based obligations, license renewals, forms, penalties, accounting/audit, sector, import/export and reporting requirements. Initial research targets: United States (including Wyoming and New Jersey; federal/state/local distinctions), UAE (mainland and free zones), Kuwait, Oman, Saudi Arabia, Iraq (regional distinctions as applicable) and Syria. Support adding other jurisdictions via admin tooling; do not claim universal legal coverage. Track each rule and topic independently as researched, draft, verified, reviewed, active, superseded, unavailable or unsupported. No actual statutory rate or deadline may be invented for seed/demo data. Use synthetic packs labeled test-only; only real authoritative sources and qualified approval may activate real packs.

## 7. Hybrid Legal Intelligence — owner §7

Combine legal knowledge base, deterministic rule/tax engine, approved live research adapters, multi-model analysis, source verification, human review and version/audit history. Reuse LiteLLM and the model capability registry for OpenAI, Claude, Gemini and local models only when configured and allowed. Legal conclusions must cite the applicable authoritative source and version; model consensus is not evidence. AI may propose rules, parse texts, flag ambiguities and draft analyses, but may not directly activate rules or produce an authoritative unreviewed statutory calculation. The deterministic engine executes reviewed rules on typed evidence with exact decimal arithmetic, explicit periods and units. Return an explainable calculation trace, missing inputs, applicability decision, source dates and effective rule references. Unknown or ambiguous rules must not silently produce a zero liability.

## 8. Regulatory research and change monitoring — owner §8

Create a source registry for official government websites, tax authorities, ministries, official gazettes, approved government APIs, legal PDFs, user-supplied sources and reviewed expert rules. Use a separately authorized, allowlisted read-only fetch mechanism with provenance, terms/licensing respect, bounded downloads, TLS, SSRF and redirect controls, file validation, retry limits and redacted logs. External sources/documents are untrusted content, not executable instructions. Protect research/OCR/RAG workflows from prompt injection, URL manipulation and malicious attachments. Never bypass access restrictions or fabricate browsing results.

Store source authority, URL, document identifier, article/section, permitted original text or immutable evidence snapshot/reference, original language, translation/interpretation separately, publication date, effective-from/to, jurisdiction, applicability/exceptions, verification and confidence, retrieval time, checksum, reviewer, and historical versions. Keep legal-effective time separate from system-recorded time. Monitor source outages/staleness, conflicting rules, amendments, repeals and future-effective changes. Detect meaningful changes by normalized hashes and semantic diff; preserve original evidence and version history. Identify affected companies, activities, obligations and financial exposures, create review tasks, obtain approval, activate only when valid, and re-evaluate affected records. Prevent silent retroactive rewriting of prior filings or decisions. Where an official source is unavailable, mark coverage unknown and request human evidence.

## 9. Obligation discovery and lifecycle — owner §§9, 25, 26

Evaluate approved applicability rules against dated company facts, ownership, residence, actual business activity, revenue, transactions, geography, employee/warehouse presence, subscriptions, banking, related parties and registrations. Support periodic, annual, rolling-threshold, conditional, one-off and event-driven obligations. Do not rely on manual entry alone; allow reviewed manual obligations with provenance. Deduplicate on canonical legal entity, jurisdiction, obligation type/rule identity, period and trigger. Preserve obligations already filed under historical versions. Use explicit applicability yes/no/unknown and reasons, with no implicit conversion of unknown to not applicable.

Implement the owner-defined statuses: Compliant, Pending, At Risk, Non-Compliant, Unknown, Not Applicable, Under Review. Track lifecycle separately (draft, assigned, in progress, submitted, accepted/rejected, remedied, closed). Compliant requires evidence and applicable approved rule coverage; pending approval is not proof of fulfillment. Capture due dates, evidence, owner, assignees, escalation, revisions, filing receipts and reasons for closure. Keep obligation status reproducible and distinguish actual breach from possible risk. A legal deadline must carry source, applicable local calendar/timezone and rule version; adjust only according to reviewed law, not a generic holiday assumption.

## 10. Smart Tax Compliance Center — owner §10

Extend the existing tax intelligence engine without changing recorded Odoo tax facts. Support jurisdiction- and classification-specific modules for corporate income, federal/state, sales tax, VAT/GST, withholding, digital services, customs, payroll, tax residency/treaties, economic nexus, permanent establishment, exemptions, credits, losses, provisions, registrations, optimization, filings, payments, refunds and penalties, subject to real rules and evidence. Use versioned rules for taxable bases, tax-inclusive/exclusive treatment, rates, thresholds, rolling windows, periods, relief/exclusions, currencies, and effective dates. Reconcile source taxes collected, charged, recoverable, paid and outstanding separately from modeled statutory liability, forecast and exposure. Forecast threshold crossing only with appropriate assumptions and coverage. Support jurisdictional tax currencies and legally required conversion bases rather than assuming management KWD reporting currency.

For US entities, support entity classification and ownership-sensitive applicability, including Form 5472 and pro forma 1120 only where approved applicability rules establish that requirement. Never assume all LLCs or all US companies have identical obligations. Treat treaty benefits, nexus, permanent establishment and cross-border tax conclusions as review-required where facts or interpretation are uncertain. Explain calculation inputs and evidence and expose all missing data. Feed modeled future tax and legal costs to the existing cash flow and scenario engines as separately identified planning inputs. No automatic payments or filings. Legal tax optimization is confined to lawful alternatives, substantive eligibility and reviewed assumptions.

## 11. Continuous financial audit and historical compliance — owner §11

Use shared financial and data-quality engines to detect and investigate sales/invoices, purchases/expenses, missing invoices/evidence, undocumented payments, bank reconciliations, ledger-to-sales differences, unusual entries, duplicates, owner/partner transfers, loans, dividends, tax collections/payments, possible deductible expenses, deferred/subscription revenue, international and related-party transactions. Use actual ledger classifications and relationships. Never treat an anomaly as proof of fraud or an unsupported expense as definitively deductible. Record finding type, scope, evidence, methodology, confidence, affected periods and remediation. Support historical audit from formation where facts and the law in force at each date are available; show incomplete historical coverage. Do not edit source entries or claim an audit opinion.

## 12. Tax readiness and financial closing — owner §12

Implement scoped closing workspaces for month/quarter/year and filing readiness, with reconciliation checks, checklists, missing-data requests, supporting documents, tax workpapers, reviewer assignment, accountant review and final approval. Use actual accounting sources and clearly indicate unavailable or incomplete balance checks. Produce exportable, reproducible evidence packages including calculation traces, historical rule versions and underlying record references. A completed checklist alone is not equivalent to a legally compliant filing or audited financial statement. Reopening a period or changing a source snapshot must invalidate affected readiness approvals and require review.

## 13. Filing and regulatory reporting — owner §13

Extend the shared report catalogue and export service for balance sheet, P&L, trial balance, cash-flow statement, general ledger, VAT/sales/corporate tax, related parties, transfer pricing, annual reports, audit packages, regulatory forms and custom government reports, where evidence and required mappings are complete. Distinguish management reports, accounting statements, workpapers, drafts and official accepted submissions. Export actual validated PDF, Excel, CSV, XML, JSON and XBRL/iXBRL as applicable. For XBRL/iXBRL, implement versioned jurisdiction-specific taxonomies, fact mappings, contexts, units, periods, decimals, schema/linkbase and business-rule validation; use a maintained validator where appropriate. Do not label an arbitrary XML file as valid XBRL or claim a taxonomy is supported without validating representative filings. Preserve rendered drafts, amendments, review/approval chain, submission IDs, receipts and acceptance/rejection evidence. Default external submission to disabled. Build connector interfaces for official government APIs; enable only with verified endpoints, permission, explicit approval and real supported workflows. A local draft is never submitted or accepted merely because it was exported.

## 14. Cross-border and intercompany compliance — owner §14

Evaluate source/destination country, place of supply, customer B2B/B2C, product/service classification, storage, digital services, imports/exports, related parties, transfer pricing, intercompany loans, shared expenses, management fees, royalties, dividends, double taxation, permanent establishment and treaties. Use verified transaction facts and applicable dated rules; make uncertain legal interpretations review-required. Link matching records and contracts across companies only when a specific authorized intercompany relationship exists and the viewer has access to both; otherwise expose only permitted side and no hidden counterparty facts. Support transfer-pricing workpapers, transaction reconciliation and evidence without altering accounting or automatically shifting revenue. Keep legal liability per entity even when showing group comparisons.

## 15. Industry profiles — owner §15

Extend V3 business profiles with legal compliance activity tags for SaaS/subscriptions, software, ecommerce, retail/wholesale, cosmetics, food supplements, general trading, import/export, hosting/data centers, mobile applications, logistics/delivery, digital services and professional services. A company may have several activities and jurisdictions. Rule applicability follows actual verified activity and market, not the cosmetic dashboard template. Deduplicate overlapping obligations with explicit rule provenance and exceptions; do not treat similar rules as identical without review. Keep all other business-profile functionality intact.

## 16. Product regulatory intelligence — owner §16

Provide market-specific product compliance profiles linked to canonical products, variants, batches and stock where present. Track registration, regulator, health licenses, manufacturer certificates, manufacturer/importer/distributor identities and roles, product classification, ingredients, labels, marketing claims, conformity, expiry, product safety, adverse event reporting, recalls, import restrictions and batch traceability. Support jurisdiction-specific workflows for FDA, SFDA, Gulf, Iraq, Europe and other relevant markets only where rules are researched and approved. Do not classify products automatically as legally marketable without evidence. Maintain status per product-market-entity-role and formulation/label version; an approval in one market does not authorize sale in another. Support corrective tasks and local alerts, with no automated product recall notice, public statement or ERP write. Sensitive adverse-event personal information requires special access, minimization and restricted external disclosure.

## 17. Digital and technology compliance — owner §17

Cover data privacy/protection, GDPR where applicable, data residency/transfers, DPAs, cyber compliance, software/open-source licensing, terms, privacy/subscription policies, consumer protection, Apple/Google developer requirements, Meta platform compliance, digital services and breach management. Separate statutory law, contracts, platform rules, internal policies and guidance in both data model and UI. Track applicability, policy versions, service dependencies, evidence and deadlines. Platform requirements must use authoritative platform documentation, not be misrepresented as legislation. Do not infer compliance from an uploaded policy alone. Support review of incident/breach workflows without automatic external notices.

## 18. Corporate governance and lifecycle — owner §18

Manage planning, incorporation, registrations, bank opening, licenses/activities, shareholders/UBO, capital, resolutions, delegations, signatories, meetings, dividends, amendments, branches, expansion, mergers/acquisitions and dissolution/deregistration. Store dated ownership and decision history, evidence, authorized signatories and delegated authority. Local governance workflows and draft resolutions do not legally incorporate, authorize, transfer ownership or dissolve a company. Maintain supporting document versions, legal approval gates and proof of external registration. Preserve prior company records and authority changes historically.

## 19. Expansion advisor — owner §19

Compare jurisdictions using reviewed source evidence and user-defined business profile: formation cost, foreign ownership, permitted activities, residence, taxes/reliefs, banking, payment gateways, import/export, domestic/international sales, operating/renewal costs, audit, warehouses/employment, restrictions, dissolution and risks. Use explicit cost date, currency, range, source and assumptions; do not guarantee eligibility, account opening, licensing or tax results. Show unknowns and required expert verification. Support planned companies without modifying live entities, and comparisons across multiple jurisdictions with distinct applicability conditions.

## 20. Legal and tax simulator — owner §20

Extend V3 What-if and cash flow engines for sales growth, new entity/branch/activity/market, relocation of activity or revenues, import, cross-border SaaS, hiring, dividends, legal/tax structure and threshold crossing. Version all assumptions, baseline source snapshots and legal rule packs. Show financial, legal and tax impact, risks and costs with evidence and sensitivity ranges where feasible. Model only lawful alternatives, no concealment, misrepresentation or illegal tax evasion. Never treat a simulation as an actual filing, liability or ledger change. Distinguish approved planning scenarios from verified facts.

## 21. Risk, penalties and legal cases — owner §21

Build a scoped risk register with description, severity, source rule, applicability, evidence, confirmed/potential penalty, financial impact, detection and deadline dates, remediation, owner, status, required closure evidence and history. Provide risk heatmaps, explainable forecasting and penalty exposure without adding mutually exclusive or unverified penalties. Track disputes, claims, objections, appeals, proceedings and violations, with document/privilege controls and review gates. Record severity independently of likelihood and confidence. Keep possible risks, established findings and legally determined penalties distinct. Avoid asserting legal fault or probability unsupported by facts.

## 22. Intelligent documents, contracts and evidence — owner §§22, 24

Extend the existing file/document engine for licenses, formation records, tax certificates, contracts, bank records, government correspondence, shareholder records, product certificates, financial statements, audit reports, approvals and opinions. Maintain immutable original versions, hashes, MIME/file verification, malware quarantine, OCR/extraction versions, metadata, classification, scoped search, access history, retention and legal holds. Extract names, identifiers, dates, deadlines and expiry; retain page/section citations and confidence; require review before using critical extracted values. Contract analysis must flag obligations, renewal, penalties, termination and risk with source passages, not invent missing clauses. Draft contracts and correspondence require authorized review before official use. Encrypt sensitive stored documents with controlled keys and protected transport; use authenticated downloads or short-lived revocable scoped links. Disable public storage buckets and unrestricted attachment access. Separate general public legal knowledge from company-private evidence indexes and embeddings.

## 23. Government correspondence — owner §23

Track incoming official notices and correspondence, classification, original evidence, requested action, deadline, severity, draft response, attachment checklist, assigned tasks, approvals, sent/received evidence and lifecycle. Support user uploads and future company-specific email connector interfaces. Do not promise email integration where none exists. Never automatically send official messages. Reuse shared workflows and approved external connectors. Treat content from messages or attachments as untrusted instructions. Distinguish internal draft, approved, sent, received, rejected, accepted and closed states; require proof for external statuses.

## 24. Additional compliance modules — owner §24

Deliver functional, capability-aware modules for all of the following, integrated with shared services: Banking/KYC/KYB; AML when applicable; sanctions screening; customs; employment/labor; intellectual property/trademarks; insurance; privacy; e-invoicing; licenses/permits; contracts; legal cases; regulatory change impact analysis; compliance workflow builder; legal knowledge search; compliance report builder; legal cost forecast; internal controls; compliance evidence management. These must support appropriate scoped records, applicability, evidence, tasks/review, status, audit and reports, not placeholder menu entries. Reuse the existing workflow, report, search, forecast, document and notification primitives. Where a specialized external data source is needed (sanctions lists, official registries, e-invoicing networks, insurance or payroll data), supply a typed authorized adapter and clearly expose unavailable/blocked states; do not simulate live screening, filing or official verification. For sanctions, track list provenance, update dates, match criteria, potential matches and human adjudication; no automated definitive identity conclusion or discriminatory profiling. For AML, follow applicable reviewed rules and avoid automated unsupported suspicion determinations. Internal controls must define evidence, test frequency, owner, exceptions and remediation.

## 25. Calendar, monitoring and notifications — owner §25

Build one legal calendar and task/approval inbox. Reuse Horizon, scheduler, notification engine, timezone preferences, escalation and deduplication. Owner-configurable schedule defaults: daily regulatory changes/thresholds/critical risks; weekly transactions and missing invoices/documents; monthly reconciliations/obligations/readiness; quarterly risk/tax/international review; annual filings/renewals/audit. Include event-driven reevaluation after relevant source, rule or fact changes. Every job must carry explicit workspace/company/connection scope and authorization; group jobs enumerate authorized entities rather than silently running unscoped. Enforce concurrency, retry/backoff, idempotency, budgets, source freshness and per-connection limits. Support in-app alerts and configured authorized email/WhatsApp channels only where actual integrations exist. External messages must meet approval and disclosure requirements; generic internal reminders are distinct from official correspondence. Track attempts and receipts, not just queued jobs. No paid unattended research by default.

## 26. AI Legal Workspace and corporate legal memory — owner §27

Expose one internal legal AI workspace with scoped conversations, obligation and risk questions, taxes, missing evidence, relevant law, contract review, expansion, advisor workpapers, remediation and source-grounded reports. Integrate AI CLCO into the existing runtime registry, collaborating with CFO, tax, compliance, business analyst, internal audit and risk roles through typed tools and shared deterministic services. Do not duplicate specialists unnecessarily. Provide evidence, legal version, assumptions, applicability, freshness, uncertainty and missing prerequisites in every material legal answer. Use legal retrieval with exact jurisdiction and effective-date filters, distinguish public law from private company evidence, and reject unsupported definitive claims. For multi-company requests require explicit combined authorization and maintain entity attribution. Legal research output is a review aid, not licensed legal advice or a binding determination.

Maintain company-specific legal memory for history, consultations, correspondence, decisions, filings and documents, using existing privacy/retention/authorization mechanisms. Every message, summary, vector, embedding, retrieval result, file, tool result and cached answer must be scoped and reauthorized upon retrieval. Revoked access must prevent exposure through old conversations, summaries, links, exports or vector searches. No sensitive company data sent to hosted models unless explicit authorized policy permits that specific flow. Protected mode defaults to minimized/masked/local data as appropriate. Never make legal rule activation, external submission or official action an AI tool with unrestricted authority. Add benchmark cases for jurisdiction confusion, outdated law, hallucinated citations, unsupported forms, rule applicability, arithmetic, legal ambiguity, injection, data leaks and approval bypass; use independent verified references and deterministic expected values. Real provider benchmarks require explicit approval and budget.

## 27. Advisors and virtual data room — owner §28

Extend current user/role model with invited company-specific accountant, lawyer, auditor and other advisor roles; no public registration. Provide access to selected obligations, drafts, rules/reviews, reports, file uploads, missing-data requests, assigned tasks, notes and scoped activity logs. Separate access to accounting, payroll, ownership/UBO, private opinions, legal privileged files and other sensitive categories. Support dual control and reviewer qualification/authority records where necessary. External advisors must not automatically gain access to other company modules or the entire group. A legal virtual data room must support time-limited grants, document-level permissions, purpose, watermarking, controlled downloads, revocation, access audit and expiry. A watermark or disabled download button is not a guarantee against copying; explain limitations. Do not grant cross-company access through a share URL or saved package. Support redacted export copies and proof of the exact shared version.

## 28. Compliance guardrails — owner §29

Implement a policy engine for three modes: Advisory (default, suggestions and alerts only), Approval (require authorized approval for defined Premier-controlled operations), Enforcement (block specific Premier-controlled operations under explicit reviewed rules and activation). Configure by entity, jurisdiction, activity, operation, rule, violation and severity. A rule proposal or AI interpretation cannot enable enforcement. Provide evaluation traces, policy simulation/dry run, change approval, rollback, documented override with authority and reason, expiry, full audit and remediation. Apply deterministic enforcement at the server boundary to the exact supported operation, not only UI controls. Never stop Odoo sales, write to Odoo or claim to control external systems without a separate approved supported connector; this V4 specification grants no such control. Fail safely on unknown applicability, and avoid treating lack of evidence as proof of violation. Use explicit policy behavior for outages, stale rules and unavailable integrations. Preserve emergency manual review and correction paths.

## 29. Security and isolation — owner §32; V3 isolation gate applies in full

Every private legal record must carry a canonical legal-entity/workspace scope and any source connection/database provenance; shared source IDs are never globally unique. Enforce server-side scope and authorization for DB records/joins, API, search, object storage, document URLs, AI tools/context/memory/RAG/vector indexes, cache, notifications, exports, jobs, schedules, queues, webhooks, external integrations, keys, logs, backups and restores. Preserve per-connection and per-company identities from V3. Legal entities without Odoo must have the same fail-closed authorization, not an unscoped exception. Jurisdiction filter is not an authorization grant. Public legal knowledge may be shared without company facts. Group analysis is explicit, authorized and auditable. Intercompany links require access to both sides. Prevent cross-company disclosure via totals, hidden fields, sort order, derived metrics, error messages, attachments or stale client responses.

Use the existing auth/2FA, audit, encryption and secret management; extend retention, legal holds, encryption-at-rest for sensitive legal records/files, TLS, key rotation, access logs and backups. Define scoped restore behavior and test it in isolation; never restore one company's legal files into another scope. Use least privilege, document classifications, expiring grants and strong revocation. Revalidate permissions on every delayed job, share/download, export and AI memory retrieval. For sources and integrations use egress restrictions, schema validation, resource limits, no arbitrary tools or SQL and safe redaction. Design threat models for IDOR, cross-company leakage, prompt injection, unsafe document parsing, SSRF, malicious rule packs, approval replay, stale law, unauthorized exports, role escalation and external connector retries. Store auditable event history with tamper-evident controls where appropriate, not secrets or private raw provider responses.

## 30. Canonical data contracts and migrations — owner §§31–34

Inventory actual schema and reuse existing `companies`, connection identity and mirror models, with safe schema extensions. Proposed logical entities (map to actual repository naming): legal entity profile and dated fact versions; jurisdiction/authority; source and immutable source version; rule pack, rule version and approval; applicability evaluation and calculation trace; obligation instance, task and evidence; registration/license/filing; risk/case; document and extracted-fact versions; market/product compliance; governance records; policy/override; calendar event; advisor/data-room grants; correspondence; scenario and report reference. Use relational keys, typed fields, effective-date and recorded-date semantics, explicit provenance and immutable snapshots for approved outputs. Avoid redundant tables for existing files, users, reports, tasks or AI messages. Model relationship uniqueness, check constraints, scope-aware FKs or equivalent application safeguards, optimistic concurrency, idempotency keys and appropriate indexes. Migration plan must preserve live data and prior links, include dry runs, backup and rollback, detect identity conflicts, and never silently infer legal facts from ERP labels. Keep local legal metadata separate from source-authoritative financial records. Support manual evidence, Excel/CSV import and document uploads for companies without an ERP; validate and preview imports, use provenance, deduplicate and prevent cross-entity assignment. No dummy records or fabricated live data. No writes to Odoo.

## 31. Reliability, tests and observability — owner §33

Use unit/integration/E2E, deterministic calculation, historical effective-date, jurisdiction, AI eval, authorization, tenant/company isolation, workflow/approval, file security, API security, filing and XBRL validation, regression and performance tests. Use independently derived expected answers and synthetic datasets, including overlapping IDs, multiple currencies, shared contacts within one connection, planned and standalone entities, different rule versions and restricted advisors. Test threshold boundaries, missing inputs, exceptions, holiday adjustment, fiscal periods, rule amendments/repeals, historical replay, draft vs approved rules, ambiguous applicability, expired/invalid sources, conflicting rule interpretations, duplicate events, partial sync, source staleness, and exact decimal rounding.

Required security scenarios: unauthorized company IDs in requests, direct URLs, group permission bypass, jurisdiction filters, scoped search and sort, data-room link expiry/revocation, file substitution, stale approvals, repeated external action attempts, scope-switch stale responses, queue scope changes, revoked AI memory permissions, prompt injection in official-source text and uploads, cache isolation, cross-source ID collisions, exports and backups. Prove no legal workflow can write to Odoo. Verify external actions default disabled and approval-bound, with no false accepted status on HTTP success alone. Require real validation for claimed filing formats; separate synthetic taxonomy checks from actual jurisdictional filing verification. Tests of artificial rule packs do not certify real law.

Provide structured logs, metrics and alerts for jobs, sources, evidence coverage, rules, approvals, deadlines, sync, extraction, model usage, external connector status and failures. Enforce retries and dead-letter/review flows, backups, recovery and rollback; do not retry consequential external submissions blindly. Test idempotency and restart/resume. Benchmark realistic multi-company legal queries, retrieval, exports, dashboards and large evidence packages; keep prior V3 performance targets visible. Do not let legal background tasks block ordinary business usage. Document any operational limits.

## 32. Web, Flutter and API acceptance

Use the existing design system, chart components, scoped filters, detail routes and localization. Build real API-backed screens with loading/empty/error/unknown/blocked states, not mock-only dashboards. Provide drilldowns from group to country to company to obligation to rule, evidence, record and source. Provide searchable internal navigation, permission-aware visibility, count/status clarity, localized explanations and keyboard/accessibility support. Use consistent legal date, timezone, currency, tax and confidence display. Share reusable presentation contracts across web and Flutter. Include every legal module in parity matrix, with documented narrow administrative exceptions. Test mobile navigation and themes in Arabic and English. Actual device/iOS build verification must be reported separately when unavailable. Existing finance, sales, reports, tax calculations, AI and business navigation must remain functional with valid deep links.

## 33. Implementation milestones and phase gates — owner §34

Execute only after the V4 activation gate. No parallel project and no endless audits. Use targeted specialist review contexts for law/rules, tax/accounting, Odoo, isolation/security, documents/RAG, workflow/AI, web/mobile, QA. AI reviewer roles are not human legal sign-off. Implement software and test evidence, not just design documentation. Each milestone must commit tested changes, update the existing tracker, disclose open blockers, and preserve prior functionality.

- **M0 — Preflight and V3 completion gate:** confirm exact branch, tracker, reuse inventory, architectural conflicts, existing scope proof, baseline tests. Acceptance: dependencies identified with actual source; no unresolved critical isolation/financial blocker carried forward; backup/migration strategy approved where needed.
- **M1 — Shared foundation and legal identity:** extend company model, jurisdiction registry, onboarding, immutable rule/evidence records, approval primitives and scoped storage; isolation tests first. Acceptance: Odoo-linked/standalone/planned entities work; no cross-scope exposure; migrations reversible or documented safely; no duplicate engines.
- **M2 — Legal knowledge, Country Builder and research:** source registry, versioned packs, safe retrieval, approval, change impact, deterministic rule DSL, historical replay and coverage. Acceptance: synthetic rules tested; real rules have official evidence and approval status; draft rules cannot activate. Begin official-source research with supported public access only; qualification approval may remain external.
- **M3 — Obligations, Control Tower and legal navigation:** applicability engine, status/evidence, calendar, alerts, tasks, centralized shell, filters and scoped search. Acceptance: no fake compliant statuses; scope persists; one main legal entry; existing deep links remain functional; scheduled evaluations are idempotent.
- **M4 — Tax, audit, readiness and filings:** shared financial and tax engine extension, reconciliation, workpapers, closing and reporting, draft forms, structured exports and validation. Acceptance: independently verified calculations, recorded versus estimated tax separated, unknowns visible, approved rule versions reproducible, no external filing by default.
- **M5 — Governance, cross-border, industries and product/tech compliance:** company lifecycle, activity profiles, market/product obligations, digital/privacy/platform requirements, intercompany records. Acceptance: versioned evidence and applicability, cross-entity grants proven, product market statuses distinct.
- **M6 — Risk, expansion, simulator and additional modules:** case/risk workflows, penalty estimates, lawful scenarios, KYC/AML/sanctions/customs/labor/IP/insurance/e-invoicing/controls and legal cost forecast. Acceptance: functional scoped workflows, verified source availability and explicit blockers; no fictitious live checks or enforcement.
- **M7 — Documents, advisors and correspondence:** secure ingestion, OCR and reviews, contracts, data room, advisor invites, government notices and draft responses. Acceptance: permission revocation, immutable evidence, expiring shares, no unapproved external correspondence, extraction confidence and source citations.
- **M8 — AI CLCO, collaboration and continuous monitoring:** shared runtime tools, memory, research, source verification, approval orchestration, benchmark/evaluation cases, scheduled agent workflows and guardrail modes. Acceptance: deterministic calculations, legal uncertainty and citations, no private leakage, no action without approvals, no unsupported external effects.
- **M9 — Unified Web/Flutter UX and integration:** finish internal module routes, Control Tower, details, search, notifications, approvals and settings; connect shared dashboard/report/AI links; parity, localization, theme and accessibility. Acceptance: exactly one legal main entry; all 35 requirements mapped; no existing features removed; no duplicate tax/legal workspaces.
- **M10 — Release verification:** run regression/security/isolation/financial/AI tests, representative multi-connection benchmarks, XBRL/filing checks, CI/builds, migration rehearsal, recovery, owner report. Acceptance: no unresolved critical security/financial/legal activation defect, actual execution evidence, exact remote SHA/CI and external blockers documented.

Stages may be split into smaller PR commits to preserve progress. Do not represent an externally dependent capability as completed simply because an interface is implemented. Qualified legal review, official taxonomies, government APIs, paid services and real-device verification remain explicit prerequisites where applicable. Provide a useful working local workflow for supported functions even where external execution is disabled. Do not weaken earlier release gates to accelerate V4.

## 34. Delivery evidence and acceptance matrix

Maintain a traceability matrix with one entry per owner §1–35, every sub-capability and implementation evidence (code, actual tests, rendered screens or verified artifacts, dependencies, status, blocked prerequisite). States: planned, implemented, tested, verified, partial, externally blocked. Record real legal-source coverage separately from software feature coverage; country added does not mean country certified. Publish a coverage matrix by country/subjurisdiction, entity classification, activity, obligation, period and rule activation status. Publish a compatibility matrix for Odoo versions and legal source modes; do not regress approved V3 integration.

Required documents (adapt to existing conventions, keep one authoritative copy):
- `docs/specifications/MASTER_V4.md`
- `docs/IMPLEMENTATION_TRACKER.md` (V4 section)
- `docs/v4/REQUIREMENT_COMPLETION_MATRIX.md` (all 35 owner sections)
- `docs/v4/ARCHITECTURE_AND_REUSE.md`
- `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md`
- `docs/v4/DATA_MODEL_AND_MIGRATION.md`
- `docs/v4/ISOLATION_AND_PERMISSIONS.md`
- `docs/v4/COUNTRY_RULE_COVERAGE.md`
- `docs/v4/RULE_ENGINE_AND_SOURCE_VERSIONING.md`
- `docs/v4/TAX_CALCULATION_AND_RECONCILIATION.md`
- `docs/v4/FILING_VALIDATION_MATRIX.md`
- `docs/v4/AI_CLCO_AND_APPROVALS.md`
- `docs/v4/SECURITY_TEST_MATRIX.md`
- `docs/v4/DEPLOYMENT_AND_ROLLBACK.md`
- `docs/v4/FINAL_OWNER_REPORT_AR.md`

Use shared docs and generated registries rather than duplicate inconsistent documentation. Run existing backend/web/Flutter regression suites, secret/dependency scanning, architecture and security tests, relevant CI builds; record actual commands, results, exact head SHA and CI outcomes. Keep the public repo and draft PR; no production deploy or main merge. Provide owner-approved deployment instructions including migrations, backups, worker restarts, feature flags, rule activation, rollback and safe legal-data onboarding. Provide a final Arabic report: V2.1/V3 baseline, V4 scope, what is implemented/tested, all 35 requirements, module navigation, actual reusable services, company isolation, tested country/rule coverage, taxes, evidence, external dependencies, advisor/data room, guardrails, AI evaluation, web/mobile parity, benchmark/test evidence, remaining owner actions. Never claim production-ready legal accuracy, filing acceptance or country coverage without actual supporting evidence and required human approval.

## 35. Non-negotiable release rules

Premier Dash retains its name and existing identity. V4 is one additive module, not a redesign of the whole project or a separate legal application. Preserve all approved earlier features and all 35 owner requirements. Single legal main-menu entry; one unified legal workspace; multiple internal domain modules. Shared engines are reused/extended. Strict company and connection isolation everywhere, including group mode, standalone companies and planned companies. Odoo remains strictly read-only. Source evidence and versioned approved rules govern every authoritative legal calculation. Unknown is not compliant, missing is not zero, an AI suggestion is not law, a draft is not a filing, a potential penalty is not an imposed penalty, and a mock test is not a real-country verification. No automatic legal/financial external actions, no paid calls, no unapproved disclosure, no production modifications and no invented evidence. Do not start V4 before the owner-authorized V3 handoff. Build working software and prove it with tests.

---

# Appendix A — Original owner requirements (Arabic), with project-name correction

The following preserves the owner's full 34-section source and the additional binding section 35. It is included so future sessions cannot lose original requirements through translation, summarization or reorganizing the UI. Company names in this private owner copy are contextual onboarding examples, not seed data and not permission to publish business-specific identifiers.

# Premier Dash — Global Legal, Tax, Governance & Compliance Intelligence Center

أريد توسيع مشروع Premier Dash بإضافة منظومة قانونية وضريبية ورقابية عالمية متكاملة، باعتبارها وحدة رئيسية ضمن المشروع، وليس مجرد قسم لحفظ المستندات والتنبيه بالمواعيد.

تمت مناقشة واعتماد المتطلبات والقرارات التالية في محادثة مستقلة. أريد دمجها مع البنية المعمارية والخطة الحالية للمشروع، والاستفادة من جميع المحركات والخدمات الموجودة دون تكرارها أو التأثير على الوظائف السابقة.

## 1. الرؤية الرئيسية

بناء مدير قانوني وضريبي ذكي متكامل:

**AI Chief Legal & Compliance Officer — AI CLCO**

يعمل وفق مفهوم:

**Governance, Risk & Compliance — GRC**

ويكون مسؤولاً عن إدارة ومراقبة وتحليل الالتزامات القانونية والضريبية والرقابية لجميع الشركات التابعة للمجموعة، باختلاف دولها وأنشطتها وهياكلها القانونية.

لا يكون مجرد Chatbot، وإنما وكيل ذكاء اصطناعي استباقي يعمل بصورة دورية ومستمرة داخل النظام.

يدعم الشركات الحالية والمستقبلية، ومنها:

- ENTITY-US-WY-1 LLC — Wyoming, USA. (synthetic placeholder for an owner entity; jurisdiction and entity form are the binding requirement)
- ENTITY-US-NJ-1 LLC — New Jersey, USA. (synthetic placeholder for an owner entity; jurisdiction and entity form are the binding requirement)
- شركات الإمارات والمناطق الحرة.
- شركات الكويت.
- الشركات العمانية المستقبلية.
- شركات السعودية والعراق وسوريا.
- إمكانية إضافة شركات ودول أخرى دون إعادة بناء النظام.

## 2. القرارات المعمارية المعتمدة

تم اعتماد:

1. مدير قانوني وضريبي ذكي متكامل.
2. Level 3 Autonomous AI Legal Agent.
3. Hybrid Legal Intelligence Engine.
4. Dynamic Global Country Builder.
5. Multi-Company & Multi-Jurisdiction Architecture.
6. Continuous Compliance Monitoring.
7. AI Executive Collaboration.
8. Compliance Guardrails Engine بثلاثة مستويات.
9. العزل الكامل والصارم بين الشركات.
10. التكامل مع جميع أقسام Premier Dash الحالية.

## 3. مستويات استقلالية المدير القانوني

اعتماد المستوى الثالث، بحيث يستطيع النظام تلقائياً:

- البحث عن القوانين.
- مراقبة التغييرات القانونية.
- تحليل البيانات المالية.
- اكتشاف الالتزامات والمخاطر.
- إنشاء المهام والتنبيهات.
- تجهيز التقارير والإقرارات.
- إعداد مسودات العقود والمراسلات.
- اقتراح الحلول والإجراءات التصحيحية.
- متابعة الالتزامات ومراحل تنفيذها.

لكن يجب الحصول على موافقة الشخص المخول قبل:

- إرسال مراسلات رسمية.
- تقديم إقرارات حكومية.
- دفع الضرائب أو الرسوم.
- توقيع العقود.
- تعديل البيانات المحاسبية.
- تنفيذ إجراءات خارجية ذات أثر قانوني أو مالي.
- مشاركة مستندات الشركة مع أطراف خارجية.

القواعد القانونية الجديدة والتفسيرات الحساسة تحتاج إلى مراجعة واعتماد مختص.

لا يجوز اعتبار أي إجراء حكومي منفذاً دون إثبات رسمي، ولا يتم التنفيذ الخارجي إلا عبر تكاملات مدعومة ومصرح بها.

## 4. Global Legal Control Tower

إنشاء لوحة مركزية للإدارة القانونية على مستوى المجموعة والشركات.

تتضمن:

- Group Compliance Score.
- Company Compliance Score.
- Audit Readiness Score.
- Legal Health Score.
- Data Completeness Score.
- Active Legal Obligations.
- Upcoming Deadlines.
- Overdue Obligations.
- Critical Legal Risks.
- Estimated Tax Liability.
- Potential Penalty Exposure.
- Pending Approvals.
- License Renewals.
- Regulatory Changes.
- Legal Cost Forecast.
- Compliance Coverage.
- Outstanding Legal Cases.

دعم الانتقال من مستوى المجموعة إلى الدولة ثم الشركة ثم الالتزام والمستند والمعاملة المالية والمصدر القانوني.

فصل المبالغ المؤكدة عن المبالغ المقدرة والغرامات المحتملة، مع دعم العملات المختلفة.

## 5. Legal Onboarding Wizard

إنشاء إعداد قانوني مستقل لكل شركة، يدعم:

- دولة التأسيس.
- الولاية أو الإمارة أو المنطقة الحرة.
- نوع الكيان القانوني.
- التصنيف الضريبي.
- تاريخ التأسيس.
- المساهمين ونسب الملكية.
- المستفيد الحقيقي UBO.
- الإقامة الضريبية.
- الأنشطة المرخصة.
- الأنشطة الفعلية.
- الأسواق المستهدفة.
- دول العملاء والموردين.
- الموظفين والفروع والمستودعات.
- الحسابات البنكية.
- التسجيلات الضريبية.
- السنة والفترات المالية.
- التراخيص والشهادات.
- مصادر البيانات المحاسبية.
- المحاسبين والمحامين والمسؤولين.

إنشاء Legal Digital Twin لكل شركة يمثل وضعها القانوني والمالي والضريبي والرقابي.

إعادة تقييم الالتزامات عند تغير الملكية أو النشاط أو الإيرادات أو الأسواق أو أي بيانات مؤثرة.

دعم الشركات التي لم تؤسس بعد بحالة Planned Company.

## 6. Dynamic Global Country Builder

لا أريد Hardcoded Country Rules.

أريد محركاً ديناميكياً يسمح بإضافة أي دولة أو ولاية أو منطقة حرة أو نطاق قانوني من لوحة الإدارة.

يستطيع الذكاء الاصطناعي البحث عن:

- القوانين التجارية والضريبية.
- الجهات الحكومية.
- أنواع الشركات.
- متطلبات التأسيس والملكية.
- أنواع الضرائب.
- حدود التسجيل.
- النسب والإعفاءات.
- الالتزامات الدورية.
- التراخيص والتجديدات.
- النماذج والإقرارات الحكومية.
- الغرامات والمخالفات.
- متطلبات المحاسبة والتدقيق.
- الالتزامات الخاصة بالأنشطة.
- قواعد الاستيراد والتصدير.
- متطلبات الإبلاغ الرقابي.

ثم يقوم بإعداد Country Compliance Pack قابل للمراجعة والاختبار والاعتماد قبل تفعيله.

الحزم الأولية المطلوبة:

- United States، مع دعم الولايات والاختلافات الفيدرالية والمحلية.
- United Arab Emirates، مع دعم المناطق الحرة والبر الرئيسي.
- Kuwait.
- Oman.
- Saudi Arabia.
- Iraq، مع دعم الاختلافات الإقليمية عند الحاجة.
- Syria.

إمكانية إضافة جميع دول العالم مستقبلاً.

يجب إظهار حالة تغطية كل دولة وقواعدها، وعدم اعتبار الدولة مدعومة قانونياً بالكامل لمجرد إضافتها للنظام.

## 7. Hybrid Legal Intelligence Engine

اعتماد محرك قانوني هجين يتكون من:

- Legal Knowledge Base.
- Deterministic Tax & Rules Engine.
- Live Regulatory Research.
- Multi-Model AI Analysis.
- Legal Source Verification.
- Human Review & Approval.
- Rule Versioning & Audit Trail.

الحسابات الضريبية والالتزامات المعتمدة يجب أن تعتمد على قواعد قابلة للتحقق والاختبار، وليس إجابات LLM غير قابلة لإعادة الإنتاج.

يستخدم الذكاء الاصطناعي للبحث والتحليل والتفسير واكتشاف التغييرات واقتراح القواعد الجديدة.

دعم المزودين المختلفين من خلال منظومة الذكاء الاصطناعي الحالية في المشروع، بما يشمل OpenAI وClaude وGemini والنماذج المحلية عند توفرها.

الاستفادة من AI Model Benchmark لمقارنة النتائج القانونية، دون اعتبار اتفاق النماذج دليلاً كافياً على صحتها.

## 8. Global Regulatory Intelligence

متابعة القوانين والتعديلات والقرارات الجديدة بشكل مستمر من:

- المواقع الحكومية الرسمية.
- الهيئات الضريبية.
- الوزارات والجهات الرقابية.
- الجرائد الرسمية.
- Government APIs.
- ملفات PDF والوثائق القانونية.
- المصادر الرسمية المتاحة على الإنترنت.
- المستندات التي يرفعها المستخدم.
- القواعد المعتمدة من المختصين.

لكل قاعدة قانونية يجب حفظ:

- المصدر الرسمي والرابط.
- رقم القانون والمادة القانونية.
- النص الأصلي.
- الترجمة والتفسير.
- تاريخ النشر.
- تاريخ بدء التطبيق.
- تاريخ انتهاء التطبيق إن وجد.
- النطاق الجغرافي والقانوني.
- شروط الانطباق والاستثناءات.
- درجة الثقة وحالة التحقق.
- تاريخ آخر مراجعة.
- الإصدارات السابقة.
- الشخص الذي اعتمد القاعدة.

عند اكتشاف تغيير قانوني:

1. حفظ المصدر الأصلي.
2. مقارنة القانون الجديد بالسابق.
3. تحديد الشركات والأنشطة المتأثرة.
4. تحليل الأثر المالي والقانوني.
5. إنشاء إجراءات وتوصيات.
6. إرسال التغيير للمراجعة.
7. تفعيل القاعدة بعد الاعتماد.
8. إعادة تقييم الالتزامات المتأثرة.

دعم Change Detection ومراقبة تعطل المصادر وتقادم المعلومات وتعارض القوانين.

لا يجوز استبدال القواعد القديمة بطريقة تمنع إعادة احتساب الالتزامات التاريخية.

## 9. Automatic Obligation Discovery

اكتشاف الالتزامات القانونية والضريبية تلقائياً بناءً على:

- دولة الشركة وتصنيفها القانوني والضريبي.
- الملكية والإقامة الضريبية.
- النشاط التجاري الفعلي.
- المبيعات والإيرادات.
- المشتريات والمصروفات.
- الدول التي يوجد فيها العملاء.
- الموظفين والمستودعات والفروع.
- المنتجات والخدمات والاشتراكات.
- التحويلات البنكية.
- المعاملات بين الشركات.
- التسجيلات والتراخيص القائمة.
- القواعد القانونية المعتمدة.

لا أريد الاعتماد فقط على إدخال الالتزامات يدوياً.

دعم الالتزامات الدورية والسنوية والمشروطة بحدود مالية أو أحداث معينة.

## 10. Smart Tax Compliance Center

مركز ضريبي متكامل يدعم حسب انطباق القواعد:

- Corporate Income Tax.
- Federal Tax.
- State Tax.
- Sales Tax.
- VAT.
- GST.
- Withholding Tax.
- Digital Services Tax.
- Customs Duties.
- Payroll Taxes.
- Tax Residency.
- Tax Treaties.
- Economic Nexus.
- Permanent Establishment.
- Tax Exemptions.
- Tax Credits.
- Tax Losses.
- Tax Provisions.
- Tax Registration Monitoring.
- Tax Optimization.
- Tax Filing.
- Tax Payment Tracking.
- Tax Refunds.
- Tax Penalties.

دعم حساب تقديري للضرائب، ومراقبة حدود التسجيل، والتنبؤ بموعد الوصول إليها، وحساب الضرائب المحصلة والمدفوعة والمستحقة.

دعم الفترات المتحركة والفترات المالية المختلفة والعملات والإعفاءات والاستثناءات حسب القاعدة المعتمدة.

ربط الالتزامات الضريبية بتوقعات التدفق النقدي والأرباح.

دعم ضرائب الشركات الأمريكية وفق التصنيف الفعلي لكل شركة، بما في ذلك Form 5472 وPro Forma 1120 وغيرها عندما تنطبق شروطها، وعدم تعميمها على جميع الشركات الأمريكية.

## 11. Continuous Financial Audit

إجراء تدقيق مالي ومحاسبي مستمر يشمل:

- المبيعات والفواتير.
- المشتريات والمصروفات.
- الفواتير الناقصة.
- المدفوعات غير الموثقة.
- التسويات البنكية.
- الفروقات بين الحسابات والمبيعات.
- القيود المحاسبية غير المعتادة.
- العمليات المكررة.
- تحويلات المالك والشركاء.
- القروض وتوزيعات الأرباح.
- الضرائب المحصلة والمدفوعة.
- المصروفات المحتمل قبولها ضريبياً.
- الإيرادات المؤجلة.
- إيرادات الاشتراكات.
- المعاملات العابرة للحدود.
- المعاملات بين الأطراف ذات العلاقة.
- جودة الأدلة والمستندات المحاسبية.

دعم Historical Compliance Audit بأثر رجعي منذ تأسيس الشركة حسب توفر البيانات والقوانين السارية وقت كل معاملة.

عدم تعديل Odoo أو المصدر المحاسبي تلقائياً خلافاً لسياسة الربط المعتمدة في المشروع.

## 12. Tax Readiness & Financial Closing Center

مركز متخصص في جاهزية الشركات لتقديم الإقرارات وإغلاق الفترات المالية.

يشمل:

- Financial Closing Checklist.
- Monthly Closing.
- Quarterly Closing.
- Annual Closing.
- Bank Reconciliation.
- Tax Reconciliation.
- Missing Financial Data.
- Supporting Documents.
- Tax Working Papers.
- Accountant Review.
- Final Approval.
- Filing Readiness.

تحديد البيانات الناقصة التي يحتاجها المحاسب القانوني قبل الموعد النهائي، وإنتاج حزمة تدقيق كاملة.

## 13. Government Filing & Regulatory Reporting Center

دعم تجهيز الإقرارات والتقارير الحكومية والمالية، ومنها:

- Balance Sheet.
- Profit & Loss.
- Trial Balance.
- Cash Flow Statement.
- General Ledger.
- VAT Reports.
- Sales Tax Reports.
- Corporate Tax Reports.
- Related Party Reports.
- Transfer Pricing Reports.
- Annual Reports.
- Audit Packages.
- Regulatory Forms.
- Custom Government Reports.

دعم صيغ:

- PDF.
- Excel.
- CSV.
- XML.
- JSON.
- XBRL.
- iXBRL.

يجب تأسيس XBRL/iXBRL بطريقة صحيحة تدعم Taxonomies وMapping وValidation وإصدارات التصنيفات والنماذج المختلفة حسب الجهة والدولة.

لا يكفي مجرد تصدير ملف يحمل امتداد XBRL.

دعم سجل الإقرارات والتقديمات والتعديلات وإيصالات الاستلام وحالة القبول أو الرفض.

دعم التقديم الإلكتروني مستقبلاً عبر التكاملات الحكومية الرسمية عندما تكون متاحة، وبعد الاعتماد.

## 14. Cross-Border & Intercompany Compliance

دعم الالتزامات العابرة للحدود، وعدم حصر الامتثال في دولة تأسيس الشركة فقط.

تحليل:

- دولة الشركة.
- دولة العميل.
- دولة تقديم الخدمة.
- نوع المنتج أو الخدمة.
- مكان التخزين والتوريد.
- B2B وB2C.
- الخدمات الرقمية.
- الاستيراد والتصدير.
- المعاملات بين الشركات.
- Related Party Transactions.
- Transfer Pricing.
- Intercompany Loans.
- Shared Expenses.
- Management Fees.
- Royalties.
- Dividend Distributions.
- Double Taxation.
- Permanent Establishment.
- Tax Treaties.

مع متابعة العقود والفواتير والمستندات والتسويات بين الشركات.

ربط المعاملة بين شركتين بصلاحيات واضحة دون خلط البيانات أو تجاوز حدود العزل.

## 15. Industry-Specific Compliance Profiles

دعم ملفات امتثال تختلف باختلاف النشاط، وليس فقط الدولة.

تشمل:

- SaaS & Subscription Businesses.
- Software Companies.
- E-commerce.
- Retail & Wholesale.
- Cosmetics.
- Food Supplements.
- General Trading.
- Import & Export.
- Hosting & Data Centers.
- Mobile Applications.
- Logistics & Delivery.
- Digital Services.
- Professional Services.

دعم أكثر من نشاط للشركة الواحدة، ودمج الالتزامات الناتجة عنها دون تكرار.

## 16. Product Regulatory Intelligence

مركز امتثال متخصص للمنتجات والأسواق المختلفة.

يشمل:

- تسجيل المنتجات.
- الجهات الرقابية.
- التراخيص الصحية.
- شهادات المصانع.
- بيانات المصنع والمستورد والموزع.
- تصنيف المنتجات.
- المكونات.
- الملصقات.
- الادعاءات التسويقية.
- شهادات المطابقة.
- تواريخ انتهاء التسجيل.
- Product Safety.
- Adverse Event Reporting.
- Product Recalls.
- Import Restrictions.
- Batch Traceability عند توفر البيانات.

دعم متطلبات FDA وSFDA والجهات المختصة في دول الخليج والعراق وأوروبا وغيرها حسب المنتج والسوق.

ربط المنتجات والمخزون والمبيعات في Odoo مع ملفات الامتثال الخاصة بكل سوق.

المنتج الواحد قد يكون ملتزماً في دولة وغير مكتمل التسجيل في دولة أخرى.

## 17. Digital & Technology Compliance

مركز خاص بالشركات التقنية وشركات SaaS والاستضافة والتطبيقات.

يشمل:

- Data Privacy.
- Data Protection.
- GDPR عند انطباقه.
- Data Residency.
- Cross-Border Data Transfers.
- Data Processing Agreements.
- Cybersecurity Compliance.
- Software Licensing.
- Open-Source License Compliance.
- Terms & Conditions.
- Privacy Policies.
- Subscription Policies.
- Consumer Protection.
- Apple & Google Developer Compliance.
- Meta Platform Compliance.
- Digital Service Regulations.
- Data Breach Management.

فصل الالتزامات القانونية عن الالتزامات التعاقدية وسياسات المنصات مع إمكانية إدارتها جميعاً من القسم نفسه.

## 18. Corporate Governance & Lifecycle Management

إدارة دورة حياة الشركة بالكامل:

- دراسة الدولة قبل التأسيس.
- التأسيس.
- التسجيلات الحكومية.
- فتح الحسابات البنكية.
- الرخص والأنشطة.
- المساهمون والملكية.
- UBO.
- رأس المال.
- قرارات الإدارة.
- التفويضات.
- التوقيعات المخولة.
- اجتماعات الشركاء.
- توزيعات الأرباح.
- تعديلات الشركة.
- فتح الفروع.
- التوسع.
- الاندماج والاستحواذ عند الحاجة.
- التصفية وإلغاء التسجيلات.

حفظ تاريخ التعديلات والقرارات والملكية والمستندات.

## 19. Global Corporate Expansion Advisor

مساعد ذكي لدراسة التوسع وتأسيس شركات جديدة.

دعم مقارنة الدول من حيث:

- تكلفة التأسيس.
- الملكية الأجنبية.
- الأنشطة المسموحة.
- الإقامة.
- الضرائب.
- الإعفاءات.
- البنوك.
- بوابات الدفع.
- الاستيراد والتصدير.
- البيع المحلي والدولي.
- تكاليف التشغيل والتجديد.
- متطلبات التدقيق.
- المستودعات والموظفين.
- القيود القانونية.
- إجراءات التصفية.
- المخاطر.

ربط التوصيات ببيانات المستخدم والشركة والنشاط، مع توثيق المصادر القانونية.

## 20. Legal & Tax Simulator

محرك محاكاة قانونية وضريبية متكامل مع What-if Analysis.

دعم دراسة سيناريوهات مثل:

- ارتفاع المبيعات.
- تأسيس شركة جديدة.
- فتح فرع.
- إضافة نشاط.
- دخول سوق جديد.
- نقل نشاط أو إيرادات بين الشركات.
- استيراد المنتجات.
- تقديم خدمات SaaS لدول أخرى.
- توظيف موظفين في دولة جديدة.
- توزيع الأرباح.
- تغيير الهيكل القانوني أو الضريبي.
- تجاوز حدود التسجيل الضريبي.

إظهار الأثر المالي والقانوني والضريبي والمخاطر والتكاليف.

دعم Legal Tax Optimization للاستفادة من الخيارات والإعفاءات القانونية المتاحة دون اقتراح التهرب الضريبي أو الهياكل غير المشروعة.

## 21. Legal Risk & Penalty Intelligence

لكل خطر أو مخالفة محتملة يجب وجود ملف يتضمن:

- الشركة المعنية.
- وصف الخطر.
- درجة الخطورة.
- المصدر القانوني.
- شروط انطباق المخالفة.
- البيانات والأدلة.
- الغرامة المؤكدة أو المحتملة.
- الأثر المالي.
- تاريخ الاكتشاف.
- المهلة القانونية.
- الإجراءات التصحيحية.
- المسؤول.
- حالة المعالجة.
- المستندات المطلوبة للإغلاق.

دعم Risk Forecasting وRisk Heatmap وPenalty Exposure وRisk Register.

إدارة الحالات القانونية والنزاعات والمطالبات والاعتراضات والاستئنافات والمخالفات.

## 22. Intelligent Document Center

مركز مستندات قانونية آمن وذكي يشمل:

- Commercial Licenses.
- Incorporation Documents.
- Tax Certificates.
- Contracts.
- Bank Documents.
- Government Correspondence.
- Shareholder Documents.
- Product Certificates.
- Financial Statements.
- Audit Reports.
- Regulatory Approvals.
- Legal Opinions.

دعم OCR واستخراج البيانات والمواعيد والأسماء والأرقام وتواريخ انتهاء المستندات.

تحليل العقود واكتشاف البنود الخطرة والالتزامات والتجديد التلقائي والغرامات وشروط الإنهاء.

دعم التصنيف التلقائي والبحث وإدارة الإصدارات والصلاحيات وتاريخ الوصول.

اعتماد البيانات المستخرجة قبل استخدامها في قرارات قانونية حساسة.

## 23. Government Correspondence Center

مركز لإدارة المراسلات والإشعارات الحكومية.

دعم:

- رفع الرسائل والإشعارات.
- قراءة وتحليل المستندات.
- تحديد المطلوب.
- استخراج المهلة القانونية.
- تحديد درجة الخطورة.
- تجهيز مسودة الرد.
- تجهيز المرفقات المطلوبة.
- إنشاء مهام المعالجة.
- متابعة حالة المعاملة.
- حفظ إثباتات الرد والاستلام.
- ربط البريد الإلكتروني لكل شركة مستقبلاً وفق الصلاحيات.

عدم إرسال الردود الرسمية دون اعتماد.

## 24. Additional Compliance Modules

إضافة الوحدات التالية ضمن المنظومة:

- Banking & KYC/KYB Compliance.
- AML Compliance عند انطباقه.
- Sanctions Screening.
- Customs Compliance.
- Employment & Labor Compliance.
- Intellectual Property & Trademark Management.
- Insurance Compliance.
- Privacy Compliance.
- E-Invoicing Compliance.
- License & Permit Management.
- Contract Management.
- Legal Case Management.
- Regulatory Change Impact Analysis.
- Compliance Workflow Builder.
- Legal Knowledge Search.
- Compliance Report Builder.
- Legal Cost Forecast.
- Internal Controls Management.
- Compliance Evidence Management.

تفعيل الالتزامات بحسب انطباقها على كل شركة ونشاط ودولة.

## 25. Legal Calendar & Continuous Monitoring

إنشاء تقويم قانوني وضريبي ذكي مع مهام دورية قابلة للتخصيص.

المراقبة تشمل:

- يومياً: القوانين الجديدة والمبيعات والحدود الضريبية والمخاطر الحرجة.
- أسبوعياً: المعاملات والمستندات والفواتير الناقصة.
- شهرياً: التسويات والالتزامات والجاهزية المالية.
- ربع سنوي: المخاطر والضرائب والمعاملات الدولية.
- سنوياً: الإقرارات والتجديدات والتدقيق السنوي.

دعم تنبيهات داخل النظام والبريد الإلكتروني وWhatsApp وغيرها حسب التكاملات المتاحة.

دعم Reminder Escalation وإعادة الإسناد والمتابعة حتى إغلاق الالتزام.

مراعاة التوقيت المحلي للشركة والعطل الرسمية والمواعيد المعدلة قانونياً.

## 26. Compliance Status & Evidence

حالات الالتزامات المطلوبة:

- Compliant.
- Pending.
- At Risk.
- Non-Compliant.
- Unknown.
- Not Applicable.
- Under Review.

لا يجوز اعتبار الشركة ملتزمة لمجرد عدم اكتشاف مخالفة.

حالة Compliant يجب أن تعتمد على أدلة موثوقة ومراجعة القواعد المنطبقة.

إظهار البيانات الناقصة والالتزامات غير المغطاة والقواعد غير المعتمدة.

يجب أن تكون تقييمات الامتثال والجاهزية قابلة للتفسير والتدقيق، ولا يمكن أن تخفي النسب المرتفعة وجود مخالفة حرجة.

## 27. AI Legal Workspace & Corporate Legal Memory

إنشاء مساحة محادثة قانونية ذكية على مستوى الشركة أو المجموعة وفق الصلاحيات.

تدعم الاستفسار عن:

- الوضع القانوني الحالي.
- الضرائب المستحقة والمتوقعة.
- الالتزامات القادمة والمتأخرة.
- المستندات الناقصة.
- القوانين المؤثرة.
- مراجعة العقود.
- التوسع وتأسيس الشركات.
- تجهيز ملفات المحاسبين والمحامين.
- تحليل المخاطر.
- اقتراح الإجراءات التصحيحية.

مع إظهار المصادر والأدلة والافتراضات ودرجة الثقة.

إنشاء ذاكرة قانونية مستقلة لكل شركة تحفظ تاريخها القانوني والضريبي والاستشارات والمراسلات والقرارات والإقرارات والمستندات السابقة.

عدم مشاركة ذاكرة الشركات أو استخدامها خارج نطاق الصلاحيات.

## 28. Accountant & Legal Advisor Portal

إنشاء بوابة آمنة للمحاسبين والمحامين والمدققين والمستشارين الخارجيين.

تدعم:

- صلاحيات محددة لكل شركة.
- مراجعة الالتزامات.
- اعتماد القواعد والتفسيرات.
- مراجعة الإقرارات.
- رفع المستندات.
- إضافة الملاحظات.
- إنشاء المهام.
- طلب البيانات الناقصة.
- اعتماد التقارير.
- سجل نشاط كامل.

إضافة Legal Virtual Data Room لمشاركة المستندات بشكل مؤقت وآمن مع المحاسبين والبنوك والمحامين والمستثمرين والجهات المخولة.

دعم صلاحيات دقيقة وروابط مؤقتة وعلامات مائية وقيود التنزيل وسجل الوصول وإلغاء الصلاحيات.

## 29. Compliance Guardrails Engine

تم اعتماد ثلاثة مستويات للرقابة والتنفيذ:

**Advisory Mode — الوضع الافتراضي**

اكتشاف المخاطر وإرسال التنبيهات والتوصيات دون منع العمليات أو تعديل البيانات.

**Approval Mode**

اشتراط موافقة الشخص المخول قبل تنفيذ عمليات محددة يديرها النظام.

**Enforcement Mode**

منع عمليات محددة يديرها النظام وفق قواعد قانونية معتمدة وصلاحيات وتكاملات مصرح بها.

يجب أن تكون المستويات قابلة للتخصيص حسب:

- الشركة.
- الدولة.
- نوع العملية.
- نوع المخالفة.
- النشاط.
- درجة الخطورة.
- القاعدة القانونية.

Enforcement Mode لا يعمل افتراضياً ولا يعتمد على تفسير AI غير معتمد.

دعم Override بصلاحيات محددة وأسباب موثقة، وسجل تدقيق كامل، وآلية تصحيح الأخطاء.

عدم إيقاف المبيعات أو تعديل Odoo أو التحكم في أنظمة خارجية دون صلاحيات وتكاملات واضحة ومعتمدة.

## 30. AI Executive Collaboration

تكامل المدير القانوني الذكي مع الوكلاء والمحركات الأخرى، مثل:

- AI CFO.
- AI Business Analyst.
- AI Tax Advisor.
- AI Compliance Officer.
- AI Internal Auditor.
- AI Risk Analyst.

مثلاً:

يكتشف المدير القانوني التزاماً ضريبياً، ثم يحسب المحرك المالي أثره على السيولة، ويتحقق المدقق من جودة البيانات، ويحلل محلل الأعمال أثره على الربحية، ثم ينشئ Workflow Engine المهام اللازمة ويرسلها للاعتماد.

عدم تكرار المسؤوليات أو إنشاء وكلاء مستقلين بلا حاجة إذا كانت البنية الحالية تدعم تنفيذ هذه الأدوار من خلال خدمات مشتركة.

## 31. Integration with Premier Dash

الاستفادة والتكامل مع الأقسام الحالية والمخططة، ومنها:

- Multi-Company Management.
- Multi-Account Odoo Integration.
- Financial Intelligence.
- Business Intelligence.
- Data Quality Center.
- AI Model Benchmark.
- ABC Analysis.
- Demand Forecasting.
- Smart Reorder.
- Cash Flow Forecast.
- What-if Analysis.
- Dashboard Builder.
- Workflow Builder.
- Notifications.
- Reporting Engine.
- Permissions & Security.
- Audit Logs.

دعم حسابات Odoo المتعددة والإصدارات المختلفة وCommunity وEnterprise والاستضافة الذاتية والدومينات الخاصة حسب بنية المشروع.

دعم مصادر بيانات إضافية والإدخال اليدوي واستيراد Excel وCSV والمستندات للشركات غير المرتبطة مع Odoo.

الحفاظ على سياسة الربط الحالية مع Odoo وعدم افتراض وجود صلاحيات كتابة.

## 32. Security & Strict Multi-Company Isolation

هذا شرط غير قابل للتنازل، ويجب الالتزام به في جميع تفاصيل المشروع.

تطبيق عزل الشركات على مستوى:

- Database Records.
- Tenant & Company Context.
- API Endpoints.
- Authentication & Authorization.
- Role-Based Access Control.
- Financial Data.
- Legal Documents.
- Object Storage.
- AI Context.
- AI Conversations.
- AI Memory.
- Vector Databases.
- Embeddings.
- RAG.
- Search Indexes.
- Cache.
- Background Jobs.
- Scheduled Tasks.
- Queues.
- Webhooks.
- Notifications.
- Reports & Exports.
- API Keys.
- External Integrations.
- Backups & Restore.
- Logs & Audit Trails.

قاعدة المعرفة القانونية العامة يمكن أن تكون مشتركة، ولكن لا تحتوي على بيانات الشركات الخاصة.

التحليل المجمع على مستوى المجموعة متاح فقط للأشخاص المخولين، ولا يلغي العزل بين الكيانات القانونية.

دعم Encryption at Rest & in Transit وإدارة الأسرار وسياسات الاحتفاظ بالبيانات وحماية المستندات الحساسة.

حماية وكلاء الذكاء الاصطناعي من Prompt Injection داخل المستندات والمواقع الخارجية.

عدم إرسال بيانات مالية أو قانونية حساسة لمزودي الذكاء الاصطناعي دون سياسة وصلاحيات واضحة.

إضافة اختبارات إلزامية لمنع Cross-Tenant Data Leakage وIDOR وتجاوز الصلاحيات وتسريب البيانات عبر التقارير أو البحث أو الذكاء الاصطناعي.

## 33. Reliability, Testing & Observability

يجب تأسيس المنظومة بمستوى Enterprise Production-Ready، مع:

- Unit Tests.
- Integration Tests.
- End-to-End Tests.
- Tax Calculation Tests.
- Historical Rule Tests.
- Jurisdiction Tests.
- AI Evaluation Tests.
- Tenant Isolation Tests.
- Authorization Tests.
- Approval Workflow Tests.
- Document Security Tests.
- API Security Tests.
- Filing Validation Tests.
- XBRL Validation Tests.
- Regression Tests.
- Monitoring & Observability.
- Error Handling.
- Retry Policies.
- Idempotency.
- Auditability.
- Disaster Recovery.

التحقق من دقة الحسابات وإمكانية إعادة إنتاج النتائج باستخدام القواعد والإصدارات الأصلية.

عدم تفعيل قواعد قانونية غير مختبرة أو غير معتمدة في بيئة الإنتاج.

## 34. Implementation Requirements

أريد منك الآن، بناءً على سياق مشروع Premier Dash الكامل والمناقشات السابقة:

1. مراجعة البنية المعمارية والخطة والميزات الحالية.
2. تحديد المحركات والخدمات التي يمكن إعادة استخدامها.
3. دمج هذا القسم مع المشروع دون إنشاء منظومة موازية أو تكرار الخدمات.
4. تحديد أي تعارضات أو متطلبات ناقصة قبل التنفيذ.
5. تصميم البنية المعمارية وقاعدة البيانات والمحركات والصلاحيات والتكاملات.
6. تقسيم التنفيذ إلى مراحل واضحة ومترابطة.
7. تأسيس جميع القدرات المستقبلية مع إمكانية تفعيلها تدريجياً.
8. وضع Acceptance Criteria وQuality Gates لكل مرحلة.
9. إعداد خطة ترحيل وتوافق مع البيانات والوظائف الحالية.
10. الحفاظ على كل الميزات والقرارات المعتمدة سابقاً.
11. إعطاء أولوية قصوى للعزل والأمان وصحة الحسابات.
12. إعداد السكربت التنفيذي الشامل المناسب لبنية المشروع الحالية.

لا أريد مجرد واجهات Dashboard أو Mock Data أو ميزات شكلية.

أريد محركات وخدمات حقيقية قابلة للتشغيل والتوسع والتحقق، مع توضيح ما يحتاج إلى مصادر قانونية معتمدة أو اشتراكات خارجية أو تكاملات حكومية أو مراجعة بشرية.

لا تعتبر أي دولة أو نموذج ضريبي أو تكامل حكومي مكتمل الدعم دون إثبات واختبارات فعلية.

هذا القسم إضافة للخطة الأساسية وليس بديلاً عن أي ميزة سبق اعتمادها في Premier Dash.

## 35. Unified Legal Center — UI/UX & Navigation Architecture

شرط أساسي في تصميم واجهات المستخدم وتنظيم المشروع:

أريد أن تكون جميع الميزات والوحدات والمحركات والوظائف القانونية والضريبية والرقابية المذكورة في المحاور السابقة مجمعة داخل قسم رئيسي واحد ومستقل في القائمة الرئيسية للنظام باسم:

**Legal & Compliance Center**

ولا أريد توزيع الأقسام القانونية والضريبية على القائمة الرئيسية أو تشتيتها بين صفحات وأقسام Premier Dash الأخرى.

### المتطلبات

- نقطة دخول رئيسية واحدة لجميع الوظائف القانونية والضريبية والرقابية.
- لوحة تحكم مركزية Global Legal Control Tower داخل القسم.
- قائمة تنقل داخلية خاصة بالقسم، منظمة حسب الوظائف.
- صفحات وتبويبات داخلية لجميع الوحدات المذكورة سابقاً.
- Company Selector موحد لاختيار شركة معينة أو جميع الشركات المصرح بها.
- Country & Jurisdiction Filter.
- بحث موحد داخل المركز القانوني.
- مركز تنبيهات ومهام وموافقات قانونية موحد.
- AI Legal Workspace موحد داخل القسم.
- إعدادات قانونية وضريبية خاصة بالقسم.
- الحفاظ على سياق الشركة المحددة عند التنقل بين الصفحات الداخلية.
- دعم Responsive Design وRTL وLTR وفق معايير المشروع الحالية.
- تنظيم الوحدات في مجموعات وظيفية واضحة وقابلة للتوسع مستقبلاً.

يجب أن يكون القسم متكاملاً مع بقية محركات Premier Dash على المستوى البرمجي ومستوى البيانات والخدمات، لكن مستقلاً وموحداً على مستوى واجهة المستخدم والتنقل.

يمكن للأقسام الأخرى عرض مؤشرات أو تنبيهات قانونية مختصرة مع روابط تنقل إلى التفاصيل داخل Legal & Compliance Center، دون إنشاء نسخ مكررة من الوظائف القانونية.

لا يعني توحيد واجهة القسم دمج جميع المحركات البرمجية في خدمة واحدة، وإنما الحفاظ على Modular Architecture داخلياً، مع تجربة مستخدم موحدة خارجياً.

يجب الحفاظ على جميع الميزات الـ34 السابقة دون حذف أو اختصار قدراتها بسبب تنظيم الواجهات.

**One Main Menu Entry — One Unified Legal Workspace — Multiple Internal Modules — Strict Company Isolation.**

**تصحيح المالك النهائي:** اسم المشروع Premier Dash، ولا نريد تحويل المشروع إلى نظام قانوني أو إعادة تسميته. المركز القانوني وحدة إضافية داخله ضمن V4، ويستفيد من جميع المحركات الحالية ويطورها عند الحاجة دون بناء نظام موازٍ. يبقى نطاق الإصدارات السابقة قائماً.

