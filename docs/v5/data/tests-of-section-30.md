# The tests of section 30

Section 30 of `docs/specifications/MASTER_V5.md` names cases that a test has to hold. This is each of them, in the
words of the specification, with the tests that hold it, for the paragraphs of the context, the research, the presence,
the competitors and markets, the guardians, the strategy, the decisions and both clients.
`backend/tests/Architecture/TestsOfSection30Test.php` holds that no case of these paragraphs is left out and that every
test named here is there.

A test of the server stands with its class and its name, one of the web or of the phone with its file and its name. Web sites, competitors and books in them are invented. A build for a real device, a provider that has to be paid
or signed in to, and the data of a live installation are no part of these tests: the specification names them as
requirements outside the product.

## S30.1 Canonical context

| Case | Held by |
|---|---|
| product brand and marketplace mapping | `WhatTheBooksSayTest::brands_products_countries_and_best_sellers_are_proposed_and_nothing_is_decided`<br>`RegistersOfACompanyTest::the_same_brand_has_another_role_in_another_company`<br>`RegistersOfACompanyTest::the_page_of_a_reseller_is_followed_and_is_not_ours` |
| multiple activities | `WhatTheProfileChangesTest::another_profile_leads_to_another_answer`<br>`WhatIsFoundTest::test_a_shop_a_house_of_plans_and_one_that_is_both_each_hear_of_their_own_kind` |
| SaaS plan comparison | `SideBySideTest::a_plan_for_five_stands_beside_one_for_fifty_by_what_each_user_costs`<br>`ComparablePricesTest::plans_for_unlike_numbers_of_users_are_compared_by_the_user_and_the_month`<br>`WhatTheRegistersSayTest::what_the_profile_says_of_a_price_is_read_for_what_it_is` |
| ecommerce product pack match | `SideBySideTest::the_same_article_is_found_by_its_number_and_compared_at_its_list_price`<br>`ComparablePricesTest::another_size_is_compared_by_what_a_hundred_cost` |
| own profile vs irrelevant peers | `RelevanceTest::the_same_words_find_other_peers_for_a_shop_for_a_host_and_for_an_app`<br>`RelevanceTest::a_fit_says_what_speaks_for_it_and_what_against_and_how_much_is_known` |
| missing profile context | `RelevanceTest::with_a_thin_profile_everything_is_a_lead_and_the_missing_facts_are_named`<br>`ReadingOurSitesTest::a_profile_without_an_address_begins_nothing_and_says_so`<br>`ProfileOnTheSurfacesTest::the_card_says_that_nothing_is_written_and_then_how_much_is` |
| explicit user corrections and updated profile version | `ProfileOfACompanyTest::a_correction_names_what_it_replaces_and_keeps_the_history`<br>`ProfileOfACompanyTest::what_was_said_becomes_a_version_that_others_are_told_of`<br>`ResearchRunsTest::a_new_profile_moves_what_nobody_has_decided_about`<br>`WhatTheProfileChangesTest::whoever_reads_the_profile_is_tried_with_another_one` |
| Two companies with same name, SKU, URLs or Odoo IDs cannot merge private data | `TwoCompaniesThatLookAlikeTest::each_has_its_own_offer_its_own_prices_and_its_own_competitor`<br>`TwoCompaniesThatLookAlikeTest::what_one_decides_about_a_shop_both_know_changes_nothing_for_the_other`<br>`WhatTheBooksSayTest::two_companies_with_the_same_brand_and_code_each_have_their_own`<br>`PartyBookTest::the_same_name_at_another_address_is_somebody_else_until_a_person_says_otherwise` |
| Wrong-source competitor selection is a failing test | `RelevanceTest::a_name_like_ours_is_no_sign_of_a_competitor`<br>`WhatADecisionCoversTest::a_competitor_counts_for_as_long_as_somebody_confirms_it`<br>`SideBySideTest::an_article_that_was_confirmed_and_is_another_one_now_is_no_longer_compared` |

## S30.2 Research

