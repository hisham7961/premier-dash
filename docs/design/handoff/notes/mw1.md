# mw1: the academy, the studio, the skills and the rooms (the app)

**Stands:** AcademyScreen (towers of skills, what waits gripping into them, the tested as rows, the never tested as faces), LearnerScreen (the ring of exercises, the test gripping into it), ExercisesScreen (question on black, right answer on lime).

**What holds for the pages that follow**
- `academy/academy_drawings.dart`: `SkillTowers`, `ExerciseRing` (large around a face, `wide: 34, thick: 6` before a name), `NamesHeld` (names that hold, and those that do not yet).
- `academy/academy_words.dart`: `newsMark(strings, of, said)` is `markFor` on the kit, `Quiet` the quiet sentence, `Point` one thing to be known, `RightAnswer` what has to come as a figure (it folds nothing by itself any more). TrialScreen can be built of these.
- Lime only where this reader can take a step now: an employee whose skills all hold is offered another test on plain ground.
- A list with a leading piece is `PagedRows(line: (_) => SizedBox.shrink(), together: (rows) => …)`; what adds to a list stands at its foot, so these pages have no `FootBar`.
- `WhoFace(isMarked: false)` where all that stand together are AI employees.
- `l10n/workforce/academy.dart` is written anew out of the web's words (`phone_words.mjs academy`): `remarks.said`, `remarks.next`, `papers.step.*` and `trial.lets` are there for the pages that follow.

**Thought out, not built**
- FeedbackScreen: the first remark that waits, large in its own words on black with the face of whom it is about; on lime `remarks.next`, `remarks.nextNote` and the answer; the others as rows named by their words. The state is one `ScopePick` in the `RegisterLine` between the pair and the rows, "only some are shown" its caution. The answer: `yesMeans` and `noMeans` beside the two choices.
- LessonsScreen: the first lesson with figures on black, expected hatched and what came whole on one scale, the difference as the figure; on lime the first lesson this reader can move on, with `lessons.next.STATE`. `WhatCame` becomes the drawing, short in the rows.
- LessonScreen: `WhatCame` on black (what was advised, in large words, where there are no figures), the next step and its acts on lime, then one thread: advised, decided, cause, better way, broken where nobody has answered yet. `LessonTold` is used by `gov/approval_screen.dart` as well.
- AddPaperScreen: what is handed over first, then its name read from the file, whom it is for folded with "everybody" said.

**Left:** the two forms opened from ExercisesScreen (`ExerciseForm`, `CurriculumForm`) are as they were. Seen as `AS=workforce_colleague` too: the same pages without lime. Not seen: a test under way, the first day of an office (`pd_first`, `pd_second`).

Look at it: `phone.sh mw1 8542`; employees 5 (all shown), 7 (never tested), 1 (draft), 57 (in part); wait until `tmp/phone/mw1/pid` is there.
