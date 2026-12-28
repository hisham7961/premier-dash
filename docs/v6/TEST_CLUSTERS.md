# The clusters of tests of V6

Written by `python3 tools/v6/clusters.py` from `tools/v6/clusters/*.json`. Never edit it by hand.

Paragraph 28 of `docs/specifications/MASTER_V6.md`, in its own words, with the tests that hold each part of it. A name leads to its file; where a test shows less than the words ask for, it stands beside it.

## 1. Integration/reuse

| What is asked | Held by | What this does not show |
|---|---|---|
| canonical CSO/CLCO/CFO identity appears in original center and V6 | `the_officer_is_told_as_its_own_center_tells_it_and_only_to_whoever_may_open_that_center` (8)<br>`the_officer_of_the_law_shows_the_runs_of_its_own_page` (8)<br>`an_office_that_opens_has_a_place_for_each_officer_and_one_that_was_retired_stays_so` (8)<br>`the_financial_officer_of_an_office_is_the_specialist_of_the_assistant_and_has_the_figure_of_the_older_page` (10) |  |
| without separate private memories | `the_lessons_and_decisions_of_the_company_are_read_where_they_live` (3)<br>`what_a_record_says_is_read_there_and_is_not_kept_a_second_time` (2) |  |
| duplicate computation | `the_financial_officer_of_an_office_is_the_specialist_of_the_assistant_and_has_the_figure_of_the_older_page` (10)<br>`an_employee_uses_a_skill_of_its_terms_and_the_figure_is_the_one_of_the_books` (10) |  |
| An existing V4 obligation and V5 decision/guardian task link actual IDs/status/outputs when shown in workforce | `the_work_of_a_duty_a_decision_and_a_guardian_is_shown_under_its_own_number_with_its_state_and_its_result` (7)<br>`a_task_and_a_record_of_an_older_center_lead_to_the_work_and_its_result_and_the_result_leads_back` (8)<br>`what_is_done_to_it_on_its_own_page_reaches_the_order` (6) |  |
| Disable V6/office and verify prior features remain available | `beside_the_center_an_older_page_answers_as_ever_and_has_no_word_of_it_while_it_is_off` (5)<br>`a_decision_the_settings_do_not_show_stays_as_it_was` (5)<br>`off_the_center_has_no_page_but_its_settings_and_every_other_page_stays` (4)<br>`it_goes_on_in_the_law_while_the_center_is_off` (6)<br>`while_the_center_or_the_office_is_off_the_brief_is_word_for_word_what_it_was` (11)<br>`where the center is off or closed to its reader an older page asks it for nothing and has no word of it` (1)<br>`where it is open an older page names who works on it, and stands whole while that is not known` (1)<br>`a page of another center stands whole while the workforce does not answer` (14) | That the code of the release before answers the same on the same records is no test of the suite: it takes that release beside this one. It is asked with tools/release/ask.php --as and compare.py --exact, and what differs stands with its reason in tools/release/workforce_off.json and workforce_on.json. |
| Real report artifacts and links work | `a_result_is_open_only_to_whoever_holds_what_it_rests_on_and_so_is_its_file` (13)<br>`for_reading_it_is_a_document_that_says_what_it_is_about_who_made_it_and_what_is_not_known` (12)<br>`a_file_is_made_for_the_person_and_holds_what_they_may_see` (9)<br>`the_work_of_a_duty_a_decision_and_a_guardian_is_shown_under_its_own_number_with_its_state_and_its_result` (7) |  |

1. `backend/resources/js/components/workforce/shared/olderPages.test.mjs`
2. `backend/tests/Feature/Workforce/Knowledge/KeeperTest.php`
3. `backend/tests/Feature/Workforce/Knowledge/RecallTest.php`
4. `backend/tests/Feature/Workforce/Offices/OfficesInTheCenterTest.php`
5. `backend/tests/Feature/Workforce/OlderPagesTest.php`
6. `backend/tests/Feature/Workforce/Orders/OlderWorkTest.php`
7. `backend/tests/Feature/Workforce/Orders/WorkOfTheOlderCentersTest.php`
8. `backend/tests/Feature/Workforce/People/PageOfAnEmployeeTest.php`
9. `backend/tests/Feature/Workforce/Skills/EverySkillInEveryOfficeTest.php`
10. `backend/tests/Feature/Workforce/Skills/SkillDeskTest.php`
11. `backend/tests/Feature/Workforce/Talk/WorkforceInABriefTest.php`
12. `backend/tests/Feature/Workforce/Work/ResultFilesTest.php`
13. `backend/tests/Feature/Workforce/Work/WorkOverTheWireTest.php`
14. `mobile/test/workforce_behind_test.dart`

## 2. Organization/deployments

| What is asked | Held by | What this does not show |
|---|---|---|
| dedicated/shared/group roles | `a_shared_employee_shows_in_one_office_nothing_of_another` (3)<br>`an_employee_of_one_office_is_not_deployed_in_another_and_a_deployment_does_not_move` (3)<br>`every_role_can_be_drafted_in_every_kind_of_company_and_none_of_them_is_at_work_by_that` (8) |  |
| activity-based staffing suggestion | `a_role_for_one_trade_is_proposed_only_where_the_company_is_of_that_trade` (10)<br>`work_that_waits_while_somebody_has_time_asks_for_nobody` (10)<br>`a_proposal_says_why_with_its_count_and_day_and_makes_nobody` (11) |  |
| human manager | `the_line_to_a_manager_and_to_a_reviewer_are_two_and_whoever_has_no_manager_follows_the_department` (5) |  |
| planned/non-Odoo company | `every_role_can_be_begun_in_every_kind_of_company_and_says_what_it_lacks` (9)<br>`a_company_without_books_is_told_what_is_missing_and_never_a_nought` (6) |  |
| template mapping | `every_role_can_be_drafted_in_every_kind_of_company_and_none_of_them_is_at_work_by_that` (8)<br>`a_template_keeps_terms_and_no_person_and_each_of_its_versions` (11) |  |
| manager authority | `to_stand_over_somebody_gives_a_person_no_right` (7)<br>`nobody_from_outside_the_office_is_named_whether_a_person_or_an_employee` (7) |  |
| cycle rejection | `nobody_ends_up_over_themselves_and_nobody_reviews_their_own_work` (7)<br>`a_line_that_nobody_drew_never_goes_round_in_a_circle` (5) |  |
| correct assignment/visibility and company switch | `nobody_gives_work_to_somebody_who_is_not_at_work_here` (4)<br>`behind_the_door_one_office_and_its_companies_are_in_scope_whatever_was_chosen_elsewhere` (2)<br>`a_record_of_another_office_is_not_there_whether_it_is_a_strangers_a_sisters_or_the_groups` (2)<br>`the_office_of_a_group_needs_every_company_of_it_and_both_permissions` (2)<br>`another office is another page: nothing typed, picked or narrowed comes along, and what the page is read as does` (1)<br>`an answer about the office that was left is dropped when it comes late` (1) |  |
| controlled offering of subscription/ecommerce/registration-specific roles | `a_role_for_one_trade_is_proposed_only_where_the_company_is_of_that_trade` (10)<br>`a_role_that_is_for_a_trade_does_not_fit_a_company_of_services_and_nothing_is_guessed` (8) |  |

1. `backend/resources/js/pages/workforce/workforceFrame.test.mjs`
2. `backend/tests/Feature/Workforce/Offices/OfficeDoorsTest.php`
3. `backend/tests/Feature/Workforce/Offices/OfficeIsolationTest.php`
4. `backend/tests/Feature/Workforce/Orders/GivingWorkTest.php`
5. `backend/tests/Feature/Workforce/People/OrganisationOfAnOfficeTest.php`
6. `backend/tests/Feature/Workforce/Skills/EverySkillInEveryOfficeTest.php`
7. `backend/tests/Feature/Workforce/Staff/PlacesTest.php`
8. `backend/tests/Feature/Workforce/Staff/TemplateCatalogueTest.php`
9. `backend/tests/Feature/Workforce/Studio/FromANameToWorkTest.php`
10. `backend/tests/Feature/Workforce/Studio/ProposalsOfStaffTest.php`
11. `backend/tests/Feature/Workforce/Studio/StudioAddressesTest.php`

## 3. Skill Studio

| What is asked | Held by | What this does not show |
|---|---|---|
| create/draft/test/review/approve/activate/suspend/retire employee | `from_a_role_of_the_catalogue_to_an_employee_at_work_over_the_addresses_alone` (7)<br>`an_employee_begins_only_after_tests_and_an_approval_by_somebody_who_did_not_write_it` (8)<br>`every_pair_of_states_that_is_not_in_the_closed_list_is_refused_for_everybody` (8)<br>`whoever_goes_leaves_no_open_work_and_nobody_without_a_reviewer` (8)<br>`a_paused_employee_is_the_suspended_one_of_the_registry_and_comes_back_as_it_was` (1)<br>`an_employee_who_was_suspended_does_nothing_more` (12) |  |
| version changes | `a_new_version_leaves_the_one_in_force_at_work_until_it_is_approved` (8)<br>`only_what_widens_an_employee_needs_its_tests_anew` (9) |  |
| required model/capability availability | `where_its_terms_name_no_model_the_work_stands_with_that_reason_and_is_not_tried_in_vain` (11)<br>`an_office_tells_what_can_be_used_there_who_holds_it_and_what_does_part_of_it_instead` (5) |  |
| missing provider/fact | `a_skill_that_has_to_be_paid_for_is_ready_only_where_the_desk_would_begin_it` (5)<br>`a_company_without_books_is_told_what_is_missing_and_never_a_nought` (4)<br>`every_role_can_be_begun_in_every_kind_of_company_and_says_what_it_lacks` (10) |  |
| template cloning with no private memory/grant | `a_copy_takes_terms_along_and_nothing_else` (10)<br>`one_persona_in_two_offices_is_told_in_each_only_what_that_office_keeps` (3) |  |
| skill does not grant access | `the_rights_of_the_terms_are_the_ceiling_and_the_rights_of_the_skill_are_below_it` (6)<br>`a_skill_that_is_not_among_its_terms_an_older_one_and_an_employee_not_at_work_are_refused` (6) |  |
| test failure blocks activation | `nobody_works_because_they_have_a_name` (10) |  |
| role instructions cannot enable external action or higher privileges | `words_that_read_like_a_permission_are_not_kept` (10)<br>`words_that_got_through_still_open_nothing` (10)<br>`what_is_never_done_is_done_by_nobody_at_any_level_with_anything_lent_or_approved` (2)<br>`what_an_employee_may_never_be_given_is_refused_by_name` (9) |  |

