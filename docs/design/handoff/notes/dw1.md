# dw1: the academy, the studio, the skills and the rooms (24 pages) — notes of whoever holds the tree

## 29 December, second engineer (the first was cut off; no note of theirs came along)

Where it stood when taken over: all 24 lines in `docs/design/coverage/done/workforce.dw1.json` with question, leads, why,
seen and a sentence for each dialog/tabs/filter; none judged. The pages are rethought already (towers of skills, ring of
exercises, arc of a trial, road of the studio, paper beside its list, shelves of skills). `git log` ends for the piece at
`e09c10e1` (29 Dec 05:07). skills, skill, rooms, rooms.arrange, rooms.versions, employee.look, look had no proof away yet.

How to look: `xserve.sh dw1 8505`, then the helpers in the scratch folder (`snap.sh CORNER JOB…` for pages, `d.sh CORNER
JOB…` for a dialog alone: NAME|PATH|words on the buttons pressed, `>` between them).

All dialogs of these pages are descriptions handed to `legal/LegalDialog` (`useDialog`): what the act does stands beside
the button (`body`), what is wrong under its field, the run of fields nobody has to fill folds by itself. So a dialog is
mended in its description: order of fields, the sentence beside the button, what is folded.

### Found and mended (see git log for each)
- "Set an exercise" did nothing: the first step read `GET skills` as a list, the server sends `{ skills, departments, counts }`.
  The invented answer of the tests said a list as well; now it says what the server says.

### What was mended on 29 Dec (second hand)

Commits on `wt/dw1` after `14b3f247`:

- `legal/ActForm.vue` (shared, its own commit): an act that asks nothing draws no form, so its dialog is its name, the sentence, and the two buttons with no empty band between.
- `useExerciseActs.forASkill` reads the skills out of what the office sends (`{ skills, departments, counts }`); the fixture `testing/workforceAcademy.mjs` answers in the same shape. "Set an exercise" opens its first step.
- Academy forms: a curriculum asks its name, for whom, what belongs to it; what it follows and how long its test holds wait behind one line. A lesson asks its language after what was advised.
- Lists of one page (papers, exercises, curricula, remarks, lessons) have no pager.
- A colleague's academy page: what the office added and the earlier tests are panels only where they hold something; what is empty is told in one place under the exercises, each by its name. A never tested colleague's state is the large line of the "last test" piece. `TestsBefore` tells its count (`@counted`).
- A test: the piece on the signal is named "Test" and how it went is its largest word.
- Words written in the other language (a lesson's sentences, a paper's words, a remark) keep their direction and stand where the reading begins.
- Versions of the office (design kept): the mark of the version in force stays whole on a phone; one page has no pager.

Seen by picture: all 26 addresses ar-light-390, en-light-390, en-dark-1440; ar-light-1440 for most. Dialogs seen: see the list in the report of the piece.

## 29 December, third engineer

### What holds now, and binds whoever goes on

- A move says who goes where in its title and follows what is chosen (`shared/MoveDialog`, prop `who` for the name before it is read). A department is chosen by its number: `optionsOf` in `lib/workforce/studio.js` takes `value` before `key`.
- `PickSeveral` draws the list of the house. `UiSelect` takes options with a `group`.
- What has two to four answers and each has a consequence is `cards: true` in the description of a dialog; `said` may be a function of the answer.
- A form that is answered out of something beside it gives `size: 'xl'` and the slot `beside` of `ActForm`: the exercise with the books of the invented company.
- Templates stand as list and reading (`TemplateRow`, `TemplateRead`); the act stands in the reading. The page of one opens with the duties and closes with whom it is made for.
- A skill says first whether it can be used here, and the button that turns it on stands under what is missing. The reviews have a mark for each that waits.
- Acts that reach equally far share one bar (`ActReach`). On a handset the version shows whose paper it is before the paper. Facts beside a paper stand two to a line where they lie under it.

### Dialogs opened and seen

Everything the last list named, and besides: move, seat, remark to exercise, hand in, discard, next version, take back, approver, change, new version of skills, curriculum, exercise.
In the workshop of the office: publish and drop. Not pictured there: take a piece away, keep a room as a set (both need a piece chosen in the model).

### Proofs

- 52625026097 (the pages as they stood before): three of its five parts are worked through (workforce-1d981711, -0faabbdb, -1101f6ee). What they missed has its reason in `known/workforce.dw1.json`. The parts workforce-2d1f58c1 and -68e9b700 were still under way.
- 52637940346: all 24 pages as they stood before the judge. The parts workforce-412f7a39 (materials, material, lessons, lesson) and -4981e0ae (academy, academyEmployee, trial, exercises, feedback) are worked through: on `material` the time given to the page ran out before the dialogs of a paper were pressed, so 24 things there have no reason and need none if the next run opens them; they were opened and seen by hand. The other three were still under way.
- 52637940346, the rest: workforce-2d1f58c1, -9fcb9308 and -5788ed98 (studio, rooms, look) are worked through; every thing they miss has its reason in `known/workforce.dw1.json`.
- 52647548072: worked through but for `material`: its page is the first of its part, so the map of the frame takes all of its thirty presses and the dialogs of a paper are never reached. The proof after it puts `material` behind `academyEmployee` and `exercises`, so that these take the frame.
- To look again from your own tree the comparison wants the name under which the pictures lie: `prove.mjs workforce --compare --tree=/tmp/premier-v4/wt/design --only='…'`. Without `--tree` it opens the release before anew and takes a quarter of an hour. Put back what it writes into `coverage/found` and `coverage/proven`.

