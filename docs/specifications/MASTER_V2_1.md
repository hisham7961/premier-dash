# PREMIER V2.1 — COMPLETION & OPTIMIZATION
## Master Implementation Prompt (authoritative)

> **Status of this document.** This is the V2.1 specification as supplied by the owner,
> recorded so that any later session can resume from the same requirements without
> re-deriving them from conversation history. It is authoritative for V2.1 acceptance.
> Progress against it lives in
> [`docs/v2.1/REQUIREMENT_COMPLETION_MATRIX.md`](../v2.1/REQUIREMENT_COMPLETION_MATRIX.md)
> and [`docs/IMPLEMENTATION_TRACKER.md`](../IMPLEMENTATION_TRACKER.md).
>
> Recorded 2026-12-16 on branch `claude/affectionate-cray-1vk336`.
> The successor specification is [`MASTER_V3.md`](MASTER_V3.md); V2.1's completion gate
> is evaluated before V3 feature expansion begins.

---

## 1. Project

Repository: <https://github.com/hisham7961/premier-dash>
Branch: `claude/affectionate-cray-1vk336`
Existing PR: <https://github.com/hisham7961/premier-dash/pull/1>

Fetch the latest remote commits before starting.
Continue the existing project. Do not rebuild it.
Keep the repository PUBLIC.
Preserve all existing functionality, live Odoo configuration, and imported business data.

## 2. Mission

Complete three mandatory workstreams:

- **A.** Independent technical verification.
- **B.** Performance and financial calculation optimization.
- **C.** Complete the AI Core implementation.

Finish all remaining actionable V2.1 requirements before beginning the separately provided
V3 Master Prompt. Do not repeat completed work.

## 3. Existing Documentation

Read and verify:

- `docs/v2/MASTER_V2_REQUIREMENTS.md`
- `docs/v2/PERFORMANCE.md`
- `docs/v2/AI_CORE.md`
- `docs/v2/PARITY_MATRIX.md`
- `docs/v2.1/VERIFICATION_GAP_REGISTER.md`
- `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`
- `docs/audit/REMEDIATION_TRACKER.md`
- Previous final owner reports.
- Recent Odoo connectivity and synchronization hotfixes.

Use the latest code as the source of truth. Documentation claims must be verified against
actual implementation and tests.

## 4. Independent Verification

Use separate Claude Code reviewer contexts or subagents for: financial calculations;
accounting and Odoo semantics; database architecture; performance; statistics and
forecasting; AI architecture; AI privacy and security; web experience; Flutter experience;
QA and release engineering.

Separate verification from implementation where possible. These are AI reviewer contexts,
not independent human auditors. Do not start another unrestricted audit cycle. Use the
existing verification gap register and verify which findings remain actionable.

## 5. Completion Matrix

Build one authoritative requirement completion matrix. Classify each requirement as:
implemented and verified; implemented but unverified; partial; missing; incorrect
implementation; externally blocked.

Include evidence, relevant files, tests, remaining work, and acceptance criteria. Do not
claim completion merely because a class, endpoint, or screen exists.

## 6. Existing Live Odoo Integration

The owner has successfully connected the application to Odoo Online. The database name
must remain optional. The working connection uses an empty database name and JSON-2.

Preserve: installed API key; existing companies; imported business data; read-only
restrictions; existing synchronization improvements.

Verify all recent hotfixes. Investigate missing customers, sales, invoices, and incomplete
historical coverage. Do not confuse successful incremental synchronization with complete
historical import. Do not reset the live mirror.

## 7. Mandatory Performance Corrections

Verify the previously refused functions: revenue by product; sales by product report;
product ranking panel.

All three must return correct results at the full benchmark dataset volume. The existing
V2.1 performance report states that these functions now answer after introducing SQL-based
currency conversion. Verify the current implementation and regression tests. Do not
reimplement completed improvements. Do not simply raise row ceilings or remove safety limits.