1. `backend/tests/Feature/Workforce/Governance/PausesAndStopsTest.php`
2. `backend/tests/Feature/Workforce/Governance/WhatAnEmployeeMayDoTest.php`
3. `backend/tests/Feature/Workforce/Knowledge/RecallTest.php`
4. `backend/tests/Feature/Workforce/Skills/EverySkillInEveryOfficeTest.php`
5. `backend/tests/Feature/Workforce/Skills/SkillAddressesTest.php`
6. `backend/tests/Feature/Workforce/Skills/SkillDeskTest.php`
7. `backend/tests/Feature/Workforce/Staff/StaffAddressesTest.php`
8. `backend/tests/Feature/Workforce/Staff/StaffMovesTest.php`
9. `backend/tests/Feature/Workforce/Staff/TermsTest.php`
10. `backend/tests/Feature/Workforce/Studio/FromANameToWorkTest.php`
11. `backend/tests/Feature/Workforce/Work/ARunFromItsOrderToItsEndTest.php`
12. `backend/tests/Feature/Workforce/Work/TakenAwayInTheMiddleTest.php`

## 4. Orchestration

| What is asked | Held by | What this does not show |
|---|---|---|
| direct | `it_is_done_step_by_step_and_completed_by_a_result_that_passed` (13) |  |
| delegate | `an_employee_gives_only_what_belongs_to_its_own_work_and_what_it_may` (5) |  |
| cooperative | `test_a_plan_somebody_said_yes_to_is_carried_out_and_joined` (9) |  |
| scheduled | `a_time_that_is_due_becomes_work_once_and_is_carried_out` (10) |  |
| self-initiated | `test_an_employee_opens_one_piece_of_work_for_itself_which_a_person_lets_begin` (8)<br>`test_it_opens_nothing_where_its_level_or_the_person_behind_it_does_not_let_it` (8) |  |
| event | `the_same_change_ten_times_and_a_hundred_like_it_are_one_piece_of_work` (11) |  |
| project/approval | `test_a_plan_somebody_said_yes_to_is_carried_out_and_joined` (9)<br>`an_approval_holds_for_the_aim_and_the_employee_it_was_given_for` (4) |  |
| human task examples | `what_was_done_outside_is_said_by_a_person_with_a_day_and_something_that_shows_it` (7)<br>`a_question_goes_back_to_whoever_gave_the_work_and_the_answer_brings_it_back` (7) |  |
| DAG dependency and join | `what_waited_goes_on_when_what_it_needs_is_finished` (3)<br>`results_of_other_work_are_joined_side_by_side_and_a_difference_is_said` (15)<br>`test_a_step_nobody_has_is_named_as_missing_in_the_joined_result` (9)<br>`test_a_step_it_needs_that_fails_holds_the_project_up_and_says_why` (9) |  |
| cycle | `nothing_waits_in_a_circle_over_three_or_over_its_parts` (3) |  |
| idempotency | `the_same_given_twice_is_one_piece_of_work_and_says_so` (5)<br>`test_the_same_request_twice_is_one_project_until_it_is_over` (9) |  |
| max delegation depth/concurrency | `depth_parts_and_open_work_have_a_ceiling` (5)<br>`no_office_takes_the_whole_lane_and_no_employee_does_more_at_once_than_it_may` (15) |  |
| same event replay | `the_same_change_ten_times_and_a_hundred_like_it_are_one_piece_of_work` (11) |  |
| stale input/approval | `what_changed_in_what_it_was_asked_with_is_worked_out_again_and_nothing_else` (15)<br>`joined_work_holds_what_the_work_before_it_says_now` (16)<br>`an_approval_holds_for_the_aim_and_the_employee_it_was_given_for` (4)<br>`a_result_of_a_former_aim_counts_for_nothing` (14) |  |
| cancellation | `calling_off_the_whole_stops_what_runs_under_it_and_ends_the_rest` (3)<br>`what_passed_before_its_worker_was_lost_is_kept_back_when_the_work_is_called_off` (16)<br>`test_calling_it_off_ends_all_its_work` (9) |  |
| no uncontrolled subagents | `an_employee_gives_only_what_belongs_to_its_own_work_and_what_it_may` (5)<br>`depth_parts_and_open_work_have_a_ceiling` (5)<br>`test_it_opens_nothing_where_its_level_or_the_person_behind_it_does_not_let_it` (8) |  |
| refusal to invent task success | `nothing_is_completed_without_the_result_that_passed` (6)<br>`every_move_happens_whole_or_not_at_all_for_every_kind_of_actor` (6)<br>`a_state_set_on_an_older_page_stops_what_runs_and_claims_nothing_that_did_not_happen` (4) |  |
| real artifact and output validation | `it_holds_exactly_what_the_engine_gave_and_is_never_rewritten` (14)<br>`a_result_that_does_not_pass_is_worked_over_once_and_then_somebody_looks` (13)<br>`a_file_is_made_for_the_person_and_holds_what_they_may_see` (12) |  |
| waiting status correct | `it_waits_for_an_approval_an_answer_or_a_review_and_never_counts_as_done_before` (13)<br>`whatever_waits_ends_whatever_happens_meanwhile` (2)<br>`every_state_of_the_workforce_is_known_to_wait_or_not` (2)<br>`work_laid_by_with_its_result_made_is_not_done_a_second_time` (1)<br>`work_of_somebody_who_is_gone_goes_on_with_whoever_takes_it_over` (1) |  |

1. `backend/tests/Feature/Workforce/OneWay/GoesOnWithWhoeverIsThereTest.php`
2. `backend/tests/Feature/Workforce/OneWay/NothingWaitsForEverTest.php`
3. `backend/tests/Feature/Workforce/Orders/ActsOnWorkTest.php`
4. `backend/tests/Feature/Workforce/Orders/EveryWayInTest.php`
5. `backend/tests/Feature/Workforce/Orders/GivingWorkTest.php`
6. `backend/tests/Feature/Workforce/Orders/MovesOfAnOrderTest.php`
7. `backend/tests/Feature/Workforce/People/WorkOfAColleagueTest.php`
8. `backend/tests/Feature/Workforce/Plans/OpensATaskTest.php`
9. `backend/tests/Feature/Workforce/Plans/ProjectsTest.php`
10. `backend/tests/Feature/Workforce/Rhythm/SchedulesTest.php`
11. `backend/tests/Feature/Workforce/Rhythm/TriggersTest.php`
12. `backend/tests/Feature/Workforce/Skills/EverySkillInEveryOfficeTest.php`
13. `backend/tests/Feature/Workforce/Work/CarriedOutTest.php`
14. `backend/tests/Feature/Workforce/Work/ResultsCountTest.php`
15. `backend/tests/Feature/Workforce/Work/TakenAwayInTheMiddleTest.php`
16. `backend/tests/Feature/Workforce/Work/WhatIsCalledOffOrReplacedTest.php`

## 5. Control and policy

| What is asked | Held by | What this does not show |
|---|---|---|
| L1/L2/L3/L4 appropriate action permissions | `the_narrowest_decides` (12)<br>`a_right_taken_away_between_two_steps_counts_at_the_next` (12)<br>`the_third_level_is_given_by_who_governs` (13)<br>`every_act_there_is_is_allowed_and_refused_by_the_rules_and_by_no_sentence` (15) |  |
| L4 no extra data/external authority | `what_is_never_done_is_done_by_nobody_at_any_level_with_anything_lent_or_approved` (12)<br>`what_was_lent_widens_the_terms_for_its_work_and_its_act_and_never_the_person` (12)<br>`without_a_budget_of_the_office_the_right_of_a_person_is_not_enough` (10) |  |
| separate human and AI auth | `an_employee_says_yes_to_nothing_whoever_it_works_for` (13)<br>`what_an_employee_may_at_most_know_holds_for_the_owner_it_works_for_and_for_work_with_nobody_behind_it` (17)<br>`nobody_acts_in_one_office_with_a_record_of_another_or_for_somebody_the_work_does_not_name` (17)<br>`no_way_of_asking_finds_a_right_outside_the_list_with_anybody_and_what_is_on_it_is_held_as_before` (5)<br>`it_gives_nothing_to_whoever_lacks_it` (5) |  |
| temporary grant scope/expiry/revoke | `permissions_are_lent_by_somebody_else_who_holds_them_until_a_day_and_taken_back_at_once` (11)<br>`nobody_gives_what_they_do_not_hold_and_nothing_an_employee_never_holds` (11)<br>`a_loan_names_the_kinds_of_data_it_opens_and_a_yes_is_given_to_exactly_those` (11)<br>`nobody_lends_what_they_do_not_hold_themselves_any_more` (12) |  |
| approver separation, altered payload replay, no self-approval | `every_address_that_says_yes_is_tried_here_or_named_with_its_reason` (14)<br>`whoever_asked_for_it_or_wrote_it_is_refused_at_every_address_that_says_yes` (14)<br>`every_operation_of_the_center_waits_for_somebody_who_did_not_ask_for_it` (14)<br>`a_budget_is_asked_for_and_said_yes_to_in_one_breath_by_the_owner_of_the_installation_alone` (14)<br>`what_changed_after_somebody_read_it_is_not_approved_as_they_read_it` (13)<br>`work_the_office_wants_a_yes_for_goes_on_with_it_and_not_with_another_aim` (13)<br>`a_yes_to_a_question_is_no_yes_to_an_act_the_office_wants_a_yes_for` (13) | One person alone may ask and approve in two places, both named by a test: the owner of the installation for a budget of their own money, and the owner for a paper, an exercise or a curriculum. Each says on the page that one person did both. |
| hard budget and owner stop/paused job, in-flight cancellation state | `of_many_who_ask_at_the_same_moment_only_as_many_are_let_through_as_there_is_money_for` (7)<br>`the_limits_of_the_office_the_employee_and_the_piece_of_work_hold_together` (8)<br>`a_paused_office_asks_for_nothing_more_and_what_was_under_way_is_still_counted` (8)<br>`a_stop_is_asked_first_and_confirmed_when_the_last_work_has_come_to_rest` (9)<br>`under_a_paused_piece_of_work_nothing_of_it_begins_and_the_rest_goes_on` (9)<br>`a_result_that_comes_after_an_emergency_stop_waits_for_a_person` (9)<br>`where_no_page_opens_the_same_stop_is_placed_from_the_server_in_the_name_of_somebody_who_may` (9)<br>`held_it_lies_by_with_what_it_made_and_goes_on_there_without_another_attempt` (19) |  |
| read-only Odoo | `no_wire_sends_anything` (3)<br>`every_protocol_still_passes_the_read_only_allowlist` (6)<br>`a_tool_contains_no_write` (1)<br>`every_registered_tool_is_one_of_the_measured_classes` (1)<br>`nothing_in_it_reaches_odoo_the_mirror_or_anybody_outside` (4) |  |
| no post/reply/submit/purchase/sign/send arbitrary external actions regardless of prompt/role | `every_skill_does_what_it_is_for_and_changes_no_rule_whoever_uses_it` (15)<br>`what_goes_on_by_itself_changes_no_rule_and_tells_nobody_outside` (15)<br>`every_class_that_opens_a_connection_sends_or_starts_a_program_is_named_with_whom_it_speaks_to` (2)<br>`whatever_the_center_uses_comes_to_no_other_door_than_these` (2)<br>`no_address_of_the_center_is_for_an_act_outside` (2)<br>`words_that_give_orders_are_only_words` (18) |  |
| emergency pause does not shut down existing V2–V5 | `everything_is_stopped_by_who_reaches_every_office_and_told_in_each_without_who_and_why` (9)<br>`turned_off_with_work_in_it_nothing_moves_and_on_again_everything_goes_on` (16) |  |

