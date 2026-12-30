# dp0: what all pages share, what is printed, what is sent

**Part 1 of 4, a page on its first day.** Settled: the shared empty state. The rule is in `SYSTEM.md` ("All there is on a page"), the parts in `COMPONENTS.md` (`StateBlock`, `LeadArea nothing`, `list.isFirst`).

How it works: `composables/useFirstWindow.js` measures how much of the window is left for a state: all of it (under it less than 180 px), an opening of up to 360 (more under it, nothing over it, no line), or none. One state in a window has it, the first that asked. `leads` makes one large whatever stands under it, `stays` keeps a line a line. The head's acts come to an empty slot through `actsAt` (`PageHeader` gives `begins` to `InBar`); of acts taken so the last is the black or white one, of a slot's own the first.

Seen in `pd_second` (one company, all empty) and `pd_first`: every address of the law and the strategy, most of the connected companies and the overview; the offices up to `/workforce/employees`.

**Settled since, page by page** (seen in `pd_second`, Arabic and dark at 1440, a part of them in light, English and at 390): `/strategy/{finds,exclusions,research,office,briefing,briefings,accountability,analyses,expansion,workspace}`; `/workforce/{costs,costs/load,day,quality,academy/exercises,performance/advice,people,my-work,messages,rooms/arrange,rooms/versions,assistant,organisation,schedules,health,governance}`. `NothingYet leads` opens a page over what stands under it; `useStrategyList` and `useWorkforceList` give `isFirst`.

**Seen and standing by the shared part alone**: `/strategy/competitors`, `/workforce/{preferences,my-look,lessons,memory,public-knowledge,meetings,models,performance,projects,work,results,office,quality/reviews,studio/templates}`.

**Left:**
- `/enterprise/excellence/processes`: three parts each with its own "none" under a chooser; the act that proposes what is agreed on begins it (`ProcessesPage.vue`: `its.stands`, `its.waits`, `targets`, `thoughts` all empty).
- `/enterprise/{commerce,excellence}` and `/enterprise` with a single matter are drawn by `components/enterprise/ViewPage.vue` from the blocks of the server: a lead of nought (0.000 not invoiced; 0 found and nine noughts under it) stands over the two rows that matter. `composed()` chooses what leads; where every figure of the opening is nought the first table with rows should.
- `/enterprise/questions`: not seen, its picture came out empty. `/enterprise/integrations/files` stands, but "known tables: none" under it is a line too many.
- `/admin/{companies,files,reconciliation,thresholds}`, `/subscriptions`, `/what-if`: a pair leads and half the window is free under it. A pair alone on its page should grow: a property of `Gripping` that gives it a least height of the window up to about 620, and the drawings in it with it.
- `/workforce` (the building with its rooms lit is not drawn), `/workforce/{emergency,settings,trail,quality/rules,rooms,skills,skills/review,studio,studio/new,tower}`, `/admin/audit`: seen, not changed.
- The words of the register for the pages above are not written: their lines belong to the pieces of the centres, `mine.mjs dp0` still names the shared parts.

How to look: `XDB=pd_second bash /tmp/premier-v4/tools/dev.sh dp0 8521`, `snap.mjs --tokens=…/tokens-first.json`. The server of the source runs out of memory after some 120 pages (white or black pictures then): begin it again between two halves of `addresses.txt`. A picture taken "full" grows the window; `MOST` in the composable keeps the state from growing with it.

Parts 2 to 4 (shared parts in detail, paper, letters): not begun.

**Proof.** 52731895944: fifteen pages of the law (risks, cases, rules, jurisdictions, calendar; taxLedger, taxAlternatives, taxWorkings, taxStanding, treaties; overview, audit, presence, product-recalls, outside). Its words are not worked through yet.

52735667352: twenty-six pages of the strategy and the offices settled above (strategy: finds, exclusions, research, office, expansion, briefing, briefings, accountability, analyses, workspace; workforce: costs, costs.load, day, quality, exercises, performance.advice, people, mine, messages, assistant, rooms.arrange, rooms.versions, organisation, schedules, health, governance). Its words are not worked through yet.
