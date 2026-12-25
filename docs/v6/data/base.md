# The tables an office stands on

Every row names its office, never null, and is found only while that office is in scope; with none there is nothing.
A key between two of them carries the office on both sides, so the database itself refuses to tie a record to one of
another office. The companies of an office are fixed when it is made. What rests on more than the door of the office
names in `needs` the permissions it costs, held for every company of the office.

| What | Tables |
|---|---|
| An office of one company or of several named ones, whether it is on, and the number of the last thing that happened in it | `workforce_offices` |
| The companies of an office. They never change | `workforce_office_members` |
| The departments of an office, in a tree, with who answers for each. `lock_version` counts every change, so a form that was opened before is known | `workforce_departments` |
| Which of our own people work there, in which part, and how they themselves said they stand, with the moment they said it (`standing_at`; without one it is not known). It opens nothing: that is their permissions. `lock_version` counts what others change about them | `workforce_people` |
| One face, name and look. The kind says whether they are of one office, of a group or shared; no private word stands here | `workforce_employees` |
| The place of an employee in one office: state, manager, department, responsible person and the terms in force. While it is suspended, `suspended_from` and its reason say what it goes back to | `workforce_deployments` |
| The terms, by number. One that left the draft is never rewritten. `written_by` names everybody who wrote in it, and none of them approves it; `state_reason` says why it was refused; `tested_as` names the earlier version whose tests it was approved on | `workforce_deployment_versions` |
| What an employee is asked for, beside its row in `tasks`: for whom, why, by which terms, with which risk and budget. `task_id` has no foreign key, because work an older release cannot hold is set aside from `tasks` and comes back | `workforce_orders` |
| Which work waits for which | `workforce_order_needs` |
| What happened, in the order of its office, with codes and numbers and never a name or a sentence. The database refuses to change or remove one | `workforce_events` |

`tasks` stays the one board. It names the office a task is of, and who has it: a person or a deployment, never both.

## Who may open what, and the tests that hold it

