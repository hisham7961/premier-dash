# What stands, and how it is called

One page for whoever builds the next piece, in place of the pieces before it. The design is `../ARCHITECTURE_AND_REUSE.md`; a signature is one `python3 $S/tools/sig.py FILE` away, an address one look into `docs/openapi.json`.
Everything below is under `App\Domain\Workforce` unless it says otherwise. Every contract of `Contracts` is bound from the first day: what a piece does not answer yet is answered by `Missing`, which allows nothing, passes nothing and says why. Each engine answers a list of problem keys, `[]` when it happened, and has its sentences in `lang/{en,ar}/workforce_<piece>.php`; `Refusal::because($problems, 'workforce_<piece>', 403|409|422)` turns them into an answer.

## Entering an office
- **A request**: the address goes into `routes/workforce/<piece>.php`, which gives back `['office' => fn, 'center' => fn, 'mine' => fn]`. Behind `office` one office and its companies are in scope, and `{deployment}`, `{order}` … of another office are 404. Behind `mine` the open offices of the reader, behind `center` none.
- **A job**: `OfficeContext::within($officeId, $userId, fn (WorkforceOffice $o, User $u) => …)`; rights are read anew, `OfficeIsClosed->why` says why not. `->as(ActingFor, fn)` for the work of an employee: without it nothing is charged to anybody. `->upkeep(fn, ?$office)` for a sweep nobody stands behind.
- **Whether work may go on**: `WorkforceSwitch::worksFor($office)`. `isOnFor` only says that it may be read.
- **Who acts**: `ActingFor::person($user, $office, ?$order)`, `::employee($deployment, $onBehalfOf, $office, $ceiling, ?$order)`; `->actor()` for an event.
- **A ceiling**: `App\Domain\Access\AuthorityCeiling::within([...permissions], fn)`: inside, nobody holds more, the owner included. A job or notice put on the queue inside runs without it and has to set it again. Choosing who is told or who may approve belongs outside. `User::actsAsOwner()` is for what an owner may do without a named right.
- **Somebody named by a number**: `OfficesInReach::person($id, $officeId)`; whether they reach the office: `->reaches()`.
- **The day of an office**: `OfficeClock` (taken from the container): `->today($office)`, its zone `->zone($office)`. After 21:00 UTC the day of an office in Kuwait is another than `now()`: a test that names a day asks the clock of its office.
- **The trail**: `OfficeTrail::write(...)`, always: it names the office, and `Access\OfficeDoors` then shows the entry only to whom the office is open.
- **An event**: `OfficeEvents::tell($office, new OfficeEvent(EventType::…, $actor, deployment:, order:, run:, …, facts: [...]))` inside the transaction of the change. Facts are the keys of `EventType::facts()`, values are codes and whole numbers, never a sentence.

## Employees (`Staff`)
- `StaffDesk` is the only writer: `draft, rename, newVersion, write, discard, move, moveVersion, place, wouldChange`, and to read `missing, trial, may, openOrders, pool`. `StaffMoves` is the closed list of moves, each with the permission it takes.
- States: draft, testing, in_review, approved, active or limited, suspended, retired. `limited` is what passed only part of its tests.
- `$deployment->isAtWork()` asks state, days and that somebody who reaches the office answers for it. `isSetToWork()` is the state alone; so is a query on the column.
- Whether a version is tested: `StaffDesk::trial($version)`, never `Trials::last()` alone.
- Rows have a lock: employees, departments and colleagues take the `lock_version` that was shown (409 `changed_meanwhile`). Hand in a row read fresh.
- `Terms::read($version->terms)` is the one typed reading of the terms; `Terms::between($a, $b)` says what changed and what of it is material. `TermsCheck::over` is the one check.
- `TemplateCatalogue`: 53 roles in 10 departments, `resources/workforce/roles/*.php`; `DEPARTMENTS` are also the words of the rooms.
- **A new permission** goes into one half of `Staff\RightsOfEmployees` (an employee may hold it, or people only).
- `DepartmentDesk`, `PeopleDesk`: departments and people of the platform as colleagues. `standsAs()` null means that nobody said, and is shown so.
- Name, face and link of whoever it is: `Who`.
- **Whether somebody still belongs to an office** (reaches it, last day not over): `StillHere`. Whoever names a person to manage, review or answer asks it.
- A change of place is told by `StaffEvents::placed` with what of it changed and why (`EventType::DeploymentPlaced` is version 2). Reasons of acts on an employee are kept in `workforce_event_reasons` and never written over: `EmployeeHistory`, `GET deployments/{d}/history`, shown by `components/workforce/people/HistoryPart`.
- **Whoever changes the name or the place of an employee calls `VersionRequests::renew($office, $deployment)`** in the same transaction: a waiting approval is of the name and place that were read.
- Promotion (`PromotionOfAnEmployee`), handing over open work and reviews (`Handover`), leaving (`PeopleDesk::leave`). Work goes to another reviewer only through `OrderBoard::reviewsNow`.
- `WhoWorksOn::find` (which employees stand behind an assistant, an officer, a task, a decision) needs its reader.
- On the web: `MoveDialog` and `MoveChanges` before any move of an employee; a part of the page of an employee is one line in `lib/workforce/employeeParts.js`.

