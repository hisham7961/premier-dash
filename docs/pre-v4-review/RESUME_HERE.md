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
| D — remediation | **done** — every actionable finding adjudicated and acted on; nothing left open |
| E — verification | **done** at `d1e054e`: 4,144 backend tests green, CI 7 of 7 |
| F — readiness decision and the Arabic owner report | **done** — `FINAL_REPORT_AR.md`, **CONDITIONALLY READY FOR V4** |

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

**Last commit that changes application code: `d1e054e6364ab8006b76459263d40c48da574794`**, with
**GitHub CI 7 of 7 green** on it, the deployment job included — which is what answers for the
image changes this container could not build. `c7b1389a2462fadc2d22635ff7fa11551b53026a` is
green too; everything after `d1e054e` on `claude/affectionate-cray-1vk336` is documentation.

| Severity | Actionable | Corrected | Partly | Blocked | Not corrected | Open |
|---|---|---|---|---|---|---|
| P0 | 11 | 11 | — | — | — | **0** |
| P1 | 52 | 48 | 4 | — | — | **0** |
| P2 | 94 | 85 | 8 | — | 1 | **0** |
| P3 | 100 | 88 | 12 | — | — | **0** |

Nothing is open. Every actionable finding is corrected, partly corrected with the outstanding
half named, blocked on a decision that is the owner's, or — in one case — refuted in Phase D
against a confirmed verdict, with the re-derivation beside it. The six clusters that closed the
P2 and P3 sweep reported into `evidence/reports/{tax,rates,stock,guards,deploy,flows}-done.json`,
which are committed.

Three clusters' own findings are recorded in `evidence/PHASE_D_FINDINGS.md` rather than in the
register, because no reviewer named them: D3 (the PDF export returns 500 under concurrency) and
D6 (the Integration Centre company list) are open there by justification, and the rest are closed.

## The exact next execution step

**The review is finished.** `FINAL_REPORT_AR.md` carries the owner's report and the decision:
**CONDITIONALLY READY FOR V4**, on four named conditions. Nothing in this review is waiting on
another session.

What a session picking this up should do, and in this order:

1. Read `FINAL_REPORT_AR.md` §10 and §11. Everything outstanding is there, with its reason.
2. **The owner took all eight decisions on 2026-12-19 and they are implemented.**
   `DECISIONS.md` records what was asked, what was chosen and what the old answer was; each
   finding's note in `evidence/remediation-status.json` carries the implementation. Nothing is
   blocked on the owner any more — no finding is in the `blocked` state at all.
3. Condition 1 is **closed**: `record-rows-carry-no-currency-precision-so-both-clients-hard-code-three-decimals`
   is corrected on both sides. The server publishes the precision beside every currency code it
   serves and three tests hold it there — `tests/Architecture/RecordPrecisionTest`,
   `resources/js/lib/moneyPrecision.test.mjs` and `mobile/test/money_precision_test.dart`. There
   is no hard-coded money precision left in either client.
4. Do not merge into `main`, do not deploy, do not begin V4.

## The standing constraints, unchanged

Keep the repository public. Never merge into `main`. Never force-push. Odoo stays read-only and
is never contacted from here without the owner's authorization. No paid AI call. No production
deploy. No destructive operation on live data. Do not weaken a security or financial test to get
green CI. Do not begin V4. A confirmed cross-company or cross-connection leak is a release
blocker, and conditional readiness must never be used to conceal one.
