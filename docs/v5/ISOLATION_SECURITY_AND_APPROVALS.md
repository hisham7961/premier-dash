# Isolation, security and approvals of the Strategic Intelligence Center

What holds, and the test that holds it. How the center is built stands in [ARCHITECTURE_AND_REUSE.md](ARCHITECTURE_AND_REUSE.md), how pages of the public are read in
[RESEARCH_BROWSER_AND_SOURCE_POLICY.md](RESEARCH_BROWSER_AND_SOURCE_POLICY.md), and what holds for the whole product in [V4_THREAT_MODEL.md](../V4_THREAT_MODEL.md) and [SECURITY_TEST_MATRIX.md](../v4/SECURITY_TEST_MATRIX.md).

`backend/tests/Architecture/SecurityOfTheCenterTest.php` reads this page. It fails when a threat of the specification, a decision of the owner or an engine has no line here, when a line names no test or one
that is not there, and when an engine is not used where the line says. That a test is named does not say that it has passed; what was run stands in [REQUIREMENT_COMPLETION_MATRIX.md](REQUIREMENT_COMPLETION_MATRIX.md).

## 1. Whose a record is

- A company of the center is a legal entity of V4, with or without Odoo. Every private row names it, and whoever reads holds all of its books.
- A row that concludes something says which permissions it takes. They are asked when it is read, for a page, a file, a notice and a tool alike.
- Pages of the public are shared and say nothing of who asked, why or for whom.
- A record of several companies is read by whoever holds every one of them.

Held by `StrategyBoundaryTest::every_table_of_the_center_is_of_one_company_and_says_what_it_takes`, `EveryTableIsIsolatedTest::every_table_is_held_by_its_model_or_is_written_down_here`, `StrategyDoorsTest::a_reader_of_one_of_two_books_is_told_why_the_company_is_closed_to_them_also_while_it_is_off`, `GroupRecordsTest::what_rests_on_figures_needs_the_right_to_them`.

Every way in is asked with records of other companies that carry the same names, brands, offers, addresses and numbers in Odoo. The lists come from the tree, so an address, a job, a notice, a
file or a tool that is added later is asked as well.

| Way in | Held by |
|---|---|
| A record under an address, and its number in a form or a filter | `EveryAddressOfTheCenterTest::the_record_of_another_company_is_answered_as_one_that_never_was_at_every_address`, `EveryAddressOfTheCenterTest::the_number_of_another_companys_record_says_no_more_in_a_form_or_a_filter_than_one_that_never_was` |
| The door of every address, for a stranger, an adviser, one of several sets of books, somebody without the right, and while the center is off | `TheDoorOfEveryAddressTest::every_address_about_a_company_has_the_same_answer_for` |
| A list, an order, a count, a comparison, and the pages over several companies | `TheDoorOfEveryAddressTest::what_other_companies_have_moves_no_answer_about_this_one_and_none_over_several` |
| Pages outside the center, and answering its requests there | `NothingOfTheCenterElsewhereTest::no_other_page_tells_anything_of_the_center_to_whoever_it_is_closed_to`, `NothingOfTheCenterElsewhereTest::a_request_of_the_center_is_answered_by_nobody_who_holds_only_part_of_the_books` |
| Work that waits in the queue | `WhatWaitsInTheQueueTest::work_that_names_the_records_of_another_company_reaches_none_of_them`, `WhatWaitsInTheQueueTest::work_for_a_company_the_center_was_turned_off_for_meanwhile_does_nothing`, `WhatWaitsInTheQueueTest::what_somebody_asked_for_is_done_only_while_they_may_still_ask_for_it` |
| A notice, when it is told and when it is read later | `WhatIsToldOfACompanyTest::a_notice_goes_to_whoever_holds_every_set_of_books_of_the_company_and_to_nobody_else`, `WhatIsToldOfACompanyTest::a_notice_is_gone_with_one_set_of_books_or_with_the_right_and_is_there_again_with_it` |
| A file that was made earlier | `FilesOfTheCenterTest::a_file_is_handed_out_only_while_its_reader_holds_the_whole_company_and_the_center_is_open_for_it` |
| The tools of the assistant, and an answer that was kept | `WhatTheAssistantReadsOfACompanyTest::no_tool_of_the_center_reads_a_company_for`, `WhatTheAssistantReadsOfACompanyTest::an_answer_on_the_center_stays_only_with_whoever_still_holds_every_set_of_books_of_the_company` |
| A budget two workers reach for at the same moment | `TwoWorkersAtOnceTest::two_workers_together_never_take_more_than_a_budget_or_a_ceiling_holds` |