## Writing an employee (`Studio`, `../WORKFORCE_ORGANIZATION_AND_STUDIO.md`)
- `Beginnings::asked` turns a role, a template, a copy, a shared one or nothing into an `EmployeeDraft`; there is one address that makes employees, `POST employees`.
- `Builder::of` is a version in ten steps with what is missing; `Preview::of` asks the `Resolver` itself (`wouldBe`), never a second list; `Comparison::of` is what the approval center shows as `about.compared`.
- `Approvers`: who was named for law, audit or finance approves its employees, and nobody else; with nobody named, whoever governs. `whyNot`, `whyNotInto` (somebody with terms in force coming into such a field), `whoCan`. The field follows from the skills as well as from the role.
- `$version->writers()` and `writersUnapproved()` say whose words it holds, also through copies and templates: nobody approves their own.
- `Proposals::in` reads which staff an office could do with and makes nothing; `ProposalAnswers` puts aside, takes back, takes up.
- `WordsThatGive::in` finds instructions that read as a permission. What slips past opens nothing.
- What was refused is written on: `StaffDesk::mayGoOnFrom($version, $office, $by)`, told as `next_version` in `may` of a version; the next one begins with the same words (`POST deployments/{deployment}/versions`).
- The choices of the studio say for each skill in `asks` what its rights are, what the act takes that it ends in with them (`SkillDesk::takes($skill)`), and in `more_with` with which it says more.
- A link begins somebody: `/workforce/studio/new?from=role:{key}|template:{id}|copy:{id}|shared:{id}|own`; a new version of somebody at work: `/workforce/studio?change={deployment}`.

## Work (`Orders`, on the one task board)
- Give: `OrderBoard::give(new OrderDraft(title, purpose, to, …), ActingFor)` gives `Given {order, created, problems}`; the same work asked twice is one order. An alert gives `about` and `evidence`: it is taken up again only on other evidence.
- Every change goes through `OrderBoard` (`move, needs, answer, redirect, reassign, start, pause, goOn, cancel, reopen, close, stopped`), `$seen` is the `lock_version`. `OrderMoves` is the closed list. `Stage::Completed` needs a result that passed.
- An approval that was given: `move($order, Stage::Queued, $by, facts: ['approval' => $id])`; its aim must be the present one.
- To hand work on asks on every page the same: `handsOn(rows, order, …)` of `lib/workforce/work.js`, `handsOnAsks` on the phone, out of `GET whom`. Who takes work of an employee names who looks at it then. `reviewer` of an order is whoever was asked for the look, else who the order names, and `mine` of that person has it.
- To be found by the search of the center: tag `Contracts\Searched`.
- Who has a task, for older pages too: `WhoHasIt::of($task, $reader)`. A task of an employee says so by its name in the language of the reader.
- `premier:before-older-release --to=v5|v4` hands the work of employees to whoever answers for them.
- Work that waits for a yes and is given another aim, day or employee: its request is withdrawn and asked anew, and a result made for the former aim goes back. Held by `ChangedWhileItWaitsTest`: whoever adds something that waits, or a way to change what waits, adds its case. Whatever waits has an end, whoever leaves and whatever is turned off meanwhile: `NothingWaitsForEverTest` walks it from lists of kinds and events, and `EVERY_PAIR=1` walks each with each. Work of somebody who is gone is done in the name of whoever hands it on (`OrderBoard::reassign`), a project in that of whoever plans it anew, a meeting is led by whoever governs.