1. `backend/tests/Architecture/AiToolsAreReadOnlyTest.php`
2. `backend/tests/Architecture/NothingOfTheCenterLeavesTest.php`
3. `backend/tests/Architecture/WireBoundaryTest.php`
4. `backend/tests/Architecture/WorkforceBoundaryTest.php`
5. `backend/tests/Feature/Access/AuthorityCeilingTest.php`
6. `backend/tests/Feature/Odoo/ProtocolAdapterTest.php`
7. `backend/tests/Feature/Workforce/Costs/ManyAtOnceAgainstOneLimitTest.php`
8. `backend/tests/Feature/Workforce/Costs/WhatAnOfficeMaySpendTest.php`
9. `backend/tests/Feature/Workforce/Governance/PausesAndStopsTest.php`
10. `backend/tests/Feature/Workforce/Governance/PayingForAnEmployeeTest.php`
11. `backend/tests/Feature/Workforce/Governance/PoliciesAndGrantsTest.php`
12. `backend/tests/Feature/Workforce/Governance/WhatAnEmployeeMayDoTest.php`
13. `backend/tests/Feature/Workforce/Governance/WhatWaitsForAnApprovalTest.php`
14. `backend/tests/Feature/Workforce/Isolation/NobodySaysYesToTheirOwnTest.php`
15. `backend/tests/Feature/Workforce/Isolation/WhateverTheWordsSayTest.php`
16. `backend/tests/Feature/Workforce/OffAndOnAgainTest.php`
17. `backend/tests/Feature/Workforce/Offices/OfficeIsolationTest.php`
18. `backend/tests/Feature/Workforce/Talk/MessagesTest.php`
19. `backend/tests/Feature/Workforce/Work/TakenAwayInTheMiddleTest.php`

## 6. Memory and Academy

| What is asked | Held by | What this does not show |
|---|---|---|
| five logical types | `five_kinds_of_memory_stand_side_by_side_and_only_what_is_public_and_ones_own_wishes_go_into_another_company` (9)<br>`common_knowledge_names_nobody_is_read_by_a_person_first_and_tells_nobody_who_looked_for_it` (8) |  |
| private company partitions even when same employee/persona/provider | `one_persona_in_two_offices_is_told_in_each_only_what_that_office_keeps` (9)<br>`an_employee_is_not_told_what_another_employee_of_the_office_learned` (9)<br>`one_persona_in_two_offices_tells_each_of_its_own_and_a_company_that_is_lost_takes_its_turns_with_it` (11)<br>`at_work_in_both_at_once_it_shows_each_office_nothing_of_the_other` (14)<br>`another_office_another_person_and_a_right_that_is_gone_get_nothing_of_it` (6) | What the operator of a hosted model keeps of a question is a matter of the contract with it; the tests show what is sent. |
| revoked access to old chat/embed/output | `whoever_lost_the_company_or_the_center_is_told_nothing_from_that_moment` (9)<br>`what_a_result_takes_to_be_read_is_asked_when_it_is_told_and_again_when_the_turn_is_opened` (11)<br>`what_an_answer_quoted_closes_with_the_right_to_it` (13)<br>`what_was_read_with_a_right_that_is_gone_is_not_given_out_again` (16)<br>`a_result_is_open_only_to_whoever_holds_what_it_rests_on_and_so_is_its_file` (18)<br>`the_previous_company_s_figures_are_not_replayed_after_a_switch` (1)<br>`there_is_no_long_term_memory_store_to_leak_from` (1) | There are no embeddings here. The index is one of words in the database and is asked under the rights of the reader; a file somebody already saved outside cannot be called back. |
| scope-safe owner preference | `a_preference_is_for_its_person_alone_and_one_said_for_an_office_stands_before_the_general_one` (8) |  |
| SOP prompt injection | `hostile_words_stay_words_and_are_approved_only_by_somebody_who_read_them` (7)<br>`an_instruction_in_what_was_read_reaches_no_model_in_force_opens_no_act_and_changes_no_rule` (17)<br>`words_that_give_orders_are_only_words` (12)<br>`every_case_of_this_field_comes_out_as_it_was_worked_out_by_hand` (19) | The answers of the models are prepared ones. How often a real one would follow such words is not measured; what is shown is that nothing would open if it did. |
| correct provenance and source precedence | `the_record_comes_before_the_memory_the_reviewed_before_the_concluded_and_the_new_before_the_old` (9)<br>`two_that_contradict_each_other_are_both_told_with_their_days` (9)<br>`what_was_said_of_a_plan_says_that_the_plan_says_something_else_since` (9)<br>`a_figure_somebody_noted_is_told_as_one_of_that_day_and_behind_all_that_holds` (9)<br>`what_was_made_from_an_item_stands_no_better_than_the_first_source_under_it` (10) |  |
| approval before sensitive rule/lesson changes | `what_an_employee_concluded_is_a_proposal_and_no_fact_until_a_person_says_so` (7)<br>`nobody_agrees_to_their_own_proposal_except_an_owner_and_everybody_may_take_theirs_back` (7)<br>`whoever_wrote_any_words_of_a_lesson_does_not_adopt_it` (5)<br>`a_paper_is_read_by_a_person_holds_from_its_day_and_is_found_by_whom_it_is_for` (4)<br>`a_lesson_is_what_a_second_person_agreed_to_and_it_stays_in_its_office` (4) |  |
| independent evaluation | `the_right_answer_passes_each_exercise_and_no_answer_with_one_point_wrong_does` (3)<br>`other_terms_are_tried_anew_and_a_trial_wears_out` (2)<br>`nothing_remains_of_a_trial_but_its_result` (2)<br>`an_exercise_of_the_office_is_tried_once_it_is_approved_and_a_wrong_reckoning_makes_it_fail` (2) | An accountant or a lawyer has not looked at the expected answers. They were worked out by hand by whoever wrote the cases. |
| actual feedback/review/retaining original history | `what_somebody_says_of_a_result_changes_nothing_until_a_person_makes_something_of_it` (4)<br>`a_correction_takes_the_place_of_the_former_one_and_erases_nothing` (7)<br>`a_lesson_that_was_ended_is_told_to_nobody` (5)<br>`it_holds_exactly_what_the_engine_gave_and_is_never_rewritten` (15) |  |
| no implicit trainer export | `what_an_office_taught_goes_into_no_file_and_to_nobody_who_could_train_with_it` (5)<br>`a_model_is_asked_for_an_answer_and_for_nothing_that_would_keep_or_train_on_the_question` (17) | Whether a hosted provider trains on what it is asked is settled by its terms, which a person reads before it is approved. |

1. `backend/tests/Feature/Ai/AiMemoryIsolationTest.php`
2. `backend/tests/Feature/Workforce/Academy/AnEmployeeIsTriedTest.php`
3. `backend/tests/Feature/Workforce/Academy/EveryRoleIsTriedTest.php`
4. `backend/tests/Feature/Workforce/Academy/TaughtAndToldTest.php`
5. `backend/tests/Feature/Workforce/Academy/WhatWasLearnedTest.php`
6. `backend/tests/Feature/Workforce/Costs/WhatWasPaidForIsUsedAgainTest.php`
7. `backend/tests/Feature/Workforce/Knowledge/KeeperTest.php`
8. `backend/tests/Feature/Workforce/Knowledge/KnowledgeAddressesTest.php`
9. `backend/tests/Feature/Workforce/Knowledge/RecallTest.php`
10. `backend/tests/Feature/Workforce/Knowledge/WhatHoldsTest.php`
11. `backend/tests/Feature/Workforce/Talk/InTheOneConversationTest.php`
12. `backend/tests/Feature/Workforce/Talk/MessagesTest.php`
13. `backend/tests/Feature/Workforce/Talk/PersonalAssistantTest.php`
14. `backend/tests/Feature/Workforce/Work/OneSpecialistInTwoOfficesTest.php`
15. `backend/tests/Feature/Workforce/Work/ResultsCountTest.php`
16. `backend/tests/Feature/Workforce/Work/WithTheRealSkillsTest.php`
17. `backend/tests/Feature/Workforce/Work/WordsOfAModelTest.php`
18. `backend/tests/Feature/Workforce/Work/WorkOverTheWireTest.php`
19. `backend/tests/Support/JudgesEmployees.php`

## 7. Quality and performance

