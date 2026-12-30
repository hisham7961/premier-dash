# Building a page of the AI Workforce Center

The frame says which office is in view, what it is narrowed to and why a page is closed. A page asks, shows and acts.
Answers are read as the server sends them. What is null is said to be not known; a state is the server's and is never worked out here.

## A page, from its line to its states

`lib/workforce/pages/work.js` (the piece `work`; `index.js` beside it is joined already and is not edited):

```js
export default [
    { id: 'workforce.work', to: '/workforce/work', key: 'work', group: 'operations', takes: ['entity', 'department', 'role', 'days'],
      component: () => import('../../../pages/workforce/work/WorkPage.vue') },
    { id: 'workforce.order', to: '/workforce/work/:order(\\d+)', key: 'order', within: 'workforce.work',
      component: () => import('../../../pages/workforce/work/OrderPage.vue') },
];
```

`id` is its row in `PageRegistry`, which decides who opens it. `key` is named in `i18n/workforce/work.{en,ar}.js` as `pages: { work: '…', order: '…' }`.
`group` and the order in it: `lib/workforce/sitemap.js`. The other fields: `lib/workforce/center.js`. The office itself is `workforce` at `/workforce` with `drawn: true`. The five groups are headings and have no page.

`pages/workforce/work/WorkPage.vue`:

```vue
<script setup>
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OrderRow from '../../../components/workforce/shared/OrderRow.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SearchField from '../../../components/legal/SearchField.vue';
import TablePager from '../../../components/TablePager.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const list = useWorkforceList((ask, params) => ask('/orders', params), ['q']);
</script>

<template>
  <WorkforcePage :title="t('workforce.work.pages.work')">
    <Register :label="t('workforce.work.open')" :noun="t('workforce.work.open')" :held="list.meta.value?.total ?? null">
      <template #bar><SearchField id="work-q" :model-value="list.filters.value.q" :label="t('workforce.work.find')" @update:model-value="(q) => list.set({ q })" /></template>
      <ResourceState :resource="list.resource">
        <NothingYet v-if="list.rows.value.length === 0" :text="t('workforce.work.none')" />
        <LineRows v-else :label="t('workforce.work.open')"><OrderRow v-for="order in list.rows.value" :key="order.id" :order="order" /></LineRows>
      </ResourceState>
      <template v-if="list.meta.value?.total > 25" #foot><TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
    </Register>
  </WorkforcePage>
</template>
```

How each kind of page looks, what leads it and which of the parts below it is made of: `docs/design/pages/workforce.md`.

Waiting, empty, nothing for this choice, failed, offline, refused, off and an older answer are said by `WorkforceRegion`. Off, paused, stopped, held in part and a stranger's office are said by the frame.

## Asking and acting (`composables/useWorkforceView.js`)

| What | How |
|---|---|
| One answer | `useWorkforceResource((ask) => ask('/orders/4'), { also, ready, of })`: behind the door of the office, with the filters in `takes`, again when they change |
| A list | `useWorkforceList((ask, params) => ask('/orders', params), ['state', 'q'], { also, under, of, opens })`: `rows, meta, filters, isNarrowed, set, clear`, kept in the address |
| Whether to offer an act | The server's `may` on a record names the acts its reader has. A button is drawn for those alone |
| An act | `useWorkforceApi().post('/orders', body)` and `put, patch, delete, raw, get` |
| A question about a record that renews itself | `useWhatWasRead(() => record.value?.seen, again)`: `dialog.ask(read.asked({ … }))` and `read.send((seen) => office.post(…, { seen }))`. It goes out with the number that stood when it was asked; where that moved, the record is read again and what was typed stays |
| What is in view | `useWorkforceView()`: `office, asked, isNarrowed, valueOf, narrow`, and on a `drawn` page `view` (`office` or `management`), `setView, picked, pick(id)` |
| Again while something runs | `useWhileUnderWay(isUnderWay, again)` |

- **Another office is another page.** The frame takes the old one away whole, with its answers, forms and dialogs; an act begun in it still goes to its own office. Do not watch the office, and keep nothing of a page outside it.
- `of: 'mine'` asks `/workforce/mine/…`, `of: 'center'` asks `/workforce/center/…`; `of` as an option does so for a part of a page.
- The names `office, entity, department, role, range, start, end, view, picked` in an address belong to the frame. No list filter is called so.
- A link inside the center needs no office. One from outside, a notice or another center, names it: `/workforce/work/4?office=21`, or `?entity=7` for the office of a company. A link gives no right.
- No page imports `api/client.js` or `api/workforce.js`. An answer of the server that the office is off has the error `workforce_is_off`.

