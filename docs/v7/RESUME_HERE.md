# V7: where the work stands, for whoever goes on

> **للمالك باختصار:** لم يكتمل V7 بعد. كل ما بُني منه موجود في هذا الفرع وحده، و`main` لم يُمس ويبقى على V6. من بين 454 متطلبًا: 424 مُختبرًا، و9 منجزة جزئيًا، و10 يمنعها سبب خارجي، و11 لم تبدأ. يبدأ الحساب الثاني من القسم «Start here» أدناه.

Read this first. Everything needed to go on from another account or machine is in the repository; nothing here depends on a conversation.

## Start here (27 December 2026)

The owner stopped the work in the middle of waves D and E, because the account ran out, and asked for everything to be joined. So **everything that was built lies in this one branch**, `claude/v7-enterprise-connectivity`, with draft pull request 10. `main` stands at `fe8ed395` (V6 with one repair) and was not touched: V7 is neither finished nor checked as a whole. The center is off until the owner turns it on, so nothing unfinished reaches anybody.

| Piece | Built | Read by somebody who did not build it | Its findings |
|---|---|---|---|
| Waves A, B and C; `treasury`, `supply`, `marketing`, `commerce`, `ops`, `keep`, `tech`, `reports`, `assure`, `terms`, `plan`, `guard`, `whatif`, `tower`, `walls`, `upgrade` | yes | yes | mended |
| `crew`, `scenes` | yes | yes | mended |
| The gate: `speed`, and the rows of `lead` | no | | |

`python3 tools/v7/matrix.py --count` and `--list <piece> --open` say what is missing.

### The steps, in this order

1. **The machine.** From the repository at /home/user/premier-dash, on the branch of V7: lay the lead's scripts where they expect to be, then let the machine be set up, then make the tree everything is joined in.

   ```bash
   mkdir -p /tmp/premier-v4 && cp -r tools/v7/lead/set/tools tools/v7/lead/set/bg /tmp/premier-v4/ && bash tools/v4/lead/setup.sh && bash /tmp/premier-v4/tools/mkwt.sh int
   ```

   Two files are not in the repository and are written by hand: `attribution.txt` in that folder (the closing lines of a commit), and `private-words.txt` (one word a line that must never be pushed, as the names of the owner's companies and hosts). `ship.sh` looks for them before it pushes.
2. **The pipeline** of the last push, on pull request 10. Mend what is red before anything new. What was checked before that push and what was not stands below.
3. **The findings** of `ops` and `keep`: done, all 23, each with a test that was red before.
4. **An independent reading** of `center`, `tech` and `reports`: done, 25 findings, all mended.
5. **`assure`, `terms`, `plan`, `guard`, `whatif`**: joined. Then **`tower`, `crew`**. The briefs are in `docs/v7/handoff/briefs/`. `tools/v7/lead/pieces.js` leads several pieces at once (built, read, mended), and its arguments lie ready in `tools/v7/lead/set/begin/wave-d.json` and `wave-e.json`.
6. **The gate:** `scenes`, `walls` and `upgrade` are joined. **`speed` is the one piece left, and it needs the machine
   to itself**: it measures, and it takes the database, Redis, the queue and a worker away in the middle of a long work to
   see what survives, which would break anybody else measuring or drawing at the same time. The redesign of the product is
   running beside this release with four or five engineers; the lead stops starting new ones, lets those in flight hand in,
   and gives `speed` the empty machine. Nothing else of V7 waits on it.
7. **The rows of `lead`:** the ten documents of §18, one independent review (§19) and no second one, a look at every page of the center on web and phone in both languages, the classification of §17.1, the report in Arabic. Then ask the owner whether V7 goes into `main`.

### How a piece is joined

In /tmp/premier-v4/tools: `mkwt.sh NAME` makes a tree and a database for a piece, `takeall.sh NAME` joins its branch into wt/int and says what is left by hand, `joined.sh NAME` ends a join solved by hand, `written.sh "message" NAME…` writes the lists anew and records the rows, `quick.sh` checks what two pieces break in each other, `ship.sh ""` pushes. Never edit a tree while a check goes over it.

### What was checked of the last join

Green on 27 December 2026 over the joined tree: every class, call, name and address of the server, the build of the web, the analysis of the phone, 124 guards of the architecture, and the tests of the pieces that were joined last.

The first pipeline over that tree showed what else was red, and all of it is mended: what a view may ask, lists told in no order of their own, two amounts of small money, words of a refusal. The pipeline over the last push says whether anything is left.

The upgrade there and back was rehearsed from V5 and V6, and from a V6 in use (`PERFORMANCE_AND_MIGRATION.md`, parts 2 to 4).

In containers it was gone from both releases on 28 December 2026 (run 52196322078), and is gone once more over the last state (`gh workflow run ci.yml -f only=upgrade`).

**Not run:** any page in a browser. The pipeline runs everything else.

### What finished pieces left to others

- `marketing`: the page about customers is near its time limit at 300,000 orders.
- `terms`: `ProposesTerms` stays without anybody behind it until the owner says whether a model may read the words of a contract.
- `plan`: with the center off, a budget that was approved in versions cannot be changed on the older page: it says so. A bill dated the month before its service is not matched with it.
- `center`: `integrations.sources_today` tells much of what the overview tells now.
- `ties`: without rates a case in another currency stays without enough evidence. `life`: nothing compares the two pasts of a retired connector and its successor of another provider.
- No page of the center was looked at in a browser since `builder`, `hub`, `treasury`, `life`, `marketing`, `commerce`, `supply`, `ops`, `keep`, `center`, `tech` and `reports` were joined.
- `speed`: the first script of the web is 961 KB packed (3.4 MB unpacked). See what of it a first page does not need, before the pages themselves are measured.
- The design of the whole product is worked on by itself on a branch of its own, kept on GitHub as `claude/optimistic-ramanujan-uwm3kg`, with its documents; the owner chose the direction on 27 December 2026. V7 is finished without waiting for it.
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