## Doing it (`Work`)
- `Runner::begin(order, acting)` puts it in the queue, once; `stop(order, acting, why)`: with a reason of the board the run ends, with any other it lies by and goes on from its last step once nothing holds it. Whoever holds something moves nothing on the board.
- What a run made counts only when it passed its checks and the look it needs. What an emergency stop met waits for a person; what was called off is kept back (`Deliverables::calledOff`).
- Before an earlier answer is given out again: `SkillDesk::whyNot(acting, skill, input, restsOn)`.
- An order that asks, waits for a yes or for the budget of the next day uses up no attempt.
- What stands in the way of work, whose it is and where it is given: `Governance\WaysOut::of(reason, office, reader, who, person, skills)`, and `WaysOut::need($need)` for a thing an office has not got. Answers carry it as `ways`; a right is named only to whoever governs, appoints or lacks it. Pages draw it with `WaysOut.vue`, the phone with `ways_out.dart`.
- `WorkResult::read($deliverable->content)` is the one reading of a result; how something was worked out carries `is_an_aside` and stands last.
- What to know for plans, meetings, schedules and reviews: `docs/v6/ORCHESTRATION_AND_HUMAN_AI_COLLABORATION.md`.
- A result as a file is `ResultFile::build($made, $table, $locale, $format)`: a document, a workbook with a sheet for each table, or lines. Any report may give whole tables to a PDF or a workbook: `is_of_tables` with `BundledTable`s as rows.

## Several pieces of work under one plan (`Plans`, `../data/chief.md`)
- What a request would become, without keeping anything: `Planner::for(request, ActingFor, known)`. To begin one, also from an alert, a meeting or a schedule: `ProjectDesk::open(request, ActingFor, known, about, begins)` with `came_from` and `came_from_id`; the same person asking the same is led to the project that is open. `begins` begins only what is routine and what the Chief of Staff may.
- `Plans\Book` alone moves a project, `ProjectDesk` writes its versions, `CarriesOut` the work behind a step. A version never changes once it is written, and a yes is a yes to that version or to that one result.
- The least risk of a kind of work and who decides on it stand with `Work\Method`. A plan may put the risk up and never down.
- A legal or strategic result is decided at the gate or on the board: `lies_with` leads there. `Strategy\Contracts\TheBoard::takeBack` takes a question off it that is not asked any more.
- On a page: `components/StepGraph.vue` for steps and what waits for what, `components/workforce/plan/PlanSteps.vue` and `PlanPart.vue` for a plan, `lib/workforce/plans.js`. From elsewhere: `POST projects` with `request` and `known`.

## Whether it is good enough (`Quality`)
- `Contracts\Gates` runs before a result counts; `ReviewDesk` asks for a look and takes a verdict. Never judge a result anywhere else: lead to its review.
- Who may look: `WhoMayReview::keepsFrom(review, person, …)` and `keepsEmployee`, asked wherever a review is given, shown or handed over. Nobody looks at what they made, asked for or lead, unless there is nobody else, and then the review says so.
- An engine is asked again in the name of the same people; where whoever did the work left since, or is held after it was finished, for the person alone it was done for. To be refused is no answer: `the_engine_was_not_asked_again`, which an employee that looks leaves to a person. Stopped in the middle of the checks, `HeldMeanwhile` comes out of `Gates::look`, nothing is said about the result and it is looked at another time.
- Which kind of work: `KindOfWork::of(skill definitions, department key)`: law, finance, research, data, other. Which model is good enough for it: `ModelFit::table($office)`; another than the first of a profile: `ModelFit::choose(kind, profile, classification, allowed)`, null leaves it to the profile. The words of a result are asked that way.
- On a page: `<WorkQuality :order :result />` in `components/workforce/shared/`; checks and one review as `CheckRows` and `ReviewSaid`.
- Measures come from `MeasureCatalogue` with their sample. What cannot be measured is `unavailable` and never nought; nothing is sorted or ranked by a measure.
- An advice on the staff has a key, a form it opens (`AdviceTaken::formOf`) and a note. A page that is such a form takes `advice` from its address and sends the note back once its act is done: `useAdvice()` on the web, the mixin `TakesAdvice` on the phone. The server looks for itself whether it was done.
- What an employee does behind a record of an older center is told by `WorkforceWorkView` and drawn by `WhoWorksOn`; behind a task by `GET mine/work-behind`.

