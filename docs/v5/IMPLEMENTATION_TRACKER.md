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
| Speed of the named slow answers: `fastlaw` (law) and `fastbiz` (business) | joined; the measurement at the gate is to come |
| Independent readers of the joined tree: figures; work, gateway and upgrade; rights | two running, the third after `menu` |
| What the lanes left open | open, one engineer after the join |
| Readiness gate: `docs/pre-v5-review/`, whole pipeline green | open |

Decision 2 (legal research) is built on the shared research service of V5 (pieces `fetch`, `spend`, `lawfind`), as the directive allows.

## B. V5

| Milestone | Pieces | State |
|---|---|---|
| M0 baseline | requirements as rows, architecture, briefs | written: rows, design, 25 briefs, eight sheets of what exists |
| M1 foundation and profile | `core`, `bridges`, `web`, `phone1`, `know` | open |
| M2 research and cost | `fetch`, `spend`, `look`, `lawfind` | open |
| M3 digital presence | `presence` | open |
| M4 competitors and markets | `rivals`, `markets` | open |
| M5 expansion and opportunities | `markets`, `chances` | open |
| M6 autopilot | `guard` | open |
| M7 strategy and portfolio | `plans`, `group` | open |
| M8 board and memory | `board` | open |
| M9 office and one interface | `office`, `cso`, `phone2`, `phone3` | open |
| M10 final verification | `proof`, `fast5`, lead | open |
