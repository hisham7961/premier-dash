# dp0: what all pages share, what is printed, what is sent

**Part 1 of 4, a page on its first day.** Settled: the shared empty state. The rule is in `SYSTEM.md` ("All there is on a page"), the parts in `COMPONENTS.md` (`StateBlock`, `LeadArea nothing`, `list.isFirst`).

How it works: `composables/useFirstWindow.js` measures how much of the window is left for a state: all of it (under it less than 180 px), an opening of up to 360 (more under it, nothing over it, no line), or none. One state in a window has it, the first that asked. `leads` makes one large whatever stands under it, `stays` keeps a line a line. The head's acts come to an empty slot through `actsAt` (`PageHeader` gives `begins` to `InBar`); of acts taken so the last is the black or white one, of a slot's own the first.

Seen in `pd_second` (one company, all empty) and `pd_first`: every address of the law and the strategy, most of the connected companies and the overview; the offices up to `/workforce/employees`.

**Left, with only the shared part and no thought of their own** (what is seen there now):
- `/enterprise/{questions,excellence/processes,integrations/files,messages,commerce,excellence}`: three or four "none" under each other, or leads of nought.
- `/strategy/{accountability,analyses,briefing,briefings,exclusions,finds,office,research,workspace}`: two empty panels side by side, a lead of nought, or one short piece over an empty window.
- `/workforce/{academy/exercises,assistant,costs,costs/load,day,quality,organisation,governance,emergency,health,my-work,settings}` and everything after `/workforce/employees` in the alphabet was not looked at with the new part. The house itself (`/workforce`) has the outline of its rooms under "nobody works here yet"; the building with its rooms lit is not drawn there.
- `/legal/{products,technology,controls,officer,guardrails,industries/coverage,cross-border/entities,onboarding}` are fuller than half and were left; `/legal/{governance,industries,discovery}` were seen and stand.
- The phone (app) has its own `widgets/states.dart`: untouched.

How to look: `XDB=pd_second bash /tmp/premier-v4/tools/dev.sh dp0 8521`, `snap.mjs --tokens=…/tokens-first.json`. The server of the source runs out of memory after some 120 pages (white or black pictures then): begin it again between two halves of `addresses.txt`. A picture taken "full" grows the window; `MOST` in the composable keeps the state from growing with it.

Parts 2 to 4 (shared parts in detail, paper, letters): not begun.

**Proof.** 52731895944: fifteen pages of the law (risks, cases, rules, jurisdictions, calendar; taxLedger, taxAlternatives, taxWorkings, taxStanding, treaties; overview, audit, presence, product-recalls, outside). Its words are not worked through yet.