## Talking and meeting (`Talk`)
- The conversation of the platform stays the only one: `POST /ai/conversations/ask` with a `context.kind` of `workforce_employee`, `workforce_assistant` or `workforce_meeting`; `Ai\Chat\Colleagues` answers for them. Without a model an employee answers out of its records. What it cannot answer becomes one offer, and one offer is one piece of work.
- A message: `Talk\Messages::send(MessageDraft, ActingFor)`. A meeting: `Talk\MeetingDesk::call(MeetingDraft, ActingFor)`. Both give back the record, or in codes what stands against it. A message goes only to those who can open what it is about.
- What really runs now, in which room and who has a part in it: `Talk\GoingOn::in($office)`, one query however many there are. Minutes: `Talk\Minutes`; what came out of work, in words for a reader: `Talk\WhatCameOut::of(orders, reader)`.
- **What is private stays private at every door**: the work of a personal assistant belongs to its person, what a meeting gave to whoever may open it or has a part in that work. The rule stands in `seenBy(User)` of `WorkforceOrder`, `WorkforceDeployment` and `WorkforceReview`: every list, sum of lines, search or notice that names one of them asks it.
- What became of somebody's part of a meeting: `gave`, `works_on_it`, `waits_for_somebody` with its reason, `gave_nothing`, `could_not`, `not_asked_yet`.
- Nobody decides in a meeting what they proposed there, but the owner. A legal or strategic decision is never made in a meeting: the point leads to where it is.
- On a page: `<TalkWith :employee />` beside an employee, `<MessagesAbout :about="{ kind, id, name }" />` on what is written about, `useWriting()`, `useRecords()`; `ChooseWho` takes `several`, `FormFields` the type `moment`.

## When it begins, and what is done after a failure (`Rhythm`, `Recovery`, `Tower`, `../OPERATIONS_RECOVERY_AND_QUALITY.md`)
- A schedule: `Contracts\Schedules` (`follow, next, add, change, turnOn, end`), kept by `Rhythm\ScheduleBook`. When something comes next is said by `Rhythm\OfficeHours::next()` alone: clock, weekend and quiet hours of the place.
- Something happened that an employee may begin at: `Contracts\Triggers::heard(new Heard(...))`. What there is to hear of stands in `Rhythm\TriggerCatalogue`: a new event gets its line there, with both names and what it is about. The same change told a hundred times is one piece of work.
- Neither an hour nor an event gives a right: work begins with the rights of whoever turned it on, asked for again when it is due.
- What is done after a failure is one table, `Recovery\WhatIsDone::TABLE`, each line with its test and its words. Whose turn it is when much waits: `Work\RunTurns::claim()`.
- The towers of all offices of a reader beside each other: `Tower\OfficesBesideEachOther`, `GET mine/tower`, `TowersBeside.vue`. `Tower::counts($office, $reader, $only)` takes the keys that are wanted, and `Tower::numbers()` asks how many each is in one question. `listOf(count, office)` leads to a list in another office.
- A piece that has something for the control tower tags a class with `Tower\TellsTheTower` (`group, counts, lines`); each number leads to the list behind it.
- On a page: `lib/workforce/ops.js` (`rhythmOf`, `clockOf`), `useScheduleActs`, `ScheduleRow`, `StateMark` of `schedule`, `turn`, `heard`, `look`.
- An hour or an event may begin a project (`does: project`, only where the Chief of Staff is asked): `ProjectDesk` makes one for the same hour or alert, and `came_from` leads back. What a critical alert waits for is asked of `Waking::whatWasHeardWaitsFor()`.
- What wakes an employee is asked again before work is planned: an alert that was called false or settled meanwhile begins nothing (`Rhythm\Triggers::OVER`). What already began goes on until a person ends it.
- Whatever is critical begins first, and never twice in a row from one office (`Work\RunTurns::claim()`).

