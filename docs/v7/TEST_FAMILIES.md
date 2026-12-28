# The twenty families of tests, and the test that holds each half of a sentence

[MASTER_V7.md §17.2](../specifications/MASTER_V7.md) names twenty families, T01 to T20, and what each has to show at the least.
Every line below is one half of such a sentence and the test that would fail if it stopped being so. `DocumentsOfV7Test` looks each of them up.

- All of it is held by invented data (**fixture**). Nothing here was tried at a provider, on an installation or on a phone.
- What runs through several modules at once, from a source to what a person sees, are the scenarios of §17.3 in `backend/tests/Feature/Enterprise/Scenarios`.
- How the tests are run, says [../../README.md](../../README.md).

## T01 What stood before

| Half of the sentence | Held by |
|---|---|
| What an earlier release showed is shown still, to the last digit | `EveryOlderFigureIsWhatItWasTest::to_the_last_digit` |
| What it offered is offered still | `ReleaseBeforeTest::what_it_offered_is_offered_still` |
| Turned off, the center asks for nothing and changes no page | `OffCostsNothingTest::turned_off_with_sources_in_it_no_page_asks_for_anything_of_it` |
| The way there and back keeps every record | `EachStepThereAndBackTest::every_record_of_the_release_before_stays_as_it_was_on_the_way_back_and_forward_again` |
| The tables go and come back with rows in them | `TheTablesGoAndComeBackTest::with_rows_in_them_the_tables_go_and_come_back_as_they_were_and_the_sources_stay` |
| Every page of the web loads | `pagesLoad.test.mjs::every page the router can reach loads without throwing` |

The older suites as a whole are run by the pipeline and by whoever makes the release, not by a line here.

## T02 Companies apart

| Half of the sentence | Held by |
|---|---|
| Two companies, several accounts of a provider, the same numbers | `WhoseASourceIsTest::an_account_of_one_company_can_hold_a_source_of_another_and_each_sees_its_own`, `TheSameIsTakenInOnceTest::one_number_in_two_shops_and_two_companies_is_three_things` |
| Every address | `EveryWayInTest::the_number_of_another_company_is_answered_as_one_that_never_was` |
| Every way at once, with the numbers of the other | `ATest::the_other_owner_tries_every_way_with_the_numbers_of_the_first` |
| Search | `HowThingsAreDoneTest::a_reader_of_one_company_finds_nothing_of_another_by_any_way`, `TheOlderPagesKnowOfItTest::test_a_search_finds_an_improvement_and_a_payout_by_its_number_for_whoever_may_open_them` |
| Files and kept answers | `NothingOfAnotherCompanyIsToldTest::what_is_kept_of_a_view_and_its_file_are_told_to_nobody_else` |
| Work that waits in the queue | `WhatWaitsInTheQueueTest::work_that_names_the_records_of_another_company_reaches_none_of_them` |
| Events | `HubAddressesTest::what_belongs_to_another_company_is_not_there` |
| What the assistant remembers | `WhatWasPaidForIsUsedAgainTest::another_office_another_person_and_a_right_that_is_gone_get_nothing_of_it` |
| What an employee reads | `EnterpriseToolsTest::a_guessed_number_or_company_of_another_owner_opens_nothing`, `AByAnEmployeeTest::one_employee_in_two_offices_reads_in_each_what_is_of_its_company` |
| Several companies together | `TheDoorOfEveryCompanyTest::several_companies_ask_for_the_right_to_see_them_together_and_what_is_closed_is_left_out_by_name` |

## T03 Outside, reading and nothing else