| What is held | Test |
|---|---|
| An office of a stranger is answered as one that never was | `OfficeDoorsTest::an_office_of_another_owner_is_answered_as_one_that_never_was_before_anything_else` |
| Half of a company opens nothing, and a group needs every company of it and both permissions | `OfficeDoorsTest::half_of_a_company_opens_nothing_also_not_the_group_it_is_in_and_is_told_why`, `OfficeDoorsTest::the_office_of_a_group_needs_every_company_of_it_and_both_permissions` |
| A record of another office is not there, whoever else holds that office | `OfficeDoorsTest::a_record_of_another_office_is_not_there_whether_it_is_a_strangers_a_sisters_or_the_groups` |
| With no office in scope there is no record of any | `OfficeIsolationTest::with_no_office_in_scope_there_is_no_record_of_any` |
| A shared employee brings nothing from one office into another | `OfficeIsolationTest::a_shared_employee_shows_in_one_office_nothing_of_another` |
| The database ties no record to one of another office | `OfficeIsolationTest::the_database_ties_no_record_to_one_of_another_office` |
| A job goes by what its person may do when it runs, not when it was asked | `OfficeIsolationTest::a_job_enters_on_the_authority_its_person_has_at_that_moment_and_leaves_as_it_came` |
| The list tells nobody of a company or a group they may not know of | `OfficesInTheCenterTest::the_list_names_the_offices_in_reach_and_the_companies_that_have_none_yet_and_nothing_of_a_stranger` |
| Only who administers every company of an office opens or turns it, only who may stop stops it, and a stop is lifted by whoever governs or administers, who says why | `OfficesInTheCenterTest::an_office_is_opened_by_whoever_administers_it_for_every_company_of_it`, `OfficesInTheCenterTest::turning_on_and_off_is_for_who_administers_and_a_stop_for_who_may_stop_and_each_says_why` |
| Approved terms are never rewritten | `WhatAnOfficeHoldsTest::a_version_that_was_approved_is_never_rewritten_and_never_removed` |
| Every role that was ordered is there, in both languages, over specialists and permissions that exist | `TemplateCatalogueTest::every_role_that_was_ordered_is_there_in_its_department_and_ten_of_them_are_executives`, `TemplateCatalogueTest::every_role_speaks_both_languages_and_stands_on_what_exists` |
| An employee begins only after its tests and an approval by somebody who did not write in its terms, the owner included | `StaffMovesTest::an_employee_begins_only_after_tests_and_an_approval_by_somebody_who_did_not_write_it`, `StaffMovesTest::whoever_wrote_in_a_version_does_not_approve_it_not_even_the_owner` |
| There is no move but those of the closed list, each for whoever holds its permission | `StaffMovesTest::every_pair_of_states_that_is_not_in_the_closed_list_is_refused_for_everybody`, `StaffMovesTest::each_move_is_for_whoever_holds_its_permission_and_says_why_where_it_takes_something_away` |
| An employee is never given a right that belongs to people, and no secret stands in its words | `TermsTest::what_an_employee_may_never_be_given_is_refused_by_name` |
| A permission is for employees as well only where somebody decided so, and an amount is written in plain digits | `TermsTest::every_permission_is_decided_to_be_for_people_or_for_employees_as_well`, `TermsTest::an_amount_is_written_in_plain_digits_of_a_size_that_money_has` |
| Words that nobody approved stay those of their writer in every later version | `WhoDecidesTest::whoever_wrote_words_that_nobody_approved_does_not_approve_them_in_a_later_version` |
| Whoever may only stop puts an employee back to what it was | `WhoDecidesTest::whoever_may_only_stop_puts_an_employee_back_to_what_it_was_and_to_nothing_more` |
| A shared employee is named by its maker, where they may in each of its offices, and meets in each what a new one meets | `WhoDecidesTest::a_shared_employee_is_renamed_by_its_maker_where_they_may_in_every_office_it_stands_in`, `WhoDecidesTest::an_employee_meets_the_same_questions_in_an_office_whether_it_is_new_shared_or_brought_back`, `ComesAndGoesAtOnceTest::a_shared_employee_that_stands_anywhere_is_never_marked_as_gone` |
| An employee works within its days and while somebody answers for it | `WhoDecidesTest::an_employee_works_only_within_its_days_and_while_somebody_answers_for_it` |
| The audit trail tells of an office only those it is open to | `OfficeDoorsTest::the_audit_trail_tells_of_an_office_only_to_those_it_is_open_to` |
| A form that is older than the record changes nothing | `StaffAddressesTest::a_form_that_was_opened_before_somebody_else_changed_it_is_refused_and_changes_nothing` |
| Nobody ends up over themselves or reviews their own work, and to stand over somebody gives no right | `PlacesTest::nobody_ends_up_over_themselves_and_nobody_reviews_their_own_work`, `PlacesTest::to_stand_over_somebody_gives_a_person_no_right` |
| Whoever goes, a person or an employee, leaves nothing without somebody who answers | `StaffMovesTest::whoever_goes_leaves_no_open_work_and_nobody_without_a_reviewer`, `DepartmentsAndPeopleTest::nobody_goes_with_open_work_and_everything_else_goes_to_somebody_who_is_named` |
| Of several who decide at once one is first, and the others look again | `TwoDecideAtOnceTest::of_several_who_decide_at_once_one_is_first_and_the_others_look_again` |
| Nothing of another office is there at any address of the staff | `StaffAddressesTest::nothing_of_another_office_is_there_at_any_address` |
| Events have no gap and no double, and say no name and no sentence | `ManyTellAtOnceTest::the_numbers_of_an_office_have_no_gap_and_no_double_under_parallel_writes`, `OfficeEventsTest::a_sentence_a_name_and_a_key_nobody_agreed_on_are_not_told` |
| Nothing in the module reaches Odoo, the mirror or anybody outside | `WorkforceBoundaryTest::nothing_in_it_reaches_odoo_the_mirror_or_anybody_outside` |
| The release before finds its tasks as they were | `BackToTheReleaseBeforeTest::the_board_goes_back_and_forward_with_its_tasks_and_only_work_of_the_workforce_is_gone` |