## What a page is built of

| Part | Takes | When |
|---|---|---|
| `WorkforceRegion` | `title, subtitle, resource, is-empty, empty, withheld, stale`; `framed`, `plain`, `quiet`; slot `actions` | A panel with every state it can be in. `framed` for one table that runs to the edges, `plain` for tiles beside each other, `quiet` where the page has the same name |
| `shared/LineRows` | `label, two` | The `ul` round rows of one kind. It measures its own width, so a row knows how much room there is |
| `shared/OneLine` | `who` (null where nobody has it, left out where it is about nobody), `name, to, size, pictured`; slots `mark, name, under, end, acts` and what stands beneath | One row. A row of its own kind is a part that fills this one, and writes no layout |
| `shared/LeadTile` | `who, size, over, asks, label`; slots `state, figure, acts` and what is said | How a record opens. `asks` puts it on the signal: it waits for its reader |
| `ops/WorkWay` | `counts` of the tower, `figures` of `/now`; `small` for one of several offices | Where the open work stands: a station each, a disc a piece of work, and who stands there |
| `ops/ComingLine` | `next` of the tower, `today` | The next times along their days |
| `shared/HowGood` | `measures` of one employee, `short` | Quality on a gauge against its goal, or as dots where no share is known |
| `shared/WayTo` | `to, variant, size` | The act of a tile that is done on another page: the look of a button, and a link |

## Shared parts (`shared/`)

Who: `{ id: 'd12'|'u7', being: 'ai'|'human', name, name_ar, title, title_ar, department, department_ar, look: { cast }, to }`.