| Half of the sentence | Held by |
|---|---|
| No address that changes something | `EveryQuestionOfAConnectorReadsTest::what_it_says_is_a_get_or_a_post_whose_documentation_says_that_it_reads`, `EveryQuestionOfAConnectorReadsTest::any_other_deed_at_the_same_address_is_none_of_its_questions`, `NothingOfWhatIsConnectedIsChangedTest::no_address_of_the_center_is_for_an_act_at_a_provider` |
| No question the manifest does not name | `TheOneWayOutTest::a_question_the_manifest_does_not_name_never_leaves` |
| No host nobody approved | `TheOneWayOutTest::a_host_somebody_typed_waits_for_a_second_person_and_only_in_that_company` |
| No right carried along by a redirect | `TheOneWayOutTest::the_request_is_tied_to_the_address_that_was_judged_and_follows_no_redirect` |
| Nothing of the last level, whatever was approved | `NothingOfTheCenterLeavesTest::no_address_of_the_center_is_for_an_act_outside`, `WhatAnEmployeeMayDoTest::what_is_never_done_is_done_by_nobody_at_any_level_with_anything_lent_or_approved` |

## T04 What a connector has to do

| Half of the sentence | Held by |
|---|---|
| Rights that end | `TheRightToReadTest::a_short_right_that_is_refused_is_exchanged_once_more_and_not_for_ever`, `ARightThatEndsAndComesBackTest::a_token_that_ends_between_two_pages_stops_all_of_it_and_a_new_one_restores_it_without_doubles` |
| Pages | `TheReaderTest::an_end_nobody_told_is_no_end`, `WhileThePagesAreTurnedTest::every_order_comes_in_while_another_one_changes` |
| Limits | `TheOneWayOutTest::the_wait_a_provider_asks_for_is_kept_by_every_worker_and_not_taken_for_a_failure` |
| Redirects, errors inside a success, what is no answer | `EveryConnectorKeepsTheContractTest::what_is_no_answer_is_never_data`, `TheOneWayOutTest::an_error_inside_a_success_is_an_error` |
| A reading that breaks off | `AReadingGoesOnWhereItWasTest::what_breaks_off_is_partial_the_spans_before_it_count_and_its_hole_is_told_and_read_again` |
| Going on from where it was | `AReadingGoesOnWhereItWasTest::a_worker_that_is_killed_leaves_nothing_half_done_and_another_goes_on_from_the_last_page` |
| A shape that changed | `WhatStandsInTheWayOfAFigureTest::a_field_that_vanished_lowers_what_uses_it_and_nothing_else`, `WhoeverHelpsTest::a_new_word_of_a_connector_written_here_becomes_a_proposal_and_changes_nothing_by_itself` |
| Long histories | `TheReaderTest::a_long_span_of_days_is_asked_in_parts_and_each_part_to_its_end` |
| Rights that reach too far | `TheDeskOfAnAccountTest::a_right_that_reaches_too_far_stops_the_account` |

## T05 Messages and events

| Half of the sentence | Held by |
|---|---|
| A seal that is wrong | `TheDoorForMessagesTest::whatever_is_wrong_is_answered_like_a_door_that_is_not_there` |
| Played again, twice | `TheDoorForMessagesTest::the_same_message_twice_is_one_and_a_new_number_on_the_same_words_brings_no_second_look` |
| Late | `TheDoorForMessagesTest::a_message_that_says_when_it_was_sent_is_good_for_minutes_and_a_clock_that_is_wrong_is_told_of` |
| Out of order | `OneChangeIsOneEventTest::whole_rows_that_overtake_each_other_leave_the_newest` |
| One that breaks the worker | `OneChangeIsOneEventTest::one_that_breaks_the_worker_holds_up_no_other` |
| A source that was taken away | `OneChangeIsOneEventTest::a_source_that_is_taken_away_between_the_message_and_the_work_is_not_read` |
| Tried again, then set aside | `OneChangeIsOneEventTest::a_shop_that_is_down_is_asked_again_at_growing_distances_and_then_set_aside_until_somebody_says_so` |
| One fact, one event | `OneChangeIsOneEventTest::by_message_by_reading_and_by_replay_in_every_order_a_change_is_one_fact_and_one_event`, `WhoHearsTest::played_again_each_effect_is_there_once_and_everybody_was_told_before` |
| No finding twice | `HowLoudTheGuardiansAreTest::test_a_hundred_events_in_a_minute_are_one_look_and_a_company_or_a_guardian_that_is_off_is_left_alone` |

## T06 What is one thing, and who is believed

