# Pre-V4 review board — where this stopped, and how to carry it on

The owner's account hit its weekly limit part-way through Phase C. This file is the handover:
what is finished, what is half-finished, and the exact commands that continue it. A session that
reads this file and the two documents it names needs nothing else from the lost context.

**Resumed 2026-12-19** in a second container on a second account. The checkpoint below was
verified against the preserved files before any new work: 270 discovery findings, 140 preserved
verdicts over 138 unique ids in 8 batches, and exactly 132 unjudged findings in exactly the 11
batches named below — no finding stranded outside a batch, no batch half-done. The baseline was
re-measured in the new container and matches `REVIEW_SCOPE.md` figure for figure; what the
rebuild cost and what it uncovered is in `evidence/RESUMED_ENVIRONMENT.md`. One correction to
the list below: `cash-position-converts-a-balance-movement-by-movement` was in fact adjudicated
in the `money-rates` batch (CONFIRMED, corrected to P1), so three unsettled release blockers
remain in the refused batches, not four.

## State

| Phase | State |
|---|---|
| A — freeze the baseline | **done**, `docs/pre-v4-review/REVIEW_SCOPE.md` |
| B — one specialist discovery round | **done**, 23 reviewers, 270 findings, `FINDINGS_REGISTER.md` |
| C — one consolidated refutation round | **8 of 19 batches adjudicated**, `REFUTATION_LOG.md` |
| D — remediation | not started |
| E — verification | not started |
| F — readiness decision and the Arabic owner report | not started |

Nothing in the application has been changed by the review. The last commit that touched code is
`456cee4`; everything since is documentation. The tree is clean, CI was green at `09efaa8`, and
the repository is public with `main` untouched.

## The eleven batches that were refused

`money-agg`, `accounting`, `tax-reports`, `sync-runner`, `odoo-contract`, `ai-privacy`,
`ai-architecture`, `forecasting`, `engineering`, `tests-vacuity`, `docs-accuracy`.

Their findings are in `FINDINGS_REGISTER.md` as discovery claims and are **not adjudicated**.
Four of the sixteen claimed release blockers sit in them and are therefore still unsettled:

- `money-figures-count-rows-odoo-no-longer-has` (`money-agg`)
- `cash-position-converts-a-balance-movement-by-movement` (`money-agg`)
- `keyset-resume-cursor-truncated-to-the-second-loses-records-permanently` (`sync-runner`)
- `specialist-ceiling-lets-a-confidential-attachment-reach-an-internal-only-provider`,
  `counterparty-dimension-is-not-an-identity-so-partner-names-leave-unmasked` and
  `only-the-first-identifying-dimension-is-tokenised` (`ai-privacy`)

## How to finish Phase C

The harness is committed under `docs/pre-v4-review/harness/`. Copy it to a scratch directory —
it writes nothing to the repository, but its paths are absolute and point at a scratchpad:

    mkdir -p "$SCRATCH/review" && cp -r docs/pre-v4-review/harness/* "$SCRATCH/review/"
    cp docs/pre-v4-review/evidence/discovery-findings.json "$SCRATCH/review/findings.json"
    cp docs/pre-v4-review/evidence/CHAIR_FINDINGS.md "$SCRATCH/review/chair-findings.md"

Then edit the two absolute paths at the top of `refute.js` (`const DIR = …`) to that directory
and run the refused batches, in bands so they run concurrently:

    Workflow({scriptPath: "$SCRATCH/review/refute.js",
              args: {keys: ["money-agg","accounting","tax-reports"]}})
    Workflow({scriptPath: "$SCRATCH/review/refute.js",
              args: {keys: ["sync-runner","odoo-contract","forecasting"]}})
    Workflow({scriptPath: "$SCRATCH/review/refute.js",
              args: {keys: ["ai-privacy","ai-architecture"]}})
    Workflow({scriptPath: "$SCRATCH/review/refute.js",
              args: {keys: ["engineering","tests-vacuity","docs-accuracy"]}})

Then regenerate the log with `python3 collect_refute.py && python3 <the generator in the commit
that added REFUTATION_LOG.md>`, adding the new run ids to `RUNS` in `collect_refute.py`.

## Environment facts a new session will need

- Services stop when the container restarts: `service postgresql start`, `service redis-server start`.
- Databases `premier_v1`–`premier_v24` exist for parallel suites. `phpunit.xml` does not force
  `DB_DATABASE`, so `DB_DATABASE=premier_vN php artisan test …` works. **Never run two suites
  against one database.**
- `flutter test` is not concurrency-safe. Take the mutex:
  `L=$SCRATCH/flutter.lock; while ! mkdir "$L" 2>/dev/null; do sleep 15; done; trap 'rmdir "$L"' EXIT`
  and `export PATH="/opt/flutter/bin:$PATH"`.
- Web tests are `node --test`, not vitest: `npm test` from `backend/`.
- `tools/screens/shoot.mjs` needs `PLAYWRIGHT_PATH=/opt/node-tools/node_modules/playwright/index.js`
  and takes `SHOT_DIR`.
- `vendor/bin/pint` lives under `backend/`.
- Generated artefacts CI checks: `premier:openapi --check`, `premier:metrics-doc --check`,
  `premier:ai-corpus --check`, and the screen fixture guarded by `ScreenFixtureDriftTest`.

## The standing constraints, unchanged

Keep the repository public. Never merge into `main`. Never force-push. Odoo stays read-only and
is never contacted from here without the owner's authorization. No paid AI call. No production
deploy. No destructive operation on live data. Do not weaken a security or financial test to get
green CI. Do not begin V4. A confirmed cross-company or cross-connection leak is a release
blocker, and conditional readiness must never be used to conceal one.
