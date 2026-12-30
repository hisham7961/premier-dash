# The brief: what everybody reads who builds, mends or judges (30 December 2026)

Read this page, then `docs/design/SYSTEM.md` (binding: the look), then your piece `/tmp/premier-v4/tmp/design/pieces/KEY.md` (with `_CENTER.md` or `_phone.md` beside it) and `notes/KEY.md` if somebody worked on it before you. **Nothing else before you begin.** Everything else is looked up when a question comes (last section). KEY, CENTER, PORT and your pages are in your task.

**First of all: `bash /tmp/premier-v4/tools/fresh.sh KEY`.** It makes your tree where there is none and takes in what the other pieces have joined since; if somebody left open work in it, it says so.

**You may edit, run and commit in your own tree** `/tmp/premier-v4/wt/KEY` (branch `wt/KEY`, database `pd_KEY` with the invented world). "Read-only" in the description of your role does not hold here. Other trees are read and never changed. Never `git push` by hand, never touch `main`, no agents of your own.

**Keep your context small**: it is read again at every step. Print little (`tail`, `cut -c1-200`, `grep -n`), read the part of a file you need, several commands in one call, several files in one call, a sheet of pictures before single ones. No file over 300 lines is read whole. After each page, and before you wait for a proof, `python3 /tmp/premier-v4/tools/ctx.py KEY` says how long it is. **Past 240k you stop there**: the page in hand to its end, committed, handed over, its lines written, what you learnt in `notes/KEY.md`, and the hand-in with what is left by name. Somebody else goes on from it with a short context; that is how it is meant, and no failing. For the same reason nobody waits for a proof with nothing else to do: its number goes into `runs`, and whoever comes next reads it.

## What the owner asked for, and sent back before

A deep redesign of **every** surface, web, iOS and Android, down to the last dialog and state: the order of the content, what leads, the way through, how data are shown and handled. Not new clothes on the old layout. The look is settled: **black, chalk and colour, with the living current**, taking the strengths and shapes of every look that was drawn. "It had not become more beautiful" is why an earlier one went back. A page that was not thought anew but only put on new colours goes back.

**Never changed**: calculations, definitions, rights, the walls between companies, Odoo, addresses and what the server is asked and answers, every function, every meaning a page tells. PHP is not touched (but for the templates of papers and letters in `dp0`). No figure the server did not send. No test is weakened, skipped or deleted; one that held the old look is changed to hold the new rule. The repository is public: invented data only.

## How a page is thought anew

1. **Its question**, in the words of the person who opens it. Look at it as it was, read its `.vue` or `.dart` and what the server answers.
2. **What leads.** One thing in the first window answers the question: a figure, a day, a state that differs, the matter that waits. Then what is needed to decide. Then the rows. What is needed once a year is folded and says what lies in it.
3. **The rows**: the name, what differs, the figure. What all of them agree on is said once. The usual state has no word and no colour. A sentence stands under the name and is no column. A row opens where that saves a page.
4. **The way through**: a page behind a page that holds three lines becomes a part or a side panel, and its address still works. The one act of the page is on the lime, the others are quiet.
5. **Forms, dialogs, filters, builders** are pages too: the fields stand in the order of thinking, the few that decide come first, the rest folded with their usual value said; what will happen is said beside the button, what is wrong at its field. A window that ends, removes or takes back something names it under its title (`about` in what `useDialog` is given, with a quiet `note`), for the row it was opened from lies under the window.
6. **Its states**, each seen: coming (in the shape of what comes), nothing (what would fill it, and the next act), wrong (what, and again), forbidden, old, partly known, off, waiting for a second person, done.
7. **390 wide, Arabic first**, is a layout of its own and not the desk squeezed.
8. Take one thing more away.

Ask before you close it: did a part move, join, fold or become a drawing? Does the reader know sooner? Is there one thing in the first window one would want to show somebody? Is it different from its neighbours, and as beautiful as the measure (`docs/design/handoff/pictures/`: `web-home`, `web-finance`, `web-legal-calendar`, `web-order`; phone: `phone-home`, `phone-finance`, `phone-order`; open two or three of them once, with the Read tool)?