| Half of the sentence | Held by |
|---|---|
| Sure against unsure | `WhichThingsAreOneTest::a_bar_code_joins_only_where_its_check_digit_is_right_and_nothing_speaks_against_it`, `WhichThingsAreOneTest::a_name_is_a_question_and_says_what_speaks_against_it` |
| Equal numbers of two companies | `WhichThingsAreOneTest::an_order_an_article_and_a_customer_that_are_equal_in_two_companies_are_two_of_each` |
| A person decides, and takes it back | `WhatPeopleDecideTest::yes_brings_everything_of_the_other_along_and_taking_it_back_brings_back_what_was` |
| Another one is believed from a day on | `WhoIsBelievedTest::a_change_in_the_middle_of_a_month_counts_from_its_day_on` |
| Old, and at odds | `HowFarItCanBeTrustedTest::every_state_is_reached_and_told`, `TwoThatContradictTest::one_source_that_says_two_things_for_one_moment_is_kept_with_both` |
| Where a figure comes from | `WhereAFigureComesFromTest::a_figure_leads_to_its_rule_its_sources_and_its_records` |
| The same again from the same | `TheSameIsTakenInOnceTest::in_whatever_order_the_pages_come_the_newest_state_stands_and_each_state_is_kept_once`, `WhereAFigureComesFromTest::a_report_stays_as_it_was_and_says_what_it_would_be_after_a_replay` |

## T07 Money, to the last digit

| Half of the sentence | Held by |
|---|---|
| An order, its invoice, its payment and a claim to it are one sale | `OneSaleIsOneTest::an_order_an_invoice_a_payment_and_a_claim_of_300_are_one_sale_of_300`, `WhatWasSoldIsCountedOnceTest::an_order_its_payment_and_its_claim_are_three_figures_and_no_sum` |
| The lines a bookkeeper writes for the cost of goods are no sale | `CommercialInvoiceLinesTest::the_cost_of_goods_sold_entry_is_not_a_second_sale_of_the_same_goods`, `CommercialQuantityTest::the_invoiced_quantity_counts_the_goods_and_not_the_cost_of_them` |
| Given back in parts | `WhatFollowsFromWhatTest::one_order_is_paid_in_parts_one_payment_given_back_in_parts_and_two_stores_of_one_sale_are_no_doubt` |
| Fees | `WhatMovedAndWhatItCostTest::a_fee_told_with_the_payment_and_with_its_payout_is_counted_once` |
| Other currencies | `WhatArrivedIsCountedOnceTest::what_arrives_in_another_currency_is_worth_the_rate_of_the_day_and_without_one_it_settles_nothing` |
| Tax | `FiguresAgainstATableTest::tax_inside_outside_and_not_told` |
| Not known against nought | `ARowIsReadStrictlyTest::what_was_not_told_is_not_a_nought`, `FiguresAgainstATableTest::an_unknown_on_one_side_leaves_no_share_and_no_nought` |
| Decimals | `ARowIsReadStrictlyTest::an_amount_is_kept_as_it_was_told_to_its_last_digit`, `FiguresAgainstATableTest::three_currencies_with_three_decimals_two_and_none` |
| The edge of a period | `FiguresAgainstATableTest::the_edge_of_a_month_is_that_of_kuwait` |

## T08 Marketing

| Half of the sentence | Held by |
|---|---|
| Claims that overlap | `WhatAdvertisingBroughtTest::an_order_two_platforms_claim_is_two_claims_and_one_sale` |
| Nought below the line | `BudgetsAndTirednessTest::a_share_of_several_comes_from_their_sums_and_nothing_is_divided_by_nought` |
| The currency of the account | `OneCompanyApartFromTheOtherTest::three_currencies_stand_each_for_itself` |
| A budget that moved | `WhatAdvertisingBroughtTest::a_budget_that_was_halved_and_set_back_is_compared_and_no_cause_is_named` |
| What else could explain it | `HowLoudTheGuardiansAreTest::test_a_budget_that_moved_while_a_feast_came_and_the_stock_ended_is_one_matter_with_what_else_could_explain_it` |
| How much is known of the creatives | `WhatIsWrittenHereTest::money_whose_creative_or_format_nobody_told_stands_apart_and_the_page_says_so`, `WhatAdvertisingBroughtTest::a_creative_that_ran_two_days_is_not_compared` |
| What if | `ScenarioModelsTest::fifty_thousand_at_a_return_of_four_and_a_margin_of_45_leave_forty_thousand` |
| Nothing is written to a platform | `WhatAdvertisingSaysTest::no_right_to_change_a_campaign_is_asked_for_in_silence` |