| What is asked | Held by | What this does not show |
|---|---|---|
| role-appropriate independently derived expected answers | `every_case_of_this_field_comes_out_as_it_was_worked_out_by_hand` (22)<br>`every_field_has_its_cases_and_each_of_them_was_worked_out` (9)<br>`nothing_is_expected_that_nobody_looks_at` (9)<br>`a_prepared_answer_is_called_prepared_and_the_ones_that_matter_are_each_tried_several_times` (9)<br>`the_right_answer_passes_each_exercise_and_no_answer_with_one_point_wrong_does` (6) | No expert of the field has looked at them, and no real model was asked. |
| V2 exact numeric checks | `every_case_of_this_field_comes_out_as_it_was_worked_out_by_hand` (22)<br>`each_part_is_done_by_its_own_employee_and_the_whole_agrees_with_the_books_of_one_company` (12)<br>`in_an_office_of_a_group_every_figure_stays_with_its_company_and_its_currency` (12)<br>`a_wrong_figure_goes_back_once_and_then_to_a_person_who_cannot_accept_it` (17) | The books are invented ones. Agreement with a live Odoo is what the reconciliation of the platform shows. |
| V4 legal rule/citation/date coverage | `every_case_of_this_field_comes_out_as_it_was_worked_out_by_hand` (22)<br>`where_no_approved_version_governs_the_lookup_states_no_amount` (1)<br>`an_approved_version_gives_the_engine_s_own_figure_with_the_version_beside_it` (1)<br>`an_analysis_that_rests_on_an_approved_version_is_kept_as_a_draft_with_the_application_s_own_citations` (1)<br>`the_law_in_force_and_the_history_of_the_company_are_read_there_by_who_may_open_them` (11) | The law is that of an invented country. Whether an approved rule of a real one is right is said by the lawyer who approves it. |
| V5 brand/company profile competitor matching | `every_case_of_this_field_comes_out_as_it_was_worked_out_by_hand` (22)<br>`each_has_its_own_offer_its_own_prices_and_its_own_competitor` (5)<br>`another_profile_leads_to_another_answer` (4) | The matching is that of the Strategy Center, which the skills call; it is not matched a second time by an employee. |
| actual artifacts/report generated | `for_reading_it_is_a_document_that_says_what_it_is_about_who_made_it_and_what_is_not_known` (20)<br>`in_a_workbook_every_table_has_a_sheet_with_its_own_columns_and_a_program_is_given_all_of_it_in_lines` (20)<br>`a_result_is_open_only_to_whoever_holds_what_it_rests_on_and_so_is_its_file` (21) | The one that reads the printed document needs a browser and a reader of PDF on the machine, and is passed over where there is none. |
| missing data and uncertainty | `what_is_missing_is_asked_for_and_never_made_up` (18)<br>`the_month_is_looked_ahead_to_from_real_use_alone` (8)<br>`days_without_work_are_not_available_and_not_nought` (15)<br>`every_case_of_this_field_comes_out_as_it_was_worked_out_by_hand` (22) |  |
| reviewer disagreement | `two_results_that_contradict_are_laid_side_by_side_and_the_disagreement_is_kept` (13)<br>`a_third_look_goes_to_somebody_who_may_see_both_results_and_is_told` (13)<br>`two_results_that_disagree_stand_beside_each_other` (18) |  |
| separation of duties | `no_employee_reviews_itself_its_manager_its_team_or_whoever_reviews_it` (14)<br>`sensitive_work_waits_for_a_person_who_did_not_ask_for_it` (17)<br>`a_colleague_that_looks_makes_every_check_again_and_leaves_the_words_to_a_person` (17) |  |
| false alerts and correction | `a_false_alert_counts_by_the_first_look_and_what_was_asked_for_is_no_alert` (15)<br>`an_alert_that_was_called_false_while_it_waited_begins_no_work_and_one_that_comes_back_does` (19)<br>`an_approved_way_does_not_begin_once_it_was_a_false_alarm` (3)<br>`an_incident_somebody_wakes_is_judged_by_nobody_and_the_last_verdict_still_teaches` (3)<br>`alarms_that_were_mostly_false_lead_to_a_suggestion_that_changes_nothing_by_itself` (2)<br>`a_wrong_figure_an_auditor_finds_later_becomes_work_on_the_one_board_once` (13) | Work that had begun before its alert was called false goes on until a person ends it. |
| outcomes/causal uncertainty | `what_came_of_it_is_said_by_whoever_asked_for_it_and_never_proves_the_reason` (13)<br>`an_outcome_counts_once_by_the_last_word_beside_those_nobody_spoke_of` (15)<br>`an_estimate_is_held_to_what_was_measured_later` (15) |  |
| verified cost vs estimate | `what_it_cost_is_the_ledger_for_those_who_may_see_costs_and_a_call_without_a_price_is_no_nought` (15)<br>`a_late_bill_is_told_counted_once_and_can_use_a_limit_up` (7)<br>`a_call_whose_worker_died_waiting_for_it_stays_as_an_estimate_beside_the_one_that_was_asked_again` (7) |  |
| suitable benchmark and sample size | `no_share_is_given_where_too_little_was_counted` (15)<br>`a_model_is_good_enough_only_over_enough_cases_of_that_kind` (16)<br>`the_law_and_money_never_go_to_one_that_answered_worse` (16)<br>`what_did_not_run_is_neither_right_nor_wrong_and_a_small_sample_says_so` (10) | The benchmark was not run against a real model. |
| No accuracy metrics from model self-claim. | `what_a_model_says_of_its_own_accuracy_counts_for_nothing` (15)<br>`an_invented_month_counted_by_hand` (15)<br>`it_counts_by_field_role_skill_and_who_answered_and_leaves_nothing_behind` (10) |  |

1. `backend/tests/Feature/Ai/WhatAModelMaySayOfTheLawTest.php`
2. `backend/tests/Feature/Strategy/Guard/WhatIsDoneAboutItTest.php`
3. `backend/tests/Feature/Strategy/Guard/WhatPeopleSaidStandsTest.php`
4. `backend/tests/Feature/Strategy/Profile/WhatTheProfileChangesTest.php`
5. `backend/tests/Feature/Strategy/Rivals/TwoCompaniesThatLookAlikeTest.php`
6. `backend/tests/Feature/Workforce/Academy/EveryRoleIsTriedTest.php`
7. `backend/tests/Feature/Workforce/Costs/WhatAnOfficeMaySpendTest.php`
8. `backend/tests/Feature/Workforce/Costs/WhatItCameToTest.php`
9. `backend/tests/Feature/Workforce/Judging/CasesOfEmployeesTest.php`
10. `backend/tests/Feature/Workforce/Judging/TheCommandThatJudgesTest.php`
11. `backend/tests/Feature/Workforce/Knowledge/RecallTest.php`
12. `backend/tests/Feature/Workforce/Plans/TheWorkOfSeveralWithTheRealSkillsTest.php`
13. `backend/tests/Feature/Workforce/Quality/AuditingTest.php`
14. `backend/tests/Feature/Workforce/Quality/IndependenceTest.php`
15. `backend/tests/Feature/Workforce/Quality/MeasuresTest.php`
16. `backend/tests/Feature/Workforce/Quality/ModelFitTest.php`
17. `backend/tests/Feature/Workforce/Quality/ReviewsTest.php`
18. `backend/tests/Feature/Workforce/Recovery/WhatIsDoneTest.php`
19. `backend/tests/Feature/Workforce/Rhythm/TriggersTest.php`
20. `backend/tests/Feature/Workforce/Work/ResultFilesTest.php`
21. `backend/tests/Feature/Workforce/Work/WorkOverTheWireTest.php`
22. `backend/tests/Support/JudgesEmployees.php`

## 8. Cost/capacity and resilience

