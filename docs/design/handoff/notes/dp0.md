# dp0: what all pages share, what is printed, what is sent

**Part 1 of 4, a page on its first day.** Settled: the shared empty state. The rule is in `SYSTEM.md` ("All there is on a page"), the parts in `COMPONENTS.md` (`StateBlock`, `LeadArea nothing`, `list.isFirst`).

How it works: `composables/useFirstWindow.js` measures how much of the window is left for a state: all of it (under it less than 180 px), an opening of up to 360 (more under it, nothing over it, no line), or none. One state in a window has it, the first that asked. `leads` makes one large whatever stands under it, `stays` keeps a line a line. The head's acts come to an empty slot through `actsAt` (`PageHeader` gives `begins` to `InBar`); of acts taken so the last is the black or white one, of a slot's own the first.

Seen in `pd_second` (one company, all empty) and `pd_first`: every address of the law and the strategy, most of the connected companies and the overview; the offices up to `/workforce/employees`.

**Settled since, page by page** (seen in `pd_second`, Arabic and dark at 1440, a part of them in light, English and at 390): `/strategy/{finds,exclusions,research,office,briefing,briefings,accountability,analyses,expansion,workspace}`; `/workforce/{costs,costs/load,day,quality,academy/exercises,performance/advice,people,my-work,messages,rooms/arrange,rooms/versions,assistant,organisation,schedules,health,governance}`. `NothingYet leads` opens a page over what stands under it; `useStrategyList` and `useWorkforceList` give `isFirst`.

**Seen and standing by the shared part alone**: `/strategy/competitors`, `/workforce/{preferences,my-look,lessons,memory,public-knowledge,meetings,models,performance,projects,work,results,office,quality/reviews,studio/templates}`.

**Part 3 of 6, settled:** `/enterprise/{questions,excellence/processes,integrations/files,commerce,excellence}` and `/enterprise` with one matter; `/admin/{companies,files,reconciliation,thresholds}`, `/subscriptions`. In a view of the connected companies `composed()` takes figures that are all nought out of the lead (`areNought`, block `noughts`, `blocks/NoughtsBlock.vue`): rows lead and the noughts are one line under them; without rows the page says it once (`opening.isNought`). `SplitView` with one matter has no list. `Gripping fills` gives a pair that is alone the window up to 620.

**Seen again and standing by the shared part:** `/strategy/competitors`, `/admin/audit`, `/workforce` and `/workforce/{office,quality/reviews,my-look,preferences,lessons,public-knowledge,meetings,models,studio/templates}`.

**Left:**
- `/workforce/tower`: a coral block with one line and an open count of 0 in the lead; one sentence first, the clock that never ran beside it. `/workforce/studio`: four noughts on a way of steps and an orchid block with a name alone; the way as an outline with its first step, `NothingYet leads`.
- `/workforce/{settings,trail}`: half the window free, short lists that are true; settings could be a pair (`fills`). `/workforce/{emergency,quality/rules}`: emergency repeats "none" for section, employee and task where nobody works: one line for the three.
- `/workforce/{projects,performance,work,memory,results}`: filters, "0" on the parts or a "nothing waits for you" stand over the large sentence; `isFirst` leaves them out.
- `/workforce/performance` offers no act: the first employee.
- `/workforce` (the building with its rooms lit is still the outline of `FirstShape`), `/workforce/{rooms,skills,skills/review,studio/new}`: full of matter, not changed. `/what-if` is with `dg0`.
- The words of the register for the pages above are not written: their lines belong to the pieces of the centres.

How to look: `XDB=pd_second bash /tmp/premier-v4/tools/dev.sh dp0 8521`, `snap.mjs --tokens=…/tokens-first.json`. The server of the source runs out of memory after some 120 pages (white or black pictures then): begin it again between two halves of `addresses.txt`. A picture taken "full" grows the window; `MOST` in the composable keeps the state from growing with it.

Parts 2 to 4 (shared parts in detail, paper, letters): not begun.

**Proof.** 52731895944: fifteen pages of the law (risks, cases, rules, jurisdictions, calendar; taxLedger, taxAlternatives, taxWorkings, taxStanding, treaties; overview, audit, presence, product-recalls, outside). Its words are not worked through yet.

52735667352: twenty-six pages of the strategy and the offices settled above (strategy: finds, exclusions, research, office, expansion, briefing, briefings, accountability, analyses, workspace; workforce: costs, costs.load, day, quality, exercises, performance.advice, people, mine, messages, assistant, rooms.arrange, rooms.versions, organisation, schedules, health, governance). Its words are not worked through yet.

Part 3: 52737841216 (enterprise questions, processes, files; its part `admin` names no centre and holds nothing) and the proof asked for after it (enterprise, commerce, excellence; settings: companies, files, reconciliation, thresholds; dashboard: subscriptions), number in the hand-in. Not worked through.