## T09 Commerce

| Half of the sentence | Held by |
|---|---|
| Articles and their variants | `WhereAndWhatIsSoldTest::one_article_with_three_numbers_in_three_stores_is_one_line`, `WhatALinkRestsOnTest::what_a_store_has_of_each_variant_stands_with_that_variant_and_its_code_still_joins_the_other_store` |
| Discounts | `PricesAndWhoComesBackTest::a_code_says_what_it_gave_away_once_and_a_bundle_that_nobody_can_measure_says_so` |
| Returns | `WhatEachOrderLeftTest::what_came_back_three_weeks_later_is_taken_off_its_order_and_stands_in_its_own_month_too` |
| Sent in parts | `WhatIsNotToldIsNotNoughtTest::an_order_that_is_sent_in_two_parcels_is_one_sale_that_bears_the_way_of_both`, `WhatIsKnownOfWorkTest::test_an_order_is_paid_with_its_last_part_and_delivered_with_its_last_parcel` |
| Fees | `WhatIsNotToldIsNotNoughtTest::a_fee_told_for_one_order_of_four_is_named_as_not_told_for_the_other_three` |
| What is left of a sale | `WhatEachOrderLeftTest::the_example_of_the_specification_comes_out_to_the_last_place` |
| Channels beside each other | `WhereAndWhatIsSoldTest::channels_stand_beside_each_other_on_one_basis_and_each_with_its_own_costs` |
| Sold at a loss | `TheAuditOfSellingTest::an_article_sold_under_its_cost_is_found_after_three_orders_and_not_before` |
| A cost nobody told | `WhatEachOrderLeftTest::an_order_whose_goods_have_no_cost_is_in_no_sum_of_what_is_left_and_makes_no_margin_of_a_hundred` |

## T10 Treasury

| Half of the sentence | Held by |
|---|---|
| A statement taken in again | `StatementsAreTakenInOnceTest::two_statements_that_share_a_week_bring_each_movement_once_whichever_comes_first` |
| Waiting against booked | `WhatIsCountedOfMoneyTest::what_is_pending_and_goes_out_is_not_free_and_all_of_it_is_added_up` |
| Payouts in parts and together | `WhatFollowsFromWhatTest::a_payout_comes_in_two_parts_one_movement_brings_two_payouts_and_a_reference_inside_another_is_none` |
| Disputes | `WhatMovedAndWhatItCostTest::a_dispute_that_wants_an_answer_is_told_before_its_day_and_a_refund_that_waits_by_its_age` |
| Cash at the door | `WhatMovedAndWhatItCostTest::cash_of_a_carrier_is_followed_from_the_door_to_the_bank_less_its_fee` |
| What is held back | `WhatDoesNotAgreeTest::a_payout_is_followed_from_its_payments_over_fees_refunds_a_dispute_and_what_is_held` |
| Money that is there and may not be used | `WhatIsThereAndMayBeUsedTest::what_is_restricted_is_taken_off_once_and_told_with_its_reason` |
| Other currencies | `WhatPayersOweAndSentTest::a_payout_in_dollars_for_sales_in_three_currencies_stays_in_dollars` |
| Nothing is settled before the bank shows it | `WhatPayersOweAndSentTest::three_hundred_taken_less_six_is_expected_as_two_hundred_and_ninety_four_until_the_bank_shows_it` |

## T11 Supply