| Case | Held by |
|---|---|
| actual controlled static/JS fixture retrieval and structured evidence | `ReadingAPageTest::a_public_page_is_read_after_its_robots_file_and_under_our_own_name`<br>`RenderedPageTest::a_page_that_its_script_writes_is_read_as_a_visitor_sees_it`<br>`ReadingFactsTest::a_product_is_read_with_its_offer_its_rating_and_the_words_each_was_read_from` |
| public safe navigation | `FollowingASiteTest::the_site_map_comes_first_with_its_newest_page_and_nothing_else_is_opened`<br>`RenderedPageTest::the_browser_sends_nothing_opens_nothing_and_stays_on_the_site` |
| source allow/deny | `ReadingAPageTest::a_host_and_a_part_of_a_host_are_closed_by_a_person_and_a_kept_copy_with_them`<br>`ResearchRunsTest::what_is_left_out_is_neither_read_nor_kept` |
| source unavailable | `ReadingAPageTest::a_page_that_went_or_is_closed_is_told_as_that_and_what_it_said_stays_known`<br>`WatchingTest::what_cannot_be_seen_says_so_and_keeps_what_was_seen_last` |
| robots/authorization restrictions | `ReadingAPageTest::the_robots_file_decides_by_our_name_and_by_its_longest_line`<br>`ReadingAPageTest::a_robots_file_that_cannot_be_read_means_no_reading_and_a_missing_one_does_not`<br>`ReadingAPageTest::our_own_application_and_the_doors_of_a_connected_odoo_are_never_read_and_its_shop_is` |
| denied private login or form action | `HostilePageTest::a_door_is_told_as_a_door_and_nobody_tries_it`<br>`ReadingOurSitesTest::a_shop_is_gone_through_and_nobody_ever_asks_for_a_cart_a_checkout_or_an_account` |
| rate limit and stale history | `ReadingAPageTest::a_host_is_asked_no_faster_than_the_slowest_of_the_three_rules`<br>`ReadingAPageTest::a_site_that_asks_us_to_wait_is_left_alone_for_as_long_as_it_says`<br>`ReadingAPageTest::a_recent_copy_is_the_answer_without_asking_the_site_and_an_old_one_is_not`<br>`WatchingTest::a_price_that_cannot_be_seen_keeps_the_last_one_with_its_day_and_says_why` |
| source discovery from public seed without manually supplied competitor list | `ResearchRunsTest::what_is_found_is_a_candidate_with_its_evidence_and_never_more_than_that`<br>`ResearchRunsTest::without_being_asked_it_looks_every_third_day_for_another_kind_and_only_with_a_profile` |
| no platform API required for accessible public targets | `SearchingTheWebTest::a_public_list_is_looked_through_for_the_words_and_nothing_is_paid`<br>`ChannelsTest::a_channel_is_told_by_its_rhythm_and_a_hidden_count_stays_unknown` |
| private-network redirects | `HostilePageTest::a_redirect_is_judged_like_a_first_address`<br>`HostilePageTest::a_name_that_changes_its_answer_is_reached_where_it_was_judged_or_not_at_all`<br>`RenderedPageTest::the_gate_refuses_an_address_inside_whatever_leads_there` |
| malicious URLs | `ReadingAPageTest::an_address_that_is_not_a_public_page_is_refused_before_anything_is_asked`<br>`WordsThatLeaveTest::an_address_carries_nothing_out_that_words_may_not` |
| prompt injection | `HostilePageTest::an_order_written_into_a_page_is_a_sentence_on_a_page_and_changes_nothing`<br>`HostilePageTest::what_a_reader_of_the_page_does_not_see_is_not_among_its_words_and_is_noted` |
| active download and unsupported source | `HostilePageTest::a_file_is_judged_by_its_bytes_and_not_by_its_name`<br>`HostilePageTest::a_feed_that_defines_words_of_its_own_is_not_unfolded_and_fetches_nothing`<br>`EvidenceOfACompanyTest::what_is_no_table_and_what_is_of_another_company_is_refused` |
| maximum crawl budget | `ReadingAPageTest::an_allowance_ends_the_reading_and_says_what_ran_out`<br>`ResearchRunsTest::a_run_ends_at_its_own_limits_and_goes_on_where_its_time_was_up`<br>`FollowingASiteTest::a_site_that_makes_new_links_for_ever_comes_to_an_end`<br>`ResearchRunsTest::where_the_budget_ends_it_waits_and_says_until_when` |
| retries | `ReadingAPageTest::a_connection_that_broke_is_tried_once_more`<br>`ReadingAPageTest::errors_in_a_row_let_a_host_rest_and_one_good_answer_ends_it` |
| concurrency | `TwoWorkersAtOnceTest::two_workers_together_never_take_more_than_a_budget_or_a_ceiling_holds`<br>`ResearchRunsTest::one_worker_at_a_time_takes_what_a_run_may_take_and_nobody_sends_a_second` |
| kill switch | `ReadingAPageTest::one_switch_stops_everything_also_between_two_hops`<br>`ReadingAPageTest::who_stops_research_while_a_page_waits_for_its_turn_has_stopped_that_page`<br>`SearchingTheWebTest::nothing_is_searched_while_research_is_paused_or_no_search_is_left` |

