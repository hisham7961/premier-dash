# The AI workforce

The centre is read as one thing: **the fleet and what waits**. Whoever opens a page of it asks one of three questions:
who is at work and at what, what waits for me, and was it done well. An employee has a face, a state as word and shape,
work now, what is done of what was given as dots, and quality on a gauge against its goal.

What follows is how each kind of page is built. The parts are in `backend/resources/js/components/workforce/`; what they
take is in the `README.md` there.

## The six kinds of page

| Kind | Opens with | Then | Built of | Example |
|---|---|---|---|---|
| **The moment** (tower, day, health) | One light figure with its faces or its sentence, and beside it on the signal the first thing that waits | What is wrong, what is finished, what comes: a panel each, side by side | `layout/LeadArea`, `ops/WorkWay`, `layout/NeedsYou`, `ops/CountLinks` | `ops/ThisTower.vue` |
| **What waits for the reader** (approvals, my work, reviews) | The first matter on the signal, with its act | The next five, then what others wait for behind its filters | `NeedsYou`, or `LineRows` whose first row is `prime` | `pages/…/gov/ApprovalsPage.vue`, `people/MyWorkPage.vue` |
| **A list of records** (employees, results, meetings, messages) | How many there are, as the server counted them (`meta.total`) | Tabs, search and filters in one line; the rows; the pager only where there is more than one page | `layout/Register` with `#bar`, the rows, `#foot` | `work/ResultsPage.vue`; with a table `people/EmployeesPage.vue` |
| **One record** (an employee, a piece of work, a result, a request, a meeting) | A tile with the face, the state as the largest word, why, since when, and what its reader can do | What it holds, in the wide column; what it rests on, what it cost and who has to do with it, in the narrow one | `shared/LeadTile`, `WorkforceRegion` | `work/OrderPage.vue`, `work/ResultPage.vue` |
| **A form that is a page** (asking the chief of staff, a new employee) | The first field, in the size of a sentence, with examples that can be taken | What can be asked for, by matter | a tile with `ui/UiTextArea`, then `plan/WaysPart` | `chief/AskPage.vue` |
| **A picture** (the office, the rooms, one's own look) | The house, as wide as the page: the model under the sky of its hour, or the plan with its floors laid above one another | What tells of it lies over it on glass; whoever needs somebody has the one block of lime, which grips into its corner | `components/office/*` and `office/standing.js` on the palette `--hq-…` of `css/office.css` | `office/OfficePage.vue` |

## What each thing looks like

| Thing | How it stands | Part |
|---|---|---|
| **An employee** | Down the edge of a list run the faces, beside them the names. Alone at 72 or 96 in its tile; a colleague without a picture has initials in a circle | `WhoFace`, `WhoLine`, `OneLine :who` |
| **The work on its way** | A station for each state, a disc a piece of work, beneath it the faces of those that stand there; what waits for a person is amber, what is in review sky, what is stuck coral | `ops/WorkWay` |
| **A state** | Icon and word. What is usual in the list has no colour and is not said: an active employee, a request that waits among requests that wait | `StateMark` |
| **A piece of work** | Title, who has it and when it is due under it; at the end the dots of its steps and its state | `OrderRow`; for work of every centre `work/WorkRow` |
| **Done of given** | Dots up to twelve, words above that. Never a percentage | `StepsDone` |
| **Quality** | A gauge against its goal where a share is known, else dots: so many of so many. Nothing where nothing was counted | `HowGood` |
| **A result** | Its title, its first line, the kind and the day; `draft` is said, `final` is quiet | `work/ResultRow`; the answer itself in `work/ResultAnswer`, where how much a finding matters is said once over all that matter as much |
| **A question that waits** | On the signal where it is the reader's and it is the first. In a list the first row is `prime` and takes the one act | `NeedsYou`, `LeadTile asks`, `MineRow prime` |
| **A request for approval** | What is asked, for whom, how much hangs on it, until when | `ApprovalRow`; alone `LeadTile asks` |
| **A cost against its budget** | The amount light and large, a thin line of used of allowed, and what is left in words. What nothing is counted against is said and has no line | `CostOf`, `LimitLine`, `cost/BudgetCard` |
| **A trial** | A record: how it went as the largest word, how many of the questions held as dots, then the questions, those that did not hold first | `LeadTile`, `StepsDone`, `CheckRows` |
| **A rule** | A sentence under the name of what it is about. Rules with the same columns are a table alone in its panel | `WorkforceRegion framed` with `DataTable`, else `LineRows` |
| **A time** | Meetings and schedules run by their day down the edge, the number light, the month under it | the `mark` of `OneLine`, as in `talk/MeetingRow` |
| **What changes** | What it was struck through, what it becomes under it, without a box | `MoveChanges` |
| **A choice of a few that say something** | Tiles in a row; the chosen one is bone | `memory/LayerStrip` |
| **Who stands under whom** | Faces and names, one hairline down from each to those that stand under them, all of one weight | `people/OrgNode` |

## Rules a page can be measured by

1. **One thing on the signal.** What waits for the reader takes it. The act of the page is then `secondary`. A page where nothing waits gives the signal to its one act.
2. **A region is a panel, and there is no panel in a panel.** `WorkforceRegion` is the panel. `framed` is for one table alone, that runs to the edges. `plain` is for tiles beside each other. `quiet` keeps the heading for whoever listens, where the tab or the page has the same name.
3. **No line between two rows.** Rows are `LineRows` and `OneLine`; the room between them holds them apart. In a table one hairline lies under the head.
4. **A heading is a name.** It carries no count and no finding. The count stands across from it, light, in `#actions`.
5. **What is empty is short.** Three regions with nothing in them are one region that names the three, each with its sentence, as the minutes of a meeting have it.
6. **A way elsewhere is a link.** `WayTo` looks like a button and is a link, and is not there for a reader who cannot open it. `OpenableLink` is the quiet one. A `UiButton` does something here.
7. **What a page asks for besides is allowed to be closed.** The state now and the quality of an employee come from `/now` and `/performance`; without the right to them the column is not there and nothing is said.
8. **At 375 a row is the name, what differs, and its end below.** `OneLine` does that by the width of its panel, not of the window. No page writes a query for its rows. Filters stand in the body of a panel and not beside its heading.
9. **Space:** `--space-4` between panels, `--space-5` inside one, `LeadArea` and `LeadTile` have their own.

## The front rooms

| Page | It answers | What leads | What moved where |
|---|---|---|---|
| `/workforce`, `/workforce/office` | Who is at which desk, and does anybody need me | The house in its own light, with its name and how many work now over the sky | At one side the floors, each with everybody of it as a row of signs, and beneath them in lime whoever needs somebody; whoever is chosen stands there in their place. At the foot how everybody stands, at the other edge the tools. The house keeps to the part that is free (`rims`), sky and street go on beneath the glass. What waits for the reader stands right under how somebody stands, in lime and before every other act; what pauses or stops them stands last. Over all houses the page says so, and no number of one house stands as the sum. On a phone one lime row says how many need somebody, office and scope share a row. **The management view** is led by everybody stood up by how they stand, a pile of faces on a foot of its colour for each standing, which narrows the list under it when pressed; whoever needs somebody stands beside it on lime, on a phone before it, where the list is a card for each person. How many work now is said once: the plate of a floor in the picture has its name alone |
| `/workforce/rooms`, `/arrange`, `/versions` | How does the house stand, and how should it | The house with all its floors in one window; in the workshop the table one works at, tools on glass over it, the things on their shelf beside it | Which version it is in sky; a draft that waits in lime, with the way on. Two versions are compared on the floor where something changed: the rooms that differ have an outline and a word in both plans, and a line leads to its room. In a window below 1000 pixels the tools stand above the picture and not on it |
| `/workforce/tower` | Does the work move, and what waits for me | How much work is open, along the stations of its way with whoever stands there; on the lime what waits for the reader, on coral what is wrong | What was finished today is the last station; the next times run along their days; what the stations say is not said again. All my offices: a piece each with the same way drawn small |
| `/workforce/tower/:count` | Which are they, and with whom do they lie | The number that was pressed, and beside it a face for everybody who holds some, with a disc for each; pressed, the list shows theirs alone. Employees stand by department | What every row says (its state, why) is said once under the list; a row says since when it stands there |
| `/workforce/organisation` | Who stands under whom, and where is somebody missing | Whoever stands at the top, large, with the teams under them side by side; the places nobody has grip into it on lime, each with the act that fills it | What is missing is said once over those it is missing for. The departments run beside the tree as records |
| `/workforce/employees` | Whom do we have, what are they at, how good is it | Everybody who has a desk in one picture of the team, together with those who are at the same thing now; whose work did not hold in everything grips into it on amber | Then all of them as a table. What most rows say stands once under it |
| `/workforce/employees/:id` | Who is it, what is it at, can it be relied on | Its portrait, large, with how it stands in one word, what it has in hand, and a line for each measure its work was held against; the three it works with grip into it on orchid | What may be done to it stands under them. The rest by tabs: what it does now and what it made side by side, its limits as figures |
| `/workforce/people`, `/workforce/people/:id` | Which colleagues belong here, and what goes through the hands of one | The colleagues side by side, large, with how they stand in their own words on orchid; for one, what they have to do, to review and to answer for, a disc a piece of work, with whom they work with on orchid, or as wide as the page where they are more than eight | Former ones are behind one press; where all colleagues stand alike it is one line under them. What one may approve stands apart from what they may not |
| `/workforce/my-work` | What do I do first | What is asked of me, a row for each kind with the faces of whoever waits; the first of it by itself on lime, with its act | The others under it, office by office. What each of them says is said once |
| `/workforce/day` | How did the day go, and what is still to come | How much was finished with the sentence of the day, and the open work by the day it is due; what the day after brings grips into it, hour by hour, on sky | What is open stands by its state, that first which waits for a person; what goes on by itself is folded. What was finished is a teal block, and not there where nothing was |
| `/workforce/approvals`, `/:id` | What do I decide | The first request on the signal; for one, what it is and where it stands | Decided ones are behind the filters; `waits for a decision` is not said on every row |
| `/workforce/work`, `/:id` | Where does the work stand | All of it on four lanes, a disc a piece, and what waits for the reader gripping into them on lime; for one, its state as a word over its steps as beads, beside what was asked and what came of it | What is held up is read first; how most of a part stand is said once under it. The question a piece of work waits on is answered on the lime beside its state |
| `/workforce/results`, `/:id` | What came out, and may I rely on it | How many, then the results under the number of their day; for one, whether it is a draft or final and the way to its review | The day and the usual state are said once. How much a finding matters is said once for all of its weight |
| `/workforce/messages`, `/:id` | What was written to me | How many in this box | Box, search and choice share one line |
| `/workforce/meetings`, `/:id` | What is on, and what came of it | How many are on or coming, by their day; for one, state and aim | What nothing was written on is one region that names it |
| `/workforce/ask` | What do I want to know or have done | The words of the request, large on ink, with Show the plan; four ways that need nothing said besides on sky | The plan answers in their place on lime; all ways are folded by matter. The matters are in `lib/workforce/ways.js` |

## The academy, the studio and the skills

| Page | What it answers | What leads | What moved where |
|---|---|---|---|
| `/workforce/academy` | Who has shown what they are there for | Everybody as a tower, a storey for each skill, solid once it was passed for | The sentence of each row is the tower; what nobody has tested yet stands beside it |
| `/workforce/academy/employees/:id` | What has this colleague shown, and what is next | The skills that hold and those still open, by name | Earlier tests are the path under it |
| `/workforce/academy/trials/:id` | Did they pass, and where not | The arc of the test with its goal, a mark for each task | A task that was not right is open first, what was expected beside what came |
| `/workforce/academy/materials`, `/:id` | What do they learn from, and what waits for a yes | The list with the paper beside it, its next step on the signal | What is known of a paper stands with the step it belongs to |
| `/workforce/academy/exercises` | What are they asked before they work | The curricula as books, each with what it holds | One of the office's own is changed where it is read |
| `/workforce/academy/lessons`, `/:id` | What did we learn, and did it come true | What was expected, hatched, against what came, solid | The way of a lesson is one thread from the remark to the result |
| `/workforce/academy/feedback` | What do people say of the work, and what becomes of it | The remark in its own words beside the list | What is made of it stands under the words |
| `/workforce/studio` | Who is on the way to work, and who waits for me | One road with its stops and the faces at each | Proposals of one kind say once what they share |
| `/workforce/studio/new` | Whom do we need, and who will it be | The question, and beside it the colleague, changing with every answer | What stands between them and their work is said over the button |
| `/workforce/studio/versions/:id` | What is this colleague going to be, what is in the way | The next step on the signal with the way under it | The ten parts are one paper, each written where it stands (`?step=`) |
| `/workforce/studio/versions/:id/compare` | What differs, is it tested again | Two versions as two pieces that meet at the face | What stayed the same is one sentence |
| `/workforce/studio/versions/:id/preview` | How far may they go | Each act as a bar from asked to by themselves, hatched where somebody says yes | What never happens stands beside it |
| `/workforce/studio/templates`, `/:id` | With what can somebody be begun | Each template as a sheet; for one, the paper beside what it adds up to | Who began from it stands with the sum |
| `/workforce/skills` | What can they do here, what is in the way | The library on shelves: as tall as many have it, empty where nobody has, amber where something is in the way | Ready and only reads are not said; anything else is |
| `/workforce/skills/:key` | What does it do, can it be used here now | From what it takes to what it gives | A use is a bar as long as it took |
| `/workforce/skills/review` | What waits for my reading | The list, and beside it all a reviewer has to know with the tick at its end | What was ticked is put on together |

A colleague who is being written is `studio/Colleague.vue` wherever they stand beside a form: face, name, level as four bars, and skills, rights and set times as marks that can be counted. What differs between two versions is `studio/TwoVersions.vue`, on the page that compares and in an approval.

## What the other rooms take

| Rooms | Kind | To begin with |
|---|---|---|
| `memory`, `publicKnowledge`, `quality.reviews`, `projects`, `schedules`, `costs.lines`, `trail` | A list of records | Take the markup of `ResultsPage.vue`: `Register`, `LineRows`, one row part. The rows of schedules, projects, reviews and knowledge are `OneLine` already |
| `memoryItem`, `quality.item`, `projects.item`, `schedules.item`, `performance.item` | One record | `LeadTile` with the state as the largest word; what is decided there `asks` where it is the reader's |
| `costs`, `costs.load`, `performance.advice`, `health` | The moment | `LeadArea` with the one figure, its drawing under it, `NeedsYou` where something waits |
| `rooms.arrange` | A form that is a page | The field that decides comes first; what will be is beside the button |
| `governance`, `quality.rules`, `settings`, `preferences`, `models`, `costs.budgets`, `emergency` | Rules | A panel for each thing that is ruled, a sentence under its name, the change behind one press. On `emergency` what rests now leads, and stopping is `danger` and never on the signal |
| `look`, `employee.look`, `rooms`, `rooms.versions` | A picture | The figure or the plan leads, the choices stand beside it. A figure stands free, feet and all, with its buttons beneath; a colour is a swatch with its word (`--hq-cloth-…`, `--hq-accent-…`, the same as `office/cast/dress.js`; a test holds them together) |

## Names and plates over the house

1. A plate covers no face, no sign and no other plate, at any width. `lib/workforce/plates.js` finds the places: `namesOver` for people, `inTheirRoom` for the rooms of a plan, `onTheirBoards` for houses, `withoutCovering` and `besideTheHouse` for rooms and floors of the model.
2. Where a name has no room at the head it goes aside and a fine line leads back. Nobody who is to be named is left out.
3. People at facing desks are drawn apart (`standApart` of `office/standing.js`), as near as can be to where they sit.
4. From near only the chosen room and whoever is in it have signs and plates (`near` in what `onSpots` gives).
5. While the model is on its way the plan stands in its place, takes the same tools, and hands the keyboard over to the same person or room.
