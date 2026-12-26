# V7: where the work stands, for whoever goes on

Read this first, then `IMPLEMENTATION_TRACKER.md` beside it. Everything needed to go on from another account or machine is in the repository; nothing here depends on a conversation.

**What is asked**: `docs/v7/OWNER_DIRECTIVE.md` (the owner's order, word for word) and `docs/specifications/MASTER_V7.md` (as handed over). Branch `claude/v7-enterprise-connectivity`, begun from the verified `main` at `f657d983`, and holding the one repair that went there since (`fe8ed395`). Not to be merged into `main` and not to be deployed without the owner's own word.

**How it is built**

| What | Where |
|---|---|
| The gate before it | `docs/v7/READINESS_BEFORE_V7.md` |
| The design, the contracts between the pieces, the threats | `docs/v7/ARCHITECTURE_AND_REUSE.md`, `docs/v7/data/DATASETS.md`, `docs/v7/data/MANIFEST.md` |
| Every requirement as a row, its piece, its state and evidence | `tools/v7/requirements.txt`, `tools/v7/delivered.json`, `python3 tools/v7/matrix.py`, `docs/v7/REQUIREMENT_COMPLETION_MATRIX.md` |
| Rules for whoever builds, one brief a piece, what V1 to V6 have already | `docs/v7/handoff/RULES.md`, `docs/v7/handoff/briefs/`, `docs/v6/handoff/STANDS.md`, `docs/v6/handoff/reuse/README.md`, `docs/v5/handoff/reuse/` |
| Reading the documentation of a provider without printing it all | `python3 -I tools/v7/doc.py URL [WORDS…]` |
| How several engineers are led side by side | `tools/v4/lead/` (work trees, taking in, checks, sending) |
| That nothing of V6 is lost | `backend/tests/Fixtures/release_before.json` with its tests, `python3 tools/release/tests_gone.py` |
| What the owner has to decide later | `docs/v7/OWNER_DECISIONS.md` |

**To go on**

1. `python3 tools/v7/matrix.py --count` and `--list <piece> --open` say what is missing. The tracker says which piece is where.
2. A machine for it: PHP 8.3, PostgreSQL 16, Redis, Node 22, Flutter 3.50; `README.md` says how it is set up. The lead's scripts expect their work in a folder premier-v4 under /tmp and make one work tree and one database for each piece (`tools/v4/lead/mkwt.sh NAME`).
3. Not more than eight engineers at a time, short briefs, little printed: token use was the owner's one complaint.
4. Whatever is finished is joined, checked and pushed at once (`tools/v4/lead/ship.sh`), and the tracker and this page say so.
5. No account is opened, no key asked for and no provider called: connectors are tried on invented answers in the shape of the official documentation.
