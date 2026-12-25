# Tracker of the work before V5 and of V5

States: open, running, joined (merged and checked), gate passed. Figures of rows: `python3 tools/v5/matrix.py --count`.

## A. Before V5

| Part | State |
|---|---|
| Baseline: V4 on `main` (`fb44e9e6`), all jobs green | checked |
| Discovery: eight specialists, one round, each finding with a probe; two independent readers | done: 73 findings, 65 confirmed, 7 narrowed, 1 refuted |
| Lane `money`: planning engines; then decision 4 (expenses the source does not classify) | joined |
| Lane `stock`: quantities in one unit, shelves, lots, brands | joined |
| Lane `tax1`: decision 1 (sales under a registration abroad) | joined |
| Lane `books`: decisions 7 and 8 (books by hand, completeness) | joined |
| Lane `access`: who may open what; then decision 3 (advisers) | joined |
| Lane `work`: two at the same moment, turns, tasks open to other modules | joined |
| Lane `journal`: decision 5 (sensitive journals) | joined |
| Lane `gateway`: one judge of addresses, decision 6 (Odoo on a private network) | joined |
| Lane `aifix`: what leaves for a model, what was spent | joined |
| Lane `menu`: decision 9 (navigation by right, web and phone) | joined |
| Speed of the named slow answers: `fastlaw` (law) and `fastbiz` (business) | joined and measured against V4: `docs/pre-v5-review/PERFORMANCE_RESULTS.md` |
| Independent readers of the joined tree: figures; work, gateway and upgrade; rights | done, one round; what they reproduced is corrected |
| What the lanes left open (`tail`) | joined |
| New and changed pages looked at, web and phone (`look`) | joined |
| Speed of the ledger after decision 5 (`fastledger`) | joined |
| Last things of the look: links of an adviser (`polish`), words and colours (`polish2`) | joined |
| Readiness gate: `docs/pre-v5-review/` | **gate passed**: the decision with its runs is `docs/pre-v5-review/READINESS_DECISION.md` |
| The cash flow, kept as long as nothing it rests on has changed (`fastcash`) | joined: asked again it is told in 0.1 s, and so are the two legal pages kept the same way; who asks first after a change waits as before |

Decision 2 (legal research) is built on the shared research service of V5 (pieces `fetch`, `spend`, `lawfind`), as the directive allows.

## B. V5

| Milestone | Pieces | State |
|---|---|---|
| M0 baseline | requirements as rows, architecture, briefs | written: rows, design, 25 briefs, eight sheets of what exists |
| M1 foundation and profile | `core`, `bridges`, `web`, `phone1`, `know` | joined: `core`, `bridges`, `web`, `phone1`, `know` (with what its reading led to) |
| M2 research and cost | `fetch`, `spend`, `look`, `lawfind` | joined: `fetch`, `spend`, `look` (with what its reading led to), `lawfind` (with what its reading led to) |
| M3 digital presence | `presence` | joined with what its reading led to |
| M4 competitors and markets | `rivals`, `markets` | joined: `rivals` (with what its reading led to), `markets` (with what its reading led to) |
| M5 expansion and opportunities | `markets`, `chances` | joined with what their readings led to: `markets`, `chances` |
| M6 autopilot | `guard` | joined with what its reading led to |
| M7 strategy and portfolio | `plans`, `group` | joined: `plans` (with what its reading led to), `group` (with what its reading led to) |
| M8 board and memory | `board` | joined with what its reading led to |
| M9 office and one interface | `office`, `cso`, `phone2`, `phone3` (built as eight groups, `phonesa` to `phonesh`, one for `cso`, `phonesi`, and one for what the seams brought, `phonesj`) | joined with what their readings led to: all of it. The phone lacks no page of the center |
| Where the pieces meet | `seamsa` (a joined party everywhere), `seamsb` (contracts), `seamsc` (what the readings left open), `seamsd` (copies and approvals, numbers in words, markets), `seamse` (how long conversations are kept, the trial of the adviser) | joined with what their readings led to: all five |
| M10 final verification | `proofa` (isolation), `proofb` (threats, no way out, the decisions of the owner), `proofc` (what a profile changes, and the list of tests of §30), `speedb` (migration there and back), `speeda` (speed on the large books), `judge` (every row that is still open), `world` and `eyes` (the pages looked at), lead | joined: `speedb`, `proofa`, `proofb`, `proofc`, `judge`; from V4 and from the release before it there and back in containers, green on `3405ed04`; what the lead changed since the last reading was read once and what it named holds now (`b9bd5cd1`); web, phone and server hold on two other days of the calendar as well, New Year and the last night of July; `world` (three invented companies with the center filled as in use, every page opened on the web and on the phone) with what it found; `eyes` (every page looked at in four groups, web and phone) with what it found; `speeda` (every page of the center and of the parts before it, alone and beside the research) with what it found; the last figures of speed, taken on a quiet machine; the one full round on one commit, `6e8efe73`, green: server, web, phone, builds, and from the release before there and back; the Arabic report. What is left is the owner's to order: merging and deploying |
| Merge into `main` | none | done on the owner's word of 25 December 2026, by a fast-forward from `fb44e9e6` |

Every piece goes the same way: the server half, its pages, **one** independent reading by somebody who did not build it, each finding with a probe,
what was found repaired with a test, then it is joined. `core`, `bridges`, `fetch` and `spend` are joined with what their reading led to. `web` and
`phone1` are read in the round over all pages. Every test watches that a moment goes to the database in UTC. What the phone still lacks of the center stands in `mobile/test/strategy_still_to_come.dart`, which has to be empty at the end
(`python3 tools/v5/phone_waits.py --none`). Nothing of the center is on unless the owner turns it on.