## 8. Historical Currency Conversion

Preserve exact financial arithmetic. Verify and improve PostgreSQL NUMERIC-based historical
currency conversion. Compare against the authoritative decimal reference implementation.

Test: historical exchange-rate selection; rate direction; company-specific rates; rate
validity windows; missing rates; invalid rates; zero amounts; null amounts; negative
amounts; credit notes; refunds; multiple currencies; multiple companies; rounding behavior;
reporting currency conversion.

Preserve documented rate-age tolerance and refusal semantics. Never substitute today's
exchange rate for historical transactions. Never assume a missing rate is 1.0.

## 9. Benchmark Dataset

Preserve the existing generated benchmark dataset: 750,000 invoice lines; 600,000 sales
order lines; 790,848 accounting entry lines; 150,000 invoices; 120,000 sales orders; 8,000
products; 6,000 partners; five years of history; multiple companies; multiple currencies.

Do not reduce the dataset to improve reported performance. Use comparable environments for
before-and-after results. Retain the original benchmark suite.

## 10. Performance Targets

| Surface | p95 target |
|---|---|
| Cached dashboards | ≤ 500 ms |
| Customer directory and search | ≤ 500 ms |
| General business lists | ≤ 700 ms |
| Analytical queries | ≤ 1,000 ms |
| Statistics panels | ≤ 1,000 ms |
| Paginated reports | ≤ 1,500 ms |

Measure cold and warm behavior. Record actual hardware and runtime configuration. Optimize
all practical remaining misses. Report remaining missed targets honestly. Do not relax
targets to manufacture success.

## 11. Customer Directory Optimization

Optimize: customer ranking; revenue sorting; balance sorting; pagination; search; customer
performance; commercial partner grouping.

Sort across the entire authorized filtered dataset before pagination. Ensure customer
history is accessible. Investigate invoice-only customers and customers outside the
selected period. Preserve company authorization. Prevent cross-company data leakage.

## 12. Analytics Engine Consistency

Use one authoritative calculation engine. Verify consistency across: Dashboard; Sales;
Finance; Statistics Center; Data Explorer; Customer Intelligence; Product Intelligence;
Reports; AI tools.

Remove duplicate or contradictory financial calculation primitives where appropriate.
Verify the GrowthCalculator and BI comparison engine. Verify collection permissions. Ensure
units of measure are compatible before aggregating quantities. Preserve recorded tax
information and historical cost semantics.

## 13. Report Performance and Exports

Support bounded asynchronous execution for expensive reports and exports. Provide: actual
execution status; progress where practical; safe cancellation where supported;
authorization; expiry; secure downloads; error handling.

Support actual PDF, XLSX, and CSV files. Verify that displayed and exported totals match.
Revalidate permissions before downloading previously generated reports. Scope caches by
company, user authorization, filters, reporting currency, tax presentation, source
revision, and applicable rate revisions.

## 14. Independent LiteLLM Architecture

Continue the existing Premier AI architecture. Use a separately configured LiteLLM Gateway.
Reuse proven architectural patterns from Lynomia Hub where compatible. Do not depend on
Lynomia Hub's production database or credentials.

Support: model catalog; model profiles; provider configuration; capability detection;
automatic routing; fallback; budgets; rate limiting; circuit breakers; privacy modes; usage
tracking.

Do not activate paid model calls without explicit authorization.

## 15. Runtime AI Specialist Agents

Verify and complete fourteen actual runtime specialist profiles: Executive; CFO;
Accounting; Sales; Product; Customer; Inventory; Purchasing; Tax; Statistics; Forecasting;
Data Quality; Audit; Report.

These must be functional runtime capabilities, not merely development reviewer names. Each
agent must have: defined responsibility; authorized tools; required permissions; supported
business questions; output requirements; execution limits; evidence requirements; privacy
restrictions.

Avoid unnecessary duplicated calculation engines.

## 16. Intelligent Model Routing

