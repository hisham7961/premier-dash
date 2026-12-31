# The workforce center on the phone

One entry of the menu leads into it. Every page stands on one frame (`workforce_page.dart`), which draws the
navigation of the center, the office in view, what the page is narrowed to, the saved views, the choice between
the office and the management view, and why a page stays closed. A page draws its regions and nothing else.

## Adding a page

1. Its address, by its id, in `lib/models/workforce_pages.dart`. Both are the server's (`WorkforcePages.php`),
   and `reader_pages_test.dart` compares the two.
2. Its row in `pages/<piece>.dart`, with the name, group and filters it has in the web's
   `lib/workforce/pages/<piece>.js`. A record stands `behind` the page it is opened from. `whose` says what it
   reads: one office (as it is without a word), what is the reader's own, or the center itself.
3. Its words in `lib/l10n/workforce/<piece>.dart`, in both tables. What the web already says is taken from it with
   `node tools/v6/phone_words.mjs`, so that the two never differ; `strings_parity_test.dart` holds both tables.
4. `python3 tools/v5/phone_waits.py`, which takes the page off the list of those still to come.
5. Its screen, a `StatelessWidget` like this one:

```dart
Widget build(BuildContext context) => WorkforcePage(
  page: 'workforce.employees',
  auth: auth,
  filters: filters,
  regions: (context, office) => [EmployeesList(office: office, filters: filters)],
);
```

`office.desk` is what a repository is made with: it names the office in every address, and an answer that comes
after the reader went on to another office is dropped. `office.isNarrowed` tells an empty list from a list
nothing matches; `office.way` is the view the reader chose. What a link narrowed the page to goes through
`office.stillFor(…)`: another office takes along no department, role, work or chosen person. No page writes `/workforce/offices/` itself.

## The shared parts (`parts/`)

| File | What it draws |
|---|---|
| `who.dart` | Who somebody is. An AI employee is square with a mark, a colleague is round, and the word stands beside it |
| `states.dart` | Every state by its shape and its word; one this app does not know is said to be not known |
| `amounts.dart` | Steps, levels, a limit and what is used of it; charged, estimated and held stay apart |
| `moments.dart` | When something was, and one line of what happened |
| `work.dart` | An order, a result, a review, an approval; due days, priority and risk |
| `asking.dart` | Asking for a reason, for somebody, and holding or lifting |
| `questions.dart` | A long form, one step after another, with each refusal at its box |
| `foot.dart` | What may be done about a record, at the foot of its page, in reach of the thumb |

What nobody has counted is said to be not known and is never a nought. What may be done is what the record
says in `may`; the phone works out no right, no state and no sum.

## Writing and knowing (`studio/`, `skills/`, `memory/`, `people/`)

- `studio/step_asks.dart` holds what each of the ten steps asks and what it sends. A new employee, a version and a
  template use the same questions; `InSteps` shows them one at a time.
- A step is saved with the version it was read in. Where somebody else wrote meanwhile, the page shows theirs and
  keeps what was typed until its reader chooses.
- What may be done with a skill or with something remembered comes with it in `may`: `skill_acts.dart`,
  `memory_acts.dart`.
- `memory/memory_words.dart` tells whose an item is and what stands in its place where its words are not told.
- `people/hand_over.dart` names who could take over. Somebody's work, what they answer for and what they were to
  review go to whoever fits each, and what stayed is said with its reason.
- Work is given from anywhere with `giveWork` (`work/give_work.dart`): one page, whose foot says over its button what
  follows (`SaysItsActs(says:, isMain: true)`, for every page that is there to be sent); `WorkOfSomebody` and `ResultsOfSomebody`
  (`work/work_of_somebody.dart`) are the work and the results of one employee or colleague on their page.
- `orderActs` (`work/order_acts.dart`) and `projectActs` (`plan/project_acts.dart`) offer what `may` lists. They read
  `seen` when they send, so that after a refusal the second press goes with what the page has read again.
- What is known of a request is only added to with `andKnown` (`plan/plan_words.dart`).
- The words of the web come from `tools/v6/phone_words.mjs`. What the phone says alone, or in its own way, stands in
  `l10n/workforce/*_phone.dart` under `workforce.phone.`

## Messages, meetings, talking (`talk/`)

- `MessagesAbout({'kind': 'order', 'id': 4, 'name': …}, office:, auth:, filters:)` (`message_parts.dart`) is what was
  written about one thing, on the page of that thing. `writeAct` and `writeMessage` (`write_message.dart`) are the one
  form a message is written in, `/workforce/messages?to=d12` opens it from a link.
