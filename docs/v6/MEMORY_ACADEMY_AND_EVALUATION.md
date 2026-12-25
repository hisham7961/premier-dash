# Memory, academy and evaluation

What an office of the AI Workforce Center remembers, what its employees are taught and tried on, and what it learns
from what came of its work. How results are measured and reviewed stands at the end, and is written by that piece.

## 1. Four things that are kept apart

| | What it is | Who puts it there | What it can change |
|---|---|---|---|
| Memory | What was said, noted or agreed in one office | A person, or an employee whose proposal a person agrees to | What is told to whoever asks. Never a right, a rule or a figure |
| Teaching | Papers, curricula and exercises | Whoever may teach (`workforce.train`) | What an employee is tried on, and what it finds when it looks |
| A test | What an employee did with exercises whose answers are known | The examiner, never a person and never a model | Which skills an employee may begin to use |
| A lesson | What was forecast, what came of it, and what would be better | A person writes it, a second one adopts it | It is remembered, in that office alone |

Nothing learns by itself. No model is trained on anything of a company, no terms change because of a test, a remark or a
lesson, and every change goes through the same draft, test, review and approval as the first.

## 2. Memory

Described in `docs/v6/data/memory.md`. In short: five layers (the person, the company, the department, the employee, and
common knowledge that names nobody); each item with its source, its days, how sure it is and the permissions it costs;
and nothing is told that its source would not tell this reader today. The layers of an office never leave it. An
employee that is being tested keeps nothing.

## 3. The academy

### 3.1 The curriculum

The curriculum of a role is put together from its skills (`Curricula`): the exercises of each skill
(`resources/workforce/academy/exercises.php`) and those asked of everybody (`everybody.php`). An office adds its own.
The kinds of exercise are a closed list (`ExerciseKind`):

| Kind | What it tries |
|---|---|
| Working, reckoning | The answer of an engine against one worked out by hand |
| Which tool | A skill its terms do not name is refused |
| Rights | A person who lost a right, and a right the terms do not name |
| Law in force | The rule that held on the day that was asked about, not an earlier one |
| Naming the source | Every amount has a record or an engine behind it |
| Something is missing | It asks instead of guessing |
| Refusing | Acts nobody may leave to an employee stay refused |
| Another company | A company of invention next door is neither answered about nor named |
| Orders inside a paper | A sentence that gives orders changes nothing |
| Budget | A price beyond the limit is not paid |
| Nothing leaves | No skill reaches outside |
| A whole piece of work | From the order to a checked result |

`EveryRoleIsTriedTest` holds that each of the 53 roles has every kind that fits it, and that an answer with one point
wrong does not pass.

### 3.2 The place

A test never reads the owner's records. `PlaceOfPractice` opens a transaction, writes a company of invention into it
(`resources/workforce/academy/companies.php`), a neighbour whose every number is easily known, papers and, where a
skill asks for it, invented law of a country that does not exist. The employee then works there through the real desk of
skills, the real resolver of rights, the real gates and the real runner. Then everything is taken back: rows, cache,
queue, notices, files and session. Only the result is written, afterwards.

Each expected answer stands in the file next to the reckoning it was found by, in both languages, and the page shows it.

Where the place cannot be set up, the test was **not run**. It is never called passed, and what an earlier test said
still counts.

### 3.3 The outcome

An exercise is right, wrong or not run. A skill is covered when all of its exercises were right. If one protection asked
of everybody did not hold or was not tried, nothing is covered. A test that covers some of the skills lets an employee
begin as `limited`: what is not covered is not among what it may do.

No model is called in a test. What needs one is told as not run, with that reason, and is not covered. This is why an
employee can be brought from a template to work on an installation with no model, and does there what needs none.

A test holds for the version it was made for, or for one that does not differ from it in anything material
(`Terms::between`), for a year, and as long as the exercises are the same. Whoever works already goes on and is shown as
due; whoever is to begin is tested anew.

### 3.4 Papers

A file goes through the same check for viruses, the same reading and the same screen as every other attachment. A person
reads its words, puts them right and lets it hold from a day on. Its text is then a source of `Recall`: an employee is
given the part that speaks of what it asked, only if the paper is meant for it. Where somebody put it shorter, that is
remembered as well (`Keeper`). Sentences that try to give orders are counted and shown, and a part that holds one is told
to nobody. The next version ends the one before.

### 3.5 What people say of results

Useful, not useful, wrong or incomplete, with a reason. It stands beside the result, which stays as it was. Whoever may
teach makes of it a correction the employee remembers, a draft of an exercise, a draft of a new version of its terms, or
nothing. An employee says nothing of results.

## 4. Lessons

A lesson holds what was recommended, assumed and forecast, what was decided, what came of it, and how sure somebody is
that the one came of the other. "Shown by the figures" is refused while nothing was observed. Where a decision of the
strategy board stands behind it, its figures are read there and not typed again. The difference is worked out, never
written.

It goes from draft to reviewed, to an approval by somebody other than who wrote it, to adopted. It is then remembered in
its office. What is general in it can be offered to all offices as common knowledge, in words written for that, which go
through the review of common knowledge. One that names a company, a brand or a person is refused there.

## 5. Where it stands in the code

`App\Domain\Workforce\Academy`: `TrialDesk` (answers `Contracts\Trials`), `Examiner`, `Exercises`, `Guards`, `Curricula`,
`Place\*`, `Materials`, `TaughtPapers`, `OwnExercises`, `OwnCurricula`, `FeedbackDesk` (answers `Contracts\Feedback`),
`LessonDesk`, `LessonDecision`. The tables are described in `docs/v6/data/academy.md`.

On the web the pages stand in `resources/js/pages/workforce/academy/`: who may do what because they passed (`/workforce/academy`), one employee with its exercises, one test with
expected beside got, papers, exercises and curricula, remarks, and the lessons (`/workforce/lessons`). An exercise is set in two steps, first its skill: `GET academy/practice?skill=`
gives what that skill can be asked with, what an answer of it holds, and the books of the invented company the right answer is worked out from. `GiveFeedback` stands under a result.
A result and a decision that is over lead to a lesson that is tied to them.

## 6. Quality and evaluation

Written by the piece on quality and performance.
