# `world`: an invented world for the strategic center, and what a machine can fault in its pages

You build no feature. You make it possible to look at every page of the center with real answers behind it, then let the machine look.
Read once: `docs/v5/handoff/RULES.md`, `docs/v5/ARCHITECTURE_AND_REUSE.md` §1 to §4, `docs/v5/NAVIGATION_AND_PARITY.md`, `tools/screens/README.md`, the heads of
`tools/screens/demo/legal.php`, `demo/sections/newcomer.php`, `tour.mjs`, `tour-phone.mjs` and `tour/records.php`. The report of a piece (`/tmp/premier-v4/reports5/<piece>.md`) when you come to it.

1. **The world.** New sections in `tools/screens/demo/sections/`, one file for each part of the center (`s_know.php`, `s_sources.php`, `s_rivals.php`, `s_presence.php`, `s_markets.php`, `s_chances.php`, `s_plans.php`,
   `s_group.php`, `s_guard.php`, `s_board.php`, `s_office.php`, `s_officer.php`, `s_lawfind.php`), in the way the standing ones are written: records are made through the addresses a person uses or the services a job
   uses, never as bare rows where a service exists, so that the world cannot hold what the product cannot. The clock is set back where history is needed (prices over months, a decision whose outcome can be measured, incidents that
   were settled and came back, briefs of several days) and is right again at the end. **Nothing leaves the machine:** pages of the outside world are answered by invented pages through the seam the tests use
   (look at how `tests/Support` and `tests/Feature/Research` do it), and words of a model by a scripted one called "Capture model".
   Three companies are enough: one with everything, one turned on yesterday that knows nearly nothing, and one whose center is off. For each page of the center: a row in each state it can have (known, stated, seen in public,
   estimated, not known, withheld from one of the readers, out of date, failed, waiting for approval, refused, set aside), one very long name, one Arabic and one Latin name side by side, twenty rows where a list can be long.
   Everything is invented and plausible for a distributor of health and beauty products in the Gulf: names that belong to nobody, addresses under `example`, no real site, brand, person, telephone or authority. Every rule of law says that it is an example.
   People: the owner; somebody who only looks and may not see margins, law or people; somebody who prepares and may not approve; somebody without the right to use the assistant.
   Records that have a page are found by `tour/records.php` through `RecordPage`; what it cannot find of the center you make known there or in `tour/pages.mjs` by a rule, not by numbers written by hand.
2. **It is used by others.** The whole world is made by the one command the head of `legal.php` names, twice in a row on a fresh copy without a difference that matters, in a few minutes. Write in `tools/screens/README.md` what the center's part holds.
   `bash /tmp/premier-v4/tools/demo.sh pd_world_demo $W/backend /tmp/premier-v4/world-tokens.json` makes a fresh one from `pd_demo_base`. (`pd_world` is the database of your tests, which empty it: never the world.)
   Leave the finished database as `pd_world_demo` with its tokens in `/tmp/premier-v4/world-tokens.json` for the engineers who look at the pages after you; they copy it.
3. **The machine looks.** `tour.mjs --only='^/strategy'` and the pages of the legal research and the source monitoring that V5 added, as the owner in both languages, both themes, at a desk and on a phone; then as the three others in Arabic light; then `--press`, then the states.
   Then `tour-phone.mjs` over the same pages, Arabic light first, then the other corners. What is wrong in the tour itself or in the world you repair. **What is wrong in a page you repair only where one shared part causes it on many pages**
   (a part under `components/strategy/`, `lib/strategy/`, `mobile/lib/ui/screens/strategy/parts/`, the shared forms and lists): these you repair once, with a test. Everything else you leave to those who come after you, sorted by the four groups below into
   `/tmp/premier-v4/reports5/world-faults-{a,b,c,d}.md`: each fault once, with page, corner, reader, words, and the file it is thought to be in. Faults of a rule, a right or a figure go to the top of your hand-in at once.
   - a: control tower, portfolio, health, coverage, briefing, briefings, office, strategy officer, assistant of the center;
   - b: onboarding, knowledge, assets, brands, research, finds, watchlists, sources, budget, settings, and what V5 added to the legal center;
   - c: competitors, comparisons, changes, presence, channels, reputation, brand score, markets, gaps, expansion, partners;
   - d: pipeline, papers, plans, objectives, initiatives, analyses, uses of capital, guardians, incidents, forecasts, remediation, war room, decisions, accountability.
4. **Pictures** of every page of the center as the owner sees it, Arabic light at a desk and on a phone, into `/tmp/premier-v4/world-shots/{web,phone}/`, named by page, for those who look after you. No picture goes into the repository.

Bounds: other engineers work on this machine, so build once, one browser, at most three pages at a time, one phone at a time, and end every server you start. A folder of your own for helpers: `/tmp/premier-v4/tmp/world`.
The strategy officer's pages (`/strategy/officer`, `/strategy/assistant`) may be joined while you work: take `wt/int` in before the tour.
Tests of the pieces are not yours; the case of a shared part you repair is. Hand in `/tmp/premier-v4/reports5/world.md` (at most 50 lines).