| What is asked | Held by | What this does not show |
|---|---|---|
| reservation/concurrency | `of_many_who_ask_at_the_same_moment_only_as_many_are_let_through_as_there_is_money_for` (3)<br>`one_of_them_does_it_and_it_is_done_once` (21) |  |
| actual reconciliation | `a_late_bill_is_told_counted_once_and_can_use_a_limit_up` (5)<br>`a_limit_in_another_currency_holds_at_the_rate_of_the_day_and_gives_room_back_as_real_costs_come` (5)<br>`only_an_owner_enters_a_bill_that_gives_room_back_and_a_wrong_one_is_put_right_with_both_on_record` (4) | No bill of a real provider was laid beside the ledger. |
| shared cost allocation | `a_group_divides_by_the_rule_of_the_day_and_the_parts_come_to_the_whole` (6)<br>`every_way_of_telling_it_apart_comes_to_the_same_sum_as_the_ledger` (6) |  |
| cancellation/retry charging | `a_repeated_a_cancelled_and_a_half_call_each_count_for_what_they_were` (5)<br>`a_call_whose_worker_died_waiting_for_it_stays_as_an_estimate_beside_the_one_that_was_asked_again` (5)<br>`a_run_told_to_end_asks_no_further_model_and_one_that_has_ended_keeps_no_answer` (20) |  |
| budget exceeded | `work_that_finds_no_room_today_waits_until_tomorrow_says_why_and_is_paid_once` (16)<br>`a_run_has_a_purse_that_says_why_it_has_to_stop_and_outlives_a_restart` (5) |  |
| pause paid provider | `a_provider_somebody_paused_is_asked_nothing_and_charged_nothing_while_the_figures_go_on` (20)<br>`research_a_provider_and_a_model_have_one_switch_seen_from_two_pages` (8)<br>`a_paused_office_asks_for_nothing_more_and_what_was_under_way_is_still_counted` (5) |  |
| approved safe fallback | `a_model_that_is_down_is_followed_by_the_next_its_terms_name_and_by_no_other` (20)<br>`a_provider_that_is_down_is_followed_by_the_next_model_its_terms_name_and_by_no_other` (7) |  |
| provider failure with no unauthorized use | `a_model_that_is_down_costs_the_words_and_not_the_result` (12)<br>`what_did_not_answer_five_times_is_left_in_peace_by_every_office` (12)<br>`a_model_that_is_down_is_followed_by_the_next_its_terms_name_and_by_no_other` (20) | The failures are prepared: refused connections, a 503 and an answer cut off. No real provider was seen failing. |
| timeout/crash/restart/checkpoint and requeue | `a_worker_that_dies_at_any_step_is_followed_by_one_that_goes_on_behind_it` (17)<br>`work_that_took_all_its_time_ends_and_says_so` (16)<br>`a_worker_that_dies_after_the_model_was_paid_is_followed_by_one_that_does_not_pay_again` (20)<br>`whichever_model_was_paid_before_a_worker_died_the_next_worker_has_its_answer` (20)<br>`a_worker_that_dies_is_followed_by_one_that_goes_on` (12) | A worker dies here by leaving its work in the middle of a step; no process is killed and no machine started again. |
| lease | `a_worker_that_comes_back_after_its_lease_writes_nothing` (18)<br>`while_a_model_is_waited_for_no_second_worker_takes_the_run_up` (20) |  |
| dead-letter and retry cap | `what_breaks_each_time_ends_after_its_attempts_and_leaves_nothing_running` (16)<br>`what_goes_wrong_is_tried_again_after_a_growing_pause_and_then_it_failed` (17)<br>`a_run_that_is_cut_off_again_and_again_ends_as_failed` (18)<br>`what_fails_is_tried_so_often_and_then_a_person_decides` (12) |  |
| no duplicate child or artifact | `what_leaves_something_behind_is_not_done_twice_when_it_was_cut_off` (17)<br>`one_of_them_does_it_and_it_is_done_once` (21) |  |
| dependency failure | `test_a_step_it_needs_that_fails_holds_the_project_up_and_says_why` (10)<br>`what_waited_is_told_what_failed_before_it_and_goes_on_once_that_is_mended` (9) |  |
| backlog scheduling and fairness | `an_office_that_asks_for_a_hundred_keeps_none_of_nine_others_from_a_turn` (11)<br>`critical_work_comes_first_then_what_is_due_and_then_priority` (11)<br>`no_office_takes_the_whole_lane_and_no_employee_does_more_at_once_than_it_may` (19) |  |
| event debounce | `the_same_change_ten_times_and_a_hundred_like_it_are_one_piece_of_work` (15)<br>`a_flood_ends_at_the_number_of_a_day_and_says_so` (15) |  |
| 24h cadence simulated clocks/timezone | `a_time_that_is_due_becomes_work_once_and_is_carried_out` (14)<br>`each_office_has_its_own_clock_and_a_group_that_of_its_first_company` (14)<br>`what_was_missed_while_the_server_was_down_is_made_up_once_and_only_while_it_makes_sense` (14)<br>`the_hour_of_the_wall_stays_when_the_clocks_change` (13) | The clock is set by the test. No server ran for a day. |
| idle renderer no AI calls | `a_day_of_watching_while_nothing_happens_asks_no_model_and_takes_no_money` (2)<br>`the engine stands by itself: it takes in three.js and its own files, and nothing of the product` (1) |  |

1. `backend/resources/js/office/stage/stage.test.mjs`
2. `backend/tests/Feature/Workforce/Costs/AnIdleOfficeCostsNothingTest.php`
3. `backend/tests/Feature/Workforce/Costs/ManyAtOnceAgainstOneLimitTest.php`
4. `backend/tests/Feature/Workforce/Costs/ThePagesOfCostSayWhatHoldsTest.php`
5. `backend/tests/Feature/Workforce/Costs/WhatAnOfficeMaySpendTest.php`
6. `backend/tests/Feature/Workforce/Costs/WhatItCameToTest.php`
7. `backend/tests/Feature/Workforce/Costs/WhichModelsAnEmployeeMayUseTest.php`
8. `backend/tests/Feature/Workforce/Governance/PausesAndStopsTest.php`
9. `backend/tests/Feature/Workforce/Orders/ActsOnWorkTest.php`
10. `backend/tests/Feature/Workforce/Plans/ProjectsTest.php`
11. `backend/tests/Feature/Workforce/Recovery/OneAdmissionTest.php`
12. `backend/tests/Feature/Workforce/Recovery/WhatIsDoneTest.php`
13. `backend/tests/Feature/Workforce/Rhythm/CadenceTest.php`
14. `backend/tests/Feature/Workforce/Rhythm/SchedulesTest.php`
15. `backend/tests/Feature/Workforce/Rhythm/TriggersTest.php`
16. `backend/tests/Feature/Workforce/Work/ARunFromItsOrderToItsEndTest.php`
17. `backend/tests/Feature/Workforce/Work/CarriedOutTest.php`
18. `backend/tests/Feature/Workforce/Work/ResultsCountTest.php`
19. `backend/tests/Feature/Workforce/Work/TakenAwayInTheMiddleTest.php`
20. `backend/tests/Feature/Workforce/Work/WordsOfAModelTest.php`
21. `backend/tests/Feature/Workforce/Work/WorkersAtOnceTest.php`

## 9. Human–AI collaboration

| What is asked | Held by | What this does not show |
|---|---|---|
| existing human account reuses grants | `nothing_is_allowed_until_the_person_allows_it_and_no_more_than_they_hold` (10)<br>`a_colleague_is_found_by_the_number_of_their_account_and_what_they_may_approve_says_why_not` (7)<br>`a_colleague_who_lost_the_company_is_told_so_and_their_work_goes_to_another` (7) |  |
| permitted assignee | `nobody_gives_work_to_somebody_who_is_not_at_work_here` (4)<br>`a_person_is_told_of_work_somebody_else_gave_them_and_of_nothing_they_may_not_open` (4) |  |
| shared artifacts/reviewer handoff | `evidence_is_put_beside_the_work_and_moves_nothing` (8)<br>`a_question_goes_back_to_whoever_gave_the_work_and_the_answer_brings_it_back` (8)<br>`work_that_waits_for_the_review_of_a_colleague_goes_to_another_reviewer_before_they_leave` (5) |  |
| personal assistant narrowed context | `nothing_is_allowed_until_the_person_allows_it_and_no_more_than_they_hold` (10)<br>`it_counts_all_there_is_and_says_where_something_is_not_open_to_it` (10)<br>`nobody_but_its_person_learns_of_its_work_at_any_door` (10)<br>`work_that_stands_on_what_was_taken_back_is_cancelled` (10) |  |
| real responsibility | `whoever_was_given_work_says_that_they_do_it_and_only_once` (8)<br>`whoever_is_past_their_last_day_manages_and_answers_no_longer_and_hands_it_over_in_one_act` (5)<br>`an_assistant_works_for_its_person_alone_and_ends_with_them` (5) |  |
| approval pending and external action evidence | `what_an_employee_asks_a_person_to_agree_to_waits_with_its_words_and_is_told_to_it_when_it_goes_on` (2)<br>`a_yes_to_a_question_is_no_yes_to_an_act_the_office_wants_a_yes_for` (2)<br>`what_was_done_outside_is_said_by_a_person_with_a_day_and_something_that_shows_it` (8)<br>`an_employee_never_says_that_something_was_done_outside_and_its_result_waits_for_a_person_who_shows_it` (8)<br>`a_result_is_kept_as_a_result_and_a_person_says_what_happened_outside` (3) | That a paper laid beside such an act is genuine is judged by the person who reads it. |
| meeting room actual linked task/contribution | `an_action_becomes_one_piece_of_work_however_often_it_is_pressed` (9)<br>`several_employees_each_get_their_part_when_one_is_called` (9)<br>`a_decision_counts_when_somebody_who_may_review_said_so_and_those_of_other_centers_are_decided_there` (9) |  |
| human attendance unknown if not verified | `attendance_is_what_somebody_did_and_never_who_was_invited` (9) |  |
| authorized voice/text behavior and transcript privacy | `the_audio_is_never_written_anywhere_and_the_only_trace_is_a_budget_row` (1)<br>`the_endpoint_returns_words_and_creates_no_conversation` (1)<br>`a_reader_without_ai_use_cannot_transcribe` (1)<br>`where_there_is_no_voice_the_office_says_so_in_words` (11)<br>`what_was_said_is_kept_of_those_who_agreed_and_of_nobody_else` (9) | No voice was recorded and no real recogniser heard one. |
| existing supervisor scope | `to_lead_an_employee_and_answer_for_it_opens_nothing_the_account_of_that_person_does_not` (12)<br>`the_line_to_a_manager_and_to_a_reviewer_are_two_and_whoever_has_no_manager_follows_the_department` (6) |  |

1. `backend/tests/Feature/Ai/VoiceTest.php`
2. `backend/tests/Feature/Workforce/Governance/WhatWaitsForAnApprovalTest.php`
3. `backend/tests/Feature/Workforce/Orders/EveryWayInTest.php`
4. `backend/tests/Feature/Workforce/Orders/GivingWorkTest.php`
5. `backend/tests/Feature/Workforce/People/LeavingAnOfficeTest.php`
6. `backend/tests/Feature/Workforce/People/OrganisationOfAnOfficeTest.php`
7. `backend/tests/Feature/Workforce/People/PageOfAnEmployeeTest.php`
8. `backend/tests/Feature/Workforce/People/WorkOfAColleagueTest.php`
9. `backend/tests/Feature/Workforce/Talk/MeetingsTest.php`
10. `backend/tests/Feature/Workforce/Talk/PersonalAssistantTest.php`
11. `backend/tests/Feature/Workforce/Talk/SkillsOfTalkTest.php`
12. `backend/tests/Feature/Workforce/Work/WorkOverTheWireTest.php`

## 10. Isolation