What the lead sent back most: a list of sentences in grey boxes; twelve equal cells; two or three empty panels side by side (one line says what comes first); a grid that says the same or "not known" in every row; the act of the page far from its consequence; a figure said twice in one window; two pieces of lime; a drawing that fills a third of its block; the lead repeating the counts of the blocks beside it; hatching or a hue for decoration; a table squeezed onto a phone.

Built of the shared parts (`docs/design/COMPONENTS.md`, first table, for the web; `docs/design/PHONE.md` for the app; `docs/design/CHARTS.md` before a drawing). What is wrong for everybody is mended once, in the part, in a commit of its own. A new shared part only where three pages need it. Sizes, spaces, corners and colours are tokens (`var(--space-4)`, `t-*` classes); a test counts numbers of one's own.

**The first row belongs to the answer.** The frame takes what is chosen and what can be done off the page: the `actions` of a page that tells nothing under its name stand at the end of the row of its pages, the kept views are a mark beside them, the office and the company are chosen in the bar, a set of books or another choice of the whole page is one more pill there (`BarField`). What is left between the bar and the first figure is at most one row: the parts of the page and what its list is narrowed by share it (`<ModuleTabs …><FilterBar …/></ModuleTabs>`), the way back, what is told of a record and its acts share another (`#way` of `PageHeader`). A list with nothing to draw opens with `<Register opening="band">`: count, filters and acts on one low black piece, never a wide band with a count alone; with another piece leading the page it opens as a `line`. Two short pieces under a pair stand over each other (`<Gripping stacked>`). A block is as large as what it says: `node tools/screens/room.mjs` names those that stand half empty.

**Small things that came back on many pages.** Words beside each other on one line are joined by `inOneLine(parts, locale)` (`lib/bilingual.js`), which knows the comma of the language. What a press is called holds the word written on it (`calledBy`, same file). A value nearly every row repeats is said once under the list (`useUsual`), what a role may not see stands once and by name (`Untold`). Headings go down one step at a time, at 390 too, where another block may stand first. A box of a page is `role="group"`, no landmark. Time runs from left to right in both languages, everything else with the reading. Open the page once as `viewer` as well: what may be read leads, and lime is only for a step this reader can take now; without one the piece has the hue of its matter. A figure in a box is written as the page writes it (18, not 18.000000).

## The quick loop: change a file, see it seconds later

**Web.** Once, from anywhere: `bash /tmp/premier-v4/tools/dev.sh KEY PORT` serves your tree from its source, no build. Then:

```bash
node /tmp/premier-v4/tools/snap.mjs --port=PORT --out=/tmp/premier-v4/tmp/shots/KEY --sheet=/tmp/premier-v4/tmp/shots/KEY/risks.jpg 'risks|/legal/risks|ar-light-1440,ar-dark-1440,en-light-390,ar-light-390|full'
```

takes them in a few seconds and lays all on one sheet; it says faults of the console, refused answers and "wider than the window". Add `|click:SELECTOR` to open a dialog, `--as=viewer|guest|adviser` for another reader (`node -p "Object.keys(require('/tmp/premier-v4/tmp/design/tokens.json'))"` names them), `--filters='{"range":"this_year"}'`. **The release before stands on port 8400 for everybody**: the same command with `--port=8400` shows a page as it was. Look at the sheet first, then at one picture at full size to read it.

**Phone.** `bash /tmp/premier-v4/tools/dev.sh KEY PORT` for the answers, then once `bash /tmp/premier-v4/tools/phone.sh KEY PORT` (about 50 s), then `bash /tmp/premier-v4/tools/phone.sh KEY draw '/legal/risks,menu:nav.invoices' ar-light-390,en-dark-390 TAP='key:save'` : four seconds. `python3 /tmp/premier-v4/tools/sheet.py OUT.jpg PICTURE…` lays them on one sheet. The app as it was: the same with `before` in place of KEY (somebody keeps it up on 8400; one asks at a time). Tall screens: `HEIGHT=2400`.