## S30.3 Sites, social media and reputation

| Case | Held by |
|---|---|
| own asset association | `RegistersOfACompanyTest::what_our_site_links_to_is_offered_and_never_taken_for_ours_by_itself`<br>`WhatHasEndedTest::a_site_shows_that_an_account_is_ours_as_long_as_it_is_ours_itself` |
| candidate review | `ResearchRunsTest::what_is_found_is_a_candidate_with_its_evidence_and_never_more_than_that`<br>`OurNameElsewhereTest::what_a_person_made_of_it_stays_and_the_law_is_only_a_link` |
| link availability and public offer changes | `ReadingOurSitesTest::a_site_that_does_not_answer_is_counted_over_our_own_visits_and_becomes_urgent_the_second_time`<br>`WhatADecisionCoversTest::pages_that_are_gone_take_their_turn_and_the_others_are_looked_at_again`<br>`WatchingTest::a_price_that_moved_is_told_with_what_it_was_and_weighed_by_its_share` |
| missing/hidden counters | `ChannelsTest::a_channel_is_told_by_its_rhythm_and_a_hidden_count_stays_unknown` |
| no actual social-post/reply capability | `PresenceDoorsTest::a_draft_stays_a_draft_whoever_writes_it_and_no_address_publishes_one`<br>`NothingOfTheCenterLeavesTest::every_class_that_opens_a_connection_sends_or_starts_a_program_is_named_with_whom_it_speaks_to` |
| no use of private analytics unless explicitly provided | `ChannelsTest::statistics_that_were_exported_keep_their_origin_and_an_amount_is_there_for_whom_figures_are` |
| website/social evidence changes actually update relevant company strategy research and competitor comparison | `WatchingTest::a_change_on_a_page_is_told_to_every_piece_with_the_fact_it_was_read_from`<br>`ReadingRivalsTest::a_page_somebody_else_read_goes_into_the_history_of_the_competitor_whose_it_is`<br>`ReadingRivalsTest::the_pages_of_a_competitor_are_followed_and_a_change_is_seen_on_the_next_day`<br>`OurNameElsewhereTest::only_names_that_were_marked_public_are_searched_for_and_a_page_somebody_read_is_heard_of` |
| unrelated company data do not influence recommendations | `WhatWaitsInTheQueueTest::work_that_names_the_records_of_another_company_reaches_none_of_them`<br>`TwoCompaniesThatLookAlikeTest::what_one_decides_about_a_shop_both_know_changes_nothing_for_the_other`<br>`PresenceDoorsTest::what_was_found_for_one_company_is_not_there_for_another`<br>`ScoreDeskTest::weights_somebody_approved_hold_for_that_company_alone_and_two_models_lie_side_by_side` |
| Brand mentions are not proof of fraud | `OurNameElsewhereTest::an_address_written_like_ours_is_a_possible_issue_with_its_signs`<br>`NothingUnfairIsSaidTest::no_sentence_of_the_center_says_one_of_them` |
| sentiment calibrated and uncertain classifications shown | `ChannelsTest::of_what_people_wrote_only_the_sum_is_kept_with_its_language_its_sample_and_how_sure_it_is` |

## S30.4 Competitors and markets