## What an employee is tested on, taught and told (`Academy`, `../MEMORY_ACADEMY_AND_EVALUATION.md`)
- Whether it passed: `Contracts\Trials::last(version)`; to have it tried: `run(version, exercises, by)`. An exercise is really carried out by the employee in an invented office that is taken back afterwards (`Academy\Place\PlaceOfPractice::with(terms, ofAGroup, fn (Practice, TakenBack))`), so nothing of a test is left but its result, and no real record is ever read.
- An exercise has its reckoning, made by hand from the books of that office (`resources/workforce/academy`), and the points that have to come. A skill gets one with it, or `EveryRoleIsTriedTest` says so; a role holds what its skills need, or `EveryRoleIsReadyForItsWorkTest` says so.
- What only a group can use (`SkillDefinition::isOnlyForAGroup`) is left out by `TermsCheck::over` where a role becomes the terms of an employee of one company. What a role watches outside the books, its site, channels and words of others, is laid out by `Academy\Place\PresenceOfInvention`.
- Cases by which employees are judged, with the answer worked out by hand: `resources/workforce/judging/*.php`, `php artisan premier:workforce-cases --write=../docs/v6/data/cases.md` after any change of them.
- What people say of a result: `Contracts\Feedback::give(ActingFor, Remark)`. It changes nothing until a person makes of it a correction, an exercise or other terms. On a page: `<GiveFeedback :order :result />` on the page of the result; from a talk, a message or a meeting the way leads there.
- Papers (`Materials`), exercises (`OwnExercises`) and curricula (`OwnCurricula`) of an office hold once somebody else than their writer said yes. A lesson (`LessonDesk`) is adopted by somebody who wrote none of its words, and is as closed to a reader as the work or the decision it came from (`WorkBehind`).
- On a page: `components/workforce/academy/TestedPart.vue` on the page of an employee, `useExerciseActs`, `useLessonActs`; from elsewhere `/workforce/academy/employees/{deployment}` and `/workforce/lessons?result=…&of=…` or `?decision=…`.

## Skills (`Skills`)
- `SkillDesk::use(ActingFor, string $key, array $input, ?Pulse): SkillResult` is the only way to run one. `SkillCatalogue::{all,get,has}`; whether one is ready in an office for a reader: `SkillStandings::in($office, $reader)`.
- A result says `state, why, figures, tables, findings, sources, coverage, unknown, made, words`; for people `Told::result`, for a model `Told::forAModel` and nothing else.
- Skills another piece answers: implement `Skills\AnswersASkill` and tag the class; until then they say `its_piece_is_not_there`. `chief` answers `open_task` and `ask_approval`, `ops` `schedule_work`, `quality` `review_work`, `talk` the rest (`message_a_colleague`, `notify`, `listen`, `speak`).
- A skill is on only after a review with a password, version by version. It is used in every office: `SkillRegister::isDecidedBy($user)` says who reviews it or turns it off (`OfficesInReach::holdsInEveryOffice`, or `workforce.administer`), and the answer says so in `may`.
- What was lent for some kinds of data only (`GrantsInForce::fields`) is cut by `Governance\FieldsLent::only($result, $may)`, and the result says what was left out. A table whose text column holds a name under a new key adds it to `FieldsLent::OF_NAMES`.
- A role names keys of `SkillCatalogue` alone, and asks for every right its skills take (`TemplateCatalogueTest`). A new skill goes into a role as well.