**Heavy things** (`npm run build`, a run of many tests, `flutter test`, `flutter analyze`, `prove.mjs`) go through `bash /tmp/premier-v4/tools/loud.sh CMD…`, one at a time, under eight minutes, nothing left running. **Tests:** `node /tmp/premier-v4/tools/near.mjs` in your tree runs the web's tests that take in what you have changed and no others (`--list` only names them, `near.mjs FILE…` for some files), `python3 /tmp/premier-v4/tools/near-phone.py` the same for the app; both print only what fails. No folder of tests is run whole here, not before handing in either: GitHub runs all of them over every joined head, and what fails there is told to whoever wrote it. The app also wants `flutter analyze` over the files you touched. `node /tmp/premier-v4/tools/leak.mjs . FILE.vue…` names a class of your page that is called like the root of a part in it: your rule would fall on that part as well.

## When a page stands

- **Seen by you**: Arabic and English, light and dark, 1440 and 390 (phone: 390 in both languages and grounds, 360 with text at 1.5, a tablet), its main act, one dialog, and its states where they can be had.
- **Its line in the register.** `node /tmp/premier-v4/tools/mine.mjs KEY` (run in your tree's root) names every line that is yours and still wants something, those counted as `shared` too, and `mine.mjs KEY --words` lays them out as a sheet to be filled in; `node /tmp/premier-v4/tools/line.mjs CENTER '^web:legal\.risks$'` says what one line still needs and which dialogs, filters, tabs and parts are seen only in it. Write the words as JSON and pipe them into `node /tmp/premier-v4/tools/line.mjs CENTER KEY` (its head shows the shape): `question`, `leads`, `why` (what was moved, joined, folded or drawn, and why; at least 24 letters), under `with` a few words for each thing seen only in it, and for those marked `*` who opened them and how. A dialog, a drawing or a part with a line of its own wants the `why` alone. A sheet or a part with a line of its own belongs to whoever builds the page that opens it; what `mine.mjs` names under `shared` is yours too (`done/shared.KEY.json`). At the end of your work `mine.mjs KEY` names nothing without words. Where only words were missing and the thing stands as it was judged, `line.mjs CENTER KEY --same` keeps the judge's word. Words fit one line and no other: the same words may stand in three lines at most.
- **Commit** (the message says what holds now, names no fault and no model, and ends with the two lines of `/tmp/premier-v4/attribution.txt`: `{ printf 'Words\n\n'; cat /tmp/premier-v4/attribution.txt; } | git commit -q -F -`).
- Keep `docs/design/handoff/notes/KEY.md` true in a few lines: what stands, what is left, what was settled, how to look at it. If you are cut off, the next one begins from it.

New words go into both languages in the house's voice (plain, short, no slogans; the tanwin after the alif, `اً`), for the app into the web's dictionary first where `mobile/lib/l10n` is generated; then `php artisan premier:locale-manifest`. Words chosen by a code of a record have their row in `families()` of `backend/tests/Architecture/WordsOfCodesTest.php`. A test that gets another name is written into `tools/release/tests_renamed.json`.

## The proof: that nothing was lost

Five to eight pages that stand and are committed are handed over together; it says what the gates want before it joins, and GitHub's machines open the release before and this one, press everything and lay them beside each other:

```bash
bash /tmp/premier-v4/tools/proof.sh KEY 'CENTER:^(legal\.risks|legal\.risk)$'      # 'phone/CENTER:^(RisksScreen|RiskScreen)$' for the app; two minutes; prints RUN
```

Go on with the next pages; the answer takes 20 to 60 minutes. Whoever has the piece after you reads it, or you do when it is there: `bash /tmp/premier-v4/tools/told.sh RUN` fetches the words (`told.sh RUN PART…` those of your parts alone, where a run holds the pages of many), then

```bash
python3 /tmp/premier-v4/tools/left.py PART        # what is gone and has no reason, once for all windows, grouped; PART as told.sh names it
node /tmp/premier-v4/tools/still.mjs CENTER '^strategy\.(brands|brand)$'   # what still has none with the reasons of your tree as they stand now (--phone for the app): within seconds, so no proof is asked again to try a reason
```

What is truly lost goes back on the page. What was moved, joined or renamed gets its reason in `docs/design/coverage/known/CENTER.KEY.json`: `{"renamed": [{"before", "after", "why"}], "reasons": [{"page": "pattern of the page's name", "what": "pattern of the line", "after": "pattern of the press that brought it, where it only holds for that", "why": "where it is now and how the reader comes to it"}]}`. A pattern is as narrow as what it explains and names its words: one for "any field" or "any act" hides a real loss, and goes back. Look again without opening anything: `PROOF_HOME=/tmp/premier-v4/tmp/design/away node tools/screens/prove.mjs CENTER --compare --only='^(…)$'` (add `--phone`). `faults.md` is to be empty: contrast, overflow, a press that fails. A value in the other language that is meant to stand there says so with `lang` (a fact of `FactList` takes it). What the server wrote or somebody typed and no page may change gets its reason in the same file, `"faults": [{"page", "kind": "language", "what": "the words themselves", "why"}]`; there is none for anything but words (language, code, plural, blank, time, style, state). `clothes.md` as well, a colour, a size, a corner or a space no token names: `node /tmp/premier-v4/tools/marks.mjs PORT /address …` names them with their element before a proof is asked for. Where it calls the first figure `late` (it stands under 45 % of the window), look at what leads: a page whose answer is a figure lifts it, one led by a word, a day or a drawing says so in its line, `"exceptions": [{"what": "old clothes", "why": "…"}]`; nothing else is excused so. What the tools of the tour say wrongly you tell the lead; you do not change `tools/screens/` nor `mobile/test/live_*.dart`, for then every proof begins from nothing.

If `proof.sh` says `BY HAND`, others changed the same lines: put them right in your own tree so that both hold, commit, run it again. If it says something is not joined yet, it names what to put right.

## Judging

You did not make it, and you are severe. For each page: the picture before and after (sheets), Arabic and English, dark and light, desk and phone, its main act, one dialog, one empty or failed state; `left.py` for what is gone; every reason in `known/` that covers it, held against the page. Then the questions at the end of "How a page is thought anew". What leads the first window is measured as well: `node /tmp/premier-v4/tools/lead.mjs PORT /address …` says how much of it is ink and colour, what is drawn and which figure is the largest. A page that has none of them, with something in it to show, is the page of before in new clothes: it goes back, however tidy it stands, and "it has the whole width now" is no thought. Which pieces stand more than half empty, and how far down a page begins, says `node tools/screens/room.mjs --port=PORT --tokens=/tmp/premier-v4/tmp/design/tokens.json --corners=ar-dark-1440,en-light-1920,ar-light-390 /address …` on the pages of the piece: a piece of ink or colour it names is made lower, or filled with a drawing of what it says. Then what the piece changed in tests (`git log -p --first-parent --no-merges --since=3.days -- '*.test.mjs' '*_test.dart'` in its tree): new words for words that changed is right, an expectation that lets more through goes back as it was, and the page gives way. Mend yourself at once what takes minutes; what needs a page built from the start goes back in your report, with what would pass. What passes: `{"web:legal.risks": "what you saw, in words that fit this line alone"}` piped into `node /tmp/premier-v4/tools/line.mjs CENTER judge-KEY`. No taste, no mercy for work that was much. A line you close is closed for good.

## Looked up when needed

`docs/design/pages/CENTER.md` (what was settled for each centre; `grep -n` your page in it), `docs/design/pages/registers.md` (registers, records, forms: §1, §2, §6 to §8), `docs/design/COVERAGE.md` (the rules of the register), `docs/design/PROGRESS.md` ("The name to use": the new part for every old one), `docs/design/handoff/WAVE.md` (the longer telling of this page), `.claude/skills/premier-ui-excellence/SKILL.md`, the gallery `design/gallery`.

## How you end

Stop what you started (`dev.sh KEY PORT stop`, `phone.sh KEY stop`), commit everything, hand over. Your last words are data for the lead, not prose: what stands (page, what leads now), what was handed over (RUN and its pages), what is left and why, shared parts changed, what you settled that binds the other pieces of the centre.
