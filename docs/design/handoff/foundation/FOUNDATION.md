> **Read `/tmp/premier-v4/tmp/design/foundation/FUSION.md` first: the owner has settled the look since. Where the two differ, FUSION.md holds.**

# The foundation of the new look: "The living current" (المجرى الحي)

The owner said on 28 December 2026 that the look had not become more beautiful, asked that the sources they gave be read again and the beauty be widened, and allowed the first recommendation again. Four art directors then drew the same four real pages. This look was recommended to the owner, with pictures. You make it the language of the WHOLE product, so that afterwards some 200 pages of the web and 455 screens of the phone can be redesigned in it, each to a high standard, by engineers who only read your parts and your rules.

**Look first, with the Read tool, before anything else:**
- `/tmp/premier-v4/tmp/design/looks/dx4/final/` (home, finance, strategy, customers, phone; light and dark) and `/tmp/premier-v4/tmp/design/looks/dx4/LOOK.md`. That is the language. Its code is in your tree already.
- The owner's seven pictures: `/tmp/claude-0/s/931990753499/scratchpad/refs/line6203-1.jpeg` … `-7.jpeg`. That is the level. They belong to others: take manners, never a layout, and never copy them into the repository.
- One picture each of the other three looks, for ideas to graft: `looks/dx1/final/strategy.ar-dark-1440.png` (things that need attention as bodies round a gauge; ages as towers of cells), `looks/dx2/final/strategy.ar-light-1440.png` and `finance.ar-dark-1440.png` (a matrix of coloured capsules; two pieces that grip into each other), `looks/dx3/final/strategy.ar-light-1440.png` (a way with stations; a rose with its legend as bars; dots by day and weight).

**What still has to become better than those pictures** (seen by the lead):
1. Names are cut off in the rail ("مركز الشؤون القانونية…"), in the search ("ابحث في الصفحا…") and in ages ("أكثر من 90 يو…"). Nothing that is written by us is ever cut off at 1440: give it room, a second line or a shorter word.
2. All four pages have one composition: dark lead, one ember card beside it, a row of tiles. A product of 200 pages needs at least six compositions, and each center a rhythm and two hues of its own, inside one identity.
3. Lime appears twice or three times in a window (rail, drawing, column). It means "chosen" and "what is left"; everything else has to find another way.
4. The great drawings carry a page only where there is a question for them. Registers, records, forms, settings and papers have to be just as beautiful without one: light, depth, type, colour of the center, density.
5. Small things: labels that touch each other, a head of the page that is crowded, a figure without its name, a ring whose parts have no figures.

**What holds for every look** (never negotiable)
- No calculation, definition, permission, company wall, Odoo behaviour, address or answer of the server, function or word of meaning is changed or lost. No figure that the server did not send. What is unknown is said.
- Solid happened; hatched is plan, forecast, not whole or not known. ▲ ▼ with a sign beside every better or worse. Never colour alone.
- Arabic first, right to left, and English; light and dark; keyboard; `prefers-reduced-motion`; text 4.5:1, marks 3:1. A figure runs from its former value to the new one, never up from nought. Nothing runs for ever.
- No emoji, no neon, no map, no picture that is somebody else's, no library beside what `package.json` and `pubspec.yaml` have, nothing from another server at run time.
- `design/tokens.json` is the one source; `node design/build.mjs` writes the CSS and the Dart. No page writes a size, a space, a corner, a time or a colour itself.
- The tests of the product stay green. A test that holds the old look is changed to hold the new rule, never dropped or weakened.
- The repository is public: invented data only. No fault is named in a commit message or document: say what holds now. No model is named anywhere but in the closing lines of a commit.
- Struck out before and allowed again now, where they serve a page: the drawing of a flow, a statement ruled like a ledger, a heading that says the finding. Never forced on a page.

**How you work**
- Your tree is `/tmp/premier-v4/wt/KEY` on branch `wt/KEY` with database `pd_KEY`; work in no other. Commit often; every message ends with the lines of `/tmp/premier-v4/attribution.txt`. Push nothing, join nothing: the lead joins.
- Others work beside you, each on their own files (below). What you need changed in another's file you write into `/tmp/premier-v4/tmp/design/foundation/asks/OWNERKEY.md` (one line, with why) and work round it for now; look into your own file there before you end. New tokens are added by da1 only, except the tokens named in your brief.
- Build: `cd backend && npm run build` (20 to 60 s). Serve: `bash /tmp/premier-v4/tools/xserve.sh KEY PORT` (your port is in your brief). Pictures: `node /tmp/premier-v4/tools/snap.mjs --port=PORT --out=DIR --as=owner --tokens=/tmp/premier-v4/tmp/design/tokens.json --wait=2500 --filters='{"range":"this_year"}' "home|/|ar-light-1440" "home|/|ar-dark-1440|full"` (`--scale=2` for finals, widths 390, 834 and 1440, `en` beside `ar`). Open every picture and judge it beside the seven. Rework until you would show it.
- The machine has 4 processors for seven people. Heavy things go through `bash /tmp/premier-v4/tools/loud.sh CMD…`, one at a time, and nothing longer than two minutes in the foreground. Web tests: only the files you touch while you work (`node --test path`), at the end every file under the folders you changed. Never the whole suite, never a sleep longer than a minute. Print little. No agents of your own.
- Time: about two hours. After forty minutes the first whole pictures lie in `/tmp/premier-v4/tmp/design/foundation/KEY/`, and at the end the final ones in `/tmp/premier-v4/tmp/design/foundation/KEY/final/`. The lead may leave a word in `/tmp/premier-v4/tmp/design/foundation/KEY/note.txt`: look for it before every round.

**Who holds which files**

| Key | Holds |
|---|---|
| da1 | `design/`, `resources/css/`, `App.vue`, `SideNav`, `TopBar`, `SearchBox`, `PageBody`, `components/frame`, `components/motion`, `components/layout` (Tile, TileGrid, TileGround, LeadArea, NeedsYou), `lib/motion*`, `docs/design/SYSTEM.md`, `COMPONENTS.md` |
| da2 | `components/charts`, `components/current`, `docs/design/CHARTS.md` |
| da3 | `DataTable`, `components/layout/Register`, `RecordHead` and what belongs to lists and records, filter bars; the pages named in its brief |
| da4 | `components/ui`, buttons, fields, forms, dialogs, sheets, menus, notices, states; entrance and settings pages |
| da5 | the virtual office: `components/workforce/office`, `components/workforce/arrange`, `OfficeBar`, `OfficeSheet`, `pages/workforce/office`, `pages/workforce/arrange`, `resources/css/office.css` |
| ma1 | `mobile/` |