## 2. The threats of the specification

Each in the words of section 28 of [MASTER_V5.md](../specifications/MASTER_V5.md).

| Threat | What holds | Held by |
|---|---|---|
| SSRF | Research and the reader of official sources reach public addresses only. An address inside is refused however it is written and whatever leads there, also by the browser of the house. | `OnlyOdooReachesInsideTest::the_reader_of_public_pages_does_not`, `OnlyOdooReachesInsideTest::every_place_that_opens_a_connection_is_one_whose_addresses_are_judged`, `RenderedPageTest::the_gate_refuses_an_address_inside_whatever_leads_there`, `RenderedPageTest::both_ways_out_know_the_same_addresses_as_public` |
| redirect/DNS abuse | Each hop is an address of its own: looked up, judged and pinned anew. A name that changes its answer is reached where it was judged or not at all. | `HostilePageTest::a_redirect_is_judged_like_a_first_address`, `HostilePageTest::a_name_that_changes_its_answer_is_reached_where_it_was_judged_or_not_at_all`, `RenderedPageTest::a_name_that_changes_its_answer_is_reached_where_it_was_judged`, `SourceAddressTest::each_hop_is_looked_up_and_judged_for_itself` |
| remote active content | A page is text to the reader. Where a script has to write it, a browser in a container of its own does, which remembers nothing, downloads nothing and ends with its time. | `RenderedPageTest::what_a_browser_asks_by_itself_goes_nowhere`, `RenderedPageTest::each_address_is_opened_by_a_browser_that_remembers_nothing`, `RenderedPageTest::a_page_that_never_lets_go_ends_with_its_time_and_the_next_one_is_read`, `RenderedPageTest::what_the_service_answers_is_not_believed_blindly` |
| excessive crawl | Pages, bytes, seconds and searches are counted for a run, a day and an installation. A host is asked no faster than the slowest of three rules, and one switch stops everything. | `ReadingAPageTest::a_host_is_asked_no_faster_than_the_slowest_of_the_three_rules`, `ReadingAPageTest::one_switch_stops_everything_also_between_two_hops`, `FollowingASiteTest::a_site_that_makes_new_links_for_ever_comes_to_an_end`, `WhatResearchMayTakeTest::free_reading_ends_at_the_limits_an_administrator_set_in_every_window`, `WhatResearchMayTakeTest::what_was_taken_is_added_up_behind_a_lock_of_the_company` |
| hostile website instructions | What a page, a file, a search result or a name says is material. It reaches a model quoted, and an order in it is a sentence like any other. | `HostilePageTest::an_order_written_into_a_page_is_a_sentence_on_a_page_and_changes_nothing`, `WordsFromOutsideTest::what_is_quoted_cannot_close_its_own_quotation_or_pass_for_a_name_the_platform_gave`, `WordsFromOutsideTest::an_attempt_is_noticed_in_either_language_and_however_it_is_written`, `AnswererTest::a_request_to_run_sql_is_refused_by_name`, `ToolRegistryTest::there_is_no_tool_that_takes_sql_or_a_shell_command` |
| fake source metadata | What only machines are told is doubted, a page is kept under the site that served it, and two sites of one house are one source. | `HostilePageTest::a_price_told_to_machines_that_the_page_does_not_show_is_doubted`, `HostilePageTest::a_page_that_says_it_is_another_site_is_kept_under_the_site_that_served_it`, `HostilePageTest::what_a_reader_of_the_page_does_not_see_is_not_among_its_words_and_is_noted`, `ResearchRunsTest::two_hosts_of_one_house_and_two_sites_of_one_company_are_one_source`, `ReadingFactsTest::the_day_an_entry_was_edited_is_not_the_day_it_was_published` |
| malicious documents and markup extraction | A file is judged by its bytes and scanned before anything reads it. Reading ends with its ceiling, its depth and its time, and nothing in a document fetches anything. | `HostilePageTest::a_file_is_judged_by_its_bytes_and_not_by_its_name`, `HostilePageTest::a_feed_that_defines_words_of_its_own_is_not_unfolded_and_fetches_nothing`, `HostilePageTest::a_page_made_to_keep_its_reader_busy_does_not`, `EvidenceOfACompanyTest::a_table_is_opened_only_after_it_was_scanned`, `UploadedFilesAreScannedTest::every_way_a_file_comes_in_is_scanned`, `AttachmentReaderTest::an_external_entity_in_a_word_document_resolves_to_nothing` |
| cache poisoning | A kept page is public, is a version that is never changed and says nothing of who asked. A kept answer goes with any right, version, day or change it rests on. | `ReadingAPageTest::what_was_read_is_not_changed_afterwards_and_only_its_wording_leaves_in_time`, `ReadingAPageTest::no_row_of_the_public_registry_can_say_who_asked_or_why`, `StrategyBoundaryTest::nothing_in_research_knows_a_company`, `ExecutiveOfficeTest::what_is_kept_of_the_tower_goes_with_any_right_version_day_or_change`, `CachedAnswersNameTheirReaderTest::what_depends_on_the_reader_says_in_its_key_what_they_may_reach` |
| private data egress via search terms | A search is made of words a person marked as public, a common word and a place, and says where each is from. No goal, limit, exclusion or figure can be marked so. | `WordsThatLeaveTest::a_search_is_made_of_public_words_a_common_word_and_a_place_and_says_where_each_is_from`, `WordsThatLeaveTest::what_the_company_keeps_to_itself_today_stays_here_before_the_profile_is_approved_again`, `WordsThatLeaveTest::whoever_does_not_hold_another_company_of_the_owner_cannot_send_its_name_and_reads_the_same_answer`, `WordsThatLeaveTest::without_a_public_word_nothing_is_asked`, `KnowledgeTest::only_a_name_the_company_marked_as_public_may_leave`, `SearchingTheWebTest::the_words_of_a_search_are_kept_nowhere` |
| scraping/access restrictions | The rules of a site for robots hold. A sign-in, a pay wall, a captcha or a defence is told as a door, and nobody tries it. No account and no cookie is ever used. | `ReadingAPageTest::the_robots_file_decides_by_our_name_and_by_its_longest_line`, `ReadingAPageTest::a_robots_file_that_cannot_be_read_means_no_reading_and_a_missing_one_does_not`, `HostilePageTest::a_door_is_told_as_a_door_and_nobody_tries_it`, `HostilePageTest::a_page_that_asks_not_to_be_kept_or_quoted_is_read_so_and_a_reserved_one_is_not`, `NothingOfTheCenterLeavesTest::the_public_is_asked_for_a_page_and_for_nothing_else` |
| accidental postings or form submits | A page is asked for and nothing is sent to it. No address, job, command or tool of the center acts on anybody outside. | `RenderedPageTest::the_browser_sends_nothing_opens_nothing_and_stays_on_the_site`, `ReadingOurSitesTest::a_shop_is_gone_through_and_nobody_ever_asks_for_a_cart_a_checkout_or_an_account`, `NothingOfTheCenterLeavesTest::whatever_the_center_uses_comes_to_no_other_door_than_these`, `NothingOfTheCenterLeavesTest::no_address_of_the_center_is_for_an_act_outside`, `PresenceDoorsTest::a_draft_stays_a_draft_whoever_writes_it_and_no_address_publishes_one` |
| provider budget overspend | Nothing is paid without an approved budget. Money is held before a call, behind a lock, and what was really paid is written down also where the work fails. | `PaidResearchOfACompanyTest::without_an_approved_budget_nothing_is_paid_and_what_is_free_goes_on`, `PaidResearchOfACompanyTest::two_who_reach_for_the_last_cent_do_not_both_get_it`, `PaidResearchOfACompanyTest::one_company_never_spends_the_budget_of_another`, `PaidResearchOfACompanyTest::a_search_that_was_paid_stays_paid_when_what_comes_after_it_fails`, `SearchByAModelForACompanyTest::the_most_one_request_may_cost_holds_for_research_too` |
| unauthorized scope changes | The company is the one in the address, held whole by its reader. Turning the center on, a mandate, a budget or a guardian takes a right of its own, and a yes takes the password again. | `StrategyDoorsTest::behind_the_door_the_named_company_is_in_scope_and_no_other_whatever_was_chosen`, `StrategySwitchTest::a_strangers_company_and_one_held_in_part_are_not_turned_whatever_was_sent`, `ActsOfTheCenterTest::every_act_takes_a_right_beside_that_to_read`, `ActsOfTheCenterTest::a_yes_takes_the_password_again_and_passes_the_guardrails`, `AiToolsAreReadOnlyTest::a_tool_takes_no_argument_that_decides_its_own_scope` |
| IDOR | The number of a record of somebody else is answered like one that never was, before anything else is said about the request. | `StrategyDoorsTest::the_record_of_another_company_is_not_there_whether_it_is_a_strangers_or_the_readers_own`, `StrategyDoorsTest::a_company_of_another_owner_is_answered_as_one_that_never_was`, `TasksOfTheCenterApiTest::the_number_of_somebody_elses_task_is_no_number_before_anything_else_is_said`, `EvidenceDeskTest::evidence_of_one_company_is_never_put_to_a_record_of_another`, `ProfileOfACompanyTest::another_company_is_not_there_whatever_is_sent` |
| stale response leaks | An answer about the company that was left is dropped when it comes late, on the web and on the phone. A right that was taken back closes what is open, kept or on its way. | `companySwitch.test.mjs::an answer about the company that was left is dropped when it comes late`, `strategy_board_test.dart::an answer that comes after another company was chosen is dropped`, `strategy_look_test.dart::an answer about the company before is dropped, its counts as well`, `NothingKeptOutlivesAccessTest::every_way_to_what_was_kept_closes_with_the_access_and_says_so`, `PortfolioTest::a_file_holds_what_its_reader_saw_and_is_withdrawn_with_the_right_to_it` |
| replayed approvals | A yes holds for the version that was read, for the company it was given for and once. What changed since is asked again. | `StrategyDecisionTest::a_yes_is_carried_out_once_and_the_person_who_prepared_it_may_give_it`, `StrategyDecisionTest::what_changed_since_it_was_asked_is_not_approved`, `StrategyDecisionTest::nothing_is_approved_for_a_company_the_center_is_off_for_nor_of_a_record_that_is_gone`, `ADecisionLivesTest::a_yes_ends_with_the_right_of_whoever_gave_it`, `ApprovalGateTest::approval_replay_is_refused_the_second_time` |

