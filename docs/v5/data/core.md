# The tables every part of the strategic center stands on

Every row is of one company and is read through its scope. A row that concludes something from what not
everybody may see names in `needs` the permissions it takes, and whoever lacks one does not get it.

| What | Tables |
|---|---|
| Whether the center is on for a company, and whether its unattended work is paused | `strategy_companies` |
| What is known about a company, one row for each version; the database refuses a change of one | `strategy_profile_versions` |
| What a conclusion rests on, kept once as a fingerprint, and what rests on it | `strategy_evidence`, `strategy_evidence_links` |
| Each later day on which the same evidence was seen unchanged, and until when it holds since then | `strategy_evidence_sightings` |
| The weights a company approved for a score, those somebody asks for, and each score with every part it is made of | `strategy_score_models`, `strategy_score_proposals`, `strategy_scores` |
| Everybody outside a company, and what each is to it | `strategy_parties`, `strategy_party_roles` |

## Who may open what

| What has to hold | Tests |
|---|---|
| Another owner's company is answered as one that never was, before anything else is said | `StrategyDoorsTest::a_company_of_another_owner_is_answered_as_one_that_never_was` |
| Whoever may not open the center is told that, and not whether it is on | `StrategyDoorsTest::whoever_may_not_open_the_center_is_told_that_and_not_whether_it_is_on` |
| Whoever holds one of two books of a company is told why it is closed to them | `StrategyDoorsTest::a_reader_of_one_of_two_books_is_told_why_the_company_is_closed_to_them_also_while_it_is_off` |
| A company the center is off for answers that, to its owner as well | `StrategyDoorsTest::a_company_for_which_the_center_is_off_answers_that_in_both_languages` |
| Behind the door only the named company is in scope, and a record of any other is not there | `StrategyDoorsTest::behind_the_door_the_named_company_is_in_scope_and_no_other_whatever_was_chosen`, `StrategyDoorsTest::the_record_of_another_company_is_not_there_whether_it_is_a_strangers_or_the_readers_own` |
| Several companies are asked for by name and cost two permissions; one that is closed is left out and named | `StrategyDoorsTest::several_companies_are_asked_for_by_name_and_cost_two_permissions`, `StrategyDoorsTest::a_strangers_company_in_a_group_is_not_there_and_one_that_is_closed_is_left_out_and_named` |
| Turning the center on or off takes a permission and a password, and keeps every record | `StrategySwitchTest::turning_it_on_or_off_takes_the_permission_and_a_password`, `StrategySwitchTest::turning_it_off_keeps_every_record_and_is_written_down_once_with_its_company` |
| What a reader may not see is left out and said to be there | `KnowledgeTest::what_a_reader_may_not_see_is_left_out_and_said_to_be_there`, `EvidenceDeskTest::evidence_a_reader_may_not_see_is_not_there_and_the_record_says_that_there_is_more` |
| Only a name the company marked as public may leave the platform | `KnowledgeTest::only_a_name_the_company_marked_as_public_may_leave` |
| A turn reaches the figures of its own company and of no other, whatever it is handed | `StrategyTurnsTest::a_turn_that_is_handed_the_company_of_another_owner_gets_no_figure_of_it` |
| What a party was concluded from is read only by whoever may read all of it, whichever find came first | `PartyBookTest::what_a_party_was_concluded_from_is_read_only_by_whoever_may_read_all_of_it`, `PartyBookTest::a_party_a_reader_may_not_read_is_not_handed_to_them_and_they_are_told_that_it_is_known` |
| A trend says that a score is withheld, and compares nothing with it | `ScoreDeskTest::a_trend_leaves_out_a_day_whose_last_score_is_withheld_and_says_that_it_does` |
| Each part named has a right of its own, and whoever lacks one is turned away wherever it is asked for | `EachRightOfItsOwnTest::whoever_holds_everything_but_one_right_is_turned_away_wherever_it_is_asked_for` |
| Every address about a company answers whoever it is closed to in the same way | `TheDoorOfEveryAddressTest::every_address_about_a_company_has_the_same_answer_for` |
