# V6: how the AI Workforce Center is built, and what it stands on

Scope: `docs/specifications/MASTER_V6.md` and `docs/v6/OWNER_DIRECTIVE.md`. Rows: `tools/v6/requirements.txt`. Rules for whoever builds: `docs/v6/handoff/RULES.md`.
What exists and how it is called stands in the sheets under `docs/v5/handoff/reuse/` and `docs/v6/handoff/reuse/`. This page is the design: what is new, where it lives, and the contracts that let the pieces be built side by side.
A contract here is fixed; whoever needs it changed says so to the lead.

## 1. Decisions

| # | Decision | Why |
|---|---|---|
| B1 | One new module, `Workforce`, above all others: it may use them, and none of them knows it. It holds who works, for whom, on what and with which result. It holds no figure, no rule of law, no strategy and no model of its own | A control plane over what stands. A second engine for something that is there is a defect |
| B2 | **The unit everything belongs to is an office.** An office is of one company (one `legal_entities` row) or of a group (several, named when it is made, never changed after). Every private table has `office_id` NOT NULL | One rule for one company and for several. A group is a record of its own and never the sum of what somebody happens to have chosen |
| B3 | An office is open to whoever holds **all** books of **all** its companies (`Strategy\Center\CompaniesInReach`), a group besides with `workforce.view_group` and `reports.view_combined`. An adviser from outside reaches none | What an employee concludes rests on everything the office holds |
| B4 | **An employee is a person of the organisation, a deployment is that employee in one office.** Name, face and title belong to the employee. Work, memory, budget, rights, manager and state belong to the deployment | A shared specialist is one persona with a partition of its own in each office. Nothing of one is seen from another, not even that it is busy there |
| B5 | What a deployment may do and how is a **version**: duties, goals, instructions, skills, limits, schedule, budget, model policy. A version is never changed; a new one is tested, approved and takes effect | §6. Work in hand names the version it began with and obeys today's restrictions |
| B6 | The two officers stay the officers of V4 and V5. An employee may stand for one of them (`officer`: `legal`, `strategy`); mandate, runs, pause and approvals are read there and changed there | One identity, one record (§1, test cluster 1) |
| B7 | **`tasks` stays the one board for people and employees.** What only the workforce needs stands beside a task, one to one, in `workforce_orders` | §8, §10. A task of V4 or V5 can be handed to an employee and stays the same task |
| B8 | **A skill binds something that exists**: a tool of the assistant, a report, a finished service. It is given to a deployment, asked for by a run, and checked again at each call | §7. Holding a skill is no right to the data behind it |
| B9 | A run works **on behalf of a person** whose rights are looked up at that moment, cut down to the ceiling of the deployment (`Access\AuthorityCeiling`), and to nothing else | §16. An employee is nobody's password and never the owner |
| B10 | Engines first, words after. Every order can be finished without a model; a model may word a finished result and propose a plan that passes the same checks as one a person writes | It works before a provider is set up, and no figure comes from a sentence |
| B11 | **Every state shown is written by what happened**, in the same transaction, as an event with a number of its office. The office on the screen is worked out on the server from these records. The client draws and decides nothing | §22. An animation can be late; it can never say that something was done |
| B12 | The office is followed by asking in bounded steps for what came after a number (`…/events?after=`), only while it is looked at. No socket, no stream | There is none in the platform, each open stream holds a worker of the web server, and rights are asked at each request |
| B13 | Money: the ledger is `ai_spend`, the limits are `ai_budgets`. They learn for which run, deployment, department, project and office something was spent | §15. Two ledgers are never equal |
| B14 | Approvals: `ApprovalGate`. The approval center is a view over it and over what waits in V4 and V5 | §16 |
| B15 | Memory: what the company knows is read where it lives (profile, records of law, plans, decisions). Only what has no home yet is kept: `workforce_knowledge`, preferences, common knowledge | §12, no datastore per persona |
| B16 | The **Premier Virtual Office Engine** is a folder of the web client that knows neither the API, Vue nor the words "task" or "company". It is handed a layout and a list of figures with postures, and gives back what was picked | §23.1 |
| B17 | The phone draws the same state with pictures made from the same figures. No web page inside the app | §23: no second sign-in, no remote script |
| B18 | Off until somebody with `workforce.administer` turns it on, for the installation and then office by office. Off or paused, everything of V1 to V5 goes on | §27 |
| B19 | Nothing outward exists: there is no code for posting, sending, ordering, paying, filing, signing or writing to Odoo, and the list of acts names them as never | §1, §16, §31 |

