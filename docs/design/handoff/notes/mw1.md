# mw1: the academy, the studio, the skills and the rooms (the app)

**Stands:** AcademyScreen (towers of skills, what waits gripping into them, the tested as rows, the never tested as faces), LearnerScreen (the ring of exercises, the test gripping into it), ExercisesScreen (question on black, right answer on lime), FeedbackScreen (the remark in its own words on orchid, on lime whether it is right with yes and no), LessonsScreen (expected against came with the difference as the figure, on lime the lesson that can be moved on), LessonScreen (three bars, its step, the thread, the better way on teal), AddPaperScreen (the sheet of paper that fills, two steps), PapersScreen (the papers laid side by side, each coloured as far as it is), PaperScreen (the sheet with its words, its way on a line), TrialScreen (right over the line, wrong under it), SkillsScreen (six shelves of books), SkillScreen (threads from what it takes to what it gives), SkillReviewsScreen (one read at a time, a book coloured for each).

**What holds for the pages that follow**
- `academy/academy_drawings.dart`: `SkillTowers`, `ExerciseRing` (large around a face, `wide: 34, thick: 6` before a name), `NamesHeld` (names that hold, and those that do not yet).
- `academy/academy_words.dart`: `newsMark(strings, of, said)` is `markFor` on the kit, `Quiet` the quiet sentence, `Point` one thing to be known, `RightAnswer` what has to come as a figure (it folds nothing by itself any more). TrialScreen can be built of these.
- Lime only where this reader can take a step now: an employee whose skills all hold is offered another test on plain ground.
- A list with a leading piece is `PagedRows(line: (_) => SizedBox.shrink(), together: (rows) => …)`; what adds to a list stands at its foot, so these pages have no `FootBar`.
- `WhoFace(isMarked: false)` where all that stand together are AI employees.
- `l10n/workforce/academy.dart` is written anew out of the web's words (`phone_words.mjs academy`): `remarks.said`, `remarks.next`, `papers.step.*` and `trial.lets` are there for the pages that follow.

- `academy/led_list.dart`: `LedList` is a list one of its own leads (state in one pick, cautions, the empty and the narrowed state), `LedPair` two pieces that grip, `InFoot` the foot of the upper one. PapersScreen can be built of them.
- `academy/what_came.dart`: `WhatCame` in four lengths (whole, `isBrief` under a name, `isShort` in a row, `isTyped` in the form), `differenceTold`. `lesson_acts.dart` holds what may be done with a lesson, for the list and its page.
- `WayOn(words, open)` (`academy_words.dart`) is a way on whose first letter stands where the words over it begin.
- `QuestionsScreen` (`parts/questions.dart`) has a black head with where one stands; `grows` draws what is being made on it, `QuestionStep.reads` lets an answer fill a later one. ExerciseForm and CurriculumForm have the head already, without a `grows` of their own.
- `Happening(saysSo: true)` on the kit: a step whose own words say that it did not happen yet.

- `academy/paper_acts.dart`: `paperActs`, `paperMovesOn`, `standsOf` for the list and the page; from a row the words are fetched before they are confirmed. `LedList.further` adds picks beside the state.
- `academy/academy_drawings.dart`: `PaperSheet` (also before a name, `fold: 11`), `PapersLaid`, `WentStrip`. `skills/skill_drawings.dart`: `BookShelf` (a skill is a book everywhere), `TakesAndGives`; `skillMark`, `unusualOf` in `skill_words.dart`. `parts/few_rows.dart`: `PanelOfFew`, the first rows of a panel.
- What only the app says of the skills stands as `workforce.phone.skills.*` in `academy_phone.dart`; `l10n/workforce/skills.dart` is written anew out of the web's words.

**Left:** the two forms opened from ExercisesScreen (`ExerciseForm`, `CurriculumForm`) have the new head and their old questions. Seen as `AS=workforce_colleague` too: the same pages without lime. Not seen: a test under way, the first day of an office (`pd_first`, `pd_second`).

Look at it: `phone.sh mw1 8542`; employees 5 (all shown), 7 (never tested), 1 (draft), 57 (in part); wait until `tmp/phone/mw1/pid` is there. Office 4 has the academy on and nothing in it (`?office=4`). Under load a TAP comes before the page: put a harmless word between two of them (`Cedarline`).

**Proofs not worked through:** 52766058805 (AcademyScreen, LearnerScreen, ExercisesScreen: it is there, no fault; `left.py phone-workforce-9f5bcf4f` names what wants a reason: the two sentences under the names of the pages, the usual state "in use", the press "The right answer", exercises whose count stands as a figure now, "Earlier tests" where there is none) and 52778991868 (FeedbackScreen, LessonsScreen, LessonScreen, AddPaperScreen; meant there: "Answer it" is "Is it right?" with yes and no on the page and stays in the rows, the third step of a paper is the row "For whom" of the second, "What do you have?" is two choices in sight, the acts of a lesson came from the foot to its step).
