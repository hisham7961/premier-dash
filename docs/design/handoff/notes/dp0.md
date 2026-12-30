# dp0: what all pages share, what is printed, what is sent

**Part 1 of 4, a page on its first day.** Settled: the shared empty state. The rule is in `SYSTEM.md` ("All there is on a page"), the parts in `COMPONENTS.md` (`StateBlock`, `LeadArea nothing`, `list.isFirst`).

How it works: `composables/useFirstWindow.js` measures how much of the window is left for a state: all of it (under it less than 180 px), an opening of up to 360 (more under it, nothing over it, no line), or none. One state in a window has it, the first that asked. `leads` makes one large whatever stands under it, `stays` keeps a line a line. The head's acts come to an empty slot through `actsAt` (`PageHeader` gives `begins` to `InBar`); of acts taken so the last is the black or white one, of a slot's own the first.

Seen in `pd_second` (one company, all empty) and `pd_first`: every address of the law and the strategy, most of the connected companies and the overview; the offices up to `/workforce/employees`.

**Settled since, page by page** (seen in `pd_second`, Arabic and dark at 1440, a part of them in light, English and at 390): `/strategy/{finds,exclusions,research,office,briefing,briefings,accountability,analyses,expansion,workspace}`; `/workforce/{costs,costs/load,day,quality,academy/exercises,performance/advice,people,my-work,messages,rooms/arrange,rooms/versions,assistant,organisation,schedules,health,governance}`. `NothingYet leads` opens a page over what stands under it; `useStrategyList` and `useWorkforceList` give `isFirst`.

**Seen and standing by the shared part alone**: `/strategy/competitors`, `/workforce/{preferences,my-look,lessons,memory,public-knowledge,meetings,models,performance,projects,work,results,office,quality/reviews,studio/templates}`.

**Part 3 of 6, settled:** `/enterprise/{questions,excellence/processes,integrations/files,commerce,excellence}` and `/enterprise` with one matter; `/admin/{companies,files,reconciliation,thresholds}`, `/subscriptions`. In a view of the connected companies `composed()` takes figures that are all nought out of the lead (`areNought`, block `noughts`, `blocks/NoughtsBlock.vue`): rows lead and the noughts are one line under them; without rows the page says it once (`opening.isNought`). `SplitView` with one matter has no list. `Gripping fills` gives a pair that is alone the window up to 620.

**Seen again and standing by the shared part:** `/strategy/competitors`, `/admin/audit`, `/workforce` and `/workforce/{office,quality/reviews,my-look,preferences,lessons,public-knowledge,meetings,models,studio/templates}`.

**Part 4 of 7, settled on their first day** (seen in `pd_second`): `/workforce/{work,projects,results,memory,performance,emergency,tower,studio}`. No choice, search or count stands over a sentence that is all there is; `PerformancePage` works `isFirst` out itself (its answer is no list), `KeptPart` asks the counts too, for what waits is no first day. `PutToRest` names once what there is none of. `/workforce/quality/rules`: that nobody changed them is a line. A state on a phone leads from 220 px on (`LEAST_SMALL`), and one that opens a page never shrinks under its least height. Not seen again in the full house: `emergency`, `quality/rules`.

**Part 5 of 8, settled on their first day and thought anew in the full house as well** (nobody had begun `dw2`; their words stand in `done/workforce.dp0.json`): `/workforce/settings` (the offices as doors on a corridor, `gov/OfficeDoors` with `marks/DoorMark`; the switch of the center beside it, lime while off), `/workforce/trail` (`gov/TrailScore` over `gov/TrailDays`; six entries or fewer stand large, without search and pager), `/workforce/quality/rules` (`quality/WhoLooks`, `quality/ChecksByWeight`). `/workforce/rooms` with nobody in it: the free desks and the way to the first employee stand on the block of the version, and no empty panel for seats or room sets. `/workforce/{skills,skills/review,studio/new}` stand by what they hold (seen; with nothing to review too). `/what-if`: the bench is full on a first day; what stood over it while the questions of the business are fetched is under it in `dg0`, whose page it is.

**Left:**
- `/workforce`: the building with its rooms lit in the place of the outline. The house of such an office exists already (`/workforce/rooms` draws its three rooms): `OfficePage.vue` has `isEmpty` for `figures.length === 0` and could show the stage with the sentence beside it.
- The words of the register for the pages above are not written: their lines belong to the pieces of the centres (`dw0`, `dw1`, `dw2`).

How to look: `XDB=pd_second bash /tmp/premier-v4/tools/dev.sh dp0 8521`, `snap.mjs --tokens=…/tokens-first.json`. The server of the source runs out of memory after some 120 pages (white or black pictures then): begin it again between two halves of `addresses.txt`. A picture taken "full" grows the window; `MOST` in the composable keeps the state from growing with it.

Parts 2 to 4 (shared parts in detail, paper, letters): not begun.

**Proof.** Part 5: 52744486739 (workforce settings, trail, quality.rules, rooms), not worked through. Part 4: 52739701302, not worked through. 52731895944: fifteen pages of the law (risks, cases, rules, jurisdictions, calendar; taxLedger, taxAlternatives, taxWorkings, taxStanding, treaties; overview, audit, presence, product-recalls, outside). Its words are not worked through yet.

52735667352: twenty-six pages of the strategy and the offices settled above (strategy: finds, exclusions, research, office, expansion, briefing, briefings, accountability, analyses, workspace; workforce: costs, costs.load, day, quality, exercises, performance.advice, people, mine, messages, assistant, rooms.arrange, rooms.versions, organisation, schedules, health, governance). Its words are not worked through yet.

Part 3: 52737841216 (enterprise questions, processes, files; its part `admin` names no centre and holds nothing) and the proof asked for after it (enterprise, commerce, excellence; settings: companies, files, reconciliation, thresholds; dashboard: subscriptions), number in the hand-in. Not worked through.
