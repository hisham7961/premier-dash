# V7: where the work stands, for whoever goes on

> **للمالك باختصار:** لم يكتمل V7 بعد. كل ما بُني منه موجود في هذا الفرع وحده، و`main` لم يُمس ويبقى على V6. من بين 454 متطلبًا: 259 مُختبر، و26 منجز جزئيًا، و10 يمنعها سبب خارجي، و159 لم يبدأ. يبدأ الحساب الثاني من القسم «Start here» أدناه.

Read this first. Everything needed to go on from another account or machine is in the repository; nothing here depends on a conversation.

## Start here (27 December 2026)

The owner stopped the work in the middle of waves D and E, because the account ran out, and asked for everything to be joined. So **everything that was built lies in this one branch**, `claude/v7-enterprise-connectivity`, with draft pull request 10. `main` stands at `fe8ed395` (V6 with one repair) and was not touched: V7 is neither finished nor checked as a whole. The center is off until the owner turns it on, so nothing unfinished reaches anybody.

| Piece | Built | Read by somebody who did not build it | Its findings |
|---|---|---|---|
| Waves A, B and C but `center`; `treasury`, `supply`, `marketing`, `commerce` | yes | yes | mended |
| `ops`, `keep` | yes | yes | **23 are open**, word for word in `docs/v7/handoff/open/READINGS_OPS_AND_KEEP.md`. The first of `keep` is critical |
| `center`, `tech`, `reports` | yes | **no** | |
| `assure` | begun: one migration and five models in `docs/v7/handoff/open/assure-begun.patch`, not in the tree | | |
| `terms`, `plan`, `tower`, `guard`, `crew`, `whatif` | no | | |
| The gate: `scenes`, `walls`, `speed`, `upgrade`, and the rows of `lead` | no | | |

`python3 tools/v7/matrix.py --count` and `--list <piece> --open` say what is missing.

### The steps, in this order

