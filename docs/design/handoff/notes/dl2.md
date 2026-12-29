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
- `legal.sources`: the first window was laid out by the first builder; line written. The parts "found by itself" and "where it is looked for" keep their old order (said in `exceptions`).
- `legal.rule`: `law/RuleLead.vue` (clause, bar of steps, next step on the signal), one sheet with `marks/Stations`.
- `legal.source`: `source/ReadingLane.vue`, `source/SourceFacts.vue`, one sheet.
- `legal.change`: the paper leads, `ChangeReading` is the piece beside it.

## Settled for the centre's pages of this kind
- A record with a way of steps: the steps are a bar in the lead (one stretch a step), the next step with its act stands on the signal, the whole way is `marks/Stations` in the sheet.
- Facts on a block of colour are a `dl` in two columns (`source/SourceFacts.vue`), never `FactList` (it draws its own ground).
- A part that was a `PageSection` with a white box becomes a `SheetPart` (`beside` for short ones, `flush` for a table); its act goes into `#acts`, not `#actions`.

## Left, in the order I would take them
controls + technology (workspace, module, record, requirement: four files, eight lines) · simulator, scenario, scenarioCompare · guardrails, guardrail-policy, guardrail-decision, guardrail-policy-write · industries, industry-coverage · discovery, discovery.duties · monitoring, governance · by-country, by-country-records, presence · rule.write
