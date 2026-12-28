# V7: where the work stands, for whoever goes on

> **للمالك باختصار:** اكتمل V7. من بين 454 متطلبًا: 436 مُختبرًا، و8 ينقصها جزء، و10 متوقفة، والنقص فيها كلها من جهة خارجية. التقرير الكامل في `docs/v7/FINAL_OWNER_REPORT_AR.md`. لم يُنشر شيء على أي خادم، والمركز مغلق إلى أن تفتحه.

Read this first, then `IMPLEMENTATION_TRACKER.md` beside it. Everything needed to go on from another account or machine is in the repository; nothing here depends on a conversation.

**What is asked**: `docs/v7/OWNER_DIRECTIVE.md` (the owner's order, word for word) and `docs/specifications/MASTER_V7.md` (as handed over). Built on the branch `claude/v7-enterprise-connectivity`, from `main` at `fe8ed395` (V6 with one repair). On the owner's word of 28 December 2026 it went into `main` through pull request 10, once its pipeline was green. It is not to be deployed without the owner's own word, and V8 has not begun.

**Where it stands**

Finished. The full round ran on `edf6ab75e` (run 52390580633 of `ci.yml`), and the way from V6 and V5 and back in containers on `fe5459e58` (run 52353187180). Every piece was built and read by somebody who did not build it, and the whole was gone through once more by seven readers who had built none of it ([INDEPENDENT_REVIEW.md](INDEPENDENT_REVIEW.md)). The report to the owner is `docs/v7/FINAL_OWNER_REPORT_AR.md`: what only the owner or somebody outside can do stands in its sections 14 to 16, and what is limited in 17.

No account was opened, no key asked for and no provider called: connectors are tried on invented answers in the shape of the official documentation, and are said to be so.

**How it is built**

| What | Where |
|---|---|
| The course of the work, day by day | `docs/v7/IMPLEMENTATION_TRACKER.md` |
| The design, the contracts between the pieces, the threats | `docs/v7/ARCHITECTURE_AND_REUSE.md`, `docs/v7/data/DATASETS.md`, `docs/v7/data/MANIFEST.md` |
| Which folder, table, address, view and page is where | `python3 tools/v7/where.py`, from it `docs/v7/WHERE_IT_STANDS.md` |
| Every requirement as a row, its piece, its state and evidence | `tools/v7/requirements.txt`, `tools/v7/delivered.json`, `python3 tools/v7/matrix.py`, `docs/v7/REQUIREMENT_COMPLETION_MATRIX.md` |
| Rules for whoever builds, one brief a piece, what stands and how it is called | `docs/v7/handoff/RULES.md`, `docs/v7/handoff/briefs/`, `docs/v7/handoff/STANDS.md`, one page a piece in `docs/v7/data/` |
| What V1 to V6 have already | `docs/v6/handoff/STANDS.md`, `docs/v6/handoff/reuse/README.md`, `docs/v5/handoff/reuse/` |
| Reading the documentation of a provider without printing it all | `python3 -I tools/v7/doc.py URL [WORDS…]` |
| That nothing of V6 is lost | `backend/tests/Fixtures/release_before.json` with its tests, `python3 tools/release/tests_gone.py` |
| Which test answers for which words of the families and scenarios of section 17 | `docs/v7/TEST_FAMILIES.md` |
| How long everything takes over a million orders, and what survives when something is taken away | `tools/bench/center7-pages.php`, `tools/bench/center7-works.php`, from them part 1 of `docs/v7/PERFORMANCE_AND_MIGRATION.md` |
| Going up from V6 or V5 and back | `docs/UPGRADE.md`, `docs/v7/PERFORMANCE_AND_MIGRATION.md`, `tools/upgrade/rehearse.sh` |
| What the owner has to decide | `docs/v7/OWNER_DECISIONS.md` |

**To go on**

1. `python3 tools/v7/matrix.py --count` and `--list <piece> --open` say what is missing. All of it waits on somebody outside.
2. **The machine.** From the repository at /home/user/premier-dash, on the branch of V7: lay the lead's scripts where they expect to be, then let the machine be set up, then make the tree everything is joined in.

   ```bash
   mkdir -p /tmp/premier-v4 && cp -r tools/v7/lead/set/tools tools/v7/lead/set/bg /tmp/premier-v4/ && bash tools/v4/lead/setup.sh && bash /tmp/premier-v4/tools/mkwt.sh int
   ```

   Two files are not in the repository and are written by hand: `attribution.txt` in that folder (the closing lines of a commit), and `private-words.txt` (one word a line that must never be pushed, as the names of the owner's companies and hosts). `ship.sh` looks for them before it pushes.
3. In /tmp/premier-v4/tools: `mkwt.sh NAME` makes a tree and a database for a piece, `takeall.sh NAME` joins its branch into wt/int and says what is left by hand, `joined.sh NAME` ends a join solved by hand, `written.sh "message" NAME…` writes the lists anew and records the rows, `quick.sh` checks what two pieces break in each other, `ship.sh ""` pushes. Never edit a tree while a check goes over it.
4. The owner wants few engineers at a time (never more than eight, short briefs, little printed), no questions about routine technical matters, and reports in Arabic. Decisions approved earlier are not asked again; new ones that block nothing are written into `docs/v7/OWNER_DECISIONS.md`.

**The redesign of the whole product** is worked on by itself on a branch of its own, kept on GitHub as `claude/optimistic-ramanujan-uwm3kg`, with its documents. The owner chose the direction on 27 December 2026. It goes into `main` only on the owner's own word.

**What a later change has to keep to**

- `EnterpriseBoundaryTest` and `ModuleBoundaryTest` say which module may use which. `Connect` and `Fabric` do not know `Enterprise`.
- No amount goes through a floating number anywhere in the modules of the center, questions to the database included.
- What a connector tells, asks for and is proven by is written out of its manifest by `php artisan premier:connectors-doc`, never by hand.
- A view, a figure, a question of a guardian, a tool or an address that is added is walked by the tests of the walls by itself. What a walk cannot guess it names, and is red until it is said.
- What waits for a second person is closed when a backup is restored. A new kind of approval has to be told to `premier:after-restore`.
- After another migration the way there and back is rehearsed again: `for c in fe8ed395 d52fdb57; do bash tools/upgrade/rehearse.sh $c || break; done`, and the pipeline with `only=upgrade`.
- What speaks of a source that ended reads its past, and nobody is asked about it any more: `Lives` answers both.

**What could come next, and is not asked for**

- The heavy pages of selling and advertising worked out ahead of time ([OWNER_DECISIONS.md](OWNER_DECISIONS.md), 15).
- The dictionaries of the two languages taken out of the first script of the web: they are 847 of its 961 packed kilobytes.
- A bill dated the month before its service is not matched with it, and nothing compares the two pasts of a retired connector and its successor at another provider.
- `integrations.sources_today` tells much of what the overview of the integrations tells now.