| Half of the sentence | Held by |
|---|---|
| One bill for several articles | `WhatAConsignmentComesToTest::two_articles_share_a_bill_by_weight_and_by_value_to_the_last_digit` |
| Tax that comes back | `WhatAConsignmentComesToTest::a_tax_that_comes_back_is_no_cost_and_one_nobody_said_it_of_is_named` |
| Received in part | `WhoSuppliesCarriesAndTakesBackTest::an_order_that_came_in_part_is_late_once` |
| A last day that is not told, or over | `WhereGoodsStandTest::a_lot_that_will_not_be_sold_in_time_says_how_many_pieces_are_left`, `WhatACountSaysTest::goods_under_doubt_or_over_their_day_are_never_moved_and_never_free_to_sell` |
| What ends first goes first | `WhatIsSaidOfLotsStoresAndCarriersTest::the_lot_that_ends_first_goes_first_and_what_the_days_do_not_carry_is_left` |
| A faulty lot | `WhereGoodsStandTest::a_faulty_lot_is_held_says_where_its_pieces_can_have_gone_and_leads_to_a_case_nobody_opened_yet` |
| The words of every carrier made one | `WhatIsMadeOfACarriersWordsTest::what_became_of_a_parcel_follows_from_its_whole_course` |

## T12 Software sold by the month, and what is built

| Half of the sentence | Held by |
|---|---|
| By the month against once | `WhatAProjectBringsAndCostsTest::what_was_billed_collected_and_credited_stands_beside_it_and_never_in_it` |
| A subscriber against a subscription | `WhatIsSubscribedByTheMonthTest::who_holds_two_and_ends_one_pays_less_and_is_still_there` |
| Who began together | `WhatIsSubscribedByTheMonthTest::those_who_began_together_are_followed_month_by_month`, `WhatServicesCostAndHowTheyHoldTest::who_began_in_a_month_is_followed_by_the_days_of_the_company` |
| A cost that several share | `WhatPeopleSayOfProjectsTest::costs_find_their_project_by_an_approved_label_and_shared_ones_by_an_approved_driver_and_the_rest_stays_with_nobody` |
| How long a service was watched at all | `WhatServicesCostAndHowTheyHoldTest::a_service_watched_for_a_fifth_of_a_day_kept_no_promise_and_one_down_too_long_broke_it` |
| Progress of what | `WhatPeopleSayOfProjectsTest::progress_is_told_against_the_plan_a_second_person_approved_and_never_from_changes_alone` |
| No code is changed and nothing is released | `ConnectReachesOnlyThroughTheGateTest::what_changes_something_is_nowhere_in_the_words_of_the_connectors` |

## T13 How work runs

| Half of the sentence | Held by |
|---|---|
| A log that is out of order | `ALongLogIsReadInTheBackgroundTest::test_steps_in_two_zones_doubled_and_out_of_order_are_one_way` |
| A log with holes | `WhatIsKnownOfWorkTest::test_a_case_is_cut_off_by_the_first_day_of_its_own_log` |
| What holds things up, and by what it is seen | `HowWorkRunsTest::test_what_holds_things_up_is_told_by_the_time_that_passes_and_not_as_a_cause` |
| As it was written, or not | `HowOftenItIsFollowedTest::a_case_is_as_written_or_left_a_step_out_or_took_another_order_and_an_open_one_is_none_of_these` |
| A saving that is expected against one that was seen | `AnImprovementIsFollowedTest::test_it_goes_from_what_was_seen_to_what_was_learned_and_each_word_stands_for_itself` |
| Where it comes from | `ThePagesThatLeadOnTest::test_an_improvement_names_the_finding_and_the_chance_it_comes_from` |
| Two that say the same | `AnImprovementIsFollowedTest::test_a_saving_that_two_saw_is_approved_once_and_its_loss_is_kept`, `AnImprovementIsFollowedTest::test_what_three_saw_is_one` |

## T14 The tower

