# The second machine (31 December 2026)

The owner asked on 31 December, at 11:00 UTC, for the redesign to go much faster, and that no function is lost by it and no button that stops working («اجعلها اسرع بكثير / الاهم ما نفقد ميزات او نفقد ازرار لا تعمل»), and then for a session of its own for it («افتح جلسه جديده لهذا»). The four processors of one machine are what everything waits for, so the screens of the app that nobody has begun are divided between two machines. The session that leads the whole is called *the first* here, the other *the second*.

## Who does what

| Machine | Works on | Workers |
|---|---|---|
| second | app: `mw0 mw2`, `mb0 mc0`, `ml0 ml1`, `ms1 ms2`: four lanes, one worker each, 228 screens | four at most |
| first | app: `ml2`, `ml3`, `ms0` to their end, then `ml4`, `mn1`, `mn0`, and `rp0` last of all; the whole web; the tests (`qa0`); the whole pipeline (`set/whole.py`); the closing and the report | what is left of eight |

- **Eight workers at once, over both machines together.** That is the owner's number. The second never has more than four; the first counts the four in.
- A piece changes the machine only when it is handed over whole: joined, pushed, its tree clean. Whoever is done first says so, and the first gives it what is next.
- Once every piece of the app is closed, the second is done. The closing, Nexora and everything else are not its work.

## The machine is made by one command

```bash
SCRATCH=<the scratchpad of this session> setsid nohup bash docs/design/handoff/set/machine.sh mw0 mb0 ml0 ms1 > /tmp/machine.log 2>&1 &
```

It runs by itself for about three quarters of an hour, most of it for the invented world, which is made on every machine anew (the pipeline hands it to nobody: a guard of the repository holds that nothing leaves it but pictures and what was read); after five minutes the trees stand and can be read and written in. It writes what it does to `/tmp/premier-v4/tmp/machine/up.log`; its last word is `READY` or `NOT READY` with the part that failed (each part has a log of its own in `tmp/machine/up/`, and it is safe to run it again). Two files it cannot make: `/tmp/premier-v4/attribution.txt` (the lines a commit of your session ends with) and `/tmp/premier-v4/private-words.txt` (words that must never be in this public repository, one to a line: the name in the domain of the owner's e-mail address is one). Meanwhile read, in this order: `README.md`, `LEAD.md`, this page, `BRIEF.md`, `WAVE.md`, the end of `../OWNER_DIRECTIVE.md`, `../SYSTEM.md`, `../PHONE.md`, and `pieces/` with `notes/` of your pieces.

## The four lanes

```bash
cd /tmp/premier-v4 && bash tools/lane.sh offices-app 'The office of the AI employees, then their costs, quality and memory, in the app' phone mw0 mw2 && bash tools/lane.sh home-app 'Trade, the assistant and the way in, then the settings and the closing of the books, in the app' phone mb0 mc0 && bash tools/lane.sh law-app 'The front rooms of the law, then its taxes and filings, in the app' phone ml0 ml1 && bash tools/lane.sh market-app 'What we know and the rivals, then markets, presence and the group, in the app' phone ms1 ms2
```

Each writes a script `w-NAME.js` into the scratchpad, which `Workflow` runs: a piece is built in short parts by one designer after another, judged by others who did not build it, mended, judged again. `set/await-any.sh WF…` in the background ends when anybody hands in, `set/said.py RUNFOLDER` reads it, `set/peek.py` says who is at what, `set/mem.py` and `set/cpu.py` what the machine does. All four are apps: a standing app takes one to two gigabytes, so watch the memory (`set/swap.sh` has run already) and let a standing app begin anew (`phone.sh KEY PORT`) once it has grown past 1.8.

## Two machines, one branch

- Both push to `claude/optimistic-ramanujan-uwm3kg`, by `set/proof.sh` and `set/dship.sh` and by nothing else. Before a piece is joined these take in what the other machine has pushed (`set/sync.sh`); where both have changed the same line, the piece steps back and its builder puts it right in the tree of the piece. Nobody pushes with force, and nobody pushes elsewhere.
- `wt/design` is clean whenever nobody is joining: whoever leads commits and pushes at once what he changes there.
- **The second writes** the code of its pieces, their `notes/KEY.md`, their lines in `../coverage/`, rows of their own in `../COMPONENTS.md` and `../PHONE.md`, and the table at the end of this page. **It leaves to the first**: `README.md`, `LEAD.md`, `LEFT.md`, `FOR_THE_REPORT.md`, `BRIEF.md`, `set/` (a mend of a tool is told to the first and pushed at once by whoever made it), `whole.py`, runs of the whole pipeline.
- What a judge names for every page (`everywhere`) goes to the first by message; it goes into the shared part once and not twice.
- The first tells the second when a test of its pieces fails on GitHub over the joined head, and whoever leads the lane passes it on (`/tmp/premier-v4/tmp/machine/notes/KEY.txt` is told once to whoever works in `wt/KEY`).
- GitHub's machines are shared as well, some eight at once: four or five pages of the web or up to ten screens of the app to a specification, and no proof is asked twice for the same state.

## What holds on both

No calculation, definition, right, company boundary, address or answer of the server changes, and no PHP; every function and every meaning a page has today stays, and every button does what it did: what the release before let somebody do is held by the proof (`held`), by the tests and by the judge, page by page. No test is weakened, skipped or taken out. The repository is public: invented data only. The recipe of the invented world stays as it is. Nothing goes into `main`, nothing is deployed, no pull request is opened. Each piece is judged by somebody who did not build it.

## Told by the second

| When (UTC) | What |
|---|---|
