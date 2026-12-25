# Go on from here

For whoever takes over this work, on another account or another machine. Read this page, then `IMPLEMENTATION_TRACKER.md` beside it. Nothing that stands is done again.

- **Orders:** `docs/v5/OWNER_DIRECTIVE.md` (the owner's words, 40 sections) and `docs/specifications/MASTER_V5.md`. What outranks everything: no deployment and no V6 without the owner's word, Odoo is only read, the repository is public.
- **Branch:** `claude/exciting-turing-klbbly`, from the last commit of V4 (`fb44e9e6`, all jobs green). Never force. Weaknesses that were found are not described in the repository; commit messages say what holds.
- **Design of V5:** `ARCHITECTURE_AND_REUSE.md`. **Work of each piece:** `handoff/briefs/`. **Rules:** `handoff/RULES.md`. **What is asked, row by row:** `python3 tools/v5/matrix.py --count`, `--list <piece> --open`.
- **A new machine:** `bash tools/v4/lead/setup.sh` makes the lead's folder `/tmp/premier-v4` with its tools (work trees with their own databases, taking in, checks, shipping). `docs/v4/RESUME_HERE.md` says what each of them does. Those that came with V5 are in `tools/v5/lead`: `ci-wait.sh RUN` waits for a pipeline and prints its jobs, `phpfails.py LOG` and `dartfails.py LOG` draw what failed out of a log.
- **How work comes in:** an engineer builds in `wt/<piece>`, commits there and hands in rows and a short report. The lead joins (`takein.sh`), checks (`joined.sh`, `quick.sh`), records the rows (`matrix.py --record`), and pushes (`ship.sh`). Work that is not joined exists only on the
  machine where it was made: join often. A push starts no pipeline: it is started by hand (`gh api -X POST repos/OWNER/REPO/actions/workflows/ci.yml/dispatches -f ref=BRANCH`), and a new one ends the one that runs.
- **Workflows of the lead:** `tools/v5/lead/pieces.js` (four engineers a piece, one after another: server, pages, independent reading, repair) `phones.js` (the pages on the phone), `seams.js` (the places where the pieces meet), `last.js` (what holds V5 together at the end) and `check.js` (the reading and the repair alone, for a piece that stands). `hands-in.py RUN` says who has handed in.
- **Another day of the calendar:** `-f 'inputs[only]=backend-tests' -f 'inputs[clock]=2027-01-01 01:30'` runs the server's tests as if it were then, in UTC. Its database goes by the real day, so a test may differ for that alone: `tools/v5/lead/server-by-another-clock.sh` moves both: the day first, then the tests. On the web `faketime` before `node --test` does it, and on the phone `tools/v5/lead/phone-by-another-clock.sh` with the day.
- **The order:** A. repairs, the nine decisions, speed, then the readiness gate in `docs/pre-v5-review/`. B. V5 in four waves (`handoff/briefs/README.md`). C. one final round, documents, the Arabic report.
- **Where it stands:** all three are done, and the round ran on `6e8efe73`. On the owner's word of 25 December 2026 V5 is on `main`, moved there by a fast-forward. What comes next is the owner's to order: `FINAL_OWNER_REPORT_AR.md`, section 25. Nothing else is open here.

The state of each part is in the tracker. If the tracker and the code disagree, the code is right: correct the tracker.