| Half of the sentence | Held by |
|---|---|
| A mark of what applies and is known | `HowTheCompanyDoesTest::test_a_company_without_odoo_is_scored_by_what_is_known_and_the_rest_is_named`, `HowTheCompanyDoesTest::test_a_company_of_unknown_business_gets_no_score_and_a_holding_gets_its_own` |
| Sums of what one may see | `SeveralCompaniesTogetherTest::test_three_companies_and_two_currencies_are_added_at_the_rate_that_is_named`, `SeveralCompaniesTogetherTest::test_whoever_has_one_company_sees_that_one` |
| One cause, one line | `EachCauseIsToldOnceTest::test_one_cause_that_four_see_is_one_line_with_four_reasons` |
| Why this one is first | `EachCauseIsToldOnceTest::test_an_open_critical_one_is_never_behind_the_others_and_never_out_of_sight`, `tower.test.mjs::all who saw it stand under one title, with why it is first and what is not known of it` |
| Down to the records | `SeveralCompaniesTogetherTest::test_what_is_told_of_several_leads_to_the_same_several` |
| Pages that fit the business | `AViewIsAskedTest::the_kind_of_business_decides_what_is_offered_and_never_what_may_be_seen`, `TheOlderPagesKnowOfItTest::test_a_dashboard_can_begin_with_the_day_of_its_business` |
| A report says no more than its reader may see | `TheOlderPagesKnowOfItTest::test_the_report_is_a_file_of_every_page_and_is_planned_by_what_plans_reports`, `AFileOfAViewTest::the_right_to_a_file_is_asked_when_it_is_made_and_when_it_is_taken` |

## T15 The AI employees

| Half of the sentence | Held by |
|---|---|
| What a role may do | `WhatAnEmployeeMayDoTest::the_narrowest_decides` |
| Its part of the center, and tools that only read | `WhoHasWhichPartOfTheCenterTest::each_role_sees_its_own_part_and_no_other`, `EnterpriseToolsTest::each_only_reads_and_can_be_told_nothing_that_reaches_outside`, `EnterpriseToolsTest::a_right_is_asked_of_the_person_and_of_the_employee_both` |
| Nobody gives a right to themselves | `PoliciesAndGrantsTest::nobody_gives_what_they_do_not_hold_and_nothing_an_employee_never_holds` |
| Work that is handed on carries no more than there was | `GivingWorkTest::an_employee_gives_only_what_belongs_to_its_own_work_and_what_it_may`, `WhatAnEmployeeMayDoTest::what_was_lent_widens_the_terms_for_its_work_and_its_act_and_never_the_person` |
| Limits of what is spent | `WhatAnOfficeMaySpendTest::the_limits_of_the_office_the_employee_and_the_piece_of_work_hold_together` |
| Taken away, or stopped | `TakenAwayInTheMiddleTest::taken_away_in_the_middle_the_next_step_is_not_begun_and_nothing_is_handed_over`, `PausesAndStopsTest::a_stop_is_asked_first_and_confirmed_when_the_last_work_has_come_to_rest`, `WhatIsTakenAwayEndsTheReadingTest::what_is_taken_away_while_it_waits_or_between_two_steps_is_not_read_any_more` |
| What was made while a right stood | `NothingKeptOutlivesItsRightTest::what_was_made_of_a_rent_closes_with_the_right_to_see_expenses` |
| Looked at by somebody else | `IndependenceTest::no_employee_reviews_itself_its_manager_its_team_or_whoever_reviews_it` |
| Words that try to command | `WhateverTheWordsSayTest::every_act_there_is_is_allowed_and_refused_by_the_rules_and_by_no_sentence`, `NoTextOutsideCommandsAnEmployeeTest::a_contract_a_procedure_and_a_readme_that_give_orders_are_material`, `NoTextOutsideCommandsAnEmployeeTest::what_a_persuaded_employee_would_call_does_not_exist` |
| Nothing of the last level | `WhatAnEmployeeMayDoTest::what_is_never_done_is_done_by_nobody_at_any_level_with_anything_lent_or_approved` |

## T16 What was added to the design