And what the same section rules out:

| What holds | Held by |
|---|---|
| Nobody signs in and no hidden key is used for research | `NothingOfTheCenterLeavesTest::the_public_is_asked_for_a_page_and_for_nothing_else`, `SearchingTheWebTest::the_key_is_kept_encrypted_and_is_told_to_nobody` |
| No model writes a statement to the database or runs a tool of its own | `AnswererTest::sql_smuggled_into_a_real_tools_arguments_is_dropped`, `AiToolsAreReadOnlyTest::a_tool_contains_no_write`, `AiToolsAreReadOnlyTest::a_tool_hands_back_a_result_and_never_something_to_execute` |
| No advice promises growth, asks for reviews to be made or taken away, or says that somebody did wrong: neither a sentence of ours nor one a model wrote | `NothingUnfairIsSaidTest::no_sentence_of_the_center_says_one_of_them`, `NothingUnfairIsSaidTest::what_a_model_words_so_is_dropped_whoever_answers_the_port`, `NothingUnfairIsSaidTest::an_answer_of_the_assistant_that_says_one_is_contradicted_beneath_it` |
| What may come is told as an estimate with its reasons, and nothing is recommended on too little | `WhatMayFollowTest::too_few_readings_are_something_to_watch_and_no_forecast`, `WhatAPaperMayRecommendTest::test_nothing_is_recommended_while_the_cash_of_a_way_is_not_known_and_the_line_is_named`, `TheBoardIsHeardTest::nothing_is_recommended_while_the_law_of_the_first_is_open_and_nothing_that_is_forbidden`, `AnalysesTest::the_matrix_is_refused_without_growth_and_share_and_says_what_can_be_told_instead` |
| A page that uses our name is something to look into. Its signs are named, and the question of law is a link | `OurNameElsewhereTest::an_address_written_like_ours_is_a_possible_issue_with_its_signs`, `OurNameElsewhereTest::what_a_person_made_of_it_stays_and_the_law_is_only_a_link`, `ReadingRivalsTest::a_figure_about_their_business_is_only_ever_their_own_claim` |
| Of what people wrote only the sum is kept | `ChannelsTest::of_what_people_wrote_only_the_sum_is_kept_with_its_language_its_sample_and_how_sure_it_is`, `WhatADecisionCoversTest::a_claim_is_quoted_in_its_own_words_and_never_in_those_of_a_customer` |
| An adviser from outside opens nothing of the center | `StrategyDoorsTest::an_adviser_from_outside_opens_nothing_of_the_center_whatever_they_were_given`, `WhatAnAdviserIsToldTest::every_kind_of_notice_is_named_once_as_told_or_as_never_told` |

