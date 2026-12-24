# The tables of the strategy adviser

Every row is of one company and is read through its scope. That a piece of work was done everybody may see
who sees the center of the company; what it came to names in `needs` the permissions it costs, and whoever
lacks one is told that it is held back and nothing else of it.

| What | Tables |
|---|---|
| What the adviser may do on its own, as somebody asked for it and somebody else approved it; the database refuses a change of what was asked for | `strategy_officer_mandates` |
| One row for each day of the company on which it had something to do, how that day ended, how often a piece was begun on it and how long was spent at them | `strategy_officer_runs` |
| Each piece of its work: what it was, whether it was done, what stood against it, and what it came to | `strategy_officer_steps` |

What it says in the workspace is in the one history of the assistant, and no table here repeats it.
Whether it is paused or stopped stands on the company in `strategy_companies`.

## Who may open what

| What has to hold | Tests |
|---|---|
| Nobody reaches the adviser of a company that is not theirs | `MandateOfTheOfficerTest::nobody_reaches_the_officer_of_a_company_that_is_not_theirs` |
| Whoever may not see every figure learns that a piece was done and not what it came to | `DayOfTheOfficerTest::whoever_may_not_see_every_figure_is_told_that_a_piece_was_done_and_not_what_it_came_to` |
| A mandate is approved by somebody else than who asked for it, with a password | `MandateOfTheOfficerTest::a_mandate_is_asked_for_by_one_person_and_approved_by_another_with_a_password` |
| No mandate opens what needs a person | `MandateOfTheOfficerTest::what_needs_a_person_is_a_closed_list_and_no_mandate_can_let_the_officer_do_it` |
| A pause and a stop hold at once, also for what waits in the queue | `DayOfTheOfficerTest::a_pause_holds_at_once_for_what_waits_in_the_queue_and_for_what_is_being_done`, `MandateOfTheOfficerTest::stopping_ends_the_day_and_the_mandate_and_only_an_approved_one_begins_again` |
| What follows from a change is done within the mandate, on record and with the yes it needs, like the work that has its time | `WorkAfterAChangeTest::a_change_writes_no_draft_where_drafts_are_off_or_the_mandate_has_ended`, `WorkAfterAChangeTest::a_change_waits_for_a_yes_where_the_duty_asks_and_a_no_is_not_asked_about_again_that_day` |
| No piece opens a public page where public research is off, whichever duty it belongs to | `WorkAfterAChangeTest::no_piece_opens_a_public_page_where_public_research_is_off_and_none_does_before_a_yes_where_it_asks` |
| A piece at work ends when the mandate begins to ask for it, or when whoever said yes may not say it any more | `MandateOfTheOfficerTest::a_piece_at_work_ends_when_the_mandate_begins_to_ask_and_goes_on_only_with_a_yes_that_still_holds` |
| A yes to a piece ends with the right to give it | `MandateOfTheOfficerTest::what_is_asked_first_waits_for_a_yes_while_the_rest_goes_on_and_a_yes_ends_with_the_right_to_it` |
| What the assistant may not read for somebody is told as held back, with no figure and no number of things | `WhatTheAdviserReadsTest::what_a_reader_may_not_see_is_said_to_be_held_back_and_neither_told_nor_counted` |
| An answer closes with the right it rested on, with the center and with the company | `WhatTheAdviserReadsTest::an_answer_closes_with_the_right_it_rested_on_with_the_center_and_with_the_company` |
| Nobody has a text written about a company they may not ask about, and names leave as references | `WordsAndWorkspaceTest::nobody_has_words_written_about_a_company_they_may_not_ask_about`, `WordsAndWorkspaceTest::a_text_holds_what_the_record_holds_and_the_names_leave_as_references` |