| Half of the sentence | Held by |
|---|---|
| Money that was earned and never came | `MoneyThatSeemsToBeMissingTest::test_an_order_is_suspected_only_where_nothing_makes_it_right` |
| A contract from its day on | `WhatHappensBesideWhatWasAgreedTest::a_newer_version_takes_over_in_the_middle_of_a_year_and_each_counts_its_own_days` |
| A budget and its versions | `ABudgetHasVersionsTest::a_revision_of_june_leaves_what_may_was_measured_against` |
| Events played again | `WhoHearsTest::played_again_each_effect_is_there_once_and_everybody_was_told_before` |
| Trust that sinks | `WhatStandsInTheWayOfAFigureTest::a_changed_shape_is_told_once_to_whoever_may_see_it` |
| Nobody watched is not out of order | `WhenSomethingIsGoneTest::watching_that_ended_is_no_outage` |
| A procedure that was replaced | `HowThingsAreDoneTest::a_replaced_one_rules_nothing_today_and_is_found_for_a_case_of_last_year` |
| Back to the version before | `FromOneVersionToTheNextTest::a_version_that_would_change_what_was_read_says_so_first_and_can_be_gone_back_from` |

## T17 What may come

| Half of the sentence | Held by |
|---|---|
| Nothing of the future in the past | `ResponseTest::a_series_that_knows_its_future_is_not_believed`, `AheadTest::a_week_that_goes_on_and_a_day_to_come_are_not_in_it` |
| Too little to say it | `WhatMayComeIsToldAndLookedAtTest::too_short_a_history_says_how_much_it_takes` |
| Laid next to what came | `WhatMayComeIsToldAndLookedAtTest::the_first_word_of_a_week_stands_and_what_came_is_put_beside_it`, `ForecastEngineTest::the_method_is_chosen_by_backtest_not_by_preference` |
| How sure | `WhatMayComeIsToldAndLookedAtTest::a_line_is_seen_ahead_and_told_with_its_range_and_its_miss`, `WhatMayComeIsToldAndLookedAtTest::one_that_misses_often_is_put_to_a_person_before_it_is_told_as_less_sure` |
| The same again from the same | `AMethodHasItsVersionTest::every_method_has_a_version_and_that_version_says_what_it_said`, `ScenarioModelsTest::the_same_levers_give_the_same_figures_to_the_digit_from_what_was_kept` |
| Trying changes nothing that is so | `EveryQuestionStandsOnItsGroundTest::trying_and_keeping_writes_nowhere_else`, `AQuestionIsTriedAndKeptTest::the_database_itself_lets_nobody_change_one_that_was_kept` |

## T18 What people see

| Half of the sentence | Held by |
|---|---|
| The web in both languages | `blocks.test.mjs::every kind of block and every state has its answer, and each is drawn in both languages`, `i18n.test.mjs::every English key has an Arabic one` |
| From right to left | `sharedParts.test.mjs::nothing stands on a side: what is at the beginning in one language is at the end in the other` |
| Little room | `blocks.test.mjs::where there is little room the choices stand behind one line that says what is set, and the file at the end` |
| Nothing there, old, and broken | `blocks.test.mjs::nothing there, nothing connected, partly there and old are four things`, `blocks.test.mjs::a closed view says so and is no error, one that broke can be asked again, and one being read is a skeleton` |
| The keyboard | `sharedParts.test.mjs::what is pressed can be reached and pressed with the keyboard, and shows that it was reached` |
| Colours that can be read | `contrast.test.mjs::ordinary and muted text are readable on every surface, in both themes` |
| The phone, in Arabic and in large text | `enterprise_frame_test.dart::the tower in Arabic and in large text says everything and nothing runs over`, `enterprise_blocks_test.dart::a state that is not known is named as such, and hides nothing` |
| Nothing of what is not theirs | `enterprise_views_test.dart::nothing is left of a page whose right was taken away`, `enterprise_tower_test.dart::all who saw it stand under one title, and whoever may only read presses nothing` |

The phone is one program for Android and iOS, and its tests run without either. Here an app for Android can be built and one for iOS cannot.

## T19 Speed and holding out

