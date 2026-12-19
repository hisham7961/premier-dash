# Pre-V4 review board — where this stands, and how to carry it on

The owner's first account hit its weekly limit part-way through Phase C. A second account resumed
from this file on 2026-12-19. This is the running handover: what is finished, what is in flight,
and the exact next step. A session that reads this file and the two documents it names needs
nothing else from any lost context.

## State

| Phase | State |
|---|---|
| A — freeze the baseline | **done**, `REVIEW_SCOPE.md` |
| B — one specialist discovery round | **done**, 23 reviewers, 270 findings, `FINDINGS_REGISTER.md` |
| C — one consolidated refutation round | **done, 19 of 19 batches, 270 verdicts**, `REFUTATION_LOG.md` |
| D — remediation | **every P0 and every P1 corrected and pushed; the P2/P3 sweep is in flight** |
| E — verification | in progress — the full regression ran green at `5b28567`; it is re-running at the head |
| F — readiness decision and the Arabic owner report | not started |

Phase C closed with every finding adjudicated: 201 CONFIRMED, 12 UNDERSTATED, 44 OVERSTATED,
13 DUPLICATE, none refuted and none left unverifiable. 231 of the 270 rest on a reproduction the
refuter executed itself. After adjudication the corrected severities are 13 P0, 55 P1, 97 P2 and
105 P3, of which **257 are actionable** (11 P0, 52 P1, 94 P2, 100 P3) — a DUPLICATE is closed by
its canonical finding's fix and is not counted again.

The per-finding remediation state lives in `evidence/remediation-status.json` and is rendered
into `FINDINGS_REGISTER.md` by `evidence/gen_register.py`. **That JSON file is the checkpoint**:
a session that is interrupted leaves it behind, and the next one reads it rather than re-deriving
what has been done.

## The eleven batches that the first account could not run

All eleven were run on resumption, from the committed harness, the same batch files and the same
per-batch databases: `money-agg`, `accounting`, `tax-reports`, `sync-runner`, `odoo-contract`,
`ai-privacy`, `ai-architecture`, `forecasting`, `engineering`, `tests-vacuity`, `docs-accuracy`.
No completed batch was re-run and no settled verdict was re-derived.

The four release blockers that were unsettled at the handover are settled:

| Finding | Outcome |
|---|---|
| `money-figures-count-rows-odoo-no-longer-has` | CONFIRMED P0 — 36 of 40 call sites in 8 classes; the BI engine and the dashboard genuinely disagree and the BI engine is right |
| `keyset-resume-cursor-truncated-to-the-second-loses-records-permanently` | CONFIRMED P0 — the loss is permanent, no later pass repairs it, and the nightly reconcile converts the miss into a false deletion |
| `only-the-first-identifying-dimension-is-tokenised` | CONFIRMED P0 — a second, distinct defect from the counterparty sibling: membership of the list against arity of its one consultation |
| `specialist-ceiling-lets-a-confidential-attachment-reach-an-internal-only-provider` | CONFIRMED P0 — 7 of 7 internal-ceiling specialists sent the whole document; reachable on **any** hosted provider, not only an internal-only one |

`cash-position-converts-a-balance-movement-by-movement` was listed as a fifth unsettled blocker at
the handover; it had in fact been adjudicated in the `money-rates` batch (CONFIRMED, corrected to
P1), which the earlier version of this file missed.

## Environment

`evidence/RESUMED_ENVIRONMENT.md` records what rebuilding the container took, command by command,
and the baseline re-measured here — identical to `REVIEW_SCOPE.md` on every line. Read it before
running anything; `ext-bcmath` in particular is absent from a fresh container and 46 tests fail
without it.

## Remediation — where it stands

**Latest verified commit: `78e3b3e`** on `claude/affectionate-cray-1vk336`. CI was 7 of 7 green at
`5b28567`; at `78e3b3e` the first five jobs reported success and the backend and Android jobs were
still running when this was written — check them before trusting the head.

| Severity | Actionable | Corrected | Partly | Blocked | Not corrected | Open |
|---|---|---|---|---|---|---|
| P0 | 11 | 11 | — | — | — | **0** |
| P1 | 52 | 48 | 4 | — | — | **0** |
| P2 | 94 | 56 | 7 | 2 | 1 | 28 |
| P3 | 100 | 55 | 10 | 1 | — | 34 |

Every release blocker and every must-fix-before-V4 finding is closed. What remains is 62
actionable P2 and P3 findings, listed by id in `FINDINGS_REGISTER.md` under the open state, and
dealt out to six clusters whose worklists are in
`/tmp/claude-0/s/351242639335/scratchpad/review/clusters/{tax,rates,stock,guards,deploy,flows}.json`
with a protocol file beside each. **Those worklists are container-local**: if the session is
interrupted before they land, regenerate them from `evidence/refutation-verdicts.json` and
`evidence/remediation-status.json` — every finding still marked `open` and adjudicated
CONFIRMED, UNDERSTATED or OVERSTATED is what remains, and nothing else needs to be re-derived.

Three clusters' own findings are recorded in `evidence/PHASE_D_FINDINGS.md` rather than in the
register, because no reviewer named them: D3 (the PDF export returns 500 under concurrency) and
D6 (the Integration Centre company list) are open there by justification, and the rest are closed.

## The exact next execution step

1. Collect the six P2/P3 clusters, apply their handoffs, verify, mark each finding in
   `evidence/remediation-status.json` with `evidence/mark.py`, regenerate the register and the
   log with `evidence/gen_register.py` and `evidence/gen_log.py`, and commit.
2. Re-run the complete regression: backend suite, isolation, permission gates, AI privacy,
   architecture, `npm test`, `npm run build`, `flutter test`, `flutter analyze`, `dart format`,
   migrations on a fresh database, `composer audit`, `npm audit`, gitleaks on tree and history,
   and the three generated-artefact checks.
3. Confirm GitHub CI at the exact final SHA.
4. Write the Arabic owner report and the readiness decision. With every P0 and P1 closed the
   decision turns on what remains open among the P2s and P3s and on whether any of them touches
   financial correctness or company isolation.

## The standing constraints, unchanged

Keep the repository public. Never merge into `main`. Never force-push. Odoo stays read-only and
is never contacted from here without the owner's authorization. No paid AI call. No production
deploy. No destructive operation on live data. Do not weaken a security or financial test to get
green CI. Do not begin V4. A confirmed cross-company or cross-connection leak is a release
blocker, and conditional readiness must never be used to conceal one.
