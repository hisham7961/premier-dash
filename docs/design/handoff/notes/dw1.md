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

## Still to do

- Dialogs not pictured: studio `new.whose`, `department.title`, `next_version`, `takeBack`, `changeAsAdvised`; skills "I have read it" then "Turn on"; rooms `giveBack`, sets of rooms (rename, copy, remove); lesson review, propose, offer; remark to exercise.
- `workforce/shared/MoveDialog.vue`: its title has no name while it loads (the other half of the centre owns it).
- `legal/PickSeveral.vue` draws a bare select, unlike `UiSelect` (shared).
- Renaming a template says nothing beside "Save" (what the server does with earlier versions was not read).
