# Whether a result is right, who looked at it, and how the work turns out

Five tables. A check asks no model, a review is given by whoever neither made nor led the work, and a measure is counted
from the two and from the work itself. Nothing here holds a figure of the books, a name or a sentence of a result:
only its number, its digest, codes and counts. What a reviewer writes stands with the review.

| What | Tables |
|---|---|
| What an office asks of its results, by versions with their reason: who looks at which risk, how many of a hundred are drawn, how old the books may be, how much is counted before a share is given. Without a row the platform's own hold. It may ask for more than the platform and never for less | `workforce_quality_rules` |
| Every check of a result: before the work, before it counts, and when somebody looks again. `gate` holds together what was asked in one going, `saw` are counts and codes, and `list_version` says by which list of checks. Only added to | `workforce_checks` |
| Who was asked to look, why, how, and what they said: before it counts (`due`), drawn or asked for afterwards (`sample`), between two results that contradict (`third_look`), and what came of it (`outcome`). `needs` are the rights the result rests on, `digest` the result that was read, `answers_to` the person an AI reviewer reports to. Kept as it was given | `workforce_reviews` |
| What a version of an employee came to in a month that is over: numerator, denominator, sample, target, state and the method it was counted by. Only added to | `workforce_measures` |
| What was done about an advice on the staff: its kind, whom it named, what spoke for it, who did it, and what the server found done in its own records since the form was opened. One row for each form that was opened, and only added to | `workforce_advice_taken` |

## How it goes

`Quality\Gates` answers `Contracts\Gates`: before a run begins and before a result counts. `Quality\ReviewDesk` answers
`Contracts\ReviewDesk` and is the only writer of reviews; it ends one with `settle()` of `Work\Results`. An AI colleague looks
through `Jobs\Workforce\LookAsAReviewer`: every check anew with the figures asked for again. What takes a reader it
leaves to a person. `premier:workforce-quality` goes over every office once an hour: it takes back what nobody needs,
asks again for looks that were lost, draws finished work, lays contradictions side by side and keeps the last month. A
finding on finished work becomes a `follow_up` on `Orders\OrderBoard`, asked for by a person.

## What is held, and the tests that hold it

| What is held | Test |
|---|---|
| A figure is right only if its engine says the same amount, currency and day | `ChecksOfAResultTest::a_check_holds_or_says_why_it_does_not` |
| What guards a company, a right, the law or a figure is never put aside | `ChecksOfAResultTest::what_guards_a_company_a_right_the_law_or_a_figure_is_never_put_aside`, `ReviewsTest::a_wrong_figure_goes_back_once_and_then_to_a_person_who_cannot_accept_it` |
| Nobody looks at what they made, asked for, lead or work under, in the code and in the database | `IndependenceTest::no_employee_reviews_itself_its_manager_its_team_or_whoever_reviews_it`, `IndependenceTest::the_database_itself_keeps_a_given_review_and_refuses_a_review_of_ones_own_work` |
| An AI that looked is called that, and gives no word a person was asked for | `ReviewsTest::a_colleague_that_looks_makes_every_check_again_and_leaves_the_words_to_a_person`, `IndependenceTest::an_employee_cannot_give_the_word_a_person_was_asked_for` |
| What somebody read is what they judge | `ReviewsTest::sensitive_work_waits_for_a_person_who_did_not_ask_for_it`, `ReviewsTest::a_result_that_was_redirected_meanwhile_is_not_accepted_for_the_old_aim` |
| A review of another office, or one that rests on what the reader does not hold, is not there | `ReviewsTest::a_review_of_an_office_that_is_closed_to_the_reader_is_not_there`, `IndependenceTest::a_person_reviews_neither_what_they_did_themselves_nor_what_they_may_not_see` |
| Two results that contradict stay both, with the disagreement written down | `AuditingTest::two_results_that_contradict_are_laid_side_by_side_and_the_disagreement_is_kept` |
| What an audit finds is work on the one board | `AuditingTest::a_wrong_figure_an_auditor_finds_later_becomes_work_on_the_one_board_once` |
| An invented month comes to what was counted by hand, and too little gives no share | `MeasuresTest::an_invented_month_counted_by_hand`, `MeasuresTest::no_share_is_given_where_too_little_was_counted` |
| A month that is over stays what it was | `MeasuresTest::a_month_that_is_over_is_kept_once_and_stays_what_it_was` |
| Work its reader may not open is in no number they are shown, and they are told that some is left out | `MeasuresTest::work_its_reader_may_not_open_is_not_counted_for_them_and_they_are_told_that_some_is_left_out` |
| Whoever leads a colleague does not look at what that colleague did by hand while another could | `IndependenceTest::who_leads_a_colleague_is_too_near_to_what_that_colleague_did_by_hand_while_another_could_look` |
| Law, money and confidential work never go to a model that answered worse | `ModelFitTest::the_law_and_money_never_go_to_one_that_answered_worse` |
| Advice changes nothing | `AdviceTest::the_same_finding_three_times_asks_for_training_and_twice_does_not`, `AdviceTest::whoever_may_not_change_the_staff_sees_the_advice_and_no_form` |
| An advice opens its form filled in, and what was carried out and the advice lead to each other. What was not done is not kept | `AdviceTest::an_advice_opens_the_form_it_means_and_what_was_done_there_leads_back_to_it`, `AdviceTest::joining_hands_the_work_of_one_to_the_other_and_moving_takes_half_of_what_is_too_much` |

## What stays open

A share is a share of what somebody looked at, and never a promise about the rest. What came of work is told by a person
and does not show that the work was the reason. No check says that a result is right in every respect.
