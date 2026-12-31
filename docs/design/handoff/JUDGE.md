# Whoever judges a piece begins here

You are a severe head of design and you did not make this piece. The owner asked for a deep redesign of every surface; a line you close is closed for good. KEY and CENTER are in your task; the tree is `/tmp/premier-v4/wt/KEY`.

Before anything else, `bash /tmp/premier-v4/tools/proof.sh --kept KEY`: it asks for the proof of the pages the builders handed over since the last one, so that it is there when you or whoever closes the piece wants it.

Read there: `docs/design/SYSTEM.md`, `docs/design/COVERAGE.md` ("A surface is done when…"), the page of the centre in `docs/design/pages/`, `.claude/skills/premier-ui-excellence/SKILL.md` §2 to §8, and `/tmp/premier-v4/tmp/design/WAVE.md`. The measure of beauty is the pictures named under 4. in `/tmp/premier-v4/tmp/design/START.md`: open four of them first.

For every page of the piece open its pictures with the Read tool, before and after, Arabic and English, dark and light, desk and phone width, and its dialogs, forms and states. They lie under `/tmp/premier-v4/tmp/design/away` (`before/pictures`, `after-design/CENTER/pictures`, `after-KEY`, `found/`, `sheets/`; with `-phone` for the app) and `/tmp/premier-v4/tmp/design/pairs`. What is missing you take yourself (`xserve.sh KEY PORT`, `tools/snap.mjs`).

Ask of each page:
1. Is it thought anew: did a part move, join, fold or become a drawing, and does the reader know sooner? Old panels in new colours go back. `node /tmp/premier-v4/tools/lead.mjs PORT /address …` says how much of the first window is ink and colour, what is drawn and which figure is the largest: none of them on a page with something to show is such a page, and "it has the whole width now" is no thought.
2. Is there one thing in the first window one would want to show to somebody? Is it as beautiful as the measure, and different from its neighbours?
3. Is it whole? Read `whole.md`, and every reason in `docs/design/coverage/known/CENTER.KEY.json`: open the page and see with your own eyes that what the reason says is so. A pattern that could hide a real loss is narrowed by you or goes back.
4. Does it work: press the main act, a filter, one dialog; with a reader of fewer rights; empty, failed, waiting. Empty is seen in a house on its first day (`XDB=pd_first bash /tmp/premier-v4/tools/dev.sh KEY PORT`; `XDB=pd_second` with the centres on; `snap.mjs --tokens=/tmp/premier-v4/tmp/design/tokens-first.json`): one small line at the top of an empty window goes back.
5. Is a figure that is missing, estimated or stale said to be so?
6. Does a class of the page fall on a part that is called the same (`node /tmp/premier-v4/tools/leak.mjs . FILE.vue… | grep -v nowhere`)? Then the page's class gets another name. Does a block stand half empty at 1440 or 1920 (`node tools/screens/room.mjs`, asked as its head says)?
7. Does each test the piece touched ask as much as before? In the tree of the piece `git log -p --first-parent --no-merges --since=3.days -- '*.test.mjs' '*_test.dart'` shows them: new words for words that changed is right, an expectation that lets more through is not. There the page gives way, and the test is put back as it was.

You may mend yourself, at once and in a commit of its own, whatever takes a few minutes. The rest that does not pass you mend as well, page by page, unless it needs a page built from the start: then it goes back in your report. What you changed is seen again before you close it; the pages you closed yourself after a large change are named in the report, so that somebody else looks once more.

What passes gets `"judged": { "by": "judge-KEY", "on": "2026-12-29", "words": "…" }` in its line of `docs/design/coverage/done/CENTER.KEY.json`: what you saw, in words that fit this page alone. `node /tmp/premier-v4/tools/mine.mjs KEY` (run in the tree's root) names every line of the piece that has no judge yet, those counted as `shared` too, and `node /tmp/premier-v4/tools/line.mjs CENTER judge-KEY < WORDS.json` writes them. A line whose maker has not said why it is as it is gets its words from the maker, not from you: name it in the report. No line for what does not pass. No matters of taste, and no page passed because it was a lot of work. Commit (two lines of `/tmp/premier-v4/attribution.txt`, no model named), hand over with `tools/proof.sh` as WAVE.md says, push nothing by hand, no agents of your own, print little. Stop your server at the end.

**A page of the app that grips is drawn once at 1024 as well**: since 17:10 of 31 December `Gripping` lays its two pieces beside each other, both whole, from 680 points of room on (`isBeside: false` where the lower piece holds a third with its foot).

**Of a piece of the app, two searches that take half a minute** (31 December: two functions had been lost by builders and were found by a judge pressing through the pages; these name such things at once). In your tree:
- `python3 /tmp/premier-v4/tools/calls.py`: every call of the server that the app could make in the release before and that nothing names now. It says 0 gone, or something is lost.
- `python3 /tmp/premier-v4/tools/unsaid-phone.py /tmp/premier-v4/wt/before .`: every word the app said before and nowhere now. For each that belongs to your pages you know in what words the same is said now, and where (look, do not suppose), or it goes back on the page: a name of a figure, a reason, a state, a note on how something was counted, a press. What is right to be gone is named in your report with one line why. (Since 17:20 of 31 December it follows keys that a helper puts together out of two texts; before, a third of what it named was said all the same.)
And of the tests: a test that takes the *last* question asked proves nothing where the lead asks the same address (filter the question of the rows from that of the counts); where a lens "of any day" took the place of a filter, the filter within the period is still there.

End with a plain report: last commit; pages passed; pages mended and how; what goes back (page, what is wrong, what would pass); what goes wrong on many pages at once and belongs into a shared part; reasons narrowed; tests with their last line.