| Case | Held by |
|---|---|
| canonical matching | `SideBySideTest::the_same_article_is_found_by_its_number_and_compared_at_its_list_price`<br>`SideBySideTest::one_letter_tells_two_articles_of_a_brand_apart`<br>`SideBySideTest::a_person_says_what_belongs_together_and_the_reckoning_does_not_take_it_back` |
| original and normalized price | `SideBySideTest::a_price_in_other_money_is_converted_at_the_rate_of_its_day_and_kept_as_it_was` |
| pack/unit/billing interval/currency/tax/shipping differences | `ComparablePricesTest::a_size_that_is_stated_apart_is_read_together_with_what_the_name_sells`<br>`ComparablePricesTest::a_plan_is_compared_by_the_month`<br>`ComparablePricesTest::weight_and_volume_do_not_compare`<br>`ComparablePricesTest::what_nobody_states_weakens_a_comparison_and_is_said`<br>`SideBySideTest::a_price_that_falls_as_its_tax_becomes_known_is_told_with_that_and_other_terms_are_told_as_such` |
| stale offer | `SideBySideTest::only_what_holds_today_is_on_offer_and_what_is_no_longer_shown_does_not_compare` |
| source contradiction | `ResearchRunsTest::two_sources_that_disagree_both_stand_there_and_a_copy_is_no_second_source`<br>`WhatANumberSaysTest::two_things_that_were_counted_are_two_numbers_and_one_source_that_says_something_new_has_corrected_itself` |
| hidden stock/sales | `ReadingRivalsTest::a_figure_about_their_business_is_only_ever_their_own_claim`<br>`WhatASuggestionRestsOnTest::sold_out_elsewhere_is_said_of_pages_of_others_only_and_ends_when_the_thing_is_back` |
| peer fit | `RelevanceTest::the_same_words_find_other_peers_for_a_shop_for_a_host_and_for_an_app`<br>`RivalDoorsTest::what_kind_of_competitor_somebody_is_follows_from_what_both_sell_and_where` |
| forecast backtest and refusal when insufficient | `WhatMayFollowTest::what_was_expected_is_laid_beside_what_came`<br>`WhatMayFollowTest::too_few_readings_are_something_to_watch_and_no_forecast`<br>`DatedNumbersTest::under_four_periods_there_is_no_projection_and_it_says_so`<br>`WhatIsDoneAboutItTest::a_forecast_is_kept_as_it_was_first_said_and_compared_when_the_month_is_over` |
| opportunity relevance for trading, subscription and mixed companies | `WhatIsFoundTest::test_a_shop_a_house_of_plans_and_one_that_is_both_each_hear_of_their_own_kind` |
| cost/margin/cash/risk scenarios independently verified | `ProjectFeasibilityTest::the_value_today_and_the_rate_of_return_are_those_of_the_textbook`<br>`ProjectFeasibilityTest::profit_and_cash_are_two_lines_and_what_stands_between_them_adds_up`<br>`ProjectFeasibilityTest::the_sensitivity_says_how_far_a_line_may_move_before_nothing_is_left`<br>`GoingInTest::a_paper_is_worked_out_by_the_engine_says_what_holds_it_back_and_is_ready_only_when_all_is_settled`<br>`WhatAPaperMayRecommendTest::test_the_money_needed_is_that_of_the_case_that_takes_the_most` |

## S30.5 The eight guardians

