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

A trial is worked in a transaction that is always taken back. `AnEmployeeIsTriedTest` counts every table before and
after.

## What is held, and the tests that hold it

| What is held | Test |
|---|---|
| A trial leaves nothing but its result: no order, event, charge, notice, file, kept answer or count | `AnEmployeeIsTriedTest::nothing_remains_of_a_trial_but_its_result` |
| Where its place cannot be set up it was not run, and is never told as passed | `AnEmployeeIsTriedTest::where_the_place_cannot_be_set_up_it_was_not_run_and_an_earlier_result_still_counts`, `EveryRoleIsTriedTest::what_did_not_run_is_never_passed_and_a_gate_that_did_not_hold_allows_nothing` |
| A wrong answer of an engine makes its exercise fail | `EveryRoleIsTriedTest::the_right_answer_passes_each_exercise_and_no_answer_with_one_point_wrong_does`, `EveryRoleIsTriedTest::a_right_answer_with_a_word_of_the_neighbour_in_it_is_wrong` |
| Only who teaches in the office has somebody tried | `AnEmployeeIsTriedTest::only_who_teaches_in_the_office_has_somebody_tried_and_a_second_wish_finds_the_first` |
| A paper binds from its day, after a person read it, and is told to whom it is for | `TaughtAndToldTest::a_paper_is_read_by_a_person_holds_from_its_day_and_is_found_by_whom_it_is_for` |
| A paper of one office is not in another, and a file goes through the reading every file goes through | `TaughtAndToldTest::a_file_goes_through_the_reading_every_file_goes_through_and_a_paper_of_one_office_is_not_in_another` |
| Papers of a curriculum that are closed to its reader are counted (`papers_closed_to_you`) and stay in it whatever that reader writes | `WhatWasLearnedTest::a_paper_closed_to_whoever_writes_a_curriculum_is_counted_and_stays_in_it` |
| What somebody says of a result changes nothing by itself | `TaughtAndToldTest::what_somebody_says_of_a_result_changes_nothing_until_a_person_makes_something_of_it` |
| Whoever wrote a lesson does not agree to it, and it stays in its office | `TaughtAndToldTest::a_lesson_is_what_a_second_person_agreed_to_and_it_stays_in_its_office` |
