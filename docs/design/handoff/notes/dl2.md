# dl2: Legal — rules, what keeps them, what would happen if (32 pages)

Tree `/tmp/premier-v4/wt/dl2`, branch `wt/dl2`, port 8501. Scratch: `/tmp/claude-0/s/082243650152/scratchpad/pieces/dl2/`.

## How I look (faster than prove.mjs --quick, which takes four minutes for two pages)
- `bash /tmp/premier-v4/tools/xserve.sh dl2 8501` after `npm run build` (four minutes through loud.sh).
- `look.mjs NAME PATH corners…` in the scratch folder: my own pictures (ald = ar light desktop, add, eld, edd, aln, adn, eln, edn; `--top`, `--click=selector`). `all.sh "ald eln" rule source …` knows the address of every page of this piece by a short name.
- `api.sh PATH` asks my server as the owner. `parts.py legal.NAME` lists what the register holds under a page; `done.py FILE.json` lays lines into `coverage/done/legal.dl2.json`.
- A local `prove.mjs` writes `docs/design/coverage/found|proven/legal.json`: `git checkout --` them. Before each commit also `git checkout -- docs/design/coverage/{web,phone,parts,borrowed,unreached}.md docs/design/coverage/register.json`.
- Records of the invented world: rule versions 134 (a model's draft), 1 (in force), 101 (replaced); source 113 (read, one change waits), 1 (never read); change 1; modules privacy, licences_permits, banking_kyc (controls), e_commerce (technology); record contracts/12, requirement privacy/2; guardrail policy 1, decision 1; scenarios 1 to 8 (3 approved for planning, 7 and 8 of company 1).

## Done (line written, committed)
- `legal.rules`, `legal.jurisdictions`, `legal.jurisdiction` (by whoever was here first).
- `legal.sources`: the first window was laid out by the first builder; line written. Its tabs "found by itself" and "the search", and the page of a found source (`search/FoundSource.vue`: the day it takes effect leads, the decision beside it), were thought anew last.
- `legal.rule`: `law/RuleLead.vue` (clause, bar of steps, next step on the signal), one sheet with `marks/Stations`.
- `legal.source`: `source/ReadingLane.vue`, `source/SourceFacts.vue`, one sheet.
- `legal.change`: the paper leads, `ChangeReading` is the piece beside it.

- `legal.controls`, `legal.technology`: `DayLine` leads, `compliance/DueRows.vue` on coral and amber, `AppliesHere` as ranked rows under what is known, `RequirementGroups` with a bar. Over every company the page is as it was.
- `legal.controls.module`, `legal.technology.module`: every part thought anew. `OPENS` in the page names the parts that are the work of their area (names, controls, invoices, cases, runs, search, reports, costs, papers): such a part draws the first window itself and takes "does it apply" and the notes in its default slot. All others stand under `ModuleApplies` in a `TileGrid`. The registers are parts of one `Sheet` (`RegisterSection`), sorted by what presses; `HoldsLine.vue` is the one line of names for what stands as it should, `EntryRows.vue` the rows that want something. Over every company (`?entity=all`) `EachCompany` leads.
- `legal.controls.record`, `legal.technology.record`: `EntryLead.vue` (standing, what is wrong, the length of its time, its days with the ones a rule counts, the one step on lime), then one sheet. `legal.controls.requirement`, `legal.technology.requirement`: the state over the days somebody looked and the ones to come, the look on lime.
- `legal.scenarioCompare`: only the lines that differ in the table, what is the same on a sky block under it.

- `legal.simulator`: `scenario/ScenarioRoads.vue` leads (three threads from draft to plan), the one to move on with on lime, a bench at the foot of the window from the first tick. The kinds of scenario are asked for in three columns.
- `legal.scenario`: `ScenarioAnswer.vue` leads (bars that begin where the one before ends, or a bead a duty, from `lib/scenarioDrawing.js`), `ScenarioPieces.vue` draws what stands round it (questions, plan, supposed, unknown), one sheet with the rest.
- `legal.guardrails`, `legal.guardrail-policy`, `legal.guardrail-decision`, `legal.guardrail-policy-write`: one sign on all four, `marks/GateLine.vue` (`guardrails/GateLanes.vue` for several). Hatched is what does not hold yet.
- `legal.governance`: `governance/DecisionsInTime.vue` leads (`lib/decisionsInTime.js` lays the days out).
- `components/legal/FormFields.vue`: the fold over the rest of a form names what it begins with.
- `layout/Gripping.vue`: the room a piece keeps clear of over the lead lets a press through to the lead.

## What the first proof (run 52523626131, seven pages) left open
- Reasons written in `docs/design/coverage/known/legal.dl2.json` for rule, source, sources (what I could stand behind).
- Settled since: `legal.jurisdictions` (a place without a signature says so wherever another one has it), `legal.rule`, `legal.controls`, `legal.technology`, `legal.scenarioCompare`, `legal.controls.module` as it stood before. Reasons in `known/legal.dl2.json`.
- Settled: runs 52638304280 (controls and technology: module, record, requirement) and 52625026097 part `legal-b2794a8f` (jurisdiction, rules, change, sources). Every line of theirs has a reason; the dialogs were opened by hand. Put back: a place with no law of its own names the places whose law reaches into it (`law/LawAround.vue`).
- Run 52652143387 (simulator, scenario, governance): reasons written, but for the windows `/legal/simulator/11?run=14` and `/legal/simulator/3?run=15`: the tour makes the runs itself, so these numbers name none in the second world and the page rightly says it does not exist. They want a second look with the numbers of that world.
- Whole.md of `frame`: three hits of the centre's magnifier, not this piece.
- `prove.mjs --compare` did not come to its end here within ten minutes; the lines were held against the patterns with a small script instead.
- `proof.sh` reads its SECOND word alone: several specifications go into one pair of quotes, with a space between.
- To read a proof again in this tree: `PROOF_HOME` wants `after-dl2`; a folder of links (`after-dl2` to `after-design`, the rest to their own names) does it.
- faults: contrast of the centre's name in `SideNav.vue` (frame, not this piece); the count of ready rules and the cut word in the table of places were mended after that run.

## Settled for the centre's pages of this kind
- A record with a way of steps: the steps are a bar in the lead (one stretch a step), the next step with its act stands on the signal, the whole way is `marks/Stations` in the sheet.
- Facts on a block of colour are a `dl` in two columns (`source/SourceFacts.vue`), never `FactList` (it draws its own ground).
- A part that was a `PageSection` with a white box becomes a `SheetPart` (`beside` for short ones, `flush` for a table); its act goes into `#acts`, not `#actions`.

- A part whose list is asked for only when somebody opens it stays that way: the run that leads is drawn from the list, and its steps are asked for on the button.
- What passed its day and a finding of a test stand on coral or lime with their act; what was shown to hold is a `HoldsLine`; nothing recorded is one line of names.

- A form that decides something shows what it would do while it is filled in: the drawing of the page stands beside it, hatched (`GuardrailPolicyForm.vue`).
- Nothing happened, nothing recorded: one line in the lead, never a piece of its own.

- The answers of rules are one bar wherever they stand (`duty/AnswerBar`, `AnswerKey`): hatched is what nobody can say, and that is told first.
- Money of several currencies is never drawn against each other (`crossBorder/AmountBar`, `longestOf` in `lib/dealings.js`); a sum known only as a span is hatched up to its most; lines without a figure stand once, by their reason (`TradedLines`).
- A piece that stays in sight while a form is filled in stands at 148px, under the bar of the frame.
- A form that writes a rule reads out what it will say, with what it still wants (`law/RuleSoFar`, `heldInWords` in `lib/legalRuleForm.js`).
- A hatch is `marks/Stretch` with `look="open"`, never a gradient of a page; a ring with a name in it is `marks/OpenRing`. A guard holds both.

## The last nine pages (all rethought, line written, seen in both languages and grounds at 1440 and 390)
- `legal.industries`: activities as lines with licence and practice; `legal.industry-coverage`: a board of countries and activities, empty is not researched; `legal.monitoring`: what the last looks found, beside rounds of what is watched.
- `legal.discovery`, `legal.discovery.duties`: one bar of all answers, and on amber what is missing and how to settle it.
- `legal.by-country`, `legal.by-country-records`, `legal.presence`: sales abroad on the bar of all sales, a ledger by day, and the countries an adviser has to look at.
- `legal.rule.write`: the rule read out beside its boxes.
- Handed over in runs 52668555947 and 52668692324, the same pages in both; the later one is to be read.
- Run 52659579689 (guardrails, simulator, jurisdiction) is worked through: reasons in `known/legal.dl2.json`, nothing was lost. Eleven lines of its `frame` are the search of the frame.

## Judged (eleven pages of the law, its sources, changes, looks and duties)
- Mended: one sheet for who writes the law of a place, usual values said once (`theUsual`, `legal.frame.sameForMost`), companies and places nothing is known of by name on `legal.discovery`, lanes that fold by the room of their piece, the button that corrects a source shows that it loads.
- Shared: `layout/Gripping`, `layout/SheetPart` (beside), `marks/Stations`, `legal/ViewPicker` (its whole words in a hint).
- Runs 52668692324 and 52670938446 are worked through for these pages; reasons are in `known/legal.dl2.json`.
- `legal.pack` still wears its old order; it is another piece's.

## Judged (eleven pages: the registers and technology with their areas, entries and requirements, governance, activities and their rules by country)
- Mended on the pages: one low line where a company has no dates, one piece that leads over every company, a state most rows share said once, no empty piece on an area, the look on lime only where it is wanted, a low row for a country that asks nothing.
- Mended in shared parts: `PageHeader` writes each note once; a filter bar on a `layout/Sheet` opens over its edge (`FilterBar`); `DeclaredForm` keeps what decides in sight and folds the rest; `products/SeeToFirst` was built anew and wants a judge of its own, `legal.products` shows it as well.
- Run 52668692324 is worked through for `legal.industries`, `legal.industry-coverage`, `legal.by-country`, `legal.by-country-records`.
- A reason is matched without the kind before it and without `, under "…"` after it: `^(word)$` for a word, `^the column …` for a table. The ones on these eleven pages are written so; seven on other pages (jurisdiction, rules, change, scenario, guardrail-decision) still carry `word: ` and match nothing by that half.
- The dialogs of `legal.decision` and `products/SeeToFirst` want a judge of their own.
- `legal.industry-coverage` and `legal.industries` have headings of a sentence where nothing is recorded; the tour marks one as a heading that states the finding.

## Judged (ten pages: simulator, scenario, comparison, guardrails with policy, decision and writing one, by country and its records, presence)
- Mended: operations that end alike under one policy stand together with one answer (`guardrails/GateLanes`), the threads of the simulator hang on a phone (`ScenarioRoads`), counts of the comparison as beads, a decision with what was tried and what came of it over each other, reasons and usual values of dealings said once, one piece where nothing is on record abroad.
- Shared: `marks/GateLine`, whose big post keeps clear of the words above it.
- Not judged: `crossBorder/AnswerBlock`, seen on `legal.presence` alone.

## Finished
- `legal.controls.module` leads its controls with how many failed of those tested; the lanes fill the piece. A report calls each line by what it asks (`compliance/ReportTable`).
- `legal.presence`: what is owed in a country is `crossBorder/DutyList`, by its day. `legal.rule.write` fills a wide sheet and was saved by hand; a working of `legal.scenario` that is gone says so.
- Shared: `layout/Gripping` takes `stacked`; `TwoLanguages` are two boxes a line at most, however wide; `text-align: match-parent` works in the browser only with `-webkit-` before it, so both are written.
- What no invented record shows (a listed name, what was read in a paper, methods tried, duties abroad, an approved conclusion) was looked at with answers written into the browser by hand.
- In a reason `after` names the press a dialog came by; how often a thing was seen is no part of `what`.
- An address of `legal.scenario` with `?run=` belongs to the world it was pressed in: a tour of another day gets a 404 for it.

## Judged a second time (the ones that went back, and what had no judge)
- Mended: `legal.scenarioCompare` says why a figure is missing under the name of its scenario; `source/ReadWords` begins at the side its language begins on.
- 36 of the dialogs the reasons speak of were opened in both releases by a script, words and number of fields held against each other: nothing is lost. `كم يكلّف` on `legal.change` was found by the script in neither release and still wants a hand. Not opened so: those of `legal.rule.write`, `legal.guardrail-policy` and the search in `legal.sources`.
- Not judged: `legal/LeftOut`, `compliance/ReadInItsPaper` (no invented record shows them), and `legal.products`, which wears its old order and is another piece's.
- `?entity=1` in an address opens a page for the trading company; without it the holding is shown, which has next to nothing.