## 2. Module and folders

`Workforce` may use `Access`, `Ai`, `Analytics`, `Approvals`, `Budgeting`, `Business`, `Dashboards`, `Intelligence`, `Legal`, `Money`, `Notifications`, `Quality`, `Reporting`, `Research`, `Strategy`, `Support`. Not `Odoo`, `Sync` or a table of the mirror. No other module may import it.
Where an older module must tell it something, it does so by an event of its own or by an interface of its own that the provider of a piece answers.

- PHP: `app/Domain/Workforce/<Area>/…`, `app/Http/Controllers/Api/V1/Workforce/…`, `app/Http/Requests/Workforce/…`, `app/Http/Resources/Workforce/…`, `app/Providers/Workforce/<Piece>Provider.php` (all listed once by `base`), jobs `app/Jobs/Workforce/…`, models `app/Models/Workforce…`.
- Routes: `routes/workforce/<piece>.php`, giving back up to three functions as in V5: `office`, `center`, `mine` (§3). Commands: one line each in `routes/console.php`.
- Texts: `lang/{en,ar}/workforce_<piece>.php`; web `resources/js/i18n/workforce/<piece>.{en,ar}.js`; phone `mobile/lib/l10n/workforce/<piece>.dart`. `base` and `shell` join them once.
- Web pages: `resources/js/pages/workforce/<piece>/…Page.vue`, parts `resources/js/components/workforce/<piece>/`, the list of its pages `resources/js/lib/workforce/pages/<piece>.js`. On the server a page is a row of `PageRegistry`.
- The engine: `resources/js/office/` (§9). Its pictures and shapes: `backend/resources/office/`, made by `tools/office/`, served as files of the build.
- Phone: `mobile/lib/ui/screens/workforce/<piece>/`, `mobile/lib/data/workforce/<piece>_repository.dart`.
- Tests: `tests/Feature/Workforce/<Area>/…`; their world is `tests/Support/WorkforceWorld.php`: two companies of two owners with the same brand, persona and Odoo numbers, one company with books kept here, one planned, a group of two, a person who holds half of one, an adviser, all with an office.

## 3. Doors and scope

- `/api/v1/workforce/offices/{office}/…` with the middleware `workforce.office`. In this order: an office the reader may not know of is 404; without `workforce.view` they are told so; who holds a company in part is told why it is closed; off is told as off. Behind it exactly one office is in scope, and
  `CompanyContext` and `LegalEntityContext` stand on its companies and nothing else. `workforce.office:while_off` for the addresses that turn it on.
- `/api/v1/workforce/center/…` for the installation: the offices in reach, the catalogue of templates and skills, the switch, the health of the workers without a name of a company.
- `/api/v1/workforce/mine/…` for one person across offices in reach: their work, their assistant, their preferences.
- `Workforce\Offices\OfficeContext` (scoped): `enter(Office, User)`, `office(): ?WorkforceOffice`, `ids(): list<int>`, `within(Office, User, Closure)`, `upkeep(Closure)` for sweeps without a person. The trait `Concerns\KeptInAnOffice` adds the scope: a row whose office is not in `ids()` is not there, and with no office in scope there is none.
- `OfficesInReach`: `of(User): list<int>`, `whyNot(User, int): ?string` (`not_there`, `part_of_the_books`, `off`, `not_permitted`). It is asked at the door, by every job when it starts and before it hands anything over, by every notice, file and search.
- Rows of an office that rest on more than the door (a figure of profit, a letter of a lawyer) carry `needs` and the trait `ReadWithItsNeeds`, as in V5.
- Shared rows (`workforce_skills`, `workforce_public_knowledge`) name no office, no company and no person.

## 4. Contracts of `base` and `board`

