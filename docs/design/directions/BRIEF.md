# Three directions for one product

The owner chooses one of three before anything is spread (`../OWNER_DIRECTIVE.md`, section 11). Each is a working prototype of the same four pages with the same invented books, so that only the design differs. They are studies in plain HTML, CSS and JavaScript; the product stays Vue and Flutter, and nothing here is copied into it.

## What each one holds

`<letter>/web.html` and `<letter>/phone.html`, with `style.css`, `app.js` and whatever parts it needs beside them. Both load `../shared/fonts.css`, `../shared/data.js`, `../shared/icons.js`, `../shared/kit.js` and, for charts, `../vendor/echarts.min.js` (or their own SVG where that draws better). No other library, nothing from another server, no inline event attributes. `window.PD` has the figures, `window.kit` the language, theme, figures as text, icons and rolling figures: read both files first. No figure is made up beside them.

| | `home` command view | `finance` analysis | `customers` register and record | `agents` AI workforce |
|---|---|---|---|---|
| Question | Does anything need me, and how is the group? | Where did the money come from, and where did it go? | Who owes, who is late, who is one customer? | What do they do, what waits for me? |
| Must be there | one lead figure with its course; what needs you, worst first, with its act; the four companies beside each other; cash; the agents in a line | the steps from revenue to net profit; cash in and out by day with the balance; plan beside actual; period and company change everything; the forecast of 13 weeks as a range | table with search, state filter, sort, aging of each; a row opens the record (course of 12 months, aging, invoices, trail) without leaving the list; an empty result | state, work now, done of given, quality against its goal; the drawing of who hands work to whom; the approval with its evidence; the course of the day |

Interactions, all real: period and company switch; a point or bar opens the records under it; approve or refuse in a dialog (sheet on the phone) that says what will happen, then a confirmation with undo; notices panel; refresh that shows skeletons in the shape of the content, then the time; the source of Dana that fails, with its retry; search by Ctrl K that finds pages, companies and customers. On the phone also: swipe on an approval, a finger along a chart, sheets with stops, the company switched with one hand, a tab bar that moves, `kit.buzz()` on confirming.

## What holds for all three

- Arabic is the first language, and is looked at first. Logical properties only. The label and its figure share an edge; money lines up on its decimal point in both languages; a chart is never mirrored, a flow along the reading direction is.
- A figure that is not known says so (`null`, `missing`, `partial`, `lacking`); a forecast looks different from an actual without its colour; nothing invented looks real (`PD.demo` stands once, small).
- The faults of `../AUDIT.md` do not come back. First large figure above 420px on the web and 480px on the phone; one column of navigation at most; no tab bar over one row; at most 6 boxes in the first screen; at most 9 sizes of type, none under 12px; no tinted round icon beside each figure; no emoji; no grid of equal cards; the usual state is quiet.
- Text 4.5:1 and marks 3:1 against their ground in both themes. State is a word and a shape as well as a colour. Keyboard: everything reachable, focus visible, Escape closes and gives the focus back. A table for a screen reader beside each chart. Touch targets 44px on the phone.
- Movement says what became what. Figures go from the old value to the new one (`kit.roll`), never up from zero. Only `transform` and `opacity` run on every frame. All of it stops under reduced motion. 60 frames a second on the measure.
- Each page of a direction has its own composition. The four pages do not share one skeleton.

## Look and measure

`bash vendor.sh` once; `node shoot.mjs a OUTFOLDER` for pictures; `node shoot.mjs a --measure` for the numbers above.