1. **The machine.** From the repository at `/home/user/premier-dash`, on the branch of V7: lay the lead's scripts where they expect to be, then let the machine be set up, then make the tree everything is joined in.

   ```bash
   mkdir -p /tmp/premier-v4 && cp -r tools/v7/lead/set/tools tools/v7/lead/set/bg /tmp/premier-v4/ && bash tools/v4/lead/setup.sh && bash /tmp/premier-v4/tools/mkwt.sh int
   ```

   Two files are not in the repository and are written by hand: `attribution.txt` in that folder (the closing lines of a commit), and `private-words.txt` (one word a line that must never be pushed, as the names of the owner's companies and hosts). `ship.sh` looks for them before it pushes.
2. **The pipeline** of the last push, on pull request 10. Mend what is red before anything new. What was checked before that push and what was not stands below.
3. **The 23 findings** of `ops` and `keep`, `keep-1` first, each with a test that is red before. `docs/v7/handoff/open/ops-mending-begun.patch` holds what was begun for `ops`; it was never run.
4. **An independent reading** of `center`, `tech` and `reports`, one reader each, and what it finds mended.
5. **`assure`, `terms`, `plan`**, then **`tower`, `guard`, `crew`, `whatif`**. The briefs are in `docs/v7/handoff/briefs/`. `tools/v7/lead/pieces.js` leads several pieces at once (built, read, mended), and its arguments lie ready in `tools/v7/lead/set/begin/wave-d.json` and `wave-e.json`.
6. **The gate:** `scenes`, `walls` and `upgrade` beside each other, `speed` alone on a quiet machine.
7. **The rows of `lead`:** the ten documents of §18, one independent review (§19) and no second one, a look at every page of the center on web and phone in both languages, the classification of §17.1, the report in Arabic. Then ask the owner whether V7 goes into `main`.

### How a piece is joined

In `/tmp/premier-v4/tools`: `mkwt.sh NAME` makes a tree and a database for a piece, `takeall.sh NAME` joins its branch into `wt/int` and says what is left by hand, `joined.sh NAME` ends a join solved by hand, `written.sh "message" NAME…` writes the lists anew and records the rows, `quick.sh` checks what two pieces break in each other, `ship.sh ""` pushes. Never edit a tree while a check goes over it.

### What was checked of the last join

Green on 27 December 2026 over the joined tree: every class, call, name and address of the server, the build of the web, the analysis of the phone, 124 guards of the architecture, and 182 of 187 tests of the pieces that were joined last. Of 3,766 tests of the web one was red: a date of `tech` was given a bag of options in place of the language. It is mended, and that test was not run again.

**Red, with three causes, to be mended first:**

- `EveryViewKeepsTheContractTest` (three of its tests): `excellence.today` asks the database 121 questions of the 90 it may. The limit stays; the view has to ask less.
- `WhatPeopleSayOfProjectsTest::costs_find_their_project_by_an_approved_label_…`: a list of `tech` is told otherwise than expected since the join. The cause was not looked for.
- `EveryTableIsIsolatedTest::a_private_legal_table_is_never_read_around_its_scope_without_saying_whose`: its list of reasons does not agree with the statements of the joined tree. Look at each statement before a reason is written.

**Not run:** the rest of the server's tests, the tests of the phone, the upgrade there and back over this tree, and any page in a browser. The pipeline of the last push runs all but the pages and the upgrade; its result was not seen.

### What finished pieces left to others

- `commerce`: S7.1.3 is PARTIAL. `SellingAudit::over` waits for `guard`, `BreakEvenPrice::of` for `whatif`, `CommercialAudit::fees` for `terms`.
- `marketing`: five detectors wait for `guard`, D03.03 and D03.12 for `whatif`. The page about customers is near its time limit at 300,000 orders.
- `supply`: its questions wait for `guard`. The tile about returned parcels counts those still on their way back, the table of carriers does not: say one of the two.
- `treasury`: its detectors wait for `guard`. `cloud`: costs without a budget wait for `guard`.
- `tech`: D07.14 waits for the promises of `terms` (`SaysWhatWasPromised`). A year has 52 weeks for what is subscribed, and `BillingPeriod` of V2 counts otherwise: settle which one is meant.
- `center`: two datasets carry the same Arabic name («أرصدة الحسابات») beside each other, and `integrations.sources_today` tells much of what the overview tells now.
- `reports`: the two parts about where a report is stored (`StorageOfAnAccount` on the web, `StorageOfAccount` on the phone) are not placed on the page of an account yet; `docs/v7/data/reports.md` says how.
- `keep`: `supply.suppliers` can lead to `/enterprise/excellence/hangs-on?entity=` now.
- `ties`: without rates a case in another currency stays without enough evidence. `life`: nothing compares the two pasts of a retired connector and its successor of another provider.
- The phone colours a changed tile without a direction as if up were good (`ChangeBadge`).
- Two views ask more than 90 questions for a reader who holds every right (`excellence.today` 108, `treasury.ahead` 93), and `treasury.ahead` stands at exactly 90 for the reader of the test. An idea, not built: let `ReadAsFarAsItTells` ask for every dataset a view names in one statement.
- No page of the center was looked at in a browser since `builder`, `hub`, `treasury`, `life`, `marketing`, `commerce`, `supply`, `ops`, `keep`, `center`, `tech` and `reports` were joined.
- Promised to the owner: the slowest pages of V4 to V6 are measured again with the database's default setting (the compiler of queries on), and the last report says that they were measured with it off.

## What is asked, and by whom

`docs/v7/OWNER_DIRECTIVE.md` (the owner's order, word for word) and `docs/specifications/MASTER_V7.md` (as handed over). Not to be merged into `main` and not to be deployed without the owner's own word. The owner wants few engineers at a time (never more than eight, short briefs, little printed: token use was the one complaint), no questions about routine technical matters, and reports in Arabic. Decisions approved earlier are not asked again; new ones that block nothing are written into `docs/v7/OWNER_DECISIONS.md`.

No account is opened, no key asked for and no provider called: connectors are tried on invented answers in the shape of the official documentation, and are said to be so.

## Where things stand written

| What | Where |
|---|---|
| The course of the work, day by day | `docs/v7/IMPLEMENTATION_TRACKER.md` |
| The gate before it | `docs/v7/READINESS_BEFORE_V7.md` |
| The design, the contracts between the pieces, the threats | `docs/v7/ARCHITECTURE_AND_REUSE.md`, `docs/v7/data/DATASETS.md`, `docs/v7/data/MANIFEST.md` |
| Every requirement as a row, its piece, its state and evidence | `tools/v7/requirements.txt`, `tools/v7/delivered.json`, `python3 tools/v7/matrix.py`, `docs/v7/REQUIREMENT_COMPLETION_MATRIX.md` |
| Rules for whoever builds, one brief a piece, what stands and how it is called | `docs/v7/handoff/RULES.md`, `docs/v7/handoff/briefs/`, `docs/v7/handoff/STANDS.md`, one page a piece in `docs/v7/data/` |
| What V1 to V6 have already | `docs/v6/handoff/STANDS.md`, `docs/v6/handoff/reuse/README.md`, `docs/v5/handoff/reuse/` |
| Reading the documentation of a provider without printing it all | `python3 -I tools/v7/doc.py URL [WORDS…]` |
| That nothing of V6 is lost | `backend/tests/Fixtures/release_before.json` with its tests, `python3 tools/release/tests_gone.py` |
| What the owner has to decide later | `docs/v7/OWNER_DECISIONS.md` |