**Offices and people.** Models `WorkforceOffice`, `WorkforceDepartment`, `WorkforcePerson` (a user as colleague of an office: part `manager|reviewer|member|expert`, title, standing set by themselves), `WorkforceEmployee`, `WorkforceDeployment`, `WorkforceDeploymentVersion`.
`Offices\OfficeDesk`: `forCompany(LegalEntity): WorkforceOffice`, `forGroup(list<LegalEntity>, names, User)`, `turn(WorkforceOffice, bool $on, User, ?string $reason)`. `Offices\WorkforceSwitch::isOn()`, `isOnFor(WorkforceOffice)`.
`Staff\StaffDesk` is the only writer of employees, deployments and their versions: `draft(WorkforceOffice, EmployeeDraft, User)`, `newVersion(WorkforceDeployment, array $config, User)`, `move(WorkforceDeployment, string $state, ?User, ?string $reason)`, `place(…)` (department, manager, reviewer, responsible person; refuses circles and a reviewer who is the manager of the work or the worker).
States of a deployment: `draft, testing, in_review, approved, active, limited, suspended, retired`. Works only: `active`, and `limited` for what its passed tests cover.

**Employees of the catalogue.** `Staff\TemplateCatalogue::all(): list<Template>`: ten executives and the roles of the nine departments (§4), a personal assistant. `Template{key, version, department, executive, names, title, duties, goals, specialist (key of AgentRegistry), officer, skills, autonomy, fits (activity profiles), needs (data), measures, look, cadence, risk}`.

**One board.** `tasks` gains `workforce_office_id`, `assigned_deployment_id`, `completed_by_deployment_id`, the origin `workforce` and the scope `office` for work of a group; work of one company stays `legal_entity`. `Legal\Work\TaskBoard` stays its only writer and takes an `Assignee` (a person or an employee) where it took a person.
`WorkforceOrder` (one to one with a task): office, task, project, parent, depth, kind `direct|delegated|collaborative|scheduled|event|review|approval|self_initiated|follow_up`, who asked (person or employee), `on_behalf_of` (a person, always), purpose, skill or playbook with its input, the result expected, priority, due, risk `routine|moderate|sensitive`, stage with reason and moment,
version of the deployment, digest and sources of the input, limits (money, tokens, seconds, pages, children, attempts), expected outcome and when to look, dedupe key, schedule or event it came from.
`Orders\OrderBoard` is the only writer: `give(OrderDraft, ActingFor): Given{order, created, problems}`, `move(WorkforceOrder, Stage, Actor, ?string $reason, array $facts)`, `needs(WorkforceOrder, WorkforceOrder)` (refuses circles), `answer`, `redirect` (a new version of the plan), `take back`.

| Stage | Task | Stage | Task |
|---|---|---|---|
| `requested`, `draft`, `planned`, `queued`, `waiting` (for something before it), `retry_scheduled`, `reopened` | open | `needs_answer`, `needs_approval`, `blocked`, `paused`, `failed` | blocked |
| `running`, `in_review`, `stopping` | in_progress | `completed`, `closed` | done |
| | | `cancelled` | cancelled |

`Orders\OrderMoves::may(from, to, actor)` is the closed list of moves. `completed` asks for a deliverable that passed its gates; there is no other way to it.

**What happened.** `Events\OfficeEvents::tell(WorkforceOffice, OfficeEvent)`: inside the transaction of the change, with the next number of the office (`last_seq` of its row, locked). `workforce_events`: office, seq, type, version, moment, actor, ids of deployment, order, run, meeting, department, person, and `facts` (words by key, numbers, never a prompt, a name of a customer or a figure of the books).
Types: `order.given, order.stage, run.began, run.step, run.ended, deliverable.made, check.failed, review.asked, review.given, approval.asked, approval.given, meeting.opened, meeting.joined, meeting.ended, message.sent, deployment.stage, hold.placed, hold.lifted, schedule.missed, layout.changed, person.standing`. They are the contract for whoever comes later (V7): a type is only added to, and its version goes up when its facts change.

**Acting for somebody.** `ActingFor{user, office, deployment?, order?, ceiling}` is what every engine of the module takes instead of a user.

## 5. Contracts between the pieces

