# The review before V5 and what came of it

One round, ordered in `docs/v5/OWNER_DIRECTIVE.md` §4, §5 and §19. It is not repeated: a finding that is settled here is opened again only on new evidence.
This repository is public and an earlier release may be running somewhere: the page says how much was found, where, and what holds now. The probes, the ways to reproduce and the reasons are in the
lead's private hand-in and in the owner's report.

## 1. The baseline: what V4 claims, and the evidence that was looked at

| Claim of the final report of V4 | Evidence | Holds |
|---|---|---|
| Merged into `main`, pipeline green | commit `fb44e9e6`, run 51444775724, every job of a push green | yes |
| 935 requirements, 929 implemented, 6 waiting for somebody outside | `docs/v4/REQUIREMENT_COMPLETION_MATRIX.md`: 250 verified, 677 tested, 2 implemented, 6 blocked | yes |
| 12,752 tests of the server passed | the eight parts of that run: 12,754 cases, 2 skipped, none failed | yes |
| 1,695 tests of the web client | same run | yes |
| 2,775 tests of the phone | same run: 2,776, one was added after the report was written | yes |
| The upgrade from the release before works in containers, and each way back | run 51401605341 of 23 December on `40431ae2`; the job runs on demand, not on each push | yes, as of that commit |
| No production deployment | nothing in the repository or its pipeline deploys | yes |

Four things that are not the same, and are kept apart on every page: *built* (code that does it), *tested* (a case that fails without it, passed in the pipeline), *seen in the real world* (a real Odoo account, a real provider of
models, a real authority, a real phone), and *ready for production* (the owner's own steps, §5). Nothing of the third kind was done in this round, and nothing here claims it.

## 2. How the round was done

Eight specialists, each on what V4's own review had not covered and what V5 stands on: Odoo and data, finance, law and tax, security and isolation, AI, architecture and jobs, speed, both clients. A finding counted only with a
probe that fails on the code of V4. Two readers who had found nothing themselves then ran every probe again, looked for the decision or document that might make it intended, and weighed it.

73 findings were handed in. 65 were confirmed, 7 narrowed, 1 refuted.

| Area | critical | major | minor |
|---|---:|---:|---:|
| Finance and planning | 7 | 4 | 1 |
| Odoo, quantities and stock | 5 | 6 | 1 |
| Law and tax | 2 | 1 | 3 |
| Security and isolation | 2 | 2 | 3 |
| AI | 1 | 8 | |
| Architecture and jobs | 1 | 5 | 2 |
| Speed | 1 | 5 | 6 |
| Web and phone | 1 | 3 | 2 |
| Together | 20 | 34 | 18 |

*Critical* means: a wrong figure shown as a right one, something of one company or person seen by another, a decision that counts without its authority, or something sent out that must stay. It says nothing about how often it happens; several need an unusual but possible situation.
