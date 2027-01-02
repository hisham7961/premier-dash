# One piece of the deep redesign: how it is built, proven and judged

The owner's binding order of 28 December 2026 (end of `docs/design/OWNER_DIRECTIVE.md`): every surface that exists, however deep, is redesigned: how its content is laid out, what leads, the way through it, how its data are shown and handled. Not new clothes on the old layout. And beautiful: the owner sent the first look back because it "had not become more beautiful". Every page gets one of the compositions of `SYSTEM.md`, the two hues of its centre, and at least one thing in its first window one would want to show to somebody. All functions, figures, rights and the walls between companies stay whole.

## Read, once and in this order

`/tmp/premier-v4/tmp/design/COMMON.md` · `docs/design/SYSTEM.md` (binding: the look the owner settled) · `docs/design/COVERAGE.md` · `docs/design/COMPONENTS.md` · `docs/design/pages/registers.md` §1, §2, §6 to §8 · `docs/design/pages/finance.md` ("What the pilot settled for every centre") · `docs/design/pages/enterprise.md` ("The shape every area shares") · `.claude/skills/premier-ui-excellence/SKILL.md` · `docs/design/CHARTS.md` before a drawing, `docs/design/PHONE.md` and `pages/phone-*.md` for the phone · the page of your centre in `docs/design/pages/`, if it stands.

## Your tree

`bash /tmp/premier-v4/tools/mkdesign.sh KEY BASE` makes it (branch `wt/KEY`, database `pd_KEY` with the invented world). When it is there already, somebody was cut off in it: `git log`, `git status` and `/tmp/premier-v4/tmp/design/notes/KEY.md` say how far they came; go on from there. Keep that note current as you go: what is done, what is left, what was decided. Commit after each page or shared part that stands.

## How a page is thought anew

1. **Its question**, in a few words, as the person who opens it would ask it. Look at the page as it was, on port 8400 (`before.sh` keeps it there): `node /tmp/premier-v4/tools/snap.mjs --port=8400 --out=FOLDER 'NAME|/address|ar-light-1440'`, a screen of the app with `phone.sh before draw '/address' ar-light-390`; and read its `.vue` and what the server answers.
2. **What leads.** One thing in the first screen answers the question: a figure, a date, a state that differs, the matter that waits. Then what the reader needs to decide. Then the rows. What is needed once a year is folded, and says what lies in it.
3. **The rows**: naming column, what differs, the figure; what all rows agree on is said once (`lib/sameForAll`); the usual state has no word and no colour; a sentence goes under the name and not into a column; a row opens where that saves the reader a page.
4. **The way through**: what was a page behind a page and holds three lines becomes a part or a side panel, and its address still works; what is done together stands together; the one act of the page is on the signal, the others are quiet; tabs only where the parts are read one at a time.
5. **Its forms, dialogs, filters and builders** are pages as well: the order of the fields is the order of the thinking, the few that decide come first, the rest folded with their usual value said; what will happen is said beside the button; what is wrong is said at its field.
6. **Its states**, each seen: loading in the shape of what comes, empty with the next act, wrong with again, forbidden, old, partly known, off, waiting for approval, done.
7. **Phone width, Arabic first.** 375 is a layout of its own and not the desktop squeezed; a table becomes rows with the two things that matter.
8. Take away: once it stands, remove one thing more.

A part that many pages have is mended once, in the part. A new shared part only where three pages need it, with its line in `COMPONENTS.md`. Nothing is built twice: look into `components/layout`, `components/ui`, `components/charts`, `components/ui/table` first.

## What may not change

Calculations, definitions, rights, addresses and what is sent and answered, the walls between companies, Odoo, every function, everything a page says that carries meaning. PHP is not touched. New words go into both languages, in the house's voice: plain, short, no slogans, the tanwin after the alif («ًا» written `اً` with the mark after the letter). After changing words: `php artisan premier:locale-manifest`.

## The machine

Four processors for eight people. Everything heavy (build, test, analysis, pictures, `prove.mjs`) goes through `bash /tmp/premier-v4/tools/loud.sh CMD…`. While somebody measures, it says that the machine is held quiet and runs nothing: go on reading and writing and try again some minutes later; never go round it. One heavy thing of yours at a time, under eight minutes, nothing left running at the end. Tests: `node /tmp/premier-v4/tools/near.mjs` (the web) and `python3 /tmp/premier-v4/tools/near-phone.py` (the app) run those that take in what you have changed; whole folders of them are run on GitHub alone. Print little: `tail`, `cut`, `--quick`.

