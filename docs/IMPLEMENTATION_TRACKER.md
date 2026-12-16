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
| Backend suite now | `php artisan test` → **1742 passed, 1 skipped, 0 failed**, 24,801 assertions (300.62 s) |

## 2. Milestones

| # | Milestone | Spec | State | Evidence |
|---|---|---|---|---|
| M0 | Baseline, specifications, tracker | V3 §2, §55 | **done** | This file; `docs/specifications/*`; suite baseline above |
| M0b | Verify V2.1 status and the three Odoo hotfixes | V2.1 §3–§6, V3 §3 | **gate evaluated** | `docs/v2.1/REQUIREMENT_COMPLETION_MATRIX.md` — 52 open findings re-checked: 10 closed, 3 re-confirmed open, 39 not re-checked (13 of them blocked on a device or the owner's Odoo) |
| M1 | Isolation foundation | V3 §4–§8, §49, §52 | **done** | `docs/v3/DATA_ISOLATION_ARCHITECTURE.md`, `docs/v3/ISOLATION_TEST_MATRIX.md` (18 of 20 §49 proofs green, 2 recorded as not proven and why), `docs/v3/MIGRATION_AND_ROLLBACK.md`; suite 1739 passed |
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

## 5. M0b — the V2.1 completion gate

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

## 6. Open V2.1 findings carried in

`docs/v2.1/VERIFICATION_GAP_REGISTER.md` is the register of record: 70 findings from the
Phase A pass, of which 21 were closed during V2.1 and 49 stood at `046b0ac`. Several more
closed in the commits after that pass. M0b re-checks which remain actionable against the
current tree rather than trusting either count.

## 7. Rules this session is held to

From V3 §58 and V2.1 §29, the ones that constrain day-to-day choices here:

- Never write to Odoo; never connect to the owner's live Odoo from this container.
- Never reduce the benchmark dataset or relax a performance target to report success.
- Never treat a missing exchange rate as 1.0, and never use today's rate for a historical
  document.
- Never combine companies by default; combined reporting is explicit and permissioned.
- Never claim device-level verification without device evidence. **No Flutter toolchain
  exists in this container**, so every mobile claim in this session is code-only.
- Never fabricate a CI result; record the SHA the result belongs to.