| Contract | Built by | Called by |
|---|---|---|
| `Skills\SkillCatalogue::all()`, `get(key)`; `Skill{definition(): SkillDefinition, standing(WorkforceOffice): Standing, run(SkillCall): SkillResult}`; `Skills\SkillDesk::use(ActingFor, string $skill, array $input, ?Pulse): SkillResult` is the only way to a skill; `whyNot(ActingFor, skill, input, restsOn): ?string` whether it would refuse now, asked before an earlier answer is given out again | `skills` | `work`, `academy`, `talk`, `ops` |
| `Governance\Capabilities::of(ActingFor, string $act): Verdict{allowed, why, needs_approval}`; `Governance\Acts` (closed list with the least level and what is never); `Holds::on(ActingFor): ?WorkforceHold`; `Grants` | `gov` | `skills`, `work`, `talk`, `ops`, `studio` |
| `Access\AuthorityCeiling::within(list<string> $permissions, Closure)` | `gov` | `skills` (once, in `SkillDesk`) |
| `Contracts\Purses::open(ActingFor, estimate): Purse`, `taken()`, `left()`; `Costs\Ledger::of(order|run|deployment|office…)` | `cost` | `skills`, `work`, `quality` |
| `Work\Runner` (a run with its steps, lease, pulse and checkpoints), `Work\Deliverables::make(order, results)`, `calledOff(order)` | `work` | `chief`, `ops`, `talk`, `office` |
| `Plans\Planner::for(request): PlanDraft`, `Plans\Playbooks`, `Plans\Projects` | `chief` | `talk`, `ops`, `studio` |
| `Quality\Gates::before(ActingFor, order)`, `after(deliverable): Checked`; `Quality\ReviewDesk::ask(deliverable, by whom)` | `quality` | `work`, `studio` |
| `Academy\Trials::run(deployment version, exercises): Trial`; `Academy\Feedback::give(…)` | `academy` | `studio`, `talk` |
| `Knowledge\Recall::for(ActingFor, string $about, limits): list<Known>`; `Knowledge\Keeper::propose(…)`, `remember(…)` | `memory` | `skills`, `work`, `academy`, `talk` |
| `Rhythm\Schedules`, `Rhythm\Triggers::heard(change)`, `Recovery` | `ops` | `studio` |
| `Office\Projection::now(office, reader)`, `::after(office, reader, seq)`; `Office\StateMapping` | `office` | the web, the phone |
| `Office\LayoutPlanner::plan(Needs, ?layout as it stands): layout` (pure), `Office\Seats::settle(office)`, `::of(office)`, `Office\LayoutRules::problems(layout)` | `provision` | `office`, `arrange`, `people`, `studio` |

Each interface has a file with an honest empty answer from the first day (`base` writes them all), so that a piece runs before its neighbour stands: no skill is ready, nothing is allowed that needs the resolver, a gate that is missing does not pass.

`SkillDefinition{key, version, names, purpose, domains, fits, input (schema), output (schema), permissions, class of data, reach company|group|public, effect none|draft|task|notice, review none|checks|person|qualified, cost none|model|research, needs, tests}`.
`SkillResult{state done|nothing_found|needs_input|refused|failed, figures, tables, findings, sources, coverage, unknown (reasons), rests_on (permissions), made (records created), words?}`. A figure is `{key, label, value, unit, currency, basis, as_of, source}` and comes from an engine.

## 6. Tables

| Piece | Tables |
|---|---|
| `base` | `workforce_offices`, `workforce_office_members`, `workforce_departments`, `workforce_people`, `workforce_employees`, `workforce_deployments`, `workforce_deployment_versions`, `workforce_orders`, `workforce_order_needs`, `workforce_events`; columns on `tasks` |
| `gov` | `workforce_holds`, `workforce_grants`, `workforce_policies`; `approvals.workforce_office_id` |
| `cost` | columns on `ai_spend` and `ai_budgets` (office, deployment, department, project, run); `workforce_cost_shares` |
| `skills` | `workforce_skills` (version, tested, reviewed, on) |
| `studio` | `workforce_templates` (of one office), `workforce_staffing_proposals` |
| `work` | `workforce_runs`, `workforce_run_steps`, `workforce_deliverables` |
| `chief` | `workforce_projects`, `workforce_plans` |
| `memory` | `workforce_knowledge`, `workforce_preferences`, `workforce_public_knowledge`, `workforce_knowledge_reads` |
| `academy` | `workforce_materials`, `workforce_exercises`, `workforce_trials`, `workforce_trial_answers`, `workforce_feedback` |
| `quality` | `workforce_checks`, `workforce_reviews`, `workforce_measures` |
| `talk` | `workforce_messages`, `workforce_message_reads`, `workforce_meetings`, `workforce_meeting_people`, `workforce_meeting_items` |
| `ops` | `workforce_schedules`, `workforce_heard` (what was heard and what came of it) |
| `provision` | `workforce_layouts`, `workforce_seats`, `workforce_room_sets` |