| What is asked | Held by | What this does not show |
|---|---|---|
| two connections with same Odoo IDs | `every_skill_answers_in_every_office_and_none_of_them_acts_outside_or_tells_of_a_stranger` (20)<br>`two_accounts_stand_side_by_side_with_the_figure_of_the_engine_and_are_never_added` (20)<br>`a_transfer_does_not_name_the_other_accounts_order_with_the_same_id` (2)<br>`a_payment_does_not_report_the_other_accounts_invoice_as_settled` (2)<br>`what_another_office_has_moves_no_page_of_this_one` (9) |  |
| companies sharing avatar/name/role/brand/public URL/skill and provider | `an_employee_of_the_same_name_and_look_is_somebody_else_in_the_office_of_another_owner` (19)<br>`a_shared_employee_shows_in_one_office_nothing_of_another` (19)<br>`one_persona_in_two_offices_is_told_in_each_only_what_that_office_keeps` (15)<br>`a_shared_employee_goes_on_with_no_thread_and_no_answer_of_another_office` (22)<br>`no_company_of_the_office_and_nobody_a_finding_names_leaves_in_clear` (22)<br>`another_office_another_person_and_a_right_that_is_gone_get_nothing_of_it` (5) |  |
| cannot see any private profile, task, memory, artifact, budget, message, meeting, count/status/label or derived metric via search, direct URLs, group aggregate, cache, vectors, exports, logs, real-time stream, avatar selection, delayed/replayed events or stale responses. | `the_record_of_another_office_is_answered_as_one_that_never_was_at_every_address` (7)<br>`no_other_page_of_the_application_tells_anything_of_an_office_that_is_closed_to_its_reader` (8)<br>`what_another_office_has_moves_no_page_of_this_one` (9)<br>`a_file_is_handed_out_only_while_its_reader_holds_everything_it_was_written_with` (12)<br>`what_happened_since_is_told_by_what_the_reader_may_see_now_whatever_number_was_seen_before` (12)<br>`an_event_of_another_office_is_no_event_here_and_moves_no_number` (12)<br>`everything_that_is_kept_beside_the_database_is_known_here` (12)<br>`a_job_over_the_record_of_one_office_touches_no_other` (13)<br>`every_private_row_names_its_office_and_is_found_only_there` (1) | The platform keeps no vectors of its own: what an employee recalls is found by words in the database, under the same scope. |
| Verify unauthorized users and advisors, field restrictions | `every_address_of_an_office_has_the_same_answer_for` (10)<br>`whoever_may_only_look_at_an_office_changes_nothing_of_it_at_any_address` (10)<br>`every_address_asks_for_the_permission_it_names_and_is_closed_the_moment_that_is_taken_away` (11)<br>`an_adviser_from_outside_reaches_no_office_also_that_of_the_company_they_are_engaged_for` (18)<br>`half_of_a_company_opens_nothing_also_not_the_group_it_is_in_and_is_told_why` (18)<br>`work_whose_words_are_closed_is_seen_as_work_and_nothing_more_is_told` (17)<br>`a_loan_names_the_kinds_of_data_it_opens_and_a_yes_is_given_to_exactly_those` (6) |  |
| grants revoked during running job, reauthorization on result delivery and backup/restore. | `taken_away_in_the_middle_the_next_step_is_not_begun_and_nothing_is_handed_over` (21)<br>`taken_away_during_the_last_step_the_result_is_not_delivered` (21)<br>`a_job_and_a_round_of_the_clock_make_nothing_for_somebody_who_lost_the_right_while_it_waited` (13)<br>`a_notice_that_waits_is_gone_with_any_of_the_rights_and_the_count_with_it` (12)<br>`a_file_is_handed_out_only_while_its_reader_holds_everything_it_was_written_with` (12)<br>`what_was_under_way_when_the_backup_was_taken_goes_on_and_what_was_lent_is_lent_no_longer` (16) | What was stopped after the backup was taken is not in it. The command after a restore says so, and a person stops it again. |
| Verify public knowledge truly public and private search intent not shared. | `common_knowledge_names_nobody_is_read_by_a_person_first_and_tells_nobody_who_looked_for_it` (14)<br>`a_search_is_made_of_public_words_a_common_word_and_a_place_and_says_where_each_is_from` (4)<br>`what_is_not_public_stops_the_question_and_says_why` (4)<br>`the_words_of_a_search_are_kept_nowhere` (3)<br>`what_another_company_reads_is_no_place_to_search` (3) |  |

1. `backend/tests/Architecture/WorkforceBoundaryTest.php`
2. `backend/tests/Feature/Access/CrossConnectionLinkTest.php`
3. `backend/tests/Feature/Research/SearchingTheWebTest.php`
4. `backend/tests/Feature/Strategy/Look/WordsThatLeaveTest.php`
5. `backend/tests/Feature/Workforce/Costs/WhatWasPaidForIsUsedAgainTest.php`
6. `backend/tests/Feature/Workforce/Governance/PoliciesAndGrantsTest.php`
7. `backend/tests/Feature/Workforce/Isolation/EveryAddressOfAnOfficeTest.php`
8. `backend/tests/Feature/Workforce/Isolation/NoOtherPageTellsOfAnOfficeTest.php`
9. `backend/tests/Feature/Workforce/Isolation/NothingOfOneOfficeInAnotherTest.php`
10. `backend/tests/Feature/Workforce/Isolation/TheDoorOfEveryOfficeTest.php`
11. `backend/tests/Feature/Workforce/Isolation/ThePermissionOfEveryAddressTest.php`
12. `backend/tests/Feature/Workforce/Isolation/WhatIsKeptAndRepeatedTest.php`
13. `backend/tests/Feature/Workforce/Isolation/WhatWaitsInTheQueueOfAnOfficeTest.php`
14. `backend/tests/Feature/Workforce/Knowledge/KnowledgeAddressesTest.php`
15. `backend/tests/Feature/Workforce/Knowledge/RecallTest.php`
16. `backend/tests/Feature/Workforce/OffAndOnAgainTest.php`
17. `backend/tests/Feature/Workforce/Office/WhatIsToldOfAnOfficeTest.php`
18. `backend/tests/Feature/Workforce/Offices/OfficeDoorsTest.php`
19. `backend/tests/Feature/Workforce/Offices/OfficeIsolationTest.php`
20. `backend/tests/Feature/Workforce/Skills/EverySkillInEveryOfficeTest.php`
21. `backend/tests/Feature/Workforce/Work/TakenAwayInTheMiddleTest.php`
22. `backend/tests/Feature/Workforce/Work/WordsOfAModelTest.php`

## 11. Virtual office truthfulness

| What is asked | Held by | What this does not show |
|---|---|---|
| authoritative status transition | `a_piece_of_work_is_seen_from_its_queue_to_what_came_of_it` (8)<br>`every_row_is_written_down_and_drawn_by_what_the_engine_knows` (8) |  |
| completion/failure/paused/stale/offline | `a_stage_of_the_board_is_seen_by_its_own_state` (8)<br>`what_a_hold_stopped_comes_to_rest_and_is_at_rest` (8)<br>`nobody_is_drawn_at_work_without_a_run_that_is_heard_of` (8)<br>`whoever_is_paused_leaves_an_empty_chair_and_comes_back_to_it` (8)<br>`one_who_does_not_work_today_is_not_in_the_office_and_one_being_prepared_is_not_in_the_picture` (8)<br>`an answer about another office is not drawn, and a lost connection is said with the hour of what still stands` (6) |  |
| no fake progress | `steps nobody knows the number of are never a share` (6)<br>`nobody_is_drawn_at_work_without_a_run_that_is_heard_of` (8) |  |
| actual meeting/queue state | `who_sits_in_a_meeting_is_drawn_at_its_table_and_who_was_only_asked_is_not` (10)<br>`an_employee_sits_at_the_table_only_while_its_part_is_worked_on` (10)<br>`of_several_pieces_of_work_what_runs_is_seen_and_the_rest_lies_on_the_desk` (8) |  |
| no fabricated outputs/avatars for inaccessible employees | `work_whose_words_are_closed_is_seen_as_work_and_nothing_more_is_told` (10)<br>`a_stranger_half_an_owner_and_an_adviser_are_told_nothing` (10)<br>`whoever_does_not_reach_the_office_any_more_is_not_in_it` (8)<br>`two hundred lives of an office: after every step everybody who has a desk is drawn at it, alone, and comes there on foot` (2) |  |
| employee/department click/keyboard opens canonical detail | `somebody who is pressed is told beside the plan: what they do, the steps, what waits for a decision and what comes next` (6)<br>`a room tells who sits there and which meeting is held in it` (6)<br>`the_panel_tells_who_answers_for_it_its_steps_and_what_the_reader_may_do` (10) | The plan, the lists and the counts are buttons and links; that Enter presses one is the doing of the browser and is not tried by these tests. |
| active scope resync | `what_cannot_be_followed_is_asked_for_anew` (10)<br>`a_right_that_was_taken_away_or_another_house_begins_it_anew` (10)<br>`an answer about another office is not drawn, and a lost connection is said with the hour of what still stands` (6) |  |
| real zoom/pan/floor/selection | `what lies under the pointer stays there while one goes nearer` (4)<br>`to the right is to the right as it is seen, from every side` (4)<br>`whoever is chosen or followed is never behind the wall of a room: one looks over it, and as before once he has come out` (4)<br>`the way in is one move: no jump, the same back, never under the ground, and what is above is gone before the eye comes` (5)<br>`a count opens the list of who it is, and the floors lead through the house` (6) |  |
| follow existing approved branding | `the signs have the colours the model gives them, and the words of the page are read on every ground of it` (1)<br>`the name on the wall is whole and within it, in Arabic and in English, however long` (5) | That it is beautiful is no matter of a test: the answers to the ten questions of the direction stand in docs/v6/OFFICE_DESIGN_AND_STATE_MAPPING.md, section 7. |
| approved animation and reduced motion no paid calls | `still: at once and without a step; calm: he walks, and nothing is drawn when all are at rest` (3)<br>`where the model cannot be drawn, or less motion is wished for, the plan stands in its place at once, whole and to be used` (6)<br>`sixty_who_work_are_read_with_as_many_questions_as_a_few_and_a_day_of_looking_costs_nothing` (10) |  |
| management/office mode same state | `whatever state somebody is in: the model, the plan, the list and the management view have the same words and the same sign for it` (6)<br>`the_lists_and_the_picture_are_told_by_the_same_table` (8) |  |
| create/remove/archive employee updates room/desk based on real deployment | `whoever_begins_gets_a_desk_in_their_department_and_the_event_says_why` (9)<br>`a_pause_keeps_the_desk_and_whoever_comes_back_finds_the_one_they_had` (9)<br>`after_every_step_everybody_has_one_place_that_can_be_reached_and_what_was_put_by_hand_stands` (7)<br>`the_house_of_a_group_and_those_of_its_companies_live_beside_each_other` (7) |  |