## What may be done (`Governance`, `../GOVERNANCE_ISOLATION_AND_APPROVALS.md`)
- Before **each** step, inside `OfficeContext::as($acting, …)` and outside a ceiling of your own: `Contracts\Capabilities::of($acting, $act, ?$skill): Verdict`. The acts and their levels are the closed list `Acts`; what stands in `NEVER` has no code behind it anywhere. Never remember a verdict.
- `Verdict::needsAnApproval()`: move the order to `needs_approval` with that reason and `facts: ['acts' => [$act]]`. The request is made by itself, its yes queues the order again and `WorkApprovals::covers($order, $act)` holds until plan, aim, input or employee change.
- Work of the kinds `scheduled`, `event`, `self_initiated` is done by itself: from level 3 on the act has to stand in `may_begin`.
- `Contracts\Holds::on($acting): ?Hold` for a pause or a stop; `HoldsInForce::since($acting, $began)` before a result is handed over. A completion after a stop goes to a person.
- `Contracts\Grants::besideTheCeiling($acting, $act)`: what was lent for a time and for this act. Put it beside the ceiling. Without an act only what was lent for any.
- Whoever is let go takes along what was lent to them, what was asked for them and the hours set for them: `StaffDesk::retire` calls `GrantDesk::leaves` and `Contracts\Schedules::leaves`. A new thing that waits for somebody is given back there too.
- One gate and one table for approvals (`ApprovalGate`); the approval center of an office (`ApprovalCenter`, `GET approvals`) is a view over it. Whoever asked, prepared it or is worked for never answers. Level 3 and 4 take `workforce.govern` beside `workforce.appoint`.
- Research, provider and model have one switch each: `SwitchDesk`.
- The approval center holds every request of the company, of its books and, in the office of a group, of the group; `GovAnswer::requests` tells each with `of` (`workforce`, `law`, `strategy`, `business`) and `to`, the page it is decided on. A new operation is there by itself (`every_kind_of_request_of_a_company_its_books_and_its_group_stands_there_by_its_name`); what a page of the business decides is named in `ApprovalOperation::OF_THE_BUSINESS`.
- A rule is about one brand or one activity as well (`WhatItIsAbout`); of a plan the approval center shows each part with whom it goes to.

- Where no page opens: `php artisan premier:workforce-stop --by=NAME [--office=N] --because=… --write`, over the same `HoldDesk`. What waits on the way back to an older release: `App\Domain\Platform\Upgrade\WorkSetAside`; a new table or word an older release has no place for goes in there, and `tools/upgrade/rehearse.sh` says whether it does.

## Money (`Costs`)
- `PursesOfRuns::ofRun($run, $acting, $estimate)`; before each step `allows(Amounts)`; on no, `why()` becomes the reason of the order and `again()` the time to look again; `close()` at the end.
- Nothing is paid until a budget of the office that names the provider is in force. Without one, engines go on for nothing.
- `Ledger::of($office, 'order'|'project'|'department'|'deployment'|'run', $id)`; charged, estimated and held stay apart. In a page only with `workforce.view_costs`.
- Who is free and what waits: `Load`.
- What a model was paid for is kept until its run is over (`Ai\Budget\KeepsPaidAnswers`): the next worker takes that answer, and nobody pays twice. Which models an employee may use is held where money is set aside (`WorkLimits::modelsOf`, `NoModelForIt`).
- A file about an office leaves through `Http\Support\FileOfAnOffice::make(...)`: every company behind the office is on it, and its rights are asked again when it is fetched.
- Before measures are shown to a person: `Quality\MeasureRecords::openToTheReader()`.

## What is known (`Knowledge`)
- `Recall::for(ActingFor, string $about, RecallLimits)`: only what the person and the employee may read, with its source. Call it outside a ceiling of your own.
- `Keeper::propose|remember(ActingFor, ToKeep)`: what an employee calls a fact is kept as an inference until a person says otherwise.
- `Known::kind` `work` is finished work in the words it was asked for: no fact, and its result stands behind `link`. `Known::isCut`: only the beginning fitted. `RecallLimits` with room for at least two.
- A refusal of `Keeper` is no success: `said_already`, `waits_already`, `begins_later`, `held_up` (the employee does not work now), `source_moved_on`.
- A new kind of record to be recalled: a class with `Knowledge\Source`, tagged with it.
- Words for a model: `ToldToAModel::of(...)`: names and ways to reach people are out, text is fenced as data.