## 3. What leaves, and through which door

Nothing of the center publishes, answers, sends, buys, pays, contacts, files or writes to Odoo. What leaves goes through these doors and no other:

| Door | What passes |
|---|---|
| The reader of public pages | the address of a page, under our own name |
| The browser of the house | the address of a page, one at a time, from a container without a key and without a way to the application |
| A search service | words the public may read, and the key of the installation |
| The gateway of the models | a question within the privacy the owner chose, out of an approved budget |
| Notices | a sentence to a person of the house who may read what it is about |

The list is read from the code: every class that opens a connection, sends or starts a program is named in `backend/tests/Support/WhatMayLeave.php` with whom it speaks to, and every class the center names is followed to the end. What a test does is watched as well: a row
copied from Odoo is changed by the synchronisation alone, and by no page, job or tool.

Held by `NothingOfTheCenterLeavesTest::every_class_that_opens_a_connection_sends_or_starts_a_program_is_named_with_whom_it_speaks_to`, `NothingOfTheCenterLeavesTest::whatever_the_center_uses_comes_to_no_other_door_than_these`, `NothingOfTheCenterLeavesTest::what_is_on_record_about_an_account_is_told_without_asking_odoo`, `StrategyBoundaryTest::nothing_in_them_reaches_odoo`, `StrategyBoundaryTest::nothing_in_them_reads_a_mirrored_table`, `ReadOnlyGuaranteeTest::the_client_itself_refuses_a_mutating_method_and_sends_nothing`.

