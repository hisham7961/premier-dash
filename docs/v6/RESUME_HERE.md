# V6: where the work stands, for whoever goes on

Read this first, then `IMPLEMENTATION_TRACKER.md` beside it. Everything needed to go on from another account or machine is in the repository; nothing here depends on a conversation.

**What is asked**: `docs/v6/OWNER_DIRECTIVE.md` (the owner's order and what was added to it, word for word) and `docs/specifications/MASTER_V6.md` (as handed over, with §23.2 added on the owner's order). Built on the branch `claude/v6-ai-workforce`, from the verified `main` at `d52fdb57`. On the owner's word of 26 December 2026 it is on `main`, moved there by a fast-forward. Not to be deployed without the owner's own word.

**How it is built**

| What | Where |
|---|---|
| The design, the contracts between the pieces, the tables, the threats | `docs/v6/ARCHITECTURE_AND_REUSE.md` |
| Every requirement as a row, its piece, its state and evidence | `tools/v6/requirements.txt`, `tools/v6/delivered.json`, `python3 tools/v6/matrix.py`, `docs/v6/REQUIREMENT_COMPLETION_MATRIX.md` |
| Rules for whoever builds, what stands and how it is called, one brief a piece, what V1 to V5 have already | `docs/v6/handoff/RULES.md`, `docs/v6/handoff/STANDS.md`, `docs/v6/handoff/briefs/`, `docs/v6/handoff/reuse/README.md`, `docs/v5/handoff/reuse/` |
| How several engineers are led side by side | `tools/v6/lead/` (scripts of the lead), `tools/v4/lead/` (work trees, taking in, checks, sending) |
| The office engine | `docs/v6/OFFICE_VISUAL_DIRECTION.md` (the approved look), `backend/resources/js/office/README.md`, `node tools/office/look.mjs` |
| V5's own answers beside those of V6, off and on, word for word | `tools/release/ask.php`, `tools/release/compare.py`, with the reasons in `tools/release/workforce_off.json` and `workforce_on.json` |
| That no test of the release before is gone without a word | `python3 tools/release/tests_gone.py`, run by the pipeline as well; what got another name stands in `tools/release/tests_renamed.json` |
| Which test answers for which words of the clusters of section 28 | `tools/v6/clusters/*.json`, `python3 tools/v6/clusters.py --check`, from them `docs/v6/TEST_CLUSTERS.md` |
| Going up from V5 or V4 and back, and running it | `docs/v6/UPGRADE.md`, `docs/v6/OPERATORS_GUIDE.md`, `docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md`, `tools/upgrade/rehearse.sh` |
| How long everything takes, and what employees at work cost the business | `tools/bench/README.md`: one command, `tools/bench/workforce.sh <a filled database> <a world with the center> <folder>`, writes its tables into part 1 of `docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md` |
| Invented offices to look at pages with | `tools/screens/README.md` |
| What the owner has to decide later | `docs/v6/OWNER_DECISIONS.md` |

**To go on**

1. `python3 tools/v6/matrix.py --count` and `--list <piece> --open` say what is missing. The tracker says which piece is where.
2. A machine for it: PHP 8.3, PostgreSQL 16, Redis, Node 22, Flutter 3.50; `README.md` says how it is set up. The lead's scripts expect their work in a folder premier-v4 under /tmp and make one work tree and one database for each piece (`tools/v4/lead/mkwt.sh NAME`).
3. Not more than eight engineers at a time, short briefs, little printed: token use was the owner's one complaint.
4. Whatever is finished is joined, checked and pushed at once (`tools/v4/lead/ship.sh`), and the tracker and this page say so.

**Where it stands**

Finished. The full round ran on `8dfa403e` (run 51979839364 of `ci.yml`), and the way from V5 and V4 and back in containers on `7731a8c5`, after the last migration (run 51978791083). The report to the owner is `docs/v6/FINAL_OWNER_REPORT_AR.md`; what is limited stands in its
section 20, and what only the owner or somebody outside can do in 18, 19 and 21. V7 is ordered, and begins on a branch of its own once its gate has passed.

**What a later change has to keep to**

- `ModuleBoundaryTest`, `ARCHITECTURE.md` §2 and `WorkforceBoundaryTest::MAY_USE` say the same of what the module uses. Whoever adds a module adds it to all three.
- The numbers a picture costs were measured here with the processor alone. On a machine with a graphics card: `node tools/office/measure.mjs`.
- After another migration the way there and back is rehearsed again: `for c in d52fdb57 fb44e9e6; do bash tools/upgrade/rehearse.sh $c || break; done`, and the pipeline with `only=upgrade`.
- After any change of furniture, people or light of the office: `node tools/office/phone.mjs` (the small pictures of the phone).
- What an employee writes on the audit trail begins with `workforce.` or changes a record. Anything else throws away what other pages keep: `App\Domain\Access\LastOnTheTrail`, held by `EverySkillInEveryOfficeTest`.