Implement or verify automatic task classification. Choose the appropriate specialist and
eligible model based on: question type; complexity; required capabilities; tool support;
language; context limits; privacy policy; budget; model availability.

Use safe fallback when appropriate. Do not fall back to a provider that violates the
selected privacy policy. Distinguish intelligent routing from a fixed ordered list of
models. Provide transparent execution metadata.

## 17. Business AI Tool Registry

Expand the existing typed business tools. Support authorized capability families for:
company overview; sales performance; customer performance; product analysis; finance;
accounting; tax; inventory; purchasing; statistics; historical comparison; forecasting;
reports; data quality.

Use the same validated analytics engine as Web and Flutter. Never expose arbitrary SQL to
models. Never expose unrestricted Odoo methods. Do not fabricate unavailable data. Enforce
scope and permissions at tool execution time.

## 18. Multi-Step Business Reasoning

Enable the AI to perform structured multi-step analysis. Example: *Why did sales decline
this month?* The system should establish the comparison periods; retrieve verified sales
results; compare companies, products, customers, and brands where authorized; identify
measured contributing changes; check data completeness; verify currency and tax basis;
return evidence-backed conclusions.

Distinguish measured contributors from unverified causal explanations. Use deterministic
calculations for business arithmetic. The language model must not invent numerical answers.

## 19. AI Report Generation

The AI must create actual reports: sales by product; monthly finance report; customer
performance; outstanding balances; tax summary; comparative performance; inventory report.

Use the shared report engine. Generate actual report files where requested. Integrate
generated reports into the Reports Center. Provide secure download links.

Preserve: company scope; date range; currency; tax basis; filters; data freshness; source
evidence. Do not claim a report was generated when only a textual description was returned.

## 20. Financial Answer Verification

Implement or verify an independent deterministic numerical audit step. Verify: currency;
units; totals; percentages; growth rates; comparison periods; company scope; tax
presentation; source evidence.

Identify discrepancies before publishing financial answers. Return an unavailable or
uncertain state when the required data is insufficient. Never allow persuasive wording to
substitute for correct calculations.

## 21. AI Conversation and Memory

Complete: conversation history; contextual follow-up questions; user preferences;
authorized business context; conversation summaries; memory management; conversation
search; conversation deletion.

Revalidate permissions when retrieving old information. Prevent previously authorized
information from remaining accessible after permission revocation. Separate
company-specific context. Do not reuse another company's sensitive figures automatically.
Preserve protected-mode privacy.

## 22. Protected AI Privacy

Audit the complete outbound AI data flow: user messages; system prompts; tool arguments;
tool results; entity names; conversation history; stored summaries; memory; uploaded
attachments; OCR output; voice transcripts; logs; provider errors; model fallback.

Mask or minimize sensitive information according to the existing privacy policy. Use local
entity resolution and protected aliases where appropriate. Prevent accidental
reintroduction of plaintext sensitive names through follow-up templates or summaries.
Verify actual outbound requests through regression tests. Never expose credentials.

## 23. Voice and Document Intelligence

Complete supported voice and document workflows. Support Arabic and English transcription.
Implement a local transcription option where practical. Provide text-to-speech integration
where supported.

Support: PDF; XLSX; CSV; DOCX; images; scanned documents. Implement OCR through an
appropriate local software integration where supported. Validate file types and limits.
Provide document summarization and comparison where authorized. Never claim scanned images
were read if OCR was unavailable. Ensure protected-mode documents are not silently
transmitted to external providers.

## 24. AI Evaluation Corpus

Build at least 300 distinct evaluation cases. Do not count ordinary component tests or
repeated paraphrases as independent evaluation cases. Include substantial Arabic and
English coverage.

Cover: sales; finance; customers; products; company comparisons; tax presentation; quantity
rankings; currency conversion; forecasting; report generation; exports; privacy;
permissions; insufficient data; numerical accuracy; tool selection; multi-step questions;
follow-up questions.