**Pictures and proof.** While you are at a page, look at it here (from your tree's root, after `cd backend && npm run build`), two to four pages at a time:

```bash
export PROOF_HOME=/tmp/premier-v4/tmp/design/pairs
bash /tmp/premier-v4/tools/loud.sh node tools/screens/prove.mjs CENTER --only='^(name|name)$' --quick      # with --phone for the app
```

The pictures come to `$PROOF_HOME/after-KEY/CENTER/pictures`, what is gone or changed to `$PROOF_HOME/sheets/KEY/CENTER/whole.md`. The whole proof (every window, state and reader) does not run here any more. When pages stand and are committed, hand them over and go on with the next:

```bash
bash /tmp/premier-v4/tools/proof.sh KEY 'CENTER:^(name|name)$'        # 'phone/CENTER:^(Name|Name)$' for the app; two minutes; prints RUN
bash /tmp/premier-v4/tools/proof.sh --wait RUN                         # nine minutes at most; ends with 75 while it goes on (15 to 30 in all)
```

It takes into your tree what others have joined, joins yours into the design branch, pushes it and has GitHub's machines prove these pages; six to twelve pages at a time, not one by one. Where others have changed the same lines it says `BY HAND`: put them right in your own tree so that both hold, commit, run it again. What comes back lies in `/tmp/premier-v4/tmp/design/away`: `after-design[-phone]/CENTER/pictures` and `before[-phone]/pictures` with the names you know, `found/PART/` with `whole.md`, `faults.md`, `clothes.md` and the sheets before beside after. When reasons are written into `known/`, look again without opening anything:

```bash
PROOF_HOME=/tmp/premier-v4/tmp/design/away node tools/screens/prove.mjs CENTER --compare --only='^(name|name)$'      # writes away/sheets/KEY/CENTER
```

**Look at every page you made**, in Arabic and English, dark and light, wide and narrow, with the Read tool, and be severe: what would a head of design at a bank send back? Then mend it.

## When a page is finished

- `whole.md` is empty for it, or each thing in it has its reason in `docs/design/coverage/known/CENTER.KEY.json`. What has no reason goes back on the page. `faults.md` is empty.
- `docs/design/coverage/done/CENTER.KEY.json` has its line as `COVERAGE.md` shows (`rethought` with `question`, `leads`, `why`; `seen`; `with` for the dialogs, filters and states that are seen in it), in words that fit this page and no other. `by` is `KEY`. **Do not write `judged`**: another does.
- `docs/design/pages/CENTER.md` says in a table what the page answers now and what moved where.
- The generated files (`coverage/web.md`, `phone.md`, `parts.md`, `borrowed.md`, `register.json`) are not committed from a piece: `git checkout -- docs/design/coverage/{web,phone,parts,borrowed,unreached}.md docs/design/coverage/register.json` before you commit. The lead writes them.

Tests: none is weakened, skipped or deleted. One that held the old look is changed to hold the new rule. No fault is named in a commit message, a test or a document: say what holds now. No model is named anywhere. The repository is public: invented data only. Commit messages end with the two lines of `/tmp/premier-v4/attribution.txt`. Push nothing. No agents of your own.

## What the lead saw in the first pictures (28 December, evening), for whoever builds and whoever judges

- **A register that is worked through one matter after another** (approvals, what waits, what came in) opens the matter beside the list on a wide window (`layout/ListAndReading`), so that the next one is a press away and nobody walks in and out. A row whose name stands at one edge and whose company at the other, with a hand's breadth of nothing between them, is a table without its lines and not yet a layout.
- **The act of the page stands where its consequence is seen.** A button on the signal alone in a line above the record, far from what it is about, belongs into the head of the record.
- **A panel that says "nothing" takes a line, not the room of a panel.** Two or three empty panels side by side on a record that is new are one line that says what comes first.
- **A tower is not twelve equal cells.** What wants somebody leads, large; what is as usual is one quiet line at the end, together.
- **The old order in new clothes is not finished.** Seen at 19:45 UTC on the answer of the board (`/strategy/war-room/4`): the same five panels one under the other, and a grid of eight criteria that says "50" eight times on one side and "not known" six times on the other. What is the same or not known leaves the grid and is one sentence; scores out of a hundred are marks on one scale, heavier the more they weigh; what would turn the order and what each option brings stand beside the answer and not a screen below it. The judge lays before and after beside each other and asks: did a part move, join, fold or become a drawing, and does the reader know sooner? Where the answer is no, the page goes back, however clean it looks.
- **A reading beside a long list stays in the window** while the list runs (`layout/ListAndReading` holds it): look at it scrolled, not only in the long picture.
- What holds already and is to be kept: the calendar with the weight of its days, the ways of a decision side by side with the chosen one on its own ground, the team by what each one is doing.

## Said later by the lead (29 December)

- A web or phone test that gets another name is written into `tools/release/tests_renamed.json` (`"web: OLD NAME": "NEW NAME"`); `python3 tools/release/tests_gone.py` ends with "None is gone."
- Words chosen by a code of a record (`t(\`a.b.${code}\`)`) have their row in `families()` of `backend/tests/Architecture/WordsOfCodesTest.php`, with the list of the server the codes come from; a list of the client's own stands in `CHOSEN_BY_THE_CLIENT`. These two test files are the one thing under `backend/tests` you may add a line to. Before you hand over: `T_DIR=$PWD/backend bash /tmp/premier-v4/tools/t.sh pd_KEYt tests/Architecture/WordsOfCodesTest.php` through `loud.sh`.
- In `FormFields` a field of type `code` is any number or mark typed whole; only `oneTime: true` gets the six cells.
- `tools/v4/delivered.json` and `tools/v5` name files and tests as evidence. Whoever renames or takes out a file or a test runs `python3 tools/v4/record.py --all; python3 tools/v5/matrix.py --all` before handing over and names there what stands in its place; both end with "nothing wrong".
- Helpers and scratch files of yours live in `pieces/KEY/` of the scratchpad (`cat /tmp/premier-v4/scratchpad` names it) and nowhere else: several work on this machine and the names collide. A helper that commits checks first that it stands in `wt/KEY`.