## Judged (judge-dw1, 30 December)

- Twelve pages (`academy`, `academyEmployee`, `trial`, `materials`, `material`, `exercises`, `feedback`, `lessons`, `lesson`, `skills`, `skill`, `skillReviews`) and the 57 lines that belong to them are judged; `shared.dw1.json` holds those counted as shared. The sentences on dialogs, tabs and filters were taken over word for word from `with`. Each of them has the words of its maker as well now.
- Shared parts: rows that are still coming take the whole width of a handset (`StateBlock`); `RecordState` and `WorkforceRegion` hand on the slot `coming`; facts in `FactList` keep to the top of their row; a ticked choice in another language keeps its direction (`FormFields`).
- A page that opens with a window of its own shows `PageComing` in that shape while it waits.
- A button that fetches before its form opens says so on itself (`opens` in `ExercisesPage`).

- The other twelve (`studio` and its six, `rooms`, `rooms.arrange`, `rooms.versions`, `employee.look`, `look`) and the 85 lines that belong to them are judged as well. Those shared lines have the words of their maker as well now.
- What holds there now: the count of a stop stands beside its name; acts of the preview are cut at each occasion; `Settle it` works before the paper has come; the tabs of the workshop keep their height with a room open; name and post are joined by the comma of the language.
- The figure of the look pages and the pictures of the model are seen on the build only (`npm run build`, `xserve.sh`): from the dev server the browser refuses the textures of the other address. On a busy machine the dev server also comes without its style sheet; that is no fault of a page.
- In the invented world `pd_dw1` the office stands at version 21, "kept by hand from now on" (30 December, 04:05), so its draft says that somebody published meanwhile. "Leave it to the office" on `/workforce/rooms`, or going back to version 20, undoes it. The proofs away have their own world.

## Finished (30 December, fifth hand)

- All shared lines of the piece have question, what leads and why (`line.mjs shared dw1 --same` keeps the judge's word where the thing stands as it was judged). What a sentence says of the state before was read in the release before.
- `PageComing form="paper"`: a wide sheet with boxes and the narrow black piece beside it, for a page on which something is written (`studio.new`, `studio.version`, `studio.template`; the width of the side in `--coming-side`).
- A search in a bar of filters has its name only as a placeholder, because the bar hides the label. Where the label stands over the field it gets `placeholder=""` (`RoleChoice`, `SeatsPart`).
- The legends of a ticked list and of repeated rows stand in line with the labels of the other fields.
- Renaming a template says what the server does: title and purpose hold at once, make no new version, and are shown with whoever began from it (`Templates::change`, `StudioAnswer::begunFrom`).
- To be judged anew: `studio.new`, `studio.version`, `studio.template`, `dialog:workforce.studio.templates.rename`, `dialog:workforce.academy.lessons.act.changeTitle`. For the first time: `Story`, `StoryPart`, `TaskArc`, `PlanDrawing`, `NarrowBy`.

- In the whole window of `rooms.arrange` the picture takes what the lines over it leave (`.shop--whole`), so the floors stay in sight; a pressed button of the bar is dark (`StageBar`), else its light sign stands on white.
- 52661962480 and 52669736862 are worked through. Where a page's time ran out (whole.md: "could not be pressed in the time a page is given") no reason stands: `studio.new`, `studio.version`, `studio.template`, `rooms.arrange`, and `feedback` in a small window. They want a longer time. In 52676389089, beside light pages, `studio.template` had it and nothing of it is open. By hand it was seen that the template renames, opens a department and all its steps, that a draft goes to testing, and that a role brings its name and title. The model of `rooms.arrange` is drawn without a graphics card there and slows whatever stands in the same part.
- `near.mjs` prints "fail 0" where tests were cancelled; look at its exit and at `not ok`.

## Still to do

- `yes_no` is a select in every centre; as `cards` it reads better. It belongs to `legal/FormFields` and to the lead.
- The empty choice in the department of a move is answered by the server with a refusal, as before.

## 30 December, the judge

What holds now, and binds whoever goes on:

- Taking somebody in: name, title and purpose come before the face (`studio/StepForm`). A duty or a goal is a line that grows with its words (`studio/LinesEditor`); Enter sends the form, a pasted break becomes a space. A usual name that is gone is said while the box is still empty (`studio.new.usualTaken`).
- A template: the black piece begins level with the paper, and at 1100 and below it stands before it.
- Title and department are joined by the comma of the language in the shared `workforce/shared/WhoLine`; the facts under an exercise or a curriculum are one sentence (`academy/ForWhom`).
- `academy/NarrowBy` takes the one act of its list in its slot, at the end of the line of choices.
- `academy/WhatCame`: all bars of one lesson stand on one scale and one edge.
- Two reasons in `known/workforce.dw1.json` that covered everything after a heading name now what they are for. The assistant's dialog and a chosen room were opened by hand on the built page.

Left as it is, for a shared part: the acts of a page without a sentence under its title take a row of their own.