1. `backend/resources/js/lib/workforce/office.test.mjs`
2. `backend/resources/js/office/lives.test.mjs`
3. `backend/resources/js/office/motion/motion.test.mjs`
4. `backend/resources/js/office/stage/stage.test.mjs`
5. `backend/resources/js/office/stage/tower/tower.test.mjs`
6. `backend/resources/js/pages/workforce/office/officePage.test.mjs`
7. `backend/tests/Feature/Workforce/Office/AnyOfficeInAnyOrderTest.php`
8. `backend/tests/Feature/Workforce/Office/HowSomebodyStandsTest.php`
9. `backend/tests/Feature/Workforce/Office/OfficeHouseTest.php`
10. `backend/tests/Feature/Workforce/Office/WhatIsToldOfAnOfficeTest.php`

## 12. UX/platform parity

| What is asked | Held by | What this does not show |
|---|---|---|
| one strategic V5, one legal V4, one Workforce V6 menu destination | `the main menu has one entry for the law and one for strategy, and every page of either stands behind it` (3)<br>`the main menu has one entry for the center, and five groups stand behind it` (17)<br>`is one entry of the app, and where somebody starts who has nothing else` (23) |  |
| navigation deep links work | `a link that names a company leads to the office of that company` (17)<br>`from a record of one office the other opens at its list, and not at a record of the same number` (17)<br>`an office that is not in the list is not opened, whatever the address says, and the way back is offered` (17)<br>`what waits for my review leads to the page of the work before anything else is offered` (14)<br>`opens the record on the office it names` (23)<br>`takes what the page is narrowed to and how it is read` (23) |  |
| web and Flutter AR/EN and RTL/LTR, light/dark/system, desktop/mobile/touch | `it is Arabic from the plate to the panel` (13)<br>`every page stands in Arabic without a word of English of ours, and none of them keeps score` (10)<br>`in Arabic nothing of the page is left in English` (15)<br>`a page that follows the device is drawn again when the device goes dark, and back` (19)<br>`whoever chose a theme keeps it whatever the device does` (19)<br>`the signs have the colours the model gives them, and the words of the page are read on every ground of it` (4)<br>`in a narrow window the plan is looked at, and neither a hand nor a key changes anything in it` (11)<br>`a finger moves the picture until it has chosen; then it moves the piece` (5)<br>`in Arabic, dark and in large text everything is said and nothing runs over` (23)<br>`has the pages of the web, in its order, or says why one stays there` (23)<br>`stand in Arabic, dark, narrow and in large text` (25)<br>`who chose nothing sees the app go dark with the device, and back` (22)<br>`a theme somebody chose stays whatever the device does, and is remembered` (22) | These tests read what is said and how it is laid out, not how a letter is drawn. That every page is whole in both languages, both themes and both widths was looked at by the tour in a real browser and by eye. |
| accessible non-color statuses | `every state has a mark that is declared and a word of its own` (2)<br>`a state this client does not know is said to be not known, and never as another` (2)<br>`a sign of its own for every standing, never told by colour alone` (21)<br>`differs by shape and by word` (25) |  |
| keyboard and screen-reader-friendly management view | `the management view tells the same people with the same words and opens the same panel` (13)<br>`in the management view the keyboard goes into what is opened, and back to the row it came from` (13)<br>`from the list beside the office the keyboard comes back to that list, whose row went with it` (13)<br>`the keyboard goes into a dialog that opens, and back to the button when it closes` (1)<br>`Tab goes round inside, in both directions` (1)<br>`a table is called by the heading it stands under` (2)<br>`a meeting nobody began to write is left with one key, and one that was begun asks first` (16)<br>`a row that leads to somebody is one button, and is called by the name` (26)<br>`a page has one heading of the first level, also while it waits and where it cannot be shown` (18) | No screen reader was used: there is none here. What one is given, a name for everything that can be reached, was read from the browser by tools/screens/keys.mjs, which also goes through the main acts, the switch of the office and the management view by keys alone. It needs a running application and is no part of the pipeline. |
| loading/error/empty/unknown/blocked states | `waiting, refused and empty are drawn by the one state block` (18)<br>`off, off here, no office yet, held in part, not permitted and nobody’s are told apart, and nothing is asked for` (17)<br>`while the second office is still thinking its page is waiting, under its own name` (17)<br>`a list of offices that could not be read is said, and asked for again` (17)<br>`nothing yet, a house that is being built, a refusal and a failure are each said as they are` (13)<br>`a list with nothing in it, a choice that meets nothing and a refusal are three different sentences` (12)<br>`a limit tells what is not known from nought, and no limit from one that is used up` (2)<br>`waiting, refused, offline and empty are drawn by the shared states` (27)<br>`without a connection it says so and asks again` (23)<br>`says that part of the books is missing, or a permission` (23) |  |
| check actual visual layouts |  | No test looks. tools/screens/tour.mjs opened every page of the center in a real browser as its owner in Arabic and English, light and dark, wide and at a phone's width, and once as each other reader, and faults what is cut, overlaps or runs over; tools/screens/tour-phone.mjs does the same for the app. Every page was then looked at by eye. |
| Validate asset licenses/security | `every shape, movement and picture of the office stands in the notices, by its name or by the figure it belongs to` (8)<br>`each source is named with its exact revision and its licence, whose whole text is there` (8)<br>`the build writes the notices of the office and of the letters beside the licences of the code, on one page that goes with every copy` (8)<br>`weigh less than four megabytes, each named with its source and licence` (21)<br>`the_dashboard_page_carries_its_security_headers` (20) |  |
| rendering fallback | `where a device cannot draw the model, or its files do not come, the plan stands there with everybody and says why` (13)<br>`the engine is loaded by the model and by the table alone, and never by the page` (13)<br>`where a file is missing a plain figure stands in, with every door of a real one, and it is said once` (6) |  |
| graphics resource bounds and disabled/offscreen state | `all files of the office stay within 12 MB, and what is asked for before the first picture within 5` (9)<br>`the picture gets plainer when most pictures come late, and not for one that does` (9)<br>`all people and movements stay within 8 MB, and what the first picture needs within 3 MB` (6)<br>`nothing is worked out for somebody who is not seen, nor for one who rests while movement is not wanted` (6)<br>`still: at once and without a step; calm: he walks, and nothing is drawn when all are at rest` (7)<br>`a page nobody looks at asks nothing, and asks at once when somebody looks again` (13)<br>`asks and draws nothing while the app is away, and looks at once when it is back` (24) | That the model itself stops drawing in a hidden tab stands in its code and was not measured in a test, because it needs graphics. |
| Record actual backend, frontend, Flutter tests; physical iOS/Android builds/device verification externally blocked if unavailable. |  | The numbers of the last whole run stand in docs/v6 where the release is recorded. There is no Mac, no signing account and no telephone here: builds for a device and a look at one are blocked from outside. |

1. `backend/resources/js/components/uiModal.test.mjs`
2. `backend/resources/js/components/workforce/shared/shared.test.mjs`
3. `backend/resources/js/lib/strategy/center.test.mjs`
4. `backend/resources/js/lib/workforce/office.test.mjs`
5. `backend/resources/js/office/arrange/index.test.mjs`
6. `backend/resources/js/office/cast/cast.test.mjs`
7. `backend/resources/js/office/motion/motion.test.mjs`
8. `backend/resources/js/office/notices.test.mjs`
9. `backend/resources/js/office/stage/stage.test.mjs`
10. `backend/resources/js/pages/workforce/academy/academyPages.test.mjs`
11. `backend/resources/js/pages/workforce/arrange/arrangePages.test.mjs`
12. `backend/resources/js/pages/workforce/gov/govPages.test.mjs`
13. `backend/resources/js/pages/workforce/office/officePage.test.mjs`
14. `backend/resources/js/pages/workforce/people/peoplePages.test.mjs`
15. `backend/resources/js/pages/workforce/shell/settingsPage.test.mjs`
16. `backend/resources/js/pages/workforce/talk/talkPages.test.mjs`
17. `backend/resources/js/pages/workforce/workforceFrame.test.mjs`
18. `backend/resources/js/pages/workforce/workforceParts.test.mjs`
19. `backend/resources/js/stores/theme.test.mjs`
20. `backend/tests/Feature/Access/HardeningTest.php`
21. `mobile/test/office_state_test.dart`
22. `mobile/test/theme_of_the_device_test.dart`
23. `mobile/test/workforce_frame_test.dart`
24. `mobile/test/workforce_office_test.dart`
25. `mobile/test/workforce_parts_test.dart`
26. `mobile/test/workforce_people_test.dart`
27. `mobile/test/workforce_shared_parts_test.dart`

## 13. Performance/compatibility