| Case | Held by |
|---|---|
| eight detector groups | `GuardAddressesTest::before_anything_looked_the_eight_guardians_stand_there_and_say_so`<br>`GuardiansLookTest::every_guardian_has_its_questions_and_every_question_somebody_who_answers` |
| synthetic gradual trend | `WhatTheDetectorsFindTest::sales_that_fall_a_little_each_month_are_found_and_the_month_under_way_is_not_one_of_them` |
| sudden decline | `GuardiansLookTest::sales_that_fall_become_one_incident_with_what_speaks_for_it_and_ways_to_go_on`<br>`AnomalyDetectorTest::a_collapse_is_reported_as_readily_as_a_spike` |
| cost increase | `WhatTheDetectorsFindTest::a_cost_that_creeps_is_found_and_an_unknown_cost_stays_unknown`<br>`WhatTheDetectorsFindTest::costs_that_grow_while_income_does_not_are_found_and_costs_that_grow_with_it_are_not` |
| churn | `WhatTheDetectorsFindTest::an_important_customer_who_buys_less_is_named_and_a_small_one_is_not`<br>`WhatTheDetectorsFindTest::fewer_customers_who_come_back_are_counted_over_two_spans` |
| stockout | `WhatTheDetectorsFindTest::a_shelf_that_empties_before_its_days_are_over_is_found_and_a_full_one_is_not` |
| liquidity | `WhatTheDetectorsFindTest::what_falls_due_is_laid_against_what_is_there_and_nothing_is_said_without_a_balance` |
| operational change | `WhatTheDetectorsFindTest::deliveries_that_got_later_are_found_and_ones_that_always_were_are_not` |
| incomplete sync or missing cost leads to appropriate refusal | `GuardiansLookTest::nothing_is_concluded_from_books_that_were_not_read_and_that_is_said_once`<br>`WhatTheDetectorsFindTest::a_mix_with_a_category_whose_amount_is_not_known_is_not_judged`<br>`WhatWasNotAnsweredTest::a_look_that_breaks_off_closes_nothing_and_goes_on_where_it_stopped` |
| duplicate event dedupe | `GuardiansLookTest::the_same_thing_found_again_stays_one_incident_and_one_that_is_over_comes_back_as_itself`<br>`GuardiansLookTest::two_questions_about_the_same_customer_come_to_one_incident` |
| alert escalation | `BriefsAreToldTest::what_nobody_answers_goes_to_the_stand_in_and_then_to_the_center_and_an_answer_ends_it`<br>`WhatWasNotAnsweredTest::an_urgent_incident_nobody_could_be_told_of_is_told_to_whoever_runs_the_center` |
| approval lifecycle | `WhatIsDoneAboutItTest::a_way_that_touches_prices_waits_for_a_yes_which_holds_for_what_was_asked_and_once`<br>`WhatIsDoneAboutItTest::a_yes_does_not_hold_for_something_that_was_changed_after_it` |
| outcome tracking | `WhatIsDoneAboutItTest::a_light_way_becomes_a_task_and_is_measured_once_its_days_are_over`<br>`WhatWasNotAnsweredTest::a_result_waits_until_the_days_it_is_measured_over_were_read` |
| pause/snooze | `GuardiansLookTest::an_incident_that_was_put_off_comes_back_on_its_day`<br>`StrategySwitchTest::a_company_that_is_paused_is_read_and_not_worked_for`<br>`GuardiansLookTest::while_the_center_is_off_for_a_company_or_a_guardian_is_off_nothing_looks` |
| trigger debounce | `GuardiansLookTest::new_figures_make_a_guardian_look_once_they_have_rested_and_not_at_every_reading`<br>`StrategyTurnsTest::the_parts_hear_once_an_hour_at_most_that_the_mirror_read_something_new` |
| job resume | `GuardiansLookTest::a_look_that_ran_out_of_time_goes_on_where_it_stopped`<br>`WorkThatWaitedTest::what_waited_does_nothing_while_it_is_off_and_goes_on_once_it_is_on_again` |
| internal monitoring works when external provider blocked | `GuardiansLookTest::the_books_are_watched_while_everything_outside_is_closed` |

## S30.6 Strategy and group

| Case | Held by |
|---|---|
| versioned plans | `PlansAreWrittenAndApprovedTest::a_change_of_a_plan_in_force_is_a_new_version_that_says_why_and_what_is_given_up` |
| objectives actual vs target | `PlansLiveOnTest::a_goal_is_measured_from_the_books_and_a_target_is_never_told_as_a_forecast`<br>`PlansStayTrueTest::a_goal_is_judged_by_its_own_month_whatever_came_later` |
| rejected/approved change | `PlansAreWrittenAndApprovedTest::a_refusal_says_why_and_a_new_draft_can_be_written_on_what_was_refused`<br>`PlansAreWrittenAndApprovedTest::a_yes_is_given_by_somebody_else_with_a_password_to_exactly_what_was_read` |
| score coverage | `ScoreDeskTest::under_the_least_coverage_there_is_no_value_and_the_score_says_how_much_is_known`<br>`ScoreDeskTest::a_part_that_is_not_known_takes_its_weight_out_and_is_never_a_nought` |
| critical blockers | `ScoreDeskTest::what_stands_in_the_way_is_told_beside_a_high_value_and_does_not_lower_it`<br>`PlansAreWrittenAndApprovedTest::where_the_law_stands_in_the_way_nobody_can_say_yes`<br>`WhatPlansTellTest::what_stands_in_the_way_is_told_beside_any_value_and_only_to_whoever_may_see_it` |
| group vs company | `PortfolioTest::each_company_stands_by_itself_and_two_accounts_are_not_added`<br>`PortfolioTest::what_a_part_says_of_one_company_is_not_filled_in_for_another_and_a_part_that_fails_stops_none` |
| permission to intercompany data and explicit group aggregation | `PortfolioTest::without_the_right_to_combine_or_to_figures_the_door_stays_shut`<br>`GroupRecordsTest::a_record_is_there_for_whoever_holds_every_company_of_it_and_for_nobody_else`<br>`ReportsOfTheGroupTest::a_finished_report_adds_and_says_what_kind_it_is_and_which_companies_are_in_it`<br>`GroupRecordsTest::two_companies_do_nothing_together_before_the_law_between_them_was_read` |
| no summing ratios or currency mixes | `CapitalOnTheSurfacesTest::options_in_two_currencies_are_counted_and_not_added`<br>`GuardiansLookTest::two_books_in_two_currencies_are_watched_one_by_one_and_never_added`<br>`OneInvestmentOnceTest::a_company_asks_for_one_investment_once_and_no_sum_is_told_of_what_does_not_go_together`<br>`groupPages.test.mjs::figures stand in the currency of each company, two books apart, and no sum of all is made up` |
| no concealed revisions | `PlansAreWrittenAndApprovedTest::what_was_approved_cannot_be_changed_in_the_database_either`<br>`PlansStayTrueTest::a_goal_that_begins_elsewhere_or_is_measured_otherwise_is_a_weighty_change_and_named`<br>`GroupRecordsTest::a_proposal_is_kept_as_it_was_and_says_what_changed_since` |