A piece adds what it needs beyond this list and says so in its report. Versions, events, trials and reviews are only added to.

## 7. Levels, acts and rights

Levels: **L1** answers what it is given. **L2** also watches, by schedule and event, and tells. **L3** also begins internal work of its own within its limits. **L4** also plans and hands out work to other employees. A level opens acts of the workforce and never a figure.

Acts (closed list, `Governance\Acts`): `read_records, read_figures, simulate, research_public, find_knowledge, draft_document, make_report, open_task, hand_over, ask_colleague, send_message, notify, ask_approval, propose_decision, propose_strategy, propose_purchase, propose_staff, plan_work, review_work, open_meeting`, and, never, at any level, by any grant: `write_odoo, publish, reply_outside, contact_outside, buy, pay,
invest, sign, file_with_government, advertise, change_website, change_account, change_rights, raise_own_budget, approve, make_employee, run_code, read_table`.

A verdict is the narrowest of: the person on whose behalf, now; the ceiling of the version; the skill; the level; the office's policy; a hold; the budget. What is not known is not allowed. A temporary grant widens only the ceiling, for one deployment, one purpose and some days, never beyond the person who gives it.

Permissions: `workforce.view`, `workforce.view_group`, `workforce.use_ai` (beside `ai.use`), `workforce.assign`, `workforce.plan`, `workforce.review`, `workforce.staff` (drafts and tests), `workforce.appoint` (sensitive: approves versions), `workforce.train`, `workforce.knowledge`, `workforce.view_costs`, `workforce.manage_budgets` (sensitive), `workforce.schedule`, `workforce.design_office`,
`workforce.view_audit`, `workforce.stop`, `workforce.govern` (sensitive: policy, levels, grants), `workforce.administer` (sensitive: switch). All rest on `workforce.view`. None is in a role; the owner holds them as owner.

## 8. Running

One supervisor `workforce` (queue of the same name, `QueueNameTest`). `Work\Runner`: takes a run by a lease, one live run for an order; asks before each step who, whether, how much; writes step, pulse and checkpoint; ends with a deliverable, a question, a refusal or a failure with its reason. A lease that ran out is taken up from its last checkpoint after rights, version, budget and freshness are asked again.
Attempts, depth (3), children (12), live children (4) and time have ceilings in `config/premier.php` that a version may lower and never raise. A minute's command `premier:workforce-turns` queues what is due, takes up what was left, and expires what waited too long; schedules claim their turn in `work_turns`. A company's work takes its turn beside the others: no office fills the lane.

## 9. The Premier Virtual Office Engine (`resources/js/office/`)

```
office/contract.js     what goes in and out: Layout, Room, Figure, Gathering, Posture, Pick (typedefs, a check, samples)
office/engine.js       openOffice(canvas, options): Office                         (e3-space joins the three)
office/stage/…         renderer, quality, light, materials, rooms from a layout, furniture, camera, picking, lost context   (e3-space)
office/cast/…          figures: loading, dress, clips and their blending, head, hands, face, mouth, levels of detail          (e3-cast)
office/motion/…        where one can walk, ways, avoiding, seats, doors, floors, and the choreographer                         (e3-move)
```

`Office{setLayout(layout), setFigures(figures), setGatherings(gatherings), setLight('light'|'dark'), setMotion('full'|'calm'|'still'), view{home, fit, zoomBy, turnBy, moveBy, goTo(room|figure|floor), follow}, select(id), places(): id → point on the screen, pause, resume, stats, close}`; `options{quality, onPick, onHover, onReady, onTrouble}`.
A `Figure{id, being ai|human, look, room, seat, posture, busy, note}`. A `posture` is one of `works_at_desk, sits_at_desk, waits_at_desk, reads_at_desk, sits_in_meeting, speaks_in_meeting, stands_by, stands_idle, reviews_standing, away`. The state of work never enters the engine: the server has turned it into a posture, and the label beside a figure is drawn by the page.