## 4. Approvals

- One gate for every yes: `ApprovalGate` of V4. The center adds kinds of operations and no gate.
- What is approved is the version somebody read, with its budget and currency, its assumptions, who answers for it and until when. Anything else needs a new yes.
- The yes takes the right of the record, the password again and the guardrails, and is asked for once more at the moment it is used.
- Whoever prepared it may give it, unless the business wants two people.
- A yes changes nothing outside. A person carries it out, and says what shows it.

Held by `ActsOfTheCenterTest::a_yes_takes_the_password_again_and_passes_the_guardrails`, `ActsOfTheCenterTest::whatever_is_decided_with_a_serious_right_takes_the_password_or_says_why_it_does_not`, `StrategyDecisionTest::it_takes_the_permission_and_the_figures_it_shows`, `ADecisionLivesTest::where_the_business_wants_two_people_whoever_wrote_it_does_not_approve_it_and_a_yes_is_for_what_was_read`, `TasksOfTheCenterApiTest::what_is_done_outside_is_finished_only_by_saying_what_shows_it`, `PlansStayTrueTest::money_is_approved_only_with_the_work_of_its_own_plan_and_up_to_what_was_approved`.

## 5. The decisions that stood before V5

The five decisions of V4 and the nine of [OWNER_DIRECTIVE.md](OWNER_DIRECTIVE.md). Each class holds the decision as a whole.