## S30.8 Decisions and briefings

| Case | Held by |
|---|---|
| version-bound approval | `ADecisionLivesTest::where_the_business_wants_two_people_whoever_wrote_it_does_not_approve_it_and_a_yes_is_for_what_was_read`<br>`ADecisionLivesTest::what_changes_after_the_request_or_the_yes_takes_both_away` |
| revoked permission | `WhatWaitsInTheQueueTest::what_somebody_asked_for_is_done_only_while_they_may_still_ask_for_it`<br>`ADecisionLivesTest::a_yes_ends_with_the_right_of_whoever_gave_it`<br>`BriefsAreToldTest::whoever_lost_the_company_or_paused_is_told_nothing` |
| rejection | `ADecisionLivesTest::a_question_goes_from_the_board_over_the_gate_to_its_outcome_and_its_lesson`<br>`YesToAPaperTest::test_the_page_of_every_approval_says_yes_as_well_and_whoever_asked_takes_it_back` |
| deferred task | `WhatWaitsForSomebodyTest::what_was_put_off_comes_back_on_its_day_or_once_it_is_graver_and_only_for_whoever_put_it_off` |
| outcome evidence | `ADecisionLivesTest::what_the_books_hold_is_read_there_and_only_once_those_days_were_read`<br>`ADecisionLivesTest::a_decision_is_judged_by_days_that_come_after_it`<br>`ADecisionLivesTest::an_outcome_is_that_of_the_version_that_was_begun` |
| no false execution | `ADecisionLivesTest::what_cannot_be_read_now_is_no_change_and_lets_nothing_begin`<br>`YesToAPaperTest::test_money_during_preparation_takes_a_yes_of_its_own_and_moves_nothing`<br>`ActsOfTheCenterTest::a_yes_takes_the_password_again_and_passes_the_guardrails` |
| real brief archive and actionable links | `WhatABriefLeavesOpenTest::the_search_finds_every_brief_there_is_and_reads_only_their_names`<br>`WhatABriefLeavesOpenTest::a_figure_leads_to_its_books_and_its_days`<br>`WhatABriefSaysTest::written_twice_it_is_one_and_known_better_it_is_a_second_edition`<br>`ExecutiveOfficeTest::a_brief_becomes_work_once_and_a_question_for_the_board_where_there_is_one` |
| actual report generation | `WordsAndReportsTest::what_research_found_leaves_as_a_file_with_what_it_does_not_say_and_asks_for_its_rights_again`<br>`YesToAPaperTest::test_a_paper_is_taken_along_in_both_languages_and_as_two_kinds_of_file`<br>`ExecutiveOfficeTest::a_report_beside_the_meeting_is_one_of_ones_own` |
| text/voice support | `csoPages.test.mjs::the main assistant leads to the workspace with the same conversation`<br>`ExecutiveOfficeTest::the_meeting_answers_out_of_the_brief_and_is_nobody_elses`<br>`officePages.test.mjs::where the assistant is closed, not set up or without a voice the meeting says which, and still answers`<br>`voice.test.mjs::prose and figures are read aloud; a table is not` |
| authorized delivery status | `officePages.test.mjs::the list narrows, opens and tells what was sent and by which way it did not arrive`<br>`BriefsAreToldTest::somebody_is_told_at_their_own_hour_in_their_own_zone_and_once`<br>`CriticalEventsTest::a_stand_in_who_may_not_read_it_is_passed_over_at_once_and_whoever_named_them_hears_it` |