| Part | Takes | When |
|---|---|---|
| `WhoLine` | `who, size, plain` | Anybody, always with the words AI employee or colleague. `plain` inside something that is a link |
| `WhoFace` | `who, size` | The face alone, only where the name stands beside it. Pictures: `resources/office/faces/<cast>.webp`, initials until then |
| `StateMark` | `state, of, why` or `told` | Any state. `of`: `figure` (default), `order`, `project`, `plan`, `part`, `deployment`, `office`, `approval`, `hold`, `grant`, `knowledge`, `verdict`, `task` (work of another center), `result`, `run`, `step`, `skill` (by `standingOf` of `lib/workforce/skills.js`), `use`, `schedule`, `turn` (what came of one time of a schedule), `heard`, `look` (a review that waits), `meeting`, `point` (of its minutes), `attendance` (what somebody did there); the lists are in `lib/workforce/states.js`. `told` is a state whose word came with the answer: `{ tone, icon, en, ar }` |
| `StepsDone` | `done, known` | Progress. Never a percentage of one's own |
| `SinceWhen` | `on, since, heard, as-of, zone, stale` | Moments, and whether they are too old. Every moment in the center is told by the clock of the office in view: its frame says so to `lib/format.js`. `zone` is for one of another place |
| `OrderRow` | `order` `{ id, title, title_ar, who, stage, why, steps_done, steps_known, due, is_overdue, priority, to }`, `own, compact`, slot | A task in a `ul`. `own` leaves out who has it, `compact` stays in one column, the slot stands under it. For a row of `GET tasks`, which holds work of every center, use `work/WorkRow` |
| `DueDay` | `on` (a day), `late, none, alone` | The day something is due on. One that is over says so in words; under a heading that names it the day stands `alone`. |
| `ResultCard` | `result` `{ title, title_ar, summary, summary_ar, by, made_at, version, coverage, unknown, review, evidence, to }`; slot `acts` | A result with what it rests on and what stayed unknown |
| `ReviewNote` | `review` `{ verdict, by, kind, at, said }` or null | `verdict`: `passed, changes, rejected, escalated`; `kind`: `checks, person, qualified` |
| `GiveFeedback` | `order`, `result` (null for the last one), `step`, `compact` (the buttons alone); emits `done` | What its reader thinks of a result, an answer or a contribution, in two touches, and what came of it. `POST orders/{order}/feedback` |
| `WorkQuality` | `order`, `result` (a number, to leave out the others); emits `changed` | How a piece of work stood its checks, who reviewed each result, why one went back and what came after, with asking for a second look and saying what came of it. It asks by itself and is a region of its page: `<WorkQuality :order="4" />` |
| `CheckRows` | `checks` of a result, `aside` | Checks: what does not hold first, the others behind a line |
| `ReviewSaid` | `review` as a line of `GET quality/reviews`, `leads` | One review in whole. That an AI looked stands in it |
| `LevelNote` | `level` 1 to 4, `short` | How far somebody may go by itself |
| `LimitLine` | `label, used, limit, currency, estimated, decimals, says`; slot | Used of a limit, in money or a count. Null is not nought. `says` is for one nothing is counted against; the slot is a line beneath |
| `CostOf` | `what` (`order, deployment, department, project, run`), `id` | What one part of the work cost, with its limits. A section of its page; not there for whoever may not see costs |
| `ApprovalRow` | `approval` `{ id, title, title_ar, status, by, on_behalf_of, risk, amount, currency, asked_at, expires_at, may_decide, kind, why_not, to }`; emits `open(id)` | A request in a `ul`, with why it is not the reader's (`why_not`) and the page it is decided on instead (`to`). `asRow` of `lib/workforce/gov.js` makes one out of what `/approvals` answers. It is decided in `ApprovalDialog` with a `desk` |
| `EventLine` | `events` `[{ seq, type, at, who, about, facts }]`, `most` | What happened. A new type gets its words in `parts.{en,ar}.js` under `events`. Of another place `facts` says what of it changed (`manager_changed`, `reviewer_changed`, `responsible_changed`, `days_changed`, `leads`), and `why` what it came of, worded under `events.because` |
| `LookChoice` | `v-model` `{ cast, cloth, accent }`, `legend` | The face and clothes of an AI employee, out of the cast of the engine, each colour as a swatch with its word. Nothing of the engine is loaded for it |
| `ChooseWho` | `legend, people, several`, `v-model` (an id, with `several` a list of them) | Choose somebody. `held` `{ text, text_ar }` on one says why not |
| `TalkWith` | `employee` (number), `plain, alone`, `@given` (work), `@speaking` (bool) | The talk beside an AI employee: the one conversation about them, starter questions, what they do, what holds it up, what came out, what it cost, and work offered and given after a press. `plain` where the page says who it is, `alone` without what stands beside it. It is as wide as its place. `speaking` moves the lips in the picture |
| `MessagesAbout` | `about` `{ kind, id, name }`, `to` | What was written about `order`, `project`, `department` or `meeting`, and writing about it; asks for its own messages |
| `work/GiveWork` | `to` (`d12`, `u7`), `task` `{ id, title }`, `about` `{ parent }`, `held` `{ purpose, method, title, due_on }`; emits `close, done(order)` | Give work from any page, with somebody chosen already. Without `done` it leads to the work. A link does the same: `/workforce/work?to=d12` |
| `StopDialog` | `kind` (`work, employee, department, office`), `name, pause, note, send(reason)`; emits `close, done` | Before anything is stopped or paused |
| `plan/PlanSteps` | `plan` (a version as `GET projects/{project}` has it), `result` (an address or null) | Who does what and what waits for what: faces in the columns they begin in, with a line from each to whatever waits for it and from the last ones to the one result; whole once a part is done. Without room they stand on one thread. How a part stands is told by its piece of work alone |
| `plan/PlanPart` | `plan, title, may, busy`, slot `correct`; emits `settle` | A whole plan: understood, cost and limits, parts, what is missing |
| `../Threads` | `links` `[{ from, to, isDone }]`, `columns`, `label`; slot `{ isWide }` with `data-node` on each thing and `data-mark` on what the line meets | The lines between things a page sets out itself |
| `../StepGraph` | `columns` `[{ key, title, nodes: [{ key }] }]`, `edges` `[[from, to]]`, `label`; slot `{ node }` | Any steps of which some wait for others |
| `RestDialog` | `scope` (`run, employee, department, schedule, budget, office, everything`), `target` or `choices` `[{ value, label }]`, `name, kind` (`pause`, `stop`), `note` (what changed meanwhile); emits `close, done(hold)`. What it was opened for stays its target and its title | Anything put to rest through `/emergency`: it says first what would stand still, what goes on and what cannot be called back, and has every warning confirmed. What comes back is asked for, and at rest only once `state` is `rests` |
| `MoveDialog` | `deployment` (its number), `to` (`promotion, place, transfer`, or the state it is to have), `given` `{ department_id, manager, reviewer, responsible }`; emits `close, done(answer)` | Promotion, another department or manager, pause, retirement, return, another company: it asks `deployments/{d}/moves` and says what changes before anything is done, hands over what is in hand or to be reviewed, asks which employee takes its place where it reviews, manages or leads, and sends the act |
| `MoveChanges` | `told` as `deployments/{d}/moves` answers, `handed` | What a move would change and why it cannot be, where it is asked for without the form |
| `WhoWorksOn` | `kind` (`specialist, officer, task, decision`), `which`, `entity` | On a page outside the workforce: which employees stand behind it. Nothing where nobody does or the workforce is closed to the reader |