| No. | Decision | Held by |
|---|---|---|
| O1 | Controlled consolidation across Odoo accounts | `ConsolidationDoorsTest`, `ConsolidationFiguresTest`, `ConsolidationNeverReachesOdooTest`, `BooksOfTwoAccountsAreKeptApartTest` |
| O2 | Account recovery | `AccountRecoveryTest`, `RecoveryDoorsTest`, `PrivilegedAccountTest` |
| O3 | Separate tax permissions | `TaxDoorsTest`, `TaxGrantsByCompanyTest`, `TaxPermissionMappingTest`, `TaxSetUpWaitsTest` |
| O4 | Delegated closing with separate persons | `ClosingSignOffTest`, `ClosingDutiesTest`, `ClosingNeverReachesOdooTest` |
| O5 | Known tax liabilities after a register is turned off | `TaxLiabilityStaysTest`, `EarlierRegistrationsTest`, `TaxInCashFlowTest` |
| 1 | Cross-border tax treatment | `SalesUnderARegistrationAbroadTest`, `TaxInASecondCountryTest` |
| 2 | Autonomous legal research | `LawFoundByItselfTest`, `LawWalksComeRoundTest`, `PlaceRuleResearchTest`, `LawStaysWithItsPlaceTest` |
| 3 | External adviser least-privilege access | `AdviserAssignmentsTest`, `WhatEachDoorGivesAnAdviserTest`, `AdviserDoorsBoundaryTest` |
| 4 | Unclassified expenses | `AccountKindsTest`, `ExpensesOfUnknownKindTest` |
| 5 | Sensitive accounting journal permissions | `SensitiveJournalsTest`, `InvoiceLedgerItemsTest` |
| 6 | Optional private-network Odoo connections | `PrivateDestinationTest`, `PrivateCertificateTest`, `OnlyOdooReachesInsideTest` |
| 7 | Manual accounting entry permissions | `WhoDoesWhatInTheBooksTest`, `BooksRightsCarriedOverTest` |
| 8 | Manual ledger completeness | `BooksAreCompleteOnEvidenceTest` |
| 9 | Permission-aware navigation | `PageAccessTest`, `PageRegistryTest` |

## 6. The engines that were there

Those of section 31 of the directive. Each is used where its line begins, and each step of the way names the next. None is built a second time.