Expected numerical answers must be independently derived. Store the versioned evaluation
corpus in the repository. Run deterministic mocked evaluation tests. Do not activate paid
providers without authorization. Provide a separately documented optional real-model
evaluation command.

## 25. AI Control Center

Verify that the administrative AI interface provides functional controls for: enabling and
disabling AI; configuring allowed models; routing profiles; specialist profiles; usage;
token budgets; cost limits; privacy policy; provider health; tool availability; model
fallback; evaluation results.

Do not expose nonfunctional settings. Protect credentials. Enforce settings on the backend.

## 26. Web and Flutter Parity

Verify all approved V2 and V2.1 user-facing features on both platforms: Dashboard;
Statistics; Reports; Data Explorer; Customers; Products; Finance; Tax; AI Chat; AI Reports;
Voice; Attachments; Memory; error states; insufficient-data states; privacy refusal states.

Verify Arabic and English. Verify RTL and LTR. Verify light and dark themes. Produce
rendered UI evidence where possible. Do not confuse source-level widget tests with real
device verification. Sensitive administrative configuration may remain web-only where
explicitly documented.

## 27. Execution Roadmap

- **Phase A** — Verify existing completion status and remaining gaps.
- **Phase B** — Complete financial correctness and performance optimization.
- **Phase C** — Complete AI Core functionality and privacy.
- **Phase D** — Complete Web and Flutter parity.
- **Phase E** — Run final regression tests, performance benchmarks, and CI.

Reuse all previously completed work. Correct confirmed defects. Do not start endless review
cycles. Complete V2.1 before transitioning to the separate V3 specification.

## 28. Delivery and Acceptance Criteria

V2.1 acceptance requires:

1. Remaining actionable mandatory requirements implemented.
2. Existing Odoo connectivity preserved.
3. Data completeness issues investigated.
4. Three previously refused analytics functions working at benchmark volume.
5. Historical currency conversion verified.
6. Remaining performance misses optimized and documented.
7. Customer directory correctness verified.
8. Shared analytics engine consistency verified.
9. Runtime AI specialists functional.
10. Intelligent model routing functional.
11. AI report generation functional.
12. Financial answer verification functional.
13. AI memory and privacy protections verified.
14. At least 300 distinct evaluation cases.
15. Web and Flutter parity verified.
16. Exact final remote SHA and CI status documented.

Run relevant backend, Web, Flutter, security, dependency, and secret-scanning checks. Build
Android artifacts where supported. Attempt unsigned iOS compilation using a supported macOS
runner where available. Do not claim successful iOS compilation without evidence.

Create or update:

- `docs/v2.1/FINAL_COMPLETION_REPORT.md`
- `docs/v2.1/REQUIREMENT_COMPLETION_MATRIX.md`
- `docs/v2.1/PERFORMANCE_BEFORE_AFTER.md`
- `docs/v2.1/AI_CORE_CAPABILITIES.md`
- `docs/v2.1/AI_EVALUATION_RESULTS.md`
- `docs/v2.1/FINAL_OWNER_REPORT_AR.md`

Commit and push verified work to the existing branch. Keep the draft PR. Keep the
repository public. Do not merge into main.

## 29. Non-Negotiable Rules

- Do not rebuild the existing project.
- Do not repeat completed work.
- Do not delete imported business data.
- Do not change existing API credentials.
- Do not write to Odoo.
- Do not connect to live Odoo from the development environment without authorization.
- Do not activate paid AI calls without authorization.
- Do not deploy to production without authorization.
- Do not publish mobile applications.
- Do not fabricate financial figures.
- Do not hide failed tests.
- Do not weaken security to achieve functionality.
- Do not expose actual business data or credentials in GitHub.
- Do not claim completion without implementation evidence.
- Do not begin V3 until the V2.1 completion gate has been evaluated.

Produce the final V2.1 owner report in Arabic, then continue with the separately supplied
V3 Master Prompt.