- A meeting is drawn from `minutes` alone: `recordOf`, `answersTo` and `onTheirOwn` (`talk_words.dart`) put what the
  server recorded in its order and add nothing. `meetingActs` and `pointActs` (`meeting_acts.dart`) draw what `may`
  lists and read `seen` when they send.
- `TalkWith(12, one:, office:, auth:, filters:)` (`talk_with.dart`) is the talk with one employee. It opens
  `ConversationScreen`, the one conversation of the app, about that employee; there is no second one. What an answer
  offers as work is given by `AnswerOffer` (`legal/answer_offer.dart`).

## In time (`ops/`)

- `OpsRepository` (`data/workforce/ops_repository.dart`) asks through `LastAnswers`. An answer that is not new carries the
  moment it came: a page draws `OldNote(answer)` first and offers no act while `LastAnswers.heardAt(answer)` is not null.
- `needsSomebody` and `howItRuns` (`ops_words.dart`) say which number stands under which question and in which order.
  `CountLine` leads each to `listOfCount('work.stuck')`; a number the server did not give is said to be unknown.
- `TowersBeside` is the tower of each office of the reader, asked once for all of them of `mine/tower`. What it opens names
  its office (`?office=…`), and a moment of an office among others is told under an `OfficeTime` of its own.
- A moment is told by the clock of the office in view: the frame puts `OfficeTime` round every page and `momentOf`,
  `hourOf` and `SinceWhen` read it, in a sheet too. Where the server wrote beside a moment what the clock of its own place
  shows, `momentOf(context, at, there)`, `thereOf(context, there, at)` and `SinceWhen(sinceThere: …)` draw that, for the
  app knows no time zones. `ageOf` measures between two moments of the server.
- `rhythmSaid(strings, schedule)` is the one sentence of a rhythm. `NextTimes` asks `schedules/when`, which keeps nothing.
- `setSchedule` (`set_schedule.dart`) are the questions for a new one, for one that would fit and for one that is changed.
  Of one that is changed only what the reader touched is sent, so that a second press after a 409 undoes nobody's work.

## Tested, taught, told (`academy/`)

- `AcademyRepository` (`data/workforce/academy_repository.dart`) asks for all of it. Who may use what is `holds` of the
  answer and is never worked out from a test. `markFor(strings, 'verdict', said)` (`academy_words.dart`) gives a state of
  the server its shape; what was not run is neutral, never red.
- A form that is long goes step by step with `QuestionsScreen` (`parts/questions.dart`), opened by `askInSteps`: what was
  typed stays, `boxes` says which question each refusal of the server is about, and that step opens again. After a 409 it
  reads the record anew and keeps what was typed over it.
  It stays in the office it was begun in (`WorkforcePage.isAForm`), and the bar above only names that office.
- A sheet of `askAct` or `askedIn` takes `boxes` as well.
- `GiveRemark(academy, order:, result:)` (`give_remark.dart`) stands under a result, in two touches. `TestedPart` is what
  an employee was tested on and taught, on its page. `/workforce/lessons?result=9&of=4` and `?decision=3` open the form of
  a lesson that stays tied to them.
- `may.approve` is false for whoever wrote it, and `waits_for_another` says why: `aboutOwn` puts it in words.

## The office (`office/`, `lib/ui/office/`, `lib/models/office/`)

- The picture is made of small pictures the engine of the web takes of its own furniture and people
  (`node tools/office/phone.mjs`, into `assets/office/`); walls, floors, glass and light are painted here. Whoever
  changes furniture, people or the light of the web runs it again. The files are never touched by hand.
- `HousePlan` (`models/office/plan.dart`) reads a layout, `WaysOfFloor` finds the ways over a floor. Both are held by
  the cases of `backend/tests/fixtures/office-layouts.json`, which the server and the web read as well.
- `OfficeWatch` (`state/office_watch.dart`) follows one office: what changed, as often as the server says, and nothing
  while nobody looks. `OfficeSession` is what somebody has open of it, `OfficeLife` who stands where and who walks.
  Nobody walks of themselves: only a figure whose place the server changed, or one that brings something.
- `OfficeStage` draws a floor or the house, `OfficePlan` and `OfficeList` say the same without the picture. A state is a
  sign with a shape and a word, never a colour alone. `handsOf` alone says when somebody has nothing in hand.
- `FigureView(look, label:, height:)` is one figure as it looks, `HouseMark` a house as small as an icon.

## Links

Every link the server names goes through `workforceLink` (`workforce_links.dart`). It asks first whether the reader
has the page, carries the office and the filters along, and opens nothing the phone does not have.

`workforce_shared_parts_test.dart` holds the rules above; `test/workforce_screen.dart` opens a page for a test
with an office, and `test/workforce_answers.dart` holds answers in the shape the server gives them.