## S30.11 Both clients

| Case | Held by |
|---|---|
| one legal menu from V4 remains | `center.test.mjs::the main menu has one entry for the law and one for strategy, and every page of either stands behind it`<br>`legal_frame_test.dart::the one entry of the main menu leads to the first page its reader may open` |
| one strategic menu from V5 | `center.test.mjs::the main menu has one entry for the law and one for strategy, and every page of either stands behind it`<br>`strategy_frame_test.dart::is one entry of the app, and where somebody starts who has nothing else` |
| existing finance/sales/apps unaffected | `router.test.mjs::a reader reaches every route whose permissions they do hold`<br>`navigation_test.dart::is grouped under the same four headings the web uses, in order`<br>`releaseBefore.test.mjs::every entry of the menu is offered to the same readers`<br>`release_before_test.dart::every row of the menu is offered to the same readers and opens the same screen` |
| actual web and Flutter internal navigation | `center.test.mjs::every page has its name in both languages, and the server knows it at the same address`<br>`strategy_frame_test.dart::has the pages of the web, in its order, or says why one stays there`<br>`router.test.mjs::every address a notice can carry opens a page of this client` |
| scope preservation | `strategyFrame.test.mjs::another company is asked for anew, and a brand of the first does not come along`<br>`strategyFrame.test.mjs::an answer about the company that was left is dropped when it comes late`<br>`strategy_frame_test.dart::drops an answer that comes after another company was chosen`<br>`router.test.mjs::a record brings its company into view where the reader has it, and nothing else does` |
| drilldowns | `ExecutiveOfficeTest::every_way_out_of_a_tower_opens_the_company_it_is_about`<br>`links.test.mjs::whatever leads somewhere asks whether its reader may follow it`<br>`strategy_frame_test.dart::opens the record on the company it names` |
| loading/empty/error/unknown/blocked | `sharedParts.test.mjs::waiting, refused and empty are drawn by the one state block`<br>`parts.test.mjs::a region tells empty from narrowed, and says what is withheld and what is out of date`<br>`parts.test.mjs::a fact nobody knows is said to be unknown, and nought is nought`<br>`officePages.test.mjs::a page that could not be read offers to try again, and one that is not open says so`<br>`strategy_parts_test.dart::a fact that is not known says so and why, and never a nought` |
| AR/EN | `csoPages.test.mjs::in Arabic no figure drifts`<br>`boardPages.test.mjs::every page is whole in both languages, and no figure drifts in an Arabic sentence`<br>`officePages.test.mjs::every page stands in Arabic, without a key or an English sentence of its own` |
| RTL/LTR | `layout.test.mjs::no stylesheet is written for one direction only`<br>`strategy_office_test.dart::every page reads from right to left, narrow, with large text and in the dark` |
| accessibility | `contrast.test.mjs::ordinary and muted text are readable on every surface, in both themes`<br>`trendChart.test.mjs::no accessible table anywhere writes a bare word as a column heading`<br>`strategy_parts_test.dart::a picture is a sentence and a list for whoever cannot see it` |
| themes | `theme.test.mjs::a page that follows the device is drawn again when the device goes dark, and back`<br>`palette_parity_test.dart::no semantic tone is the same in both themes` |
| mobile parity | `strategy_frame_test.dart::has the pages of the web, in its order, or says why one stays there`<br>`strategy_frame_test.dart::awaits no page that is here, nor one that stays on the web` |
| keyboard focus | `uiModal.test.mjs::the keyboard goes into a dialog that opens, and back to the button when it closes`<br>`uiModal.test.mjs::Tab goes round inside, in both directions` |
| chart labels | `trendChart.test.mjs::a measured figure is grouped and carries its code, as the tooltip does`<br>`strategy_parts_test.dart::the numbers of a picture rise from left to right in Arabic as well` |