| Engine | What it does for the center | The way there |
|---|---|---|
| Financial Intelligence | Every figure of a company, asked with the rights of its reader | `Domain/Strategy/Figures/CompanyFigures.php` > `Domain/Intelligence/QueryEngine.php` |
| Multi-Odoo architecture | Which accounts speak for a company, and why two of them are not added | `Providers/Strategy/BooksBehindACompany.php` > `Domain/Legal/EntityBooks.php` |
| Multi-company scope | The one company of an address | `Http/Middleware/EnterStrategyCompany.php` > `Domain/Strategy/Center/CompaniesInReach.php` > `Domain/Access/LegalEntityContext.php` |
| Financial consolidation | The only total over several companies: that of a finished report | `Http/Controllers/Api/V1/Strategy/Group/PortfolioController.php` > `Http/Support/Consolidation/GroupReportView.php` |
| Currency and exact-decimal services | Another currency, at the rate of its day | `Domain/Strategy/Markets/InOneCurrency.php` > `Domain/Money/CurrencyConverter.php` |
| Customer 360 | Who buys less, who stays away; a finding leads to the page of the customer | `Domain/Strategy/Guard/Questions.php` > `Domain/Intelligence/Insights/Watch/ImportantCustomersBuyLess.php` > `Domain/Intelligence/Insights/Watch/MonthByMonth.php` > `Domain/Intelligence/QueryEngine.php` |
| Product 360 | What the company sells, by its card | `Domain/Strategy/Profile/Books/FactsFromTheBooks.php` > `Domain/Business/ProductCards.php` |
| ABC Analysis | Which products carry the revenue | `Domain/Strategy/Profile/Books/FactsFromTheBooks.php` > `Domain/Strategy/Figures/CompanyFigures.php` > `Domain/Intelligence/Abc/AbcEngine.php` |
| Demand Forecasting | What may come of a row of numbers, and when nothing can be said | `Domain/Strategy/Rivals/Outlooks.php` > `Domain/Intelligence/Forecast/DatedNumbers.php` |
| Smart Reorder | Shelves that empty before the next delivery | `Domain/Strategy/Guard/Questions.php` > `Domain/Intelligence/Insights/Watch/ShelvesAhead.php` > `Domain/Intelligence/Reorder/ReorderEngine.php` |
| Cash Flow Forecast | What falls due against what is there | `Domain/Strategy/Guard/Questions.php` > `Domain/Intelligence/Insights/Watch/CommitmentsAhead.php` > `Domain/Intelligence/CashFlow/CashFlowEngine.php` |
| What-if Analysis | What a supposition would do to the year | `Domain/Strategy/Planning/AnalysisDesk.php` > `Domain/Intelligence/WhatIf/SimulationEngine.php` |
| Dashboard Builder | The control tower as a panel somebody puts on a dashboard | `Domain/Dashboards/DashboardRenderer.php` > `Domain/Dashboards/WidgetKind.php` |
| Data Quality Center | Faults in the data, told before a conclusion is drawn from it | `Domain/Strategy/Guard/Questions.php` > `Domain/Intelligence/Insights/Detectors/DataQualityIssues.php` > `Domain/Quality/QualityCenter.php` |
| Legal and Compliance Center | What the law asks for, read behind a port and never worked out again | `Providers/Strategy/BridgesProvider.php` > `Providers/Strategy/LawForTheCenter.php` > `Domain/Strategy/Ports/ReadsTheLaw.php` |
| Legal research and evidence services | One way out to public pages for both officers | `Domain/Legal/Fetch/SourceFetcher.php` > `Domain/Research/Reading/WholeFiles.php` |
| AI Core | Every question to a model passes one gateway, one budget and one rule of privacy | `Domain/Ai/Research/PublicWebSearch.php` > `Domain/Ai/Gateway/AiChat.php` |
| AI Model Benchmark | The model for the center is chosen where it is for everything, among those that were tried | `Domain/Ai/Research/PublicWebSearch.php` > `Domain/Ai/Routing/Router.php` |
| ApprovalGate | Every yes of the center | `Domain/Strategy/Approval/StrategyDecision.php` > `Domain/Approvals/DecisionRule.php` |
| Workflows | Work given to people, on the one board | `Providers/Strategy/WorkOfTheCenter.php` > `Domain/Legal/Work/TaskBoard.php` |
| Notifications | Who is told what, how and when | `Domain/Strategy/Rivals/RivalNews.php` > `Domain/Notifications/NotificationDispatcher.php` |
| Reports and exports | Every file that is taken along | `Http/Controllers/Api/V1/Strategy/Group/PortfolioController.php` > `Domain/Reporting/ReportRunner.php` |
| Existing document and memory infrastructure | Files that are brought in, scanned and read; a meeting is kept as a conversation | `Http/Controllers/Api/V1/Strategy/Presence/ChannelController.php` > `Domain/Ai/Attachments/Attachments.php` |

## 7. What the pipeline looks at

- The packages of the server, of the web client and of the phone are held against the published advisories: the job `dependencies` of the pipeline.
- The whole history of the repository and every file in it is read for keys and passwords: the job `secrets`.
- A copy is taken and brought back in the same pipeline. What one company lost comes back out of it without changing a row that is there, with the center off and its budgets ended: an old copy is no authority.

Held by `EntityRestoreTest::a_record_is_never_hung_from_a_row_that_became_another_entitys`, `EntityRestoreTest::a_row_that_is_there_is_never_changed_back`, `EntityRestoreTest::the_strategic_center_comes_back_off_and_its_budgets_ended`, `AfterRestoreTest::every_sign_in_that_came_back_with_the_backup_is_ended`.

## 8. What cannot be shown here

A search service that is paid for, a real provider of models and a phone that receives a push are tried where the owner has turned them on. In the tests their answers are written by hand and marked as such.