`WhoFace` takes `pictured` and `LookChoice` takes `being="human"` where a colleague chooses the figure they are drawn as.
The house of an office (`arrange/`): `HousePlan` (`layout, seats, label`; `--tall` in the style of whoever holds it) is the house to look at, all floors above one another or one with the names of its rooms, by plan alone; with `bare` and `v-model:floor` the page chooses the floor, `marked` (a Set of rooms) says which differ and `chosen` which one is asked for; `lib/workforce/arrange.js` names its rooms (`namesIn`: two of one name are numbered) and counts its desks (`desksOf`); `useOfficeDraft` keeps a draft by itself, one request at a time, and says whether it is kept; `useHouseWords` says a version in a sentence.

The page of the office (`office/`) is drawn with parts another picture of an office takes as they are. They speak no word and stand on the palette `--hq-…` of `css/office.css`:

| Part | Takes | When |
|---|---|---|
| `components/office/MarkSign` | `sign` (a mark of `office/contract.js`, or `free`), `size` | The sign of a state as the model draws it. Always with its word beside it |
| `components/office/PlanDrawing` | `floor` of `readPlan`, `seats, chosen, marked, lit, held, rim, standing` | A floor from above, in metres. What can be pressed is laid over it. `standing`: the page lays it down with `LAID` of `office/standing.js`, and walls and furniture stand on it as high as they are; what is laid over it is put upright with `UPRIGHT` |
| `components/office/HouseFront` | `lit` (a share for each floor) | A house from outside without a model, on a street that goes on to its neighbour |
| `components/office/LeadLines` | `lines` as `lib/workforce/plates.js` lays them, each with `short` for one from a person | The lines from floors and people to their plates |

From `components/strategy/`: `SaidLines, GapsNote, CoverageNote, ConfidenceNote, EvidenceList, CompareTable, CenterFigure, ChartFigure`, and `DecisionBar` with its `desk`.
From the application: `DataTable, FirstFew, FoldedPart, PlainForm, LegalDialog` with `useDialog`, `RecordState` for a record that is not there, `OpenableLink` and `OpenableName` for every way elsewhere.

The studio, the academy and the skills are made of parts of their own; these are taken elsewhere as they are:

| Part | Takes | When |
|---|---|---|
| `studio/Colleague` | `who, terms, levels, notes, label` | Who somebody will be, beside the form that writes them; without `who` the sum of a template |
| `studio/TwoVersions` | `changes, isFirst` | What differs between two versions of an employee, by step: `changes` of `GET versions/{v}/compare`, and `about.compared` of an approval |
| `academy/WhatCame` | `lesson, short` | What was expected against what came, as bars; `short` within a row |
| `skills/SkillWay` | `skill` | From what a skill takes to what it gives |

The page of an employee is made of the parts in `lib/workforce/employeeParts.js`, by tab. A piece that has something to say of an employee adds a line there: a component given `one`, which reads its own address and bears its own refusal.

## Tests and guards

`testing/workforce.mjs` gives the offices (`workforceOffices`), a reader with named pages (`holderOf`) and what the server does not answer yet (`NOT_THERE_YET`, passed as `invented`). See `pages/workforce/workforceFrame.test.mjs`.
`pages/workforce/workforceParts.test.mjs` holds: no table, chart, store, skeleton or colour of one's own, no request past the door, no file over 320 lines. Every text in both languages, logical properties only.
