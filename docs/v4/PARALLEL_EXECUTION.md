# V4 parallel execution — the dependency map and why the concurrency is safe

The owner's directive of 22 December 2026 asked for the remaining V4 work to run as coordinated
concurrent workstreams rather than one sequential thread, with a Lead Architect holding
architectural consistency, shared services, migrations, API contracts and integration.

This document records the execution design. It is written to be read by whoever picks the work up
next, including a future session of this agent, because the isolation guarantees below are the
difference between eight engineers and eight engineers corrupting each other's work.

## What made naive parallelism unsafe here

Three hazards, each discovered the hard way in this project rather than reasoned about in advance.

**One test database.** `backend/phpunit.xml` hardcodes `DB_DATABASE=premier_dashboard_test`. Two
`php artisan test` processes against it corrupt it — the observed symptoms are
`relation "cache" already exists`, `relation "roles" does not exist` and
`duplicate key value violates unique constraint "pg_type_typname_nsp_index"`, none of which names
the real cause. Eight concurrent engineers would have produced this continuously.

**Shared generated files.** `docs/openapi.json` is 316 paths and 396 operations;
`backend/resources/js/i18n/locale-keys.json` is 4,179 keys. Both are regenerated wholesale by an
artisan command. Eight agents each regenerating them produces eight whole-file rewrites and a
merge conflict on every line.

**A closed vocabulary with five hand-written lists.** Adding one `Unavailable` reason means
editing the constant and `describe()` in `Unavailable.php`, `resources/js/i18n/en.js`, `ar.js`,
`i18n.test.mjs` and *both* tables in `mobile/lib/l10n/strings.dart`.
`UnavailableReasonCoverageTest` enforces all five. Two agents adding two reasons touch the same
five files.

## The isolation design

| Hazard | How it is contained |
|---|---|
| One test database | Each workstream gets its own: `pd_w2` … `pd_w9`. `phpunit.xml`'s `<env>` does **not** force-overwrite, so `DB_DATABASE=pd_wN php artisan test` genuinely redirects — verified by migrating 137 tables into a probe database before any agent was spawned. |
| Shared working tree | Each workstream gets a git worktree on its own branch `wt/wN`. A bare worktree has no `.env` and no `vendor/`, so each gets `.env` copied and `vendor/`, `node_modules/` and `mobile/.dart_tool` **symlinked** — `vendor/` alone is 8.9 GB and eight copies would exceed the 36 GB free. Agents are forbidden to run `composer` or `npm install`, which would mutate the shared target through the symlink. |
| Migration ordering | Each workstream owns a distinct date prefix — `2027_01_24` through `2027_01_30` — so two migrations can never contend for one position in the order. |
| Generated files | Agents may not run `premier:openapi` or `premier:locale-manifest`. They add route descriptions to `GenerateOpenApi.php` and stop; the Lead Architect regenerates once at integration. |
| The boundary map | Agents may not edit `ARCHITECTURE.md` or `ModuleBoundaryTest`. They report a needed dependency instead. |

## Shared files the Lead Architect owns exclusively

`backend/routes/api.php` · `docs/openapi.json` · `backend/resources/js/i18n/locale-keys.json` ·
`backend/app/Domain/Analytics/Support/Unavailable.php` and its five lists · `ARCHITECTURE.md` ·
`backend/tests/Architecture/ModuleBoundaryTest.php` · `backend/app/Console/Commands/GenerateOpenApi.php` ·
everything under `docs/v4/`.

## The workstreams

| Branch | Subsystem | Spec | New namespace |
|---|---|---|---|
| `wt/w2` | Continuous financial audit | §11 | `Legal/Audit/` |
| `wt/w3` | Closing workspaces and filing exports | §12, §13 | `Legal/Closing/` |
| `wt/w4` | Ordered quantifier; product regulatory intelligence | §16 + `Legal/Rules/` | `Legal/Products/` |
| `wt/w5` | Legal and tax simulator | §20 | `Legal/Simulation/` |
| `wt/w6` | Additional compliance modules; §4's last two figures | §24, R4.10, R4.18, R19.13, R19.19 | `Legal/Modules/` |
| `wt/w7` | Document centre and government correspondence | §22, §23 | `Legal/Documents/` |
| `wt/w8` | AI legal workspace and executive collaboration | §27, §30 | `Legal/Workspace/` |
| `wt/w9` | The M4 screens, web and handset | M9 | `resources/js/`, `mobile/lib/` |
| *(lead)* | Threshold crossing forecast | R10.13 | `Legal/Derived/` |

The decomposition is by **namespace**, not by requirement count, so that two agents rarely open one
file. `wt/w9` writes no backend code at all and `wt/w4` is the only stream permitted to write
inside `Legal/Rules/`.

## The dependency the parallelism exposed

Four requirements independently demand that Legal read the Intelligence engine: R10.13 names
`Intelligence/Forecast` as the precedent to reuse for a threshold projection, R4.18 asks for a legal
cost forecast, R2.31 states that legal liabilities travel "through the existing Cash Flow Forecast,
What-if and budget engines, with no second forecasting or scenario engine in a legal module", and
§20's simulator must be expressed in `Intelligence/WhatIf`. The boundary map allows Legal only
`Access`, `Approvals` and `Money`.

The edge is acyclic — nothing under `Intelligence` imports Legal, and Legal is not in
Intelligence's own row — so the declaration is sound. It cannot be made in advance, though:
`ModuleBoundaryTest` asserts in both directions, and
`a module still has every dependency the map claims` fails on a map entry the tree does not yet
justify. The map is a description, not an intention. So the edge is declared in the same commit as
the first import, which is the threshold forecast's.

## What the agents were told they may not do

Beyond the isolation rules: never weaken, skip or delete a test to make work pass; never claim a
test passed that was not run; never commit a real customer name, invoice number, price, production
quantity, hostname or credential to this public repository; and where a requirement as written
would need a fabricated figure, implement the honest version and say so rather than inventing one.

Those are the owner's standing rules, and they are repeated in each agent's brief verbatim because
a brief is the only context a fresh agent has.