## The house of an office (`Office`)
- `Seats::settle($office, $why)` after every change of the registry, inside its transaction; it never throws. `Seats::of($office)`: who sits where.
- `LayoutDesk` (draft, publish, go back, marks by hand, desks put and exchanged) and `RoomSetDesk` are the only writers besides; looks: `Staff\Looks`; into another company: `Staff\StaffTransfer`.
- `HouseRule`, `LayoutRules`, `LayoutPlanner`: the rule of the floors and the law of what can be built, the same as `resources/js/office/plan.js` and `samples.js`; both read one file of cases, and both change together.
- What a move would do, with desk and work in hand: `GET deployments/{d}/moves`.
- What was arranged by hand and is given back is laid anew by its set, in the modes and in a draft alike; a room of one's own is not given back. A draft reads against the version it was begun from (`from`), and `would.move` names everybody whose desk changes.

- On a page: `HousePlan` (`layout, seats, label`) and `lib/workforce/arrange.js` (`namesIn, desksOf, sittersOf`); the draft of the workshop is `useOfficeDraft`; a figure from near `FigureStage`, the choice of a look `LookChoice` and `WhoFace pictured`.

## Who is where, and what they do (`Office\Projection`, `../OFFICE_DESIGN_AND_STATE_MAPPING.md`)
- `Office\StateMapping` is the one table from a record to state, posture, mark and place, `Office\Projection` the one answer about an office: `GET offices/{o}/now`, `GET offices/{o}/events?after&known`, `GET offices/{o}/figures/{d12|u7}`, `GET mine/houses`. Whoever shows somebody at work anywhere takes it from there and makes up no state of their own. A new kind of record that moves somebody gets its row in the table.
- Work closed to the reader keeps its true state and tells no word more (`is_withheld`). A colleague is there only while they reach the office. `lib/workforce/office.js` `handsOf` says when "nothing in hand" may be said.
- On a page: `composables/useOfficePicture.js` follows an office; `components/office/{MarkSign, PlanDrawing, HouseFront, LeadLines}` are the drawn parts, on the palette `--hq-…`. Links into the picture: `/workforce/office?office=1&at=f2&picked=d12`.
- Every moment is told beside itself as the clock of the office shows it (`Picture::moment`, `OfficeHours::there`: `…_there`); a page shows that one.

## The picture (`resources/js/office`)
The engine knows neither the server nor Vue: `openOffice(canvas, …)`, `openTable(…)`, `office.arrange(…)`, `openWardrobe(…)`, and without three `arrangeFlat(…)`; what goes in and out in `contract.js` and the readme. Loaded only when it is shown. A layout that was read is never changed in place. To look at it: `node tools/office/look.mjs`.

## Pages
Shared parts, the frame and how a page is listed: `resources/js/components/workforce/README.md`. A page has its row in `app/Domain/Navigation/Pages/WorkforcePages.php` and none before it stands. Words in `resources/js/i18n/workforce/<piece>.{en,ar}.js`. The answer says in `may` what the reader may do: a button is shown by that alone.
A page that renews itself asks with `again()` of its resource and not with `load()`: where the server cannot be reached, the last that was known stays and is said to be old.
What is due says its day and that it is late in one way: `resources/js/components/workforce/shared/DueDay.vue` (`on`, `late`), from `due_on`, `due_clock` and `is_overdue` of the answer. A table is called by the heading it stands under (`table.named`), and a panel or form gives the focus back to what opened it: `node tools/screens/keys.mjs` walks the center by keys alone.
An hour in an office is told by the clock of the office: `OfficeClock::told()` goes with every office, `tellBy(zone)` of `lib/format.js` writes it. Whatever is pressed takes along the state that was read: `useWhatWasRead`. A table of a skill has words of both languages in a cell (`Reading::said($en, $ar)`).

