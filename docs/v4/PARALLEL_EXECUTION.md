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

## The dependency the parallelism exposed, and why no edge was declared

Four requirements independently demand that Legal reach the Intelligence engine: R10.13 names
`Intelligence/Forecast` as the precedent to reuse for a threshold projection, R4.18 asks for a legal
cost forecast, R2.31 states that legal liabilities travel "through the existing Cash Flow Forecast,
What-if and budget engines, with no second forecasting or scenario engine in a legal module", and
§20's simulator must be expressed in `Intelligence/WhatIf`. The boundary map allows Legal only
`Access`, `Approvals` and `Money`.

**The first instinct was to declare the edge. That was wrong, and the tree says so.**

Declaring `'Intelligence'` on Legal's row failed immediately:
`a_module_still_has_every_dependency_the_map_claims` refuses a claimed dependency the tree does not
yet justify, because the map is a description and not an intention. The obvious fix — declare it in
the same commit as the first import — turned out to be solving the wrong problem, because the
codebase already had an answer.

**The house pattern is composition in the controller.** R21.21 reached this exact wall first:
`PenaltyExposure::seriesFor()` returns plain buckets, `ForecastEngine::project()` consumes them, and
`LegalRiskController::forecast()` is the only thing that holds both. Its own comment states the
rule — §2 lets neither module import the other, so the composition is the controller's, which is
where it is allowed to be. R10.13 followed it: `ThresholdCrossing` folds a projection it is handed
as an array and never names the engine that produced it.

**So the boundary map is unchanged, and every workstream facing this wall has the same seam.** The
engine-side class exchanges plain arrays of `bucket => value`; the controller composes. Two
constraints make this the only shape rather than a preference:

- `ModuleBoundaryTest` asserts in both directions and reads `@see` tags, which Pint's
  `fully_qualified_strict_types` promotes into real imports — so a cross-module reference goes in
  backticked prose, never a `@see`.
- `FinancialEngineTest::money_is_only_aggregated_inside_the_engine` deliberately excludes `Http`, so
  the arithmetic itself cannot live in the controller either. The controller wires; it does not sum.

This applies directly to w5's simulator (§20 / `Intelligence/WhatIf`) and w6's R4.18 legal cost
forecast. Neither needs a boundary change, and a boundary change proposed by either is a sign the
seam was put in the wrong place.

## What the agents were told they may not do

Beyond the isolation rules: never weaken, skip or delete a test to make work pass; never claim a
test passed that was not run; never commit a real customer name, invoice number, price, production
quantity, hostname or credential to this public repository; and where a requirement as written
would need a fabricated figure, implement the honest version and say so rather than inventing one.

Those are the owner's standing rules, and they are repeated in each agent's brief verbatim because
a brief is the only context a fresh agent has.
