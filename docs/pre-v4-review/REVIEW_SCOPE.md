# Pre-V4 review — scope, baseline and coverage map

A bounded release-readiness review of the whole platform, from the original implementation
through V2, V2.1 and V3, before any V4 work begins. It is a review that **fixes**: a confirmed
actionable defect is reproduced, pinned by a test, corrected and verified, not merely written up.

**These are AI specialist review roles.** They are not independent licensed professionals and not
an external certified audit. Every finding points at a file and a line, a command that was run, or
a test that was executed; what a reviewer could not establish is marked unverified rather than
assumed either way.

---

## 1. The frozen baseline

Every reviewer in the discovery round read this tree and nothing else.

| | |
|---|---|
| Repository | `hisham7961/premier-dash`, public |
| Branch | `claude/affectionate-cray-1vk336` |
| **Baseline SHA** | `09efaa88b0e2025e29ccd93f9e8fc20b1ba5d30b` |
| Base | `main` at `263e6d0` — never merged into, and not to be |
| Pull request | #1, open, ready for review |
| Working tree at the baseline | clean |
| GitHub CI at the baseline | 7 of 7 checks green |

### The test baseline

Measured in this container at the baseline SHA, before any reviewer ran.

| Command | Result |
|---|---|
| `php artisan test` | 3,381 passed, 1 skipped, 0 failed — 40,586 assertions |
| `--filter='Feature\\Ai'` | 599 passed, 5,368 assertions |
| `--filter='Architecture'` | 102 passed, 3,634 assertions |
| `--filter='Isolation\|CrossConnection\|Scope'` | 145 passed, 564 assertions |
| `--filter='NamedPermissionGateTest\|NarrowedGrantTest\|RoleTest\|PermissionTest'` | 71 passed, 454 assertions |
| `npm test` | 330 passed, 0 failed |
| `npm run build` | green |
| `flutter test` | 999 passed, 1 skipped, 0 failed |
| `flutter analyze --no-pub` | no issues found |
| `dart format --set-exit-if-changed lib test` | 146 files, 0 changed |
| `vendor/bin/pint --test` | passed |
| `premier:openapi --check` | up to date — 188 paths, 244 operations |
| `premier:metrics-doc --check` | matches the registries — 92 metrics, 37 dimensions |
| `premier:ai-corpus --check` | matches — 302 cases, version `8dd019d11b647d48` |
| `tools/screens/shoot.mjs --all` | 83 screens photographed, no console error |

### Schema and migration state

70 migration files in 26 batches, all `Ran`. A freshly migrated database holds 99 tables in
`public`. The authoritative implementation tracker is `docs/IMPLEMENTATION_TRACKER.md`; the
authoritative requirement matrix is `docs/v3/REQUIREMENTS.md`; the authoritative finding history
is `docs/v2.1/VERIFICATION_GAP_REGISTER.md`, which carries 107 findings — 82 closed, 20 open
(one partial), 5 withdrawn.

### What this container cannot do, and what therefore cannot be concluded here

These are limits of the review, stated once so that no finding or clearance is read as covering
them.

- **No live Odoo.** V3 §53 forbids connecting to the owner's installation from the development
  environment without authorisation, and that authorisation has not been given. Every Odoo path is
  exercised against the mock provider built from recorded response shapes. **Real-instance
  compatibility cannot be concluded from this review.**
- **No paid AI.** The gateway is configured and exercised against a stub. No request has been
  billed, and no real model has answered. Model-quality claims are claims about the harness.
- **No device.** The Android bundle builds unsigned in CI; nothing has been installed on a phone.
  There is no iOS toolchain in this Linux container, so an iOS build — even unsigned — is **not
  executed**, not merely unsigned.
- **No production.** Nothing is deployed. The runbook's rollback has been read, not rehearsed.
- Postgres and Redis are started by hand after a container restart. Test databases
  `premier_v1`–`premier_v12`, one `php artisan test` per database at a time; `flutter test`
  is serialised behind a lock.

---

## 2. Coverage map

Every subsystem below has an assigned reviewer and a recorded coverage status in
`FINDINGS_REGISTER.md`. The roles are listed with the subsystems each owns.

| # | Role | Owns |
|---|---|---|
| 1 | Chief Software Architect | module boundaries, duplicate engines, sources of truth, dead code, V4 extensibility |
| 2 | Senior Laravel and Backend Engineer | controllers, services, validation, transactions, queues, framework idiom |
| 3 | PostgreSQL and Database Engineer | migrations, indexes, query plans, N+1, unbounded queries, concurrency |
| 4 | Odoo Integration and ERP Expert | providers, adapters, capability discovery, sync, checkpoints, pagination, backfill |
| 5 | Financial Controller | the finance surfaces as a whole: what they claim, and whether an owner could act on them |
| 6 | Senior Accountant | journal semantics, invoices, credit notes, AR/AP, allocations, sign conventions |
| 7 | Internal Financial Auditor | independent re-derivation of critical figures from controlled fixtures |
| 8 | Tax Accounting Specialist | tax lines, inclusive/exclusive presentation, classification, no assumed rates |
| 9 | Multi-Company Data Isolation Architect | the release gate: every path by which one company's data could reach another's scope |
| 10 | Application Security Red Team | access control, IDOR, escalation, injection, SSRF, secrets, exports, rate limits |
| 11 | AI Architecture and Orchestration | routing, model selection, fallback, tool loop, degradation when AI is off |
| 12 | AI Security and Privacy Red Team | outbound payloads, memory isolation, tool re-authorisation, prompt-injected documents |
| 13 | Data Scientist and Forecasting | method selection, backtesting, leakage, intervals, anomaly baselines |
| 14 | Inventory and Supply Chain | valuation, reorder arithmetic, reservations, lead times, UoM |
| 15 | SaaS and Subscription Analytics | MRR/ARR, churn, expansion, retention, cohorts, snapshot-versus-history |
| 16 | Business Intelligence and Reporting | metric definitions, report definitions, exports, dashboard builder |
| 17 | Vue Frontend Engineer | the web client: state, routing, stale context, dead controls |
| 18 | Flutter, Android and iOS Engineer | the handset: state, navigation, storage, release configuration |
| 19 | Enterprise UI/UX Specialist | rendered screens in both languages, both themes, the six states, RTL |
| 20 | Performance and Scalability | benchmarks re-run, bottlenecks, cache invalidation, queue contention |
| 21 | QA and Reliability | coverage gaps, vacuous assertions, recovery from failure, idempotency |
| 22 | DevOps and Release | compose, images, CI, backups, restore, worker supervision, migration safety |
| 23 | Independent Finding Refutation | Phase C — reproduce, challenge, deduplicate, withdraw, confirm |
| 24 | Lead Review Coordinator | this document, the register, the remediation plan, the readiness decision |

---

## 3. The phases

| Phase | What it is | State |
|---|---|---|
| A | Finish the V3 work, freeze the baseline | done — this document |
| B | One comprehensive specialist discovery round, read-only | |
| C | One consolidated refutation round | |
| D | Remediate every confirmed actionable finding | |
| E | One targeted verification round and the full regression suite | |
| F | The readiness decision and the Arabic owner report | |

There is no second discovery round. A regression caused by remediation is corrected and its own
tests re-run; the board is not reconvened.
