# The tables of the board, its decisions and what the company learned from them

Every row is of one company and is read through its scope. Whatever rests on figures, the law or evidence
names in `needs` the permissions they cost, and whoever lacks one is not shown it and is told that something
is held back. What waits for somebody has no table: it is read where it is, and a request for approval is the
row of the one gate. `Center\Inbox` is the one place that gathers it: the list of decisions, the control tower, the
executive office, the reminder of the strategy adviser and the assistant all read it there, so a thing counts once and
alike on each of them, and what somebody put off presses on them nowhere. A part tells of the most pressing it has and
says when there are others; the list then says that more waits than it holds, and never that it is whole.

| What | Tables |
|---|---|
| A question, its state, who holds it, its day, and where it came from; `origin_key` makes a thing that is brought twice one question. `ai_conversation_id` names the conversation it was drafted in, for whoever asked alone, and `conversation_gone_at` when that was deleted | `strategy_decisions` |
| What was written of it: options, weights, assumptions, the choice, who is responsible, until when it holds and by what it is judged. One draft or request at a time, one that is approved; the database refuses a change of one that was handed in | `strategy_decision_versions` |
| A meeting of the board about one version, with every fact it was given, frozen, and the parts that could not answer; the database refuses a change of one that was heard | `strategy_board_sessions` |
| What each of the eight voices said, which facts it was given and which it rests on | `strategy_board_voices` |
| The options side by side, the weights, what turns the order, the recommendation or why there is none | `strategy_board_results` |
| The words of a model about a meeting that is over, kept only where each number in them was given to it | `strategy_board_words` |
| What happened to a decision, and who did it; the database refuses a change of one | `strategy_decision_steps` |
| What came of a decision beside what was expected, once the books of its days were read; the database refuses a change of one | `strategy_outcomes` |
| What the company learned; the board is told of it once somebody approved it | `strategy_lessons` |
| What somebody thought of a recommendation, one mark for each person that stands, and the ones taken back | `strategy_recommendation_marks` |
| Whether recommendations of a kind are told as less sure, after a yes and while the marks say so | `strategy_calibrations` |
| What one person has seen or put off of what waits, which only that person is told | `strategy_inbox_marks` |

How options are weighed is in `App\Domain\Strategy\Board\Criteria`: each of seven criteria comes to a mark
from nought to a hundred, fifty being as things are, by a rule that names the facts it rests on. A criterion
nobody knows has no mark, and an option too little is known of has no score.

## Who may open what

| What has to hold | Tests |
|---|---|
| A decision of another company is not there, and nobody writes or wipes away money they may not see | `ADecisionLivesTest::nobody_reaches_a_decision_of_another_company_or_writes_money_they_may_not_see` |
| Whoever may not see the money is told of a meeting and not of what rests on it | `TheBoardIsHeardTest::whoever_may_not_see_the_money_is_told_of_the_meeting_and_not_of_what_rests_on_it` |
| Nobody says yes to what they may not see, and a request of another company is not there | `WhatWaitsForSomebodyTest::an_approver_who_may_not_see_what_it_rests_on_is_told_that_it_is_there_and_cannot_say_yes` |
| Whoever may not open the legal center approves here what does not rest on the law | `WhatWaitsForSomebodyTest::somebody_without_the_legal_center_approves_here_what_does_not_rest_on_the_law` |
| A yes is for what was read, by a second person where the business wants two | `ADecisionLivesTest::where_the_business_wants_two_people_whoever_wrote_it_does_not_approve_it_and_a_yes_is_for_what_was_read` |
| A yes holds no longer than what it rests on and the right of whoever gave it | `ADecisionLivesTest::what_changes_after_the_request_or_the_yes_takes_both_away`, `ADecisionLivesTest::a_yes_ends_with_the_right_of_whoever_gave_it` |
| What cannot be read now is not told as a change, and nothing begins on it | `ADecisionLivesTest::what_cannot_be_read_now_is_no_change_and_lets_nothing_begin` |
| What was handed in cannot be written over | `ADecisionLivesTest::what_was_handed_in_stays_as_it_was_and_the_next_words_are_another_version` |
| A file of findings leaves out what its reader may not see, says so, and closes with the center | `WordsAndReportsTest::rows_a_reader_may_not_see_are_left_out_and_said_to_be`, `WordsAndReportsTest::what_research_found_leaves_as_a_file_with_what_it_does_not_say_and_asks_for_its_rights_again` |