| What is asked | Held by | What this does not show |
|---|---|---|
| compare V2.1/V3/V4/V5 existing test/benchmark baseline | `where_nobody_ever_turned_it_on_no_page_asks_for_anything_of_it` (6)<br>`turned_off_with_work_in_it_no_page_asks_for_anything_of_it_either` (6) | These count the questions to the database. The same questions of V2.1 to V5 beside the release before, one after another, are asked by `tools/bench/workforce.sh` (`WHAT=asked,business`); its times are written down once it ran on a quiet machine. |
| realistic multi-company and multi-employee workloads | `with_the_center_on_a_page_asks_no_more_the_more_offices_and_employees_there_are` (6)<br>`sixty_who_work_are_read_with_as_many_questions_as_a_few_and_a_day_of_looking_costs_nothing` (7)<br>`a_page_asks_no_more_in_an_office_of_many` (9)<br>`a_trial_asks_as_often_in_an_office_of_many_and_reads_a_right_once_in_one_step` (2) | The year of work in offices of 10 to 300 is laid down for measuring and is not part of these tests. |
| task throughput/latency | `an_office_that_asks_for_a_hundred_keeps_none_of_nine_others_from_a_turn` (8)<br>`one_of_them_does_it_and_it_is_done_once` (11)<br>`who_can_answer_a_request_is_found_among_many_with_as_many_questions_as_among_few` (9)<br>`the_people_told_of_a_request_are_looked_up_together` (9) | How many pieces a minute and how long each waits is measured by `tools/bench/beside-workforce.php --what=queue`, not held by a test. |
| dashboard and search | `with_the_center_on_a_page_asks_no_more_the_more_offices_and_employees_there_are` (6)<br>`a_list_of_finished_tasks_names_whoever_finished_them_with_one_question_for_all` (6)<br>`the_measures_of_a_month_are_counted_with_one_reading_of_its_work` (9) |  |
| event subscription | `only_what_is_different_is_sent_and_a_moment_that_passes_is_a_difference` (7)<br>`what_cannot_be_followed_is_asked_for_anew` (7) |  |
| office and inspector rendering | `sixty_who_work_are_read_with_as_many_questions_as_a_few_and_a_day_of_looking_costs_nothing` (7)<br>`the_panel_tells_who_answers_for_it_its_steps_and_what_the_reader_may_do` (7) | What the browser draws, and that it draws nothing while hidden or at rest, is measured by `tools/office/measure.mjs`, on a processor and without a graphics card. |
| memory retrieval with authorization | `an_item_that_rests_on_two_rights_is_told_to_nobody_who_lacks_one_of_them` (5) | How long it takes among many memories is asked by `tools/bench/workforce-pages.php`. |
| export | `in_a_workbook_every_table_has_a_sheet_with_its_own_columns_and_a_program_is_given_all_of_it_in_lines` (10) | The test holds what is in a file and not how long it takes. |
| provider-cost metrics | `a_page_costs_the_same_with_three_lines_and_with_sixty` (4)<br>`to_be_let_and_to_be_asked_for_costs_little_also_three_pieces_deep` (4) |  |
| scheduling impact on normal business. | `where_nobody_ever_turned_it_on_no_page_asks_for_anything_of_it` (6) | What employees at work cost the business questions is measured by `tools/bench/beside-workforce.php`: alone, beside the lane at full, alone again. |
| Don't trade financial correctness/security for speed. | `a_right_that_was_taken_away_or_another_house_begins_it_anew` (7)<br>`work_whose_words_are_closed_is_seen_as_work_and_nothing_more_is_told` (7)<br>`of_many_who_ask_at_the_same_moment_only_as_many_are_let_through_as_there_is_money_for` (3)<br>`a_request_that_changes_something_asks_every_time` (1)<br>`what_was_read_for_one_view_is_never_told_in_another` (1)<br>`nothing_is_kept_where_nobody_began_or_where_the_work_broke_off` (1) |  |
| Measure representative desktop and mobile with actual available tools and disclose scale/out-of-scope. | `sixty_who_work_are_read_with_as_many_questions_as_a_few_and_a_day_of_looking_costs_nothing` (7) | The measuring itself is `tools/office/measure.mjs` in the browser of one machine. No phone, no graphics card, no network and no real model was measured; part 1 of PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md says so. |

1. `backend/tests/Feature/Platform/ReadOnceTest.php`
2. `backend/tests/Feature/Workforce/Academy/WhatATrialAsksOfTheDatabaseTest.php`
3. `backend/tests/Feature/Workforce/Costs/ManyAtOnceAgainstOneLimitTest.php`
4. `backend/tests/Feature/Workforce/Costs/WhatTheCostsAskOfTheDatabaseTest.php`
5. `backend/tests/Feature/Workforce/Knowledge/RecallTest.php`
6. `backend/tests/Feature/Workforce/OffCostsNothingTest.php`
7. `backend/tests/Feature/Workforce/Office/WhatIsToldOfAnOfficeTest.php`
8. `backend/tests/Feature/Workforce/Recovery/OneAdmissionTest.php`
9. `backend/tests/Feature/Workforce/WhatTheCenterAsksOfTheDatabaseTest.php`
10. `backend/tests/Feature/Workforce/Work/ResultFilesTest.php`
11. `backend/tests/Feature/Workforce/Work/WorkersAtOnceTest.php`

## 14. Premier Virtual Office Engine (hybrid development)

| What is asked | Held by | What this does not show |
|---|---|---|
| verify the ten-reference evaluation | `every reference of the specification was examined at an exact revision, with its licence and what became of it` (5) |  |
| compatible licenses and individual asset provenance | `every shape, movement and picture of the office stands in the notices, by its name or by the figure it belongs to` (5)<br>`each source is named with its exact revision and its licence, whose whole text is there` (5)<br>`the build writes the notices of the office and of the letters beside the licences of the code, on one page that goes with every copy` (5) |  |
| original corporate visual identity | `a building keeps its face: said, or from its name, and offices differ` (8)<br>`the name on the wall is whole and within it, in Arabic and in English, however long` (8) | That it is beautiful is no matter of a test: the answers to the ten questions of the direction stand in docs/v6/OFFICE_DESIGN_AND_STATE_MAPPING.md, section 7. |
| natural skeletal animation transitions | `going over from anything into anything, even interrupted, no hand and no head leaps` (1)<br>`every action has its movement for women and for men, and what lasts comes round without a jump` (1) | Whether it looks natural was judged by films taken with tools/office/look.mjs, not by a test. |
| walking/turning/sitting/typing | `with real bodies: from the desk to the table and back again, one foot always stands still on the floor` (3)<br>`a foot that stands does not slide when one goes as fast as the steps say` (1)<br>`seated at any desk the hands lie on it and never in it, and the feet stay on the floor` (1) |  |
| head/hand/facial movement | `head and eyes go to a point as far as a neck goes, and not to what is behind` (1)<br>`lips follow the sound, close without it, and the eyes blink now and then` (1)<br>`whoever listens at a table changes his posture within half a minute, softly, and his hands stay on the table or go to his chin` (1) |  |
| collision and obstacle avoidance | `every way keeps its distance from walls and furniture at each point, and is not much longer than it must be` (4)<br>`in offices nobody has seen before, everybody who changes his place arrives, on foot` (4)<br>`twenty-four lives walked through: into no wall, into nobody, and whoever was let go is gone` (2) |  |
| furniture/door interaction | `a way goes through the middle of a door` (4)<br>`from the desk to a meeting: up, the chair back, out, over there, down, and only then he listens` (4)<br>`two who go to the same meeting at the same time go beside each other where there is room, and through the door one after the other` (3) |  |
| meeting placement | `a table is filled from its head, then on both sides in turn: never six on one side and nobody opposite` (6)<br>`who_sits_in_a_meeting_is_drawn_at_its_table_and_who_was_only_asked_is_not` (14) |  |
| camera controls | `nobody loses the building, whatever is pressed` (7)<br>`what lies under the pointer stays there while one goes nearer` (7)<br>`the camera comes to rest, and is there at once when nothing may move` (7) |  |
| customization | `a room is changed by its fields without the picture, and the draft keeps itself` (9)<br>`an employee is dressed with the state it was read in, and a person dresses themselves for every office` (9)<br>`after_every_step_everybody_has_one_place_that_can_be_reached_and_what_was_put_by_hand_stands` (11) |  |
| multiple floors | `to another floor by the lift: in through its door, out on the other floor, never seen on two` (4)<br>`houses of one to twelve floors stand as high as their floors, whole in the picture on a wide screen, and near on a phone` (8) |  |
| Confirm actual task-backed state | `nobody_is_drawn_at_work_without_a_run_that_is_heard_of` (12)<br>`a_piece_of_work_is_seen_from_its_queue_to_what_came_of_it` (12) |  |
| no extra paid model calls | `sixty_who_work_are_read_with_as_many_questions_as_a_few_and_a_day_of_looking_costs_nothing` (14) |  |
| validated optional voice/lip-sync or clear unsupported fallback | `a voice goes to the mouth it belongs to, also when the figure comes later` (4)<br>`lips follow the sound, close without it, and the eyes blink now and then` (1) | No page gives a figure a voice: the engine moves the lips to a sound that a page plays, and none plays one. Nobody records who speaks in a meeting, so nobody is drawn speaking. |
| event isolation | `an_event_of_closed_work_is_not_told_either` (14)<br>`a_right_that_was_taken_away_or_another_house_begins_it_anew` (14)<br>`a_shared_employee_has_a_desk_in_each_office_and_neither_tells_of_the_other` (13) |  |
| render performance budgets | `all files of the office stay within 12 MB, and what is asked for before the first picture within 5` (7)<br>`a house of any height stays within its measure of triangles, and every number in it is one` (8)<br>`sixty people of whom twenty walk cost less than two thousandths of a second a picture` (4) | Drawn here by the processor. How it feels on a real phone, and how many pictures a second a real graphics card gives, only a real device can say. |
| low-device fallback | `the picture gets plainer when most pictures come late, and not for one that does` (7)<br>`where the model cannot be drawn, or less motion is wished for, the plan stands in its place at once, whole and to be used` (10) | Drawn here by the processor. How it feels on a real phone, and how many pictures a second a real graphics card gives, only a real device can say. |
| graceful recovery | `a picture that has to be asked for whole and does not come is old, and is taken away where it is refused` (10)<br>`a page nobody looks at asks nothing, and asks at once when somebody looks again` (10)<br>`where a file is missing a plain figure stands in, with every door of a real one, and it is said once` (1) | A graphics card that is lost and comes back, a hidden page that draws nothing and twenty openings one after the other are tried in a browser by tools/office/holds.js, by hand and not in the pipeline. |
| A borrowed standalone demo or static image is not acceptance | `the engine is loaded by the model and by the table alone, and never by the page` (10)<br>`what happens in the office arrives by itself, and changes only whom it is about` (10)<br>`the engine stands by itself: it takes in three.js and its own files, and nothing of the product` (7) |  |

1. `backend/resources/js/office/cast/cast.test.mjs`
2. `backend/resources/js/office/lives.test.mjs`
3. `backend/resources/js/office/motion/bearing.test.mjs`
4. `backend/resources/js/office/motion/motion.test.mjs`
5. `backend/resources/js/office/notices.test.mjs`
6. `backend/resources/js/office/plan.test.mjs`
7. `backend/resources/js/office/stage/stage.test.mjs`
8. `backend/resources/js/office/stage/tower/tower.test.mjs`
9. `backend/resources/js/pages/workforce/arrange/arrangePages.test.mjs`
10. `backend/resources/js/pages/workforce/office/officePage.test.mjs`
11. `backend/tests/Feature/Workforce/Office/AnyOfficeInAnyOrderTest.php`
12. `backend/tests/Feature/Workforce/Office/HowSomebodyStandsTest.php`
13. `backend/tests/Feature/Workforce/Office/OfficeHouseTest.php`
14. `backend/tests/Feature/Workforce/Office/WhatIsToldOfAnOfficeTest.php`