- **Truth.** The engine walks a figure from the place it is at to the place it is given. It invents no errand. Small movement of a body at rest is decoration and is called so in the design page.
- **The page may load only from its own address** (`script-src 'self'`, `connect-src 'self'`): no WebAssembly, no worker from a blob, no texture through `fetch(blob:)`. That is not loosened for a picture. Shapes are glTF with quantised numbers and separate WebP or JPEG textures; the web server compresses.
- **Loaded only when it is opened.** Nothing of it is in the first bundle. At most 12 MB for everything, at most 5 MB before the first picture. Numbers a scene keeps: 60 figures, 250 draws a picture, 600,000 triangles near, on the middle quality.
- Draws only when something moves or changed; stops when hidden; a lost graphics context comes back; without WebGL 2 the page shows the plain plan of the office, which has every action.
- The people: MIT figures of Microsoft Rocketbox as the base, dressed and changed for this product; rooms and furniture made here; materials from Poly Haven (CC0). Register: `VIRTUAL_OFFICE_COMPONENT_AND_ASSET_REGISTER.md`.

## 10. What an office tells the client (piece `office`)

`GET …/now`: `{seq, as_of, poll_after, office{id, kind, name, state, holds}, layout, figures[…], gatherings[…], counts}`. `GET …/events?after=N`: `{seq, resync, events[…], figures[changed], gone[ids], gatherings, counts}`; `resync: true` where the number is too old or the layout changed. Asked again after `poll_after` seconds (5 while something runs, 20 otherwise), not at all while the page is hidden. Beside `as_of`, `since` and `last_heard` stands the same moment as the clock of the office shows it (`as_of_there`, …), and `there` beside the `at` of an event: the phone knows no time zones.
A figure there: `{id 'd12'|'u7', being, name, title, department, room, seat, look, state, posture, since, doing{order, title, step, steps_done, steps_known}|null, why, last_heard, may[]}`. States: `working, meeting, reviewing, waiting_answer, waiting_approval, queued, available, paused, stopping, blocked, failed, done, off, unknown`. `StateMapping` is the one table from records to state to posture, written down in `OFFICE_DESIGN_AND_STATE_MAPPING.md` and held by a test.
Progress is steps done of steps known, or nothing. People of flesh and blood show only what they set themselves or what they are doing on the board right now; nobody is watched.

## 11. What V6 stands on

| What | Where | How V6 uses it |
|---|---|---|
| Companies, grants, several companies | `Access\*`, `Strategy\Center\CompaniesInReach`, `Strategy\Group\*` | §3 |
| 23 specialists, 42 tools, privacy, routing, benchmark | `Ai\Agents\AgentRegistry`, `Ai\Tools\ToolRegistry`, `Ai\Routing`, `Ai\Benchmark`, `Ai\Privacy` | an employee names a specialist; a skill calls tools through `invoke()` |
| The one conversation | `Ai\Chat\Conversations`, `Subjects`, `AskedAbout` | talking to an employee is a conversation about that employee |
| The officers | `Legal\Officer\*`, `Strategy\Officer\*` | B6 |
| Tasks, approvals, trail, notices | `Legal\Work\*`, `Approvals\ApprovalGate`, `Access\AuditLogger`, `Notifications\*` | B7, B14; new operations `workforce.version.approve`, `workforce.grant.give`, `workforce.budget.raise`, `workforce.plan.start`, `workforce.lesson.adopt`, `workforce.deliverable.accept` |
| Money for models and research | `Ai\Budget\*`, `Research\Spend\*` | B13 |
| Metrics, forecast, reorder, ABC, cash, what-if, subscriptions, data quality | `Intelligence`, `Analytics`, `Business`, `Quality` | behind skills |
| Law and tax | `Legal\*` | behind skills; drafts stay drafts, qualified approval stays there |
| Research, brand, rivals, markets, opportunities, plans, board, briefs | `Strategy\*`, `Research\*` | behind skills; decisions, plans and briefs stay there and are linked |
| Reports and files | `Reporting\*`, `Reporting\Files` | a deliverable becomes a file through them |
| Turns that cannot run twice | `Support\WorkTurns` | schedules |
| Navigation by right | `Navigation\PageRegistry` | every page is a row; one main entry `workforce` |