## The phone (`mobile/lib/ui/screens/workforce`)
The frame, the shared parts and how a page is added: `README.md` there. A page of the server that the phone does not draw yet stands in `mobile/test/workforce_still_to_come.dart`, written by `python3 tools/v5/phone_waits.py`; words come over from the web with `node tools/v6/phone_words.mjs`.
Parts that others may use: `giveWork(page, …)`, `WorkOfSomebody`, `ResultsOfSomebody`, `CostOf`, `ReviewRow`, `CheckRows`, `TalkWith(employee, …)`, `MessagesAbout(about, …)`, `writeMessage(page, talk, …)`, `callMeeting(page, …)`, `calledWho(strings, who)`, `GiveRemark(academy, order:, result:)`, `QuestionsScreen` with `askInSteps` for a long form. Answers of the real shape for its tests: `node tools/v6/phone_answers.mjs <piece>`.
`LastAnswers` keeps the last answer of a page and says how old it is (`OldNote`), and no act is offered on it. The office is painted there from small pictures of our own engine: whoever changes furniture, people or light of the web runs `node tools/office/phone.mjs` again.
Hours of an office are written with `OfficeTime` and `PlaceClock`, never with the clock of the phone.

## How often the database is asked
- `Support\ReadOnce` keeps what was read for one step that only reads (a GET, one gate, one source of a recall, one figure) and never longer. `of(question, read)` for one, `among(question, ids, read)` for many in one go; between two steps everything is read again, so a right that was taken counts at once.
- Before a list tells its lines it says whom and what it will ask about: `ahead(people)` on `CompanyAuthority`, `LegalEntityContext`, `TwoPeople` and `OfficesInReach`, `Approvals\LooksAhead::lookAhead(requests)`, `WorkIsAbout::ahead`, `WorksToday::ahead`, `Results::ahead`. Each line then asks as before and finds its answer. An office that is read many times in one step: `WorkforceOffice::asItIs(id)`.
- `WhatTheCenterAsksOfTheDatabaseTest` counts every page over a few and over many records, `OffCostsNothingTest` what the older pages ask while the center is off or at rest: a new address goes into the first by itself.
- `tasks`, `approvals` and their events of the kind `workforce.` move nothing that is kept about the books (`Legal\Tower\RestsOn`): work of an employee throws no cash flow away.
- All of it is measured by one command: `tools/bench/workforce.sh` (`tools/bench/README.md`).

## Tests
The one way of the brief, with everything bound as in production and only the model prepared: `tests/Feature/Workforce/OneWay` (the whole way, what begins work, what is taken away in the middle, two at once) on `Tests\Support\TheOneWay`: `does(who, how, where, with)`, `in('theirs', …)`, `theClockComesBy()`, `betweenTwoSteps(…)`; `SeveralAtOnceTest::together` for requests, workers and clocks that are processes of their own.
Whoever adds a step to it adds a chapter to the story it belongs to, by the addresses the pages call, and closes it with `theyAgree(…)` (picture, events, tower and day against the records); `everyPageAnswers(…)` opens every new address by itself, with a record it names added to `TheOneWay::RECORDS`.
`Tests\Support\WorkforceWorld`: offices `$oursOffice, $twoBooksOffice, $ownBooksOffice, $plannedOffice, $theirsOffice, $groupOffice`, people `$owner, $insider, $stranger, $half, $adviser`; `employ`, `order`, `inOffice`, `pastTheDoors`, `putOffice`, `callAs`, `skillsAreThere`, `testsSay`. Beside it `WorkInAnOffice`, `SkillWorld`, `PaysForTheWorkforce`, `RemembersInAnOffice`.
`Tests\Support\FillsEveryOffice` puts a row of every kind into any office (`fillOffice`, `tellOf`), and fails by name for a table, a round of the clock or a word in an address it does not know yet: whoever adds one adds it there. The folder `tests/Feature/Workforce/Isolation` is made out of the lists of the product and tries it by itself.
The older pages beside the center: `OlderPagesTest`, and by hand against the code of the release before with `tools/release/ask.php --as=… --at=…` and `tools/release/compare.py … --exact`. What of the center has to be silent while it is off asks `Notifications\CentersThatAreOff`.
Take your permissions out of `ITS_PIECE_COMES` in `PermissionCatalogueTest`; a table stands in `docs/v6/data/<piece>.md` with the class and the name of its test; an address has its line in `GenerateOpenApi`; a limit stands in `docs/LIMITS.md`; states have their words (`EveryStateHasWordsTest`), acts on the trail their names (`ActsOnTheTrailAreNamedTest`).
