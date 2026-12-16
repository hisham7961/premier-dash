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

## 2. Milestones

| # | Milestone | Spec | State | Evidence |
|---|---|---|---|---|
| M0 | Baseline, specifications, tracker | V3 §2, §55 | **done** | This file; `docs/specifications/*`; suite baseline above |
| M0b | Verify V2.1 status and the three Odoo hotfixes | V2.1 §3–§6, V3 §3 | in progress | `docs/v2.1/REQUIREMENT_COMPLETION_MATRIX.md` |
| M1 | Isolation foundation | V3 §4–§8, §49, §52 | in progress | `docs/v3/DATA_ISOLATION_ARCHITECTURE.md`, `docs/v3/ISOLATION_TEST_MATRIX.md` |
| M2 | Multi-Odoo integration | V3 §9–§14 | not started | |
| M3 | Adaptive business profiles | V3 §15–§19 | not started | |
| M4 | Deep business details | V3 §20–§26 | not started | |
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

## 4. Open V2.1 findings carried in

`docs/v2.1/VERIFICATION_GAP_REGISTER.md` is the register of record: 70 findings from the
Phase A pass, of which 21 were closed during V2.1 and 49 stood at `046b0ac`. Several more
closed in the commits after that pass. M0b re-checks which remain actionable against the
current tree rather than trusting either count.

## 5. Rules this session is held to

From V3 §58 and V2.1 §29, the ones that constrain day-to-day choices here:

- Never write to Odoo; never connect to the owner's live Odoo from this container.
- Never reduce the benchmark dataset or relax a performance target to report success.
- Never treat a missing exchange rate as 1.0, and never use today's rate for a historical
  document.
- Never combine companies by default; combined reporting is explicit and permissioned.
- Never claim device-level verification without device evidence. **No Flutter toolchain
  exists in this container**, so every mobile claim in this session is code-only.
- Never fabricate a CI result; record the SHA the result belongs to.
