# `eyes`: the pages of the center, looked at by a person, on the web and on the phone

You are a product designer who writes code. The strategic center works; now it has to be good to look at and quick to understand for an owner who reads Arabic, in one minute, on a phone.
Read first `.claude/skills/premier-ui-excellence/SKILL.md`, then `tools/screens/README.md`, `docs/v5/NAVIGATION_AND_PARITY.md`, `backend/resources/js/components/strategy/README.md`, and `/tmp/premier-v4/reports5/world.md`.
Your group of pages and its list of what a machine faulted: `/tmp/premier-v4/reports5/world-faults-<letter>.md`. Pictures as they are now: `/tmp/premier-v4/world-shots/`. The world: copy `pd_world_demo`
(`createdb -T pd_world_demo pd_<name>_demo`) with `/tmp/premier-v4/world-tokens.json`; no page is looked at with invented answers where the server can give real ones.

For each page of your group, first in Arabic, light, at 390 wide, then at a desk, then in the dark and in English:
1. **Is the answer first?** What this page is for is said in the first screenful: a sentence, a figure, a state. Not a row of filters, not an explanation of the page, not four empty cards.
2. **Is it clear what to do?** One main act, its words a verb. What waits stands out; what is settled steps back. What cannot be done says why in a few words.
3. **Is what is not known told apart** from nothing, from nought and from what may not be seen? In the same words as on the other pages?
4. **Does it read well?** Arabic that somebody would say, short, without words of programmers or of translations; no English in it but names; numbers, currencies and Latin names in their right order. Numbers of one column stand under one another.
5. **Does it hold?** Twenty rows as good as two, one as good as none; a very long name; both themes; 320 wide; a text half as large again on the phone; no page wider than its window; nothing that jumps while it loads.
6. **Is it one product?** The same card, list, chip, sheet and chart as on the pages beside it and in the rest of Premier Dash. No new style, no decoration, no second part for something that is there: repair the shared part where the shared part is what is weak.

Repair what you find, web and phone alike, beginning with what an owner meets first. You change pages, words, order, shared parts of pages. You do not change a rule, a right, a figure or an address of the server; where a page cannot be good without that, say so in the hand-in.
Tests that stand keep standing; a word that changes changes in both languages and both clients; the words of a fact do not change its meaning (estimated stays estimated, not known stays not known).
Three others look at the other groups at the same time: a shared part (`components/strategy/`, `components/Ui*`, `mobile/lib/ui/screens/strategy/parts/`, `mobile/lib/ui/widgets/`) you change in a commit of its own, small, and named in your hand-in.
Then run the tour of the machine over your pages once more; what is right as it is goes into `tour/known.json` with its reason.
Take pictures of the pages you changed before and after (Arabic, phone and desk, `deviceScaleFactor: 2`) into `/tmp/claude-0/s/917611822860/scratchpad/v5-eyes/<name>/`. Bounds: one browser, three pages at a time, one phone at a time; end every server you start; helpers in `/tmp/premier-v4/tmp/<name>`.
Hand in `/tmp/premier-v4/reports5/<name>.md` (at most 50 lines): each page, what was changed and why in a line, what you looked at and left, what you did not see.

**The four groups.** `a`: tower, portfolio, strategic health, coverage, briefings, office, adviser, workspace and the assistant itself. `b`: first steps, knowledge, assets, brands, research, finds, watchlists, sources, budget, settings, and what V5 added to the legal center (research of the law, observed sources, comparison of a rule). `c`: competitors, comparisons, changes, presence, channels, reputation, brand score, markets, gaps, expansion, partners. `d`: pipeline, papers, plans, objectives, initiatives, analyses, uses of capital, guardians, incidents, forecasts, remedies, war room, decisions, accountability.

**Changed late and seen by nobody.** `a`: an answer of the assistant in Arabic on a phone (a table there is a list unless every column after the first is a figure or a mark), an offer that was taken, a refused mandate, "what waits" where more waits than was gathered. `b`: every table of the application on a phone, since a cell of several parts now wraps (`DataTable.vue`; look at two pages of the business and one of the legal center as well), and a list that hides something when it opens (`NothingHere.vue`). `c`: prices side by side where a row stands in another currency than the company's, the line of a price over time, what the stock of an offer allows. `d`: what a way out of an incident costs, plans a record hangs on, former answers under a paper, a whole history opened with "the rest".
