# What the academy keeps

| What | Tables |
|---|---|
| The papers an office teaches from: the paper itself or its words, who added, read and approved it, whom it is for, from and until which day, and what of it is remembered | `workforce_materials` |
| The exercises an office set itself: what is asked, what has to come and how a person came to that | `workforce_exercises` |
| What an office asks to be known beside what a role asks for: the points, the papers, the exercises, and for how long a test holds | `workforce_curricula` |
| Each time an employee was tested: which version, on which exercises, how many were right, wrong or not run, which skills it covers and until when. Nothing of the practice company it was tested in is kept | `workforce_trials` |
| How one exercise was answered: what was expected, what came, and why where it did not run. Only added to | `workforce_trial_answers` |
| What a person said of a result, and what somebody made of it. The result stays as it was | `workforce_feedback` |
| What was recommended, assumed and forecast, what was decided, what came of it, how sure the cause is, and who adopted it as a lesson | `workforce_lessons` |

Everything belongs to one office. A paper, what is said of a result and a lesson also carry the permissions they rest
on, and are not there for a reader who lacks one. The files of papers lie where every other attachment lies.

A trial is worked in a transaction that is always taken back. `TrialLeavesNothingTest` counts every table before and
after.