## 12. Threats and what holds them

| Threat | What holds it |
|---|---|
| A shared employee carries something from one company to the next | Every row of work, message and memory has its office; recall asks for one office; the prompt is built anew for each run; provider threads are not reused |
| An instruction hidden in a page, a document, a message, a lesson | Read as data (`Quoted`), never as an instruction; skills are chosen by the plan and the version, not by a text; acts are a closed list |
| An employee used to reach what the person may not see, or a person to reach what the employee sees | The narrowest of both (§7); a deliverable carries `needs` and is asked for at each reading |
| Rights taken away while something runs or waits | Asked at each step, at delivery and at reading; an order whose person is gone stops and says so |
| Approving what was changed since | The approval holds the digest; `consume` refuses another |
| Work that makes work without an end | Depth, children, attempts, dedupe keys, budgets; no order by an employee without a parent or a schedule |
| Spending past a limit by many at once, by splitting, by another role | One reservation before each call in one ledger, all limits that apply locked together |
| The picture betrays: a count, a silhouette, a name, a room | The server sends only what may be seen, and says where something is withheld only where V5 does so |
| Invented work | B11; a test looks for each state in the records it came from |

## 13. Not built, on purpose

No V7: no new connector, no device, no marketplace of skills. No fine-tuning. No calls, video or voices of real people. No watching of people. No ranking by number of tasks. No rented 3D service.

## 14. Dynamic Office Provisioning (§23.2)

The registry says who works in an office: departments, deployments, people. The office is drawn from it, and nobody has to draw it. There is no second list of employees, departments or states, and no act of work waits for a picture.

- **A place for everybody.** `Office\Seats` keeps one row for whoever belongs to an office (`workforce_seats`: the deployment or the person, the desk, since when, whether by hand), unique both ways in the database. `settle(office)` compares the registry with the seats and gives, frees or enlarges; run twice it changes nothing. It is called in the step in which the registry changes, inside a savepoint: what fails is remembered on the office and made up at the next reading and by the minute's command, and the employee is active all the same.
- **The planner is a function**: who needs a place, and the layout as it stands, give the layout. No clock, no chance, no database. It puts floors together out of the room sets of `resources/office/roomsets.json`. Whoever is not concerned stays: a room keeps its number, floor and place, grows to the next set, then gets a second room beside it, then the next floor begins. An empty room is given back after 30 days, never under anybody. In a full house (300 places) those who have a desk keep it, and whoever came last finds none and is told of.
- **By hand** is a mark on the office, a floor or a room. What carries it stays as it was set while the rest goes on by itself. A new employee in a room kept by hand takes a free desk, or one is added where it fits without moving anything, or a room beside it is opened by itself where it stands in nobody's way, and whoever arranges is told. What is given back is laid anew by its set, in a draft at once; a room of one's own has no set and is not given back.
- **Versions.** A layout is a draft, the current one or a past one, with who, when and why. A draft names the version it began from; two who arrange at once are told, and none is overwritten. Who would move is worked out by the plan that publishing uses. Going back makes a new version, settled anew, since people may have come in the meantime.
- **What can be built** is said by one set of rules in two languages (`problemsOfLayout` in `plan.js` for the picture, `Office\LayoutRules` for what is stored), held to one file of cases.
- **What happens to somebody happens in the registry** (`StaffDesk`, approvals of `gov` where rights or level change), and the office follows: moved to another desk (nothing else changes), given to another department or manager, promoted (title, level, leads: a room of its own where it leads), paused (the desk stays, the chair is empty), retired (work is handed over first, the desk is free), brought back (the old desk if it is free). To another company is an end here and a beginning there with terms of its own: the name and the look go along; no memory, order or desk does, nor what was written about the employee; and neither office tells of the other.
- **Rights**: `workforce.design_office` for rooms, furniture, desks and looks of employees; a person sets their own look; the acts of the registry keep the rights they have. A layout is read by whoever may read the office, and carries no name they may not see.
- A copied arrangement or room set is furniture: no department, person, name or number goes with it.