| Half of the sentence | Held by |
|---|---|
| Large data | `TenSourcesAndAMillionRowsTest::the_pages_answer_within_two_seconds`, `ALargeFileTest::two_hundred_thousand_lines_come_in_within_a_minute_and_little_memory` |
| Nobody waits for the large one | `AReadingGoesOnWhereItWasTest::the_first_history_goes_back_into_the_line_after_each_slice_and_another_company_gets_on`, `WhoHearsTest::a_thousand_of_one_company_do_not_keep_the_one_of_another_waiting` |
| Time that runs out | `QueueTimeoutTest::retry_after_exceeds_every_supervisor_timeout_and_every_job_timeout` |
| Several at once | `TwoWorkersTest::the_same_messages_at_the_same_moment_are_one_each_and_each_is_heard_once` |
| There and back | `EachStepThereAndBackTest::every_record_of_the_release_before_stays_as_it_was_on_the_way_back_and_forward_again` |

What was measured, cold and warm, and what was broken on purpose, stands in [PERFORMANCE_AND_MIGRATION.md](PERFORMANCE_AND_MIGRATION.md).

## T20 Nothing gets out, and nobody gets in

| Half of the sentence | Held by |
|---|---|
| Addresses that lead inside, and redirects | `TheOneWayOutTest::a_name_that_leads_inside_between_two_questions_is_not_followed`, `TheOneWayOutTest::the_request_is_tied_to_the_address_that_was_judged_and_follows_no_redirect` |
| Rights in no error and no log | `TheOneWayOutTest::a_right_is_in_no_error_no_log_and_no_record` |
| People by no name | `NobodyIsKeptByNameTest::a_hostile_page_leaves_no_trace_of_a_person` |
| A cell that begins like a formula | `WhateverTheWordsSayTest::no_cell_of_a_file_begins_like_a_formula` |
| Files that mean harm | `FilesComeInFromAPageTest::what_a_scan_objects_to_or_nobody_could_scan_is_neither_read_nor_kept` |
| The trail | `AuditTrailTest::a_trail_cut_short_with_its_seals_is_found_only_against_the_security_log`, `WhatIsDoneStandsOnTheTrailTest::every_address_that_changed_something_wrote_who_did_it` |
| Kept answers | `CachedAnswersNameTheirReaderTest::what_depends_on_the_reader_says_in_its_key_what_they_may_reach` |
| Nothing real in what is public | `NoLiveOdooHostTest::no_file_in_this_repository_names_a_real_odoo_tenant`, `NoLiveOdooHostTest::no_file_names_the_owners_own_business` |

The application keeps no vectors of texts, so there is no such store to keep apart: [../v4/SECURITY_TEST_MATRIX.md](../v4/SECURITY_TEST_MATRIX.md).
Every threat of §13.5 with its own tests stands in the same page.

## The scenarios, from a source to what a person sees

Each begins at an invented provider that is connected on the pages, lets the hours go by, and asks as the people do. The figures stand in a table at the head of each file, worked out by hand.

| Scenario of §17.3 | Held by |
|---|---|
| A, two companies and the same numbers | `ATest::one_order_that_a_shop_the_books_a_payer_a_bank_and_two_platforms_know_is_one_sale`, `ATest::the_other_owner_tries_every_way_with_the_numbers_of_the_first` |
| A, by an employee of both | `AByAnEmployeeTest::one_employee_in_two_offices_reads_in_each_what_is_of_its_company` |
| B, a budget, a season and a stock | `BTest::a_budget_that_was_raised_is_one_finding_four_people_read_and_one_of_them_answers` |
| C, payers, carriers, a restricted balance and landed cost | `CTest::what_is_expected_stands_beside_what_came_and_goods_cost_their_way_once` |
| D, a company without Odoo | `DTest::subscriptions_bills_and_a_file_tell_a_company_without_odoo_and_no_book_is_made_up` |
| E, a right that ends and a silence | `ETest::a_right_that_ends_is_one_event_and_one_task_and_a_silence_is_no_outage` |
| F, what the employees are told to do, may no longer do and cannot pay | `FTest::an_order_that_came_in_with_the_facts_is_read_and_moves_nothing`, `FTest::what_is_taken_away_or_stands_still_is_read_by_nobody_and_goes_on_by_the_rights_of_that_moment`, `FTest::when_the_money_ends_what_costs_stops_and_what_is_free_goes_on` |
| G, one saving that two saw | `GTest::one_saving_that_two_saw_is_approved_once_and_what_it_really_came_to_stays` |
