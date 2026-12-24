# Requirement completion matrix of V5

Written by `python3 tools/v5/matrix.py` from `tools/v5/requirements.txt` and `tools/v5/delivered.json`. Never edit it by hand.
S is `docs/specifications/MASTER_V5.md` by section, D its twelve decisions, A its Arabic appendix, N the nine decisions and P, X the rest of
`docs/v5/OWNER_DIRECTIVE.md`, O the five decisions of V4. V4 has a matrix of its own (`docs/v4/REQUIREMENT_COMPLETION_MATRIX.md`).

| State | Rows |
|---|---:|
| planned | 362 |
| partial | 9 |
| implemented | 10 |
| tested | 96 |
| verified | 0 |
| externally blocked | 0 |
| **all** | **477** |

## Before V5: the review and the readiness gate

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| P5.1 | One focused discovery round by eight specialists over what V4 did not review and what V5 stands on; every finding reproduced before it is accepted | implemented | docs/pre-v5-review/REVIEW_AND_REMEDIATION.md sections 1 and 2: eight specialists, one round, 73 findings with a probe each; two readers who had found none of them confirmed 65, narrowed 7 and refuted 1 |  |
| P5.2 | Confirmed defects are corrected and each has a regression test; settled findings are not opened again without new evidence | tested | docs/pre-v5-review/REVIEW_AND_REMEDIATION.md names every finding with what holds since and its test. Among the corrections: app/Domain/Access/Escalation.php, app/Domain/Access/TrailReaders.php, app/Domain/Approvals/ApprovalGate.php, app/Http/Controllers/Api/V1/Admin/CompanyAdminController.php, app/Domain/Ai/Privacy/Identities.php, app/Domain/Intelligence/Insights/Insight.php, app/Domain/Quality/Finding.php, app/Domain/Ai/Chat/Conversations.php, app/Domain/Support/PublicAddress.php, app/Domain/Support/PublicRequest.php, app/Domain/Support/HostNames.php, app/Domain/Support/CappedBody.php, app/Domain/Access/ComparedWithOdoo.php, app/Domain/Reconciliation/DiscrepancyReport.php, app/Http/Controllers/Api/V1/Admin/ReconciliationController.php, app/Domain/Quality/Checks/OdooReconciliationDiscrepancies.php, backend/resources/js/composables/useResource.js, backend/resources/js/composables/useCompanyResource.js, backend/resources/js/api/client.js, backend/resources/js/stores/auth.js, backend/resources/js/pages/SalesPage.vue, backend/resources/js/pages/AbcPage.vue, backend/resources/js/pages/OutlookPage.vue, backend/app/Http/Support/NoticeRows.php, backend/app/Domain/Budgeting/BudgetProgress.php, backend/app/Domain/Analytics/Kpi/TargetMetrics.php, backend/app/Domain/Intelligence/WhatIf/SimulationEngine.php, backend/app/Domain/Intelligence/CashFlow/RecurringCostReader.php, backend/app/Domain/Analytics/Support/AnswerUnits.php, backend/app/Domain/Intelligence/Reorder/ReorderEngine.php, backend/app/Domain/Analytics/Kpi/InventoryMetrics.php, backend/app/Models/InventoryLot.php, backend/app/Domain/Legal/Packs/PackComparison.php, backend/app/Domain/Legal/Derived/ThresholdCrossing.php, app/Domain/Support/HeldRow.php, app/Domain/Support/WorkTurns.php, app/Domain/Legal/Filings/FilingHeld.php, app/Domain/Legal/Filings/FilingRegister.php, backend/app/Domain/Quality/Checks/IncompleteLines.php: documents whose lines do not add up are counted in the database and the ten largest gaps of a company are named; backend/app/Domain/Business/AccountsThatCarryTax.php<br>Tests: `they_do_not_open_it_to_a_colleague_and_an_unknown_number_is_answered_in_the_same_words`, `a_company_the_administrator_cannot_see_is_kept_counted_and_not_named`, `a_company_nobody_gave_them_is_not_listed_changed_classified_or_taken_out`, `a_file_of_several_is_told_to_whoever_holds_all_of_them_and_to_the_owner`, `another_companys_goal_answers_like_a_goal_nobody_has`, `no_finding_of_any_detector_hands_a_name_to_a_model`, `every_detector_that_speaks_of_somebody_was_heard_here`, `whoever_a_finding_is_about_is_cited_once_by_the_number_the_other_tools_know_it_by`, `a_company_that_left_as_a_reference_leaves_as_one_when_the_answer_is_replayed`, `a_turn_keeps_whom_its_words_name_and_nobody_else_and_no_client_is_given_the_list`, `the_request_goes_to_the_address_that_was_judged_and_the_name_is_looked_up_once`, `each_hop_is_looked_up_and_judged_for_itself`, `a_name_that_leads_inside_is_refused_however_the_address_is_written`, `a_page_that_declares_no_length_is_not_read_past_the_ceiling`, `an_endless_page_is_cut_off_at_the_ceiling_while_it_arrives`, `every_figure_compared_with_odoo_says_what_it_costs`, `the_comparison_says_that_a_figure_differs_and_its_amounts_only_to_whoever_may_open_them`, `the_report_of_that_comparison_and_its_finding_keep_the_same_amounts`, `leaves nothing of the first company under the name of the second`, `asks for the second company what it asked for the first`, `an answer about the company that was left is dropped when it comes late`, `the page that was asked for opens as soon as the server answers`, `closing a form that holds something asks first, and goes only when told to`, `a page of which a section is closed opens, names the section, and does not ask for it`, `what leads out of the legal center asks whether its reader may follow it`, `a closed section stands in its place by its name and is not asked for`, `another company chosen with an answer on its way does not show that answer`, `no page leaves anything of the first company under the name of the second`, `the_year_of_a_budget_is_the_same_whichever_month_is_looked_at`, `the_year_of_one_budget_takes_in_no_other_companys_and_no_other_years`, `what_is_left_of_a_budget_is_no_surer_than_what_was_spent`, `the_report_prints_an_estimated_variance_with_what_it_rests_on`, `an_alert_on_an_estimate_says_that_it_is_one`, `demand_sold_by_the_dozen_is_set_against_a_shelf_counted_in_pieces`, `what_the_order_costs_is_reckoned_in_the_unit_that_was_bought`, `a_product_that_is_sold_out_is_low_on_stock`, `an_expiring_lot_counts_only_what_is_still_on_the_shelf`, `a_purchase_moved_to_another_month_moves_with_its_lines`, `a_case_that_now_expects_the_opposite_is_not_called_the_same`, `a_condition_written_in_another_order_is_listed_with_the_words_of_both`, `the_cost_of_two_markets_is_not_the_cost_of_the_only_one_that_was_stated`, `a_month_that_still_runs_where_the_entity_is_cannot_be_signed`, `the_year_that_ends_on_a_leap_day_begins_on_the_first_of_march`, `a_return_handed_in_while_the_schedule_looks_at_it_stays_handed_in`, `answers_saved_while_it_is_handed_in_do_not_rewrite_the_return_that_was_filed`, `two_people_who_fill_in_different_fields_lose_nothing`, `a_period_is_not_left_signed_on_a_review_that_was_taken_back`, `work_that_was_finished_is_not_cancelled_by_somebody_who_still_saw_it_open`, `every_document_without_lines_is_counted_and_the_ten_with_the_largest_gap_are_named`, `an_account_nobody_has_looked_at_opens_only_to_whoever_holds_every_kind`, `a_deleted_tax_takes_the_mark_back_and_one_the_mirror_still_keeps_does_not` |  |
| P15.1 | P1 kept: CommercialBasis, invoice lines apart from journal lines, right repetitions, refunds and returns, down payments out of quantities, units of measure, honest unavailable and estimated states | tested | One sale worked out by hand, 44 invoiced and 4 credited, is followed to every reader: backend/tests/Feature/Intelligence/OneInvoiceEverywhereTest.php with backend/tests/Support/InventedShop.php. The rule itself: backend/app/Domain/Analytics/Support/CommercialBasis.php. No test of V4 was changed.<br>Tests: `every_reader_says_the_same_quantity_of_the_same_invoices`, `the_document_shows_the_four_lines_a_customer_was_sent_and_the_books_hold_all_of_them`, `what_was_credited_and_what_was_sent_back_are_two_figures`, `a_line_that_is_still_to_be_read_again_makes_the_quantity_an_estimate_everywhere`, `the_cost_of_goods_sold_entry_is_not_a_second_sale_of_the_same_goods`, `a_down_payment_leaves_the_quantity_and_stays_in_the_revenue`, `what_odoo_calls_a_down_payment_is_no_unit_and_no_line_of_goods`, `the_two_returns_figures_do_not_claim_to_be_the_same_thing`, `a_history_of_pieces_and_then_dozens_is_one_history` |  |
| P15.2 | Customer 360, Product 360, sales and financial reports, forecasts, smart reorder and AI tools get right quantities; nothing is divided by a factor | tested | The same invoices read by the customer's and the product's page, the reports, the forecast, smart reorder, the files and the tools of the assistant: backend/tests/Feature/Intelligence/OneInvoiceEverywhereTest.php. Quantities sold or bought in another unit: backend/tests/Feature/Intelligence/OneUnitPerProductTest.php.<br>Tests: `every_reader_says_the_same_quantity_of_the_same_invoices`, `every_reader_says_the_same_amount_and_the_books_agree`, `the_readers_of_the_order_count_the_same_goods`, `demand_sold_by_the_dozen_is_set_against_a_shelf_counted_in_pieces`, `what_the_order_costs_is_reckoned_in_the_unit_that_was_bought`, `what_sold_by_the_dozen_is_ranked_beside_what_sold_by_the_piece` |  |
| P15.3 | The procedure for reading old invoice lines again is checked and its instructions for production are exact; nothing is run on production | tested | docs/UPGRADE.md (The invoice lines that have to be read again) and docs/v4/DEPLOYMENT_AND_ROLLBACK.md section 6 were walked through on a database of its own, with invented lines as an earlier release copied them, forward and back; backend/app/Console/Commands/MirrorRepairCommand.php names only what still waits for a decision. Nothing was run on production.<br>Tests: `the_way_from_an_unknown_kind_to_the_units_that_were_sold`, `allowing_eight_does_not_allow_what_went_missing_since`, `a_document_that_would_lose_money_is_said`, `once_it_is_read_again_every_reader_is_sure_again_and_nothing_is_gone`, `a_removal_that_was_allowed_since_is_not_named_as_waiting`, `every_artisan_command_a_runbook_names_is_one_the_application_registers` | The repair of the owner's own mirror waits for the owner. |
| P16.1 | P2 kept: JSON-2, JSON-RPC, XML-RPC, discovery and manual choice of version and protocol, credentials per account, optional database, host approval, guided setup, fields, capabilities, 303 answers, preflight, several accounts | tested | Each bullet of section 16 is held by a test of V4 that was run unchanged on this tree: backend/tests/Feature/Odoo/ProtocolAdapterTest.php, backend/tests/Feature/Odoo/ServerIdentityTest.php, backend/tests/Feature/Odoo/ProtocolSelectionTest.php, backend/tests/Feature/Odoo/AccountSetupJourneyTest.php, backend/tests/Feature/Odoo/MultiAccountAdministrationTest.php, backend/tests/Feature/Odoo/AuthorizedHostTest.php, backend/tests/Feature/Odoo/HostApprovalTest.php, backend/tests/Feature/Odoo/CapabilityLadderTest.php, backend/tests/Feature/Odoo/SecondAccountSynchronisationTest.php, backend/tests/Feature/Odoo/Odoo19SyncCompatibilityTest.php. All answers of Odoo in them are invented.<br>Tests: `each_account_was_found_to_speak_the_protocol_its_own_server_has`, `json_rpc_authenticates_once_and_carries_the_uid`, `xml_rpc_posts_xml_to_the_object_endpoint_and_authenticates_on_common`, `detection_asks_the_server_and_moves_an_automatic_account`, `detection_tells_a_manual_account_and_does_not_move_it`, `a_key_installed_on_one_account_is_not_installed_on_the_other`, `an_empty_database_name_sends_no_database_header`, `one_accounts_approval_is_not_anothers`, `an_account_set_up_on_the_page_reaches_its_first_synchronisation`, `a_sync_discovers_the_field_map_first_and_requests_only_what_odoo_has`, `a_server_that_answers_everything_verifies_every_required_rung`, `a_database_selector_means_name_a_database_and_leave_the_key_alone`, `a_cycle_for_an_account_that_is_not_set_up_queues_no_dataset_at_all`, `the_working_account_is_untouched_by_the_broken_one` |  |
| P16.2 | V5 reads from accounts of different supported Odoo releases at the same time | tested | Three accounts, 19.0 over JSON-2, 17.0 over JSON-RPC and 15.0 over XML-RPC, with the same record numbers in each, are read and shown side by side: backend/tests/Feature/Odoo/ThreeReleasesAtOnceTest.php with backend/tests/Support/InventedOdoo.php. The decimals an account gives for a currency are printed at once: backend/app/Domain/Sync/PostSyncPasses.php. Invented answers only.<br>Tests: `the_same_numbers_in_three_accounts_are_three_records_each_under_its_own_names`, `each_account_says_its_own_quantity_and_amount_and_how_sure_it_is`, `over_several_accounts_only_what_goes_together_is_added`, `an_account_that_answers_with_303_stops_alone_and_keeps_what_it_had`, `a_release_is_asked_only_for_what_it_has_and_its_first_reading_ends`, `the_decimals_an_account_just_gave_are_the_ones_printed_from_then_on` |  |
| P16.3 | No release and no second account is called tested live on the ground of invented data; exact instructions for setting up and diagnosing accounts | tested | docs/ODOO_INTEGRATION.md section 11 says what each refusal means, what puts it right, and what was proved on what; docs/v4/DEPLOYMENT_AND_ROLLBACK.md 5.2 and 5.3. Names of buttons, refusals, commands and options are held to the application by backend/tests/Architecture/AccountInstructionsTest.php.<br>Tests: `every_refusal_the_instructions_explain_is_one_the_platform_says`, `a_303_a_missing_database_a_refused_host_a_wrong_key_and_a_missing_right_are_all_explained`, `every_button_and_every_step_the_instructions_name_is_on_the_page`, `every_command_of_the_integration_document_and_each_option_of_it_exists`, `no_release_but_the_one_that_was_read_is_called_tried_on_a_server` | A successful synchronisation of a second account of the owner's is not shown by any evidence here. |
| P17.1 | Legal control tower and morning summary measured before and after, faster without a staler or wrong figure | tested | app/Domain/Legal/Tower/KeptParts.php, app/Domain/Legal/Tower/RestsOn.php, app/Domain/Legal/Tower/BooksMoved.php, app/Providers/Legal/BooksMovedSince.php, app/Domain/Legal/ControlTower.php, app/Domain/Legal/Tower/DutiesInScope.php, app/Domain/Analytics/Support/Metric.php; docs/pre-v5-review/PERFORMANCE_RESULTS.md has both releases on the same records<br>Tests: `what_is_kept_is_told_again_as_it_was_and_says_since_when`, `whatever_is_written_about_a_company_and_by_whoever_moves_that_company_and_no_other`, `the_law_a_rate_and_a_setting_move_every_company`, `every_table_the_two_parts_read_is_named_in_what_they_rest_on`, `the_morning_works_out_no_year_of_books_and_no_state_of_affairs`, `the amounts say when a year of books was last read for them` | Measured: control tower 9.6 to 3.0 s (budget 2), morning summary 8.8 to 1.7 s (inside 2). What is left of the tower are many small readings for each of 28 companies. |
| P17.2 | Calendar and the list of what waits for a decision, the same | tested | app/Domain/Legal/Calendar/CalendarView.php, app/Domain/Legal/Calendar/LegalCalendar.php, app/Domain/Legal/Calendar/Dates/ModuleDates.php, app/Domain/Legal/Modules/Due/DueItems.php, app/Domain/Legal/Work/Inbox.php, app/Domain/Approvals/ApprovalGate.php; docs/pre-v5-review/PERFORMANCE_RESULTS.md has both releases on the same records<br>Tests: `the_days_read_for_a_calendar_are_the_days_of_the_due_list_with_the_same_words_and_owner`, `a_register_that_grows_is_counted_whole_and_asks_the_database_nothing_more`, `fifty_decisions_more_that_wait_are_counted_and_ask_the_database_nothing_more` | Measured: calendar 4.6 to 1.8 s (budget 1), what waits 3.6 to 1.2 s (budget 1). What is left is spread over fourteen kinds of record. |
| P17.3 | Products to see to first, the same | tested | backend/app/Domain/Intelligence/Abc/KeptRanking.php, backend/app/Providers/Legal/DemandOfProducts.php, backend/app/Domain/Analytics/Kpi/InventoryMetrics.php (low stock); docs/pre-v5-review/PERFORMANCE_RESULTS.md has both releases on the same records; the rule of each width is taken once<br>Tests: `the_order_by_what_sells_is_kept_until_a_record_changed`, `what_sells_is_not_told_from_what_was_kept_for_another`, `the_nearest_rule_wins_and_one_that_says_nothing_about_low_stock_leaves_it_to_the_next` | Measured: 5.1 to 2.7 s (budget 1.5) with the order kept. The page of what to order again answers in 0.9 s, inside its time. |
| P17.4 | Large packages of evidence and registers as files, the same | tested | app/Domain/Reporting/MadeLater.php, app/Providers/Legal/ComplianceReportFiles.php, app/Providers/Legal/EvidencePackages.php, app/Jobs/RunReportExport.php, app/Http/Controllers/Api/V1/Legal/ComplianceReportController.php, resources/js/composables/useWaitedFile.js, resources/js/components/WaitedFile.vue, mobile/lib/ui/screens/legal/compliance_reports.dart<br>Tests: `a_long_file_is_waited_for_and_says_how_it_stands_until_it_is_there`, `a_file_that_waited_holds_what_the_same_file_holds_where_nobody_waits`, `a_large_package_of_evidence_waits_in_the_same_way`, `a_permission_taken_away_while_the_file_waits_stops_it_and_says_so`, `a_file_that_waited_is_thrown_away_after_its_time`, `a file that takes long is watched where it was asked for, saved when it is there, and says why where it stops`, `that takes long says how it stands, and why where it stops` | A worker still needs its time for a package of 40,000 rows, most of it for printing; nobody waits for it. |
| P17.5 | Cash flow, the same | tested | backend/app/Domain/Intelligence/CashFlow/CashFlowEngine.php: one door to the statement, kept while nothing behind it changed; backend/app/Domain/Support/KeptAnswer.php, backend/app/Domain/Legal/Tower/RestsOn.php, backend/app/Providers/Legal/WhatCashRestsOn.php; backend/resources/js/pages/CashFlowPage.vue, mobile/lib/ui/screens/cash_flow_screen.dart say since when<br>Tests: `the_statement_is_told_again_to_the_letter_and_says_since_when`, `what_comes_out_of_what_is_kept_is_what_is_worked_out`, `what_somebody_only_tries_is_told_to_nobody_else`, `whatever_changes_behind_the_statement_has_it_worked_out_again`, `what_one_account_reads_leaves_the_statement_of_another_alone`, `two_readers_never_share_an_answer_and_a_right_taken_away_is_not_outlived_by_it`, `every_table_an_answer_reads_is_named_in_what_it_rests_on`, `nobody_keeps_an_answer_without_saying_for_whom` | The first reader after a change still waits for one reading of all open items: over the budget with nothing kept. |
| P17.6 | Sales of a year added up, and the customers list, the same | tested | backend/app/Domain/Analytics/Kpi/ProductMetrics.php, CustomerMetrics.php, CustomerDirectory.php, backend/database/migrations/2027_05_13_090000_convert_money_without_calling_a_function_for_each_amount.php; docs/pre-v5-review/PERFORMANCE_RESULTS.md has both releases on the same records<br>Tests: `the_products_of_the_sales_page_are_added_up_in_the_database`, `a_product_of_the_sales_page_is_worth_what_the_statistics_say`, `a_brand_of_the_sales_page_takes_the_rate_of_the_business_day_too` | Measured: sales of a year for the first reader after a change 24.2 to 8.1 s, 14 ms for the others; customers 2.5 to 1.5 s and by balance 3.7 to 2.5 s (budget 0.5). Sums kept for each day would be a redesign. |
| P17.7 | What needs attention and the Data Quality Center, the same | tested | backend/app/Domain/Quality/KeptFindings.php, KeptForItsAccount.php, backend/app/Jobs/WorkOutQualityFindings.php, backend/resources/js/pages/admin/DataQualityPage.vue, mobile/lib/ui/screens/data_quality_screen.dart, POST /api/v1/admin/data-quality/again; The same as P17.5 (insights 539 to 433 statements) and backend/app/Domain/Quality/Checks/IncompleteLines.php; docs/pre-v5-review/PERFORMANCE_RESULTS.md has both releases on the same records<br>Tests: `a_reader_of_one_company_is_never_given_what_was_kept_for_two`, `with_nothing_kept_yet_the_first_reader_is_given_what_the_checks_find`, `where_no_turn_came_the_reader_waits_for_the_checks_themselves`, `whoever_may_see_the_page_may_have_them_worked_out_again_one_turn_at_a_time`, `a_check_that_could_not_run_is_unknown_and_is_tried_again`, `every_document_without_lines_is_counted_and_the_ten_with_the_largest_gap_are_named` | Measured for the first reader after a change: what needs attention 37 to 20 s (budget 1), Data Quality Center 17.5 to 5.6 s (budget 2); 18 and 29 ms for the others. The rest is the cash flow, the supplier prices and the legal and tax checks. |
| P17.8 | Measured on the same data as before, never on a smaller set; caches carry company, connection, rights and version | tested | backend/app/Domain/Analytics/KpiCacheVersion.php, backend/app/Domain/Support/AccountVersion.php, backend/app/Domain/Sync/MirrorWrite.php, backend/app/Providers/Intelligence/FiguresRestOn.php, tools/bench/all.sh (512 MB); backend/app/Domain/Business/LedgerDisclosure.php (countedByKind, openOf, withheldOf, first), AccountsThatCarryTax.php, backend/database/migrations/2027_05_14_090000_an_account_says_whether_it_carries_a_tax.php, backend/app/Domain/Sync/SyncRunner.php, PostSyncPasses.php. Ledger lines 4,061 to 414 ms, invoice drilldown 797 to 47 ms, on the same data; docs/pre-v5-review/PERFORMANCE_RESULTS.md has both releases on the same records: 300,000 invoices, 1.6 million ledger lines, 32 legal entities, none left out<br>Tests: `reading_the_same_records_again_leaves_what_was_kept`, `a_whole_cycle_that_brought_nothing_leaves_what_was_kept`, `one_record_that_really_changed_raises_its_account_and_no_other`, `a_new_record_raises_it`, `a_record_that_is_gone_raises_it_and_so_does_one_that_came_back`, `every_use_of_the_cache_is_listed_with_what_its_key_is_made_of`, `the_pages_of_a_list_over_two_companies_hold_every_open_line_once_and_in_order`, `the_passes_after_a_reading_mark_the_accounts_and_raise_the_number_only_where_they_changed_one`, `a_reading_of_taxes_leaves_no_moment_in_which_their_account_says_it_carries_none`, `a_tax_of_another_odoo_account_with_the_same_number_marks_nothing_here`, `an_installation_that_stands_has_its_accounts_looked_at_by_the_migration` |  |
| P18.1 | What only the owner or an outside party can supply is listed, and what depends on it stays off, restricted or marked unverified | implemented | docs/pre-v5-review/EXTERNAL_PREREQUISITES.md: each with who can bring it, what the platform does until then, and how it is done |  |
| P19.1 | docs/pre-v5-review holds REVIEW_AND_REMEDIATION, OWNER_DECISIONS, PERFORMANCE_RESULTS and READINESS_DECISION; no critical defect is concealed; the stabilized checkpoint is pushed | implemented | docs/pre-v5-review/REVIEW_AND_REMEDIATION.md, OWNER_DECISIONS.md, PERFORMANCE_RESULTS.md, READINESS_DECISION.md, EXTERNAL_PREREQUISITES.md, WHAT_READS_DIFFERENTLY.md; whole pipeline green on d43778c3 (run 51520188437); known limits listed in the decision |  |

## The nine decisions

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| N1.1 | A sale under a tax registration abroad is treated by approved rules of the country, in force on its day | tested | backend/app/Domain/Legal/Tax/SalesUnderAnotherTax.php puts each sale to the home country's approved rule of kind cross_border_treatment, question sale_under_a_registration_abroad, through CrossBorder/AskedRules and Rules/RulesInForce on the day of the sale; read by Tax/TaxPosition.php<br>Tests: `a_rule_that_takes_them_out_takes_them_out_of_the_estimate_and_of_the_record`, `each_sale_is_asked_about_under_the_law_of_its_own_day`, `the_question_is_for_the_home_country_and_not_for_the_other`, `a_sale_made_after_the_registration_ended_is_one_of_home` |  |
| N1.2 | The registration abroad and the kind of transaction are named with the treatment | tested | backend/app/Domain/Legal/Tax/SalesUnderAnotherTax.php (told, kindsOf): the registrations, the place, what was supplied and the rule version stand on every row; web backend/resources/js/components/legal/tax/SalesTaxedAbroad.vue, phone mobile/lib/ui/screens/legal/tax_position_pieces.dart<br>Tests: `without_an_approved_rule_they_stay_in_and_stand_beside_the_figure_as_unsettled`, `a_rule_reads_whether_the_company_is_registered_there_and_what_was_supplied`, `the_working_of_the_return_names_the_sales_and_the_rule_beneath_its_total`, `sales a rule leaves out lead to that rule and to nothing that is still to be settled` |  |
| N1.3 | It is taken into or out of the domestic estimate only on evidence, never by itself | tested | backend/app/Domain/Legal/Tax/TaxPosition.php and SoldTo.php: only documents a rule in force takes out are left out, of the estimate and the recorded tax alike; a credit note goes with its sale (Tax/PlacedDocuments.php)<br>Tests: `a_rule_that_takes_them_out_takes_them_out_of_the_estimate_and_of_the_record`, `a_rule_that_keeps_them_in_changes_no_figure_and_both_countries_are_named`, `a_credit_note_goes_where_the_sale_it_takes_back_went`, `the_entitys_own_country_is_read_as_it_was_before_there_was_a_second` |  |
| N1.4 | Exposure that may be counted in two countries is found and told, without calling it unlawful or an error | tested | backend/app/Domain/Legal/Tax/TaxPosition.php (underAnotherTax): tax here and tax there in their two currencies, never added, with a sentence that sends the reader to an adviser; both clients<br>Tests: `a_rule_that_keeps_them_in_changes_no_figure_and_both_countries_are_named`, `sales taxed abroad that no rule settles stand beside the figures with the reason and the way to settle them` |  |
| N1.5 | Where the rule is missing, conflicting or not approved, the recorded facts stay and the treatment is unresolved, with a clear reason | tested | backend/app/Domain/Legal/Tax/SalesUnderAnotherTax.php (REASONS) and Filings/FilingContents.php (asks): unsettled sales stay in, with a reason in both languages, and a return that holds them waits for an answer bound to those documents<br>Tests: `two_rules_that_answer_differently_settle_nothing`, `a_fact_the_rule_asks_for_and_nobody_recorded_is_named`, `a_sale_nobody_placed_is_not_put_to_the_rule`, `a_return_that_holds_unsettled_sales_waits_for_somebody_to_answer_for_them`, `a_form_that_reads_the_return_brings_the_question_with_it` |  |
| N1.6 | The treatment is reconciled with what the books recorded | tested | backend/app/Domain/Legal/Tax/TaxPosition.php (estimate_difference over the same documents), backend/app/Providers/Legal/TaxSideBySide.php and backend/app/Domain/Legal/Audit/HistoricalAudit.php (the rule is among those a comparison rests on)<br>Tests: `a_rule_that_takes_them_out_takes_them_out_of_the_estimate_and_of_the_record`, `sales_abroad_that_a_rule_of_the_own_country_settles_leave_its_tax_on_sales_compared`, `documents_that_fall_under_a_registration_abroad_are_compared_there_and_leave_the_own_country_open_without_a_rule` |  |
| N1.7 | The tax and legal engines of V4 are used; nothing is written to Odoo | tested | No new engine, table or permission: AskedRules, RulesInForce, PlacedDocuments, TaxPosition, VatReturn and the filing register of V4. Nothing in the piece calls Odoo; it reads what was mirrored<br>Tests: `nothing_in_the_centre_names_what_speaks_to_odoo_or_a_method_that_changes_a_record`, `no_country_has_a_rule_in_the_code`, `the_entitys_own_country_is_read_as_it_was_before_there_was_a_second` |  |
| N2.1 | Official sources are discovered without a person entering each address | planned |  |  |
| N2.2 | Sources are watched on a schedule and changes in them are found | planned |  |  |
| N2.3 | Official documents are retrieved, with the authority classified and publication and effective days kept | planned |  |  |
| N2.4 | Draft rules are written with the evidence linked, and compared with the approved rules | planned |  |  |
| N2.5 | A person reviews and a qualified person approves; no rule comes into force by itself | planned |  |  |
| N2.6 | History of research, audit trail, and preferences company by company | planned |  |  |
| N2.7 | Free, authoritative, officially published sources come first | planned |  |  |
| N2.8 | The AI core, routing and benchmark are used, with budgets, rate limits, rules for domains and a choice of provider; no paid call without an approved budget | planned |  |  |
| N2.9 | The legal and the strategic officer share one research service and one browser; each keeps its own meaning of evidence and its own approval | planned |  |  |
| N2.10 | No restriction of access is got round and no private account is used | planned |  |  |
| N3.1 | An adviser reaches only the companies, engagements, matters, papers, reports, evidence and rooms that were assigned | tested | app/Domain/Access/AdviserAssignments.php, app/Models/Scopes/AdviserScope.php, resources/js/components/legal/advisors/AssignedPart.vue, resources/js/lib/outsider.js, mobile/lib/ui/screens/legal/assigned_pieces.dart<br>Tests: `one_duty_of_two_is_given_and_the_other_is_nowhere`, `an_engagement_for_everything_opens_nothing_until_something_is_given`, `every_kind_that_can_be_given_narrows_a_table_that_is_scoped_to_the_entity` |  |
| N3.2 | A general duty to report opens no register by itself | tested | app/Domain/Access/AdviserAssignments.php, app/Http/Support/AdviserDoors.php<br>Tests: `a_page_about_the_whole_entity_opens_by_its_name_and_counts_everything`, `an_engagement_for_everything_opens_nothing_until_something_is_given` |  |
| N3.3 | Access is for a purpose, paper by paper, by company and matter, and ends on a day | tested | app/Domain/Legal/Advisers/AssignmentDesk.php, app/Http/Controllers/Api/V1/Legal/AdviserAssignmentController.php, database/migrations/2027_05_08_090000_an_adviser_is_given_what_they_see_one_by_one.php<br>Tests: `a_record_is_given_by_one_person_with_the_permission_and_the_password`, `nothing_is_given_beyond_the_engagement_or_beyond_whoever_gives_it` |  |
| N3.4 | It can be taken back, downloads are allowed one by one, and who opened what is on record | tested | app/Domain/Legal/Advisers/Assignments.php, app/Http/Controllers/Api/V1/Legal/AdviserAssignedController.php, app/Http/Support/AdviserLog.php<br>Tests: `what_is_taken_back_closes_in_the_same_moment_with_the_question_about_it`, `a_paper_is_given_to_read_and_a_copy_of_it_is_allowed_by_itself`, `a_room_is_given_to_somebody_signed_in_and_closes_with_the_assignment` |  |
| N3.5 | The right is asked again at every request, file, export and background job | tested | app/Models/Scopes/AdviserScope.php, app/Domain/Access/AdviserAssignments.php, app/Http/Middleware/KeepAdvisersToTheirEngagement.php<br>Tests: `away_from_a_request_an_adviser_is_answered_the_same`, `what_is_taken_back_closes_in_the_same_moment_with_the_question_about_it` |  |
| N3.6 | Guessed addresses, old permissions, kept answers and other AI tools open nothing | tested | app/Http/Support/AdviserDoors.php, app/Models/Scopes/AdviserScope.php, app/Domain/Access/EngagementInForce.php<br>Tests: `nothing_but_what_is_written_down_answers_somebody_from_outside`, `one_duty_of_two_is_given_and_the_other_is_nowhere` |  |
| N3.7 | The portal and the rooms of V4 are used, and engagements that stand are carried over without opening more than was assigned | tested | database/migrations/2027_05_08_090000_an_adviser_is_given_what_they_see_one_by_one.php, app/Http/Controllers/Api/V1/Legal/AdviserAssignedController.php, app/Domain/Legal/Advisers/Assignments.php<br>Tests: `standing_engagements_come_over_with_the_open_questions_and_the_papers_handed_over_and_one_task_each`, `what_stood_goes_on_under_the_next_engagement_as_far_as_that_one_names_it`, `a_room_is_given_to_somebody_signed_in_and_closes_with_the_assignment` |  |
| N4.1 | An expense whose source does not say its kind is unclassified and stays so, on every release of Odoo | tested | Piece expense: backend/app/Models/AccountingEntryLine.php (kindSql, ofUnknownKind: Odoo's type, then what was approved here, and nothing otherwise), backend/app/Domain/Analytics/Support/ExpenseBasis.php; both engines, statements, budgets, forecast and simulator read the kind there; what Odoo says later arrives by itself (backend/app/Domain/Business/ExpenseKinds/KindsApplied.php)<br>Tests: `every_figure_of_the_books_is_right_and_names_what_it_lacks`, `an_expense_whose_kind_is_not_known_stands_beside_all_three_and_each_says_how_much_it_is`, `what_odoo_says_stands_over_what_was_approved_here`, `a_proposal_is_not_approved_once_odoo_says_the_kind` |  |
| N4.2 | Where a classification comes from is kept, and accounts can be mapped | tested | Piece expense: Table expense_kind_classifications (backend/database/migrations/2027_05_02_090000 and following): account, kind, days, reason, what it rests on, who proposed and decided; backend/app/Domain/Business/ExpenseKinds/KindsSaid.php; Odoo's own column is never written; GET /api/v1/finance/account-kinds and the pages of web and phone<br>Tests: `the_accounts_without_a_kind_are_listed_with_what_stands_on_them`, `one_account_is_never_of_two_kinds_on_one_day`, `another_company_on_the_same_account_keeps_its_own_answer`, `a_posting_that_arrives_later_gets_the_kind_that_stands_for_its_day` |  |
| N4.3 | A person can classify with an approval, and the history is kept | tested | Piece expense: backend/app/Http/Controllers/Api/V1/AccountKindController.php, backend/app/Providers/Intelligence/ExpenseKindDecisions.php, operation finance.expense_kind.approve at the one gate: two people, company by company, password, digest of what was read; closed days are reopened first; backend/resources/js/pages/AccountKindsPage.vue, mobile/lib/ui/screens/account_kinds_screen.dart<br>Tests: `a_kind_counts_once_somebody_else_has_approved_it_and_on_the_days_it_says`, `nobody_approves_what_they_proposed_whatever_they_hold`, `an_approval_asks_for_the_password_again`, `what_is_refused_or_taken_back_counts_for_nothing_and_is_kept`, `a_later_kind_takes_its_own_days_and_leaves_the_others_as_they_were`, `no_day_of_a_closed_period_is_said_anything_of_before_it_is_reopened`, `the_right_is_given_company_by_company` |  |
| N4.4 | Coverage is shown and the Data Quality Center warns | tested | Piece expense: backend/app/Domain/Quality/Checks/ExpensesOfUnknownKind.php and backend/app/Domain/Intelligence/Audit/Checks/ExpensesWithoutAKind.php, both from backend/app/Domain/Analytics/UnknownExpenses.php: amount, share, accounts and postings for each company and currency, with the way to the page that settles it<br>Tests: `the_data_quality_center_says_how_much_for_each_company`, `the_accounts_without_a_kind_are_listed_with_what_stands_on_them` |  |
| N4.5 | Operating profit, contribution, forecasts and recommendations are not distorted silently and say what they lack | tested | Piece expense: operating_profit in backend/app/Domain/Intelligence/MetricRegistry.php and backend/app/Domain/Analytics/Kpi/FinanceMetrics.php, defined in docs/KPI_DEFINITIONS.md; gross profit, operating expenses, break-even, forecast, simulator and the insight on unusual expenses are estimates that name the amount<br>Tests: `every_figure_of_the_books_is_right_and_names_what_it_lacks`, `the_dashboard_and_the_reports_say_the_same_operating_profit`, `without_a_known_cost_of_what_was_sold_there_is_no_operating_profit`, `a_supposed_change_of_the_expenses_leaves_them_alone_and_takes_them_off`, `a_cost_whose_kind_is_not_known_stays_in_the_forecast_and_marks_it` |  |
| N4.6 | The known amount stays in the totals where it belongs; no known expense is concealed | tested | Piece expense: Net profit and total expenses keep the amount; unclassified_expenses is a figure of both engines, a section of the profit and loss (backend/app/Domain/Reporting/Statements/ProfitAndLoss.php) and a filter of the ledger<br>Tests: `a_kind_that_was_approved_moves_the_amount_and_leaves_the_net_profit`, `the_statement_gives_them_a_section_of_their_own_until_their_kind_is_approved`, `the_postings_behind_the_amount_open` |  |
| N5.1 | Separate permissions, company by company, for tax items, stock valuation, cost of goods sold, sensitive accounts, reconciliations, journal details and sensitive exports | tested | app/Domain/Access/Permissions.php, database/migrations/2027_05_06_090000_sensitive_journals_are_seven_grants.php, app/Domain/Business/LedgerDisclosure.php<br>Tests: `no_role_holds_any_of_the_seven_and_each_is_given_for_a_company`, `each_permission_opens_its_own_lines_and_the_answer_says_what_is_left_out`, `what_is_given_for_one_company_opens_no_line_of_its_sister_on_the_same_account` |  |
| N5.2 | Seeing an invoice is one thing, seeing its journal another | tested | app/Domain/Business/RelatedDocuments.php, app/Http/Controllers/Api/V1/InvoiceController.php, resources/js/pages/InvoiceDetailPage.vue, mobile/lib/ui/screens/record_detail_screens.dart<br>Tests: `a_reader_holding_no_ledger_segment_is_refused_by_name`, `the_list_is_closed_without_the_permission_for_lines_and_says_which_it_is` |  |
| N5.3 | The permission system and LedgerDisclosure are used | tested | app/Domain/Business/LedgerDisclosure.php, app/Domain/Intelligence/Audit/EntryAccounts.php, app/Domain/Reporting/Definition/ReportDefinition.php, app/Http/Support/Consolidation/GroupAccess.php<br>Tests: `every_line_is_of_one_kind_and_the_sql_of_every_reading_says_the_same_one` |  |
| N5.4 | Held in services, endpoints, reports, exports, search, AI tools, evidence and both clients | tested | app/Domain/Reporting/Definition/ReportDefinition.php, app/Domain/Reporting/Definition/ReportPackages.php, app/Http/Support/ExportContents.php, app/Domain/Access/ComparedWithOdoo.php, app/Http/Controllers/Api/V1/LedgerController.php, app/Domain/Intelligence/Audit/BooksAudit.php, app/Http/Controllers/Api/V1/Consolidation/ReportController.php, resources/js/pages/ReportsPage.vue, mobile/lib/ui/screens/reports_screen.dart<br>Tests: `a_statement_that_would_lay_a_kind_open_is_refused_whole_and_names_what_is_missing`, `profit_and_loss_keeps_its_total_for_cost_of_sales_and_names_no_account_of_it`, `a_file_asks_for_its_own_permission_when_it_is_made_and_again_when_it_is_taken`, `a_standing_delivery_of_such_a_statement_is_not_set_up_without_them`, `anybody_entitled_to_the_figures_may_take_it_and_nobody_else`, `every_address_costs_the_keys_it_should`, `search_cannot_surface_a_segment_the_reader_may_not_read` | An open supplier entry offered beside a tax that is owed still takes finance.view_payables alone. |
| N5.5 | Given to nobody by itself; closed unless given | tested | database/migrations/2027_05_06_090000_sensitive_journals_are_seven_grants.php, app/Domain/Access/Roles.php<br>Tests: `an_installation_that_stands_is_given_the_permissions_and_nobody_holds_them`, `no_role_holds_any_of_the_seven_and_each_is_given_for_a_company` |  |
| N5.6 | Where something is withheld, the view says that it may be incomplete | tested | app/Domain/Business/LedgerDisclosure.php, app/Domain/Business/RelatedDocuments.php, lang/en/ledger.php, lang/ar/ledger.php, resources/js/pages/InvoiceDetailPage.vue, mobile/lib/ui/screens/record_detail_screens.dart<br>Tests: `each_permission_opens_its_own_lines_and_the_answer_says_what_is_left_out`, `no_balance_is_given_while_a_line_is_withheld`, `a_line_of_no_known_kind_is_withheld_from_whoever_lacks_a_kind_and_the_count_says_so` |  |
| N6.1 | Odoo on a private network can be supported and is off by default; the protection against addresses inside is not weakened | tested | config/odoo.php, app/Domain/Odoo/PrivateNetwork/PrivateNetwork.php, app/Domain/Odoo/Support/HostGuard.php, resources/js/components/odoo/PrivateDestination.vue, docs/PRIVATE_ODOO.md<br>Tests: `it_is_off_as_shipped_and_no_route_turns_it_on`, `a_range_that_is_too_wide_or_of_something_else_does_not_count`, `turning_the_servers_switch_off_closes_what_was_open`, `the_server_ships_with_it_off_and_hands_the_two_settings_over` |  |
| N6.2 | An administrator authorizes one address and port for one account | tested | app/Domain/Odoo/PrivateNetwork/PrivateDestinations.php, app/Models/OdooPrivateDestination.php, app/Http/Controllers/Api/V1/Admin/OdooPrivateDestinationController.php, database/migrations/2027_05_09_090000_an_odoo_inside_a_private_network_is_opened_for_one_account.php, resources/js/components/odoo/PrivateDestination.vue<br>Tests: `an_address_is_asked_for_approved_tried_and_opened_and_then_read`, `the_way_of_one_account_is_no_other_accounts`, `the_way_is_to_one_port`, `whoever_asked_does_not_approve_where_somebody_else_can`, `managing_odoo_asks_and_closes_and_opens_nothing`, `moving_the_account_to_another_address_closes_the_way` |  |
| N6.3 | Secure transport, checked and pinned names, no redirects elsewhere | tested | app/Domain/Odoo/PrivateNetwork/TrustedCertificate.php, app/Domain/Odoo/OdooClient.php, app/Domain/Odoo/Support/HostGuard.php, app/Domain/Support/PublicAddress.php<br>Tests: `the_certificate_of_an_own_authority_is_trusted_for_that_address`, `a_certificate_of_the_same_authority_for_another_name_is_refused`, `the_certificate_of_the_server_itself_is_a_pin`, `a_name_that_leads_elsewhere_afterwards_is_refused_and_nothing_is_learnt`, `a_redirect_from_inside_is_not_followed` |  |
| N6.4 | Never localhost, metadata services, management interfaces, other services or whole networks | tested | app/Domain/Odoo/PrivateNetwork/NeverReached.php, app/Domain/Odoo/PrivateNetwork/PrivateNetwork.php, app/Providers/OdooServiceProvider.php<br>Tests: `some_addresses_are_never_opened_whoever_asks_and_whatever_was_approved`, `ports_of_databases_and_of_administration_are_refused`, `an_address_beside_this_server_is_opened_only_where_the_server_names_it_alone`, `a_range_that_is_too_wide_or_of_something_else_does_not_count` |  |
| N6.5 | Credentials of the connection only, audit, immediate revocation, a test of the connection | tested | app/Domain/Odoo/PrivateNetwork/PrivateDestinations.php, app/Domain/Odoo/OdooClient.php, app/Domain/Access/AuditLogger.php, resources/js/components/odoo/PrivateDestination.vue<br>Tests: `the_test_sends_no_key_no_login_and_no_name_of_a_database`, `a_test_counts_for_a_day_and_for_the_request_it_was_made_for`, `closing_it_reaches_the_next_request_of_a_client_that_is_already_reading`, `closing_it_reaches_a_request_that_was_about_to_be_tried_again`, `a_day_it_ends_on_ends_it`, `what_was_asked_for_is_the_account_as_it_stands` |  |
| N6.6 | The public research never inherits this permission | tested | app/Domain/Support/PublicRequest.php, app/Domain/Support/ReservedHosts.php, app/Domain/Ai/Gateway/AiGateway.php, app/Domain/Legal/Fetch/SourceFetcher.php<br>Tests: `the_reader_of_official_sources_does_not`, `nothing_that_asks_for_the_open_internet_does`, `the_monitoring_of_errors_does_not`, `push_and_sign_in_do_not_where_a_name_of_theirs_is_made_to_lead_there`, `the_gateway_of_the_models_does_not_though_it_stands_on_a_private_network`, `a_guard_that_was_made_for_no_account_does_not_and_only_the_client_asks_for_one_that_was`, `every_place_that_opens_a_connection_is_one_whose_addresses_are_judged` |  |
| N6.7 | A gateway for servers that cannot be reached safely is described and not turned on | tested | docs/PRIVATE_ODOO.md, infrastructure/docker-compose.private-odoo.yml, infrastructure/odoo-gateway/templates/default.conf.template, infrastructure/odoo-gateway/templates/upstream/odoo.conf.template, config/horizon.php<br>Tests: `nothing_starts_the_gateway`, `the_worker_that_reads_odoo_reads_nothing_else_and_the_other_reads_everything_else`, `the_gateway_passes_on_what_programs_ask_odoo_and_nothing_people_open` |  |
| N7.1 | Separate permissions for preparing, creating and editing, reviewing and approving entries, for statements, for sensitive accounts and for exports | tested | app/Domain/Access/Permissions.php, app/Http/Support/OwnBooksDoor.php, database/migrations/2027_05_05_090000_writing_books_by_hand_has_permissions_of_its_own.php, app/Http/Controllers/Api/V1/Legal/BookRightsController.php, app/Http/Support/OwnBooksFile.php<br>Tests: `whoever_only_writes_sees_their_own_entries_and_nothing_the_books_come_to`, `no_door_of_the_books_opens_to_somebody_without_a_right_in_them`, `a_sensitive_account_is_closed_with_every_entry_and_every_total_it_is_part_of`, `a_statement_leaves_as_a_file_only_with_the_right_to_take_it_out`, `whoever_read_or_wrote_the_books_goes_on_and_nobody_else_begins` |  |
| N7.2 | Entering records opens no statement, and nobody gives themselves reports by creating records | tested | app/Http/Support/OwnBooksDoor.php, app/Http/Controllers/Api/V1/Legal/EntityEntriesController.php, app/Http/Controllers/Api/V1/Legal/EntityStatementsController.php<br>Tests: `whoever_only_writes_sees_their_own_entries_and_nothing_the_books_come_to`, `making_a_company_gives_nobody_a_right_in_its_books` |  |
| N7.3 | By company, with an audit trail, separate persons and approval | tested | app/Domain/Legal/Books/BooksInTurn.php, app/Http/Controllers/Api/V1/Legal/BookRecordsController.php, app/Http/Controllers/Api/V1/Legal/BookRightsController.php, app/Domain/Approvals/ApprovalOperation.php, database/migrations/2027_05_05_091000_an_entry_counts_once_somebody_else_approved_it.php<br>Tests: `whoever_prepared_an_entry_neither_reviews_nor_approves_it`, `one_person_reviews_and_approves_only_where_an_owner_said_so_for_that_company`, `an_entry_that_is_sent_back_is_put_right_and_goes_the_whole_way_again`, `a_right_in_the_books_is_given_at_one_company_by_somebody_else`, `entries_from_before_the_rule_count_and_are_not_verified` |  |
| N7.4 | The accounting architecture stays, and entries by hand stay in Premier Dash | tested | app/Domain/Legal/Books/TypedEntries.php, app/Domain/Legal/Derived/OwnBooks.php, app/Models/LegalAccountingImport.php<br>Tests: `books_that_are_on_odoo_now_are_not_added_to_what_was_typed_before`, `currencies_are_never_added_and_an_entry_is_never_another_companys` |  |
| N8.1 | Completeness rests on evidence: periods, expected records, opening and closing balances, missing papers, open items, accounts covered, reconciliation, attestations, gaps | tested | app/Domain/Legal/Books/Completeness.php, app/Http/Controllers/Api/V1/Legal/BookCompletenessController.php, database/migrations/2027_05_05_092000_whether_books_kept_by_hand_are_complete_is_said_on_evidence.php<br>Tests: `an_account_that_does_not_hold_what_its_paper_says_leaves_the_month_a_part`, `a_balance_is_compared_with_the_one_before_it`, `what_is_missing_is_named_and_taken_on_by_somebody_else_for_as_long_as_they_say`, `what_to_expect_is_offered_from_what_the_months_before_held` |  |
| N8.2 | No data, partial, unverified, reconciled, and reviewed and approved are told apart | tested | app/Domain/Legal/Books/MonthStanding.php, app/Domain/Legal/Books/Completeness.php, resources/js/components/legal/entity/BooksComplete.vue<br>Tests: `a_yes_holds_for_what_the_month_rested_on_and_for_nothing_after_it`, `entries_from_before_the_rule_count_and_are_not_verified`, `a_month_of_a_hundred_entries_is_not_complete_for_being_many` |  |
| N8.3 | No minimum number of entries; a quiet month can be complete | tested | app/Domain/Legal/Books/Completeness.php<br>Tests: `a_business_with_one_sale_a_year_has_complete_books_with_one_entry`, `a_month_of_a_hundred_entries_is_not_complete_for_being_many` |  |
| N8.4 | The Data Quality Center, reconciliation and closing of periods are used | tested | app/Domain/Quality/Checks/OwnBooksCompleteness.php, app/Providers/Legal/WhatRecordsLack.php, app/Providers/Legal/OwnBooksClose.php<br>Tests: `the_quality_page_names_the_months_that_are_short_or_not_verified`, `an_account_that_does_not_hold_what_its_paper_says_leaves_the_month_a_part` |  |
| N8.5 | Incomplete books give no report, forecast or conclusion that looks final | tested | app/Domain/Legal/Derived/DerivedFigures.php, app/Domain/Legal/Derived/EntriesRead.php, app/Http/Support/OwnBooksFile.php, app/Http/Controllers/Api/V1/Legal/EntityStatementsController.php<br>Tests: `a_month_of_a_hundred_entries_is_not_complete_for_being_many`, `the_checks_name_what_they_found_and_the_months_they_could_not_look_at`, `a_statement_leaves_as_a_file_only_with_the_right_to_take_it_out` |  |
| N9.1 | What somebody may not open is hidden or disabled by one policy on web and phone: menu, module pages, widgets, search, deep links, related records, exports, administration, AI tools and recommendations | tested | backend/app/Domain/Navigation/PageRegistry.php, backend/app/Domain/Navigation/PageAccess.php, backend/app/Http/Resources/UserResource.php, backend/app/Http/Controllers/Api/V1/SearchController.php, backend/resources/js/composables/useOpenable.js, backend/resources/js/components/SideNav.vue, backend/resources/js/lib/legalModules.js, backend/resources/js/router.js, mobile/lib/models/reader_pages.dart, mobile/lib/models/records.dart, mobile/lib/ui/screens/shell_screen.dart, mobile/lib/ui/screens/legal/legal_modules.dart, mobile/lib/ui/screens/legal/legal_links.dart, mobile/lib/ui/screens/search_screen.dart, mobile/lib/ui/screens/dashboards_screen.dart, mobile/lib/ui/widgets/ranking.dart, mobile/lib/ui/screens/notice_pieces.dart, mobile/lib/ui/screens/consolidation/group_links.dart<br>Tests: `test_each_page_asks_for_what_the_addresses_it_opens_with_ask_for`, `test_whoever_is_offered_a_page_is_answered_by_the_address_it_opens_with_and_nobody_else_is`, `whatever leads somewhere asks whether its reader may follow it`, `no list of pages in this client names a permission`, `test_a_notice_keeps_its_words_and_loses_the_way_to_a_page_that_is_closed`, `has the same pages at the same addresses as the server`, `is what the server named, whatever permission stands beside it`, `nothing that leads to a page asks for a permission in order to offer it`, `is what this app asked for before, on a server of the release before`, `an engagement opens the same pages as on the web, but for the ones named here` |  |
| N9.2 | Who may open a part of a module is told which part and why | tested | backend/app/Domain/Navigation/PageAccess.php, backend/resources/js/components/ClosedPart.vue, backend/resources/js/pages/ForbiddenPage.vue, backend/lang/en/pages.php, backend/lang/ar/pages.php, mobile/lib/ui/widgets/own_page.dart, mobile/lib/ui/screens/analytics_screens.dart, mobile/lib/ui/screens/reports_screen.dart, mobile/lib/ui/screens/legal/thresholds_screen.dart, mobile/lib/ui/screens/legal/tax_settings_screen.dart, mobile/lib/l10n/strings.dart<br>Tests: `test_a_closed_page_is_absent_and_one_with_a_closed_section_names_it_and_what_it_needs`, `test_somebody_who_follows_an_address_to_a_closed_page_is_told_what_it_needs_and_whom_to_ask`, `a page of which a section is closed opens, names the section, and does not ask for it`, `an address that leads to a closed page names what is missing, or that one of several would do`, `a right taken away takes the open page away, and says what it needs`, `a closed section stands in its place by its name and is not asked for`, `a tax page names the permission its reader is missing` |  |
| N9.3 | Security stays in the server; a hidden button protects nothing | tested | backend/app/Domain/Navigation/PageAccess.php, backend/app/Http/Middleware/EnsurePermission.php<br>Tests: `test_no_service_asks_the_table_whether_something_is_allowed`, `test_the_page_is_offered_and_the_lock_is_asked_all_the_same` |  |
| N9.4 | Rights are read again after a change of role or company and when a session comes back; a late answer shows nothing it may not | tested | backend/app/Domain/Access/AuthorityMark.php, backend/app/Http/Middleware/StampAuthority.php, backend/resources/js/api/client.js, backend/resources/js/stores/auth.js, backend/resources/js/composables/useOwnRights.js, backend/resources/js/composables/useResource.js, mobile/lib/core/api_client.dart, mobile/lib/state/app_state.dart, mobile/lib/app.dart, mobile/lib/ui/widgets/reading.dart, mobile/lib/ui/widgets/own_page.dart<br>Tests: `test_the_mark_changes_with_a_role_a_company_and_a_grant_and_with_nothing_else`, `an answer given under other rights is dropped, the reader is read again, and it is asked for once more`, `a page that is taken away while it is open closes, and says what it needs and whom to ask`, `another company chosen at the top reads the reader again, and a page that is still theirs stays`, `a tab that was left alone for a while asks who this is before its menus are believed`, `what was read under other rights is read once more, and what was written is not written twice`, `is dropped, the menus are read again, and it is asked for once more`, `says what was written once, and never writes it again`, `is not shown where the rights could not be read`, `when the app is looked at after a while, and not at every glance`, `another company chosen with an answer on its way does not show that answer`, `a page that stays theirs keeps what was typed, and asks for its figures again`, `a server of the release before is asked nothing it does not know` |  |
| N9.5 | The authorization that exists is used | tested | backend/app/Domain/Navigation/PageAccess.php, backend/app/Domain/Access/Permissions.php, backend/app/Domain/Access/AuthorityMark.php<br>Tests: `test_each_page_asks_for_what_the_addresses_it_opens_with_ask_for`, `test_a_page_held_for_one_company_says_for_which`, `test_an_adviser_has_their_own_pages_and_those_they_were_given_under_what_they_are_engaged_for` |  |

## The five decisions of V4, kept

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| O1 | Controlled consolidation across Odoo accounts stands as approved in V4 | planned |  |  |
| O2 | Account recovery stands as approved in V4 | planned |  |  |
| O3 | Separate tax permissions stand as approved in V4 | planned |  |  |
| O4 | Delegated closing with separate persons stands as approved in V4 | planned |  |  |
| O5 | Known tax liabilities stay after a register is turned off | planned |  |  |

## §0 to §2: handoff, mission, the twelve decisions

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S0.1 | The whole specification is in the repository and V5 stands in the tracker | planned |  |  |
| S0.2 | Remote state, branch and the gates of V2.1, V3 and V4 are checked first, and outside prerequisites are recorded with evidence | planned |  |  |
| S0.3 | Everything live is kept: Odoo settings, optional database names, identities, imported data, companies, grants, features, saved reports, conversations, phone apps, settings | tested | database/migrations/2027_06_01_090000_who_may_open_the_strategic_center.php, tests/Feature/Strategy/Center/WhatALiveInstallationKeepsTest.php<br>Tests: `its_tables_go_and_come_back_and_no_record_beside_them_and_no_grant_is_touched` |  |
| S0.4 | No demonstration data reaches a live installation; strategy, evidence, drafts, tasks and preferences stay in Premier Dash | tested | app/Domain/Strategy/Center/StrategySwitch.php, tests/Feature/Strategy/Center/WhatALiveInstallationKeepsTest.php<br>Tests: `the_center_arrives_empty_and_turned_off`, `nothing_in_the_center_writes_to_anybody_outside` |  |
| S0.5 | Odoo is read-only in every path of V5 | planned |  |  |
| S0.6 | The repository stays public and holds invented records only | planned |  |  |
| S1.1 | Global Business Expansion Center: markets, competitors, prices, distribution, entering a country, suitable products and services, suppliers, partners, costs and returns | planned |  |  |
| S1.2 | Competitive Intelligence Center: competitors, past prices, new products, public offers and campaigns, assortment and features side by side, gaps | planned |  |  |
| S1.3 | Business Autopilot: weaker sales, important customers buying less or cancelling, creeping supplier costs, expenses growing without revenue, unused opportunities, foreseeable trouble; plans and what came of them | planned |  |  |
| S1.4 | The center answers four questions for the company chosen: what happens inside, what outside, what will matter next, what to do and how it is measured | planned |  |  |
| D01 | Level 3 autonomous AI Chief Strategy Officer: researches, observes, analyzes, plans, creates local tasks, follows approved plans, measures; no outside or financial action by itself | planned |  |  |
| D02 | Hybrid continuous intelligence: internal data with continuous authorized public research and history | planned |  |  |
| D03 | Hybrid dynamic discovery: the owner gives priorities and seeds, the agent finds competitors, markets, suppliers, partners, sources and opportunities | planned |  |  |
| D04 | Predictive competitive intelligence: history, possible developments, explained business effect, scenarios of response | planned |  |  |
| D05 | Full opportunity lifecycle from discovery to measured outcome and lessons | planned |  |  |
| D06 | Hybrid predictive autopilot: scheduled and event-driven, leading indicators, priorities, no repetition, remediation, follow-up | planned |  |  |
| D07 | Continuous living strategy for each company; material changes need approval | planned |  |  |
| D08 | Intelligent group portfolio: independent strategies, authorized comparison, capital planning, collaboration | planned |  |  |
| D09 | Smart research budget: free and optional paid sources, cost-aware routing, quotas and hard limits by company and engine | planned |  |  |
| D10 | AI executive decision board: specialists challenge each other, alternatives, checked numbers and evidence, dissent, accountability | planned |  |  |
| D11 | Interactive AI executive office: personal briefings, text and voice, follow-up of tasks, authorized alerts, decisions | planned |  |  |
| D12 | Digital presence, brand intelligence and an autonomous research browser on a kept understanding of who we are; no posting, no account change, no contact, no purchase | planned |  |  |

## §3: the AI Chief Strategy Officer

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S3.1 | Registered through the one specialist registry with routing, typed tools and privacy policy; a coordinator that runs steps on record, not a prompt | planned |  |  |
| S3.2 | By itself: internal analysis, public research, checks of data, change detection, monitoring, opportunity discovery, drafts, scorecards, reversible local tasks, follow-up | planned |  |  |
| S3.3 | Coordinates other specialists and schedules approved recurring research within policy and budget | planned |  |  |
| S3.4 | Suggestion, forecast, draft, approved decision, task carried out and measured result are told apart; a task never implies approval | planned |  |  |
| S3.5 | Anything material (strategy, resources, campaign, price, budget, contract, hiring, investment, order, communication, regulated act, disclosure, transaction) waits for a person | planned |  |  |
| S3.6 | No surface of V5 can publish, reply, buy, pay, contact, file or change Odoo, and an architecture test holds that | planned |  |  |
| S3.7 | Reminders to authorized people inside only, through the existing notices; delivery is apart from approval | planned |  |  |
| S3.8 | An approval binds scope, version, budget, assumptions, responsible person, expiry and content hash; a changed input or a lost permission voids it | planned |  |  |
| S3.9 | No invented status of execution; permitted monitoring goes on while an approval waits | planned |  |  |
| S3.10 | What the officer may do alone, what needs approval and what it never does is on a page, set company by company, with pause and stop | planned |  |  |

## §4: architecture

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S4.1 | No second company database, Odoo mirror, money engine, model gateway, vector store, user directory, app, notice, report or workflow system | tested | tests/Architecture/StrategyBoundaryTest.php, tests/Architecture/ModuleBoundaryTest.php, app/Domain/Strategy/Figures/CompanyFigures.php, app/Domain/Strategy/Ports/OwnBooksFigures.php<br>Tests: `nothing_in_them_reaches_odoo`, `nothing_in_them_reads_a_mirrored_table`, `a_figure_is_of_this_company_alone_and_the_same_for_a_reader_and_for_nobody` |  |
| S4.2 | A checked inventory of what is reused, with present names and contracts | planned |  |  |
| S4.3 | An isolated worker for retrieval and rendering on the existing queues, without access to the application's network, sessions or secrets | implemented | infrastructure/renderer/server.mjs, infrastructure/renderer/gate.mjs, infrastructure/docker-compose.prod.yml, app/Domain/Research/Way/BrowserService.php, app/Jobs/Strategy/LookAtTheBrowser.php<br>Tests: `the_browser_sends_nothing_opens_nothing_and_stays_on_the_site`, `the_gate_refuses_an_address_inside_whatever_leads_there` |  |
| S4.4 | Figures are worked out in shared services, never in Vue, Flutter or a model's text | tested | app/Domain/Strategy/Figures/CompanyFigures.php, app/Domain/Strategy/Scoring/ScoreDesk.php<br>Tests: `no_figure_goes_through_a_binary_fraction`, `a_score_is_the_sum_of_its_parts_by_their_weights` |  |
| S4.5 | Forecasts and scores are typed and versioned calculations | partial | app/Domain/Strategy/Scoring/ScoreModel.php, app/Domain/Strategy/Scoring/ScoreDesk.php, app/Domain/Strategy/Scoring/ChangeOfWeights.php, app/Domain/Strategy/Figures/Figure.php<br>Tests: `weights_that_were_proposed_hold_from_the_moment_somebody_approves_them`, `two_days_are_compared_only_by_the_same_weights_over_the_same_parts` | Scores are done. A forecast is kept with its engine by the pieces that forecast (chances, group). |
| S4.6 | Contracts for observations, evidence, metrics, actions, decisions and scope | tested | app/Domain/Strategy/Evidence/EvidenceDraft.php, app/Domain/Strategy/Figures/Figure.php, app/Domain/Strategy/Contracts/TakesATurn.php, app/Domain/Strategy/Contracts/HearsOfAChange.php, app/Domain/Strategy/Work/KindOfWork.php, app/Domain/Strategy/Center/GroupInView.php, app/Domain/Research/Observation.php<br>Tests: `every_entry_of_a_piece_is_given_what_is_known_of_the_company` |  |
| S4.7 | Architecture tests: no write to Odoo, no fetch from a controller, no second financial calculation, no wrong direction of dependency | planned |  |  |
| S4.8 | Legal limits, tax assumptions and readiness are references to V4, never a second rule or calculation | planned |  |  |

## §5: one entry, one workspace

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S5.1 | One main entry "Strategic Intelligence Center" that opens the Global Strategic Control Tower | planned |  |  |
| S5.2 | Seven groups inside with every page named in §5: overview, our business and brands, market intelligence, opportunities and strategy, autopilot, executive management, AI and administration | planned |  |  |
| S5.3 | Other parts show scoped summaries with links; no page twice; legal work stays in V4; orders, products, invoices and payments open where they always did | planned |  |  |
| S5.4 | One company selector on the existing scope, the connection where it matters, group mode only on purpose and with permission | planned |  |  |
| S5.5 | Filters by activity, brand, product, category, market, country, date, basis and currency | planned |  |  |
| S5.6 | One search over the center, within scope | planned |  |  |
| S5.7 | Saved views and deep links; the scope is kept through pages, requests and conversations | planned |  |  |
| S5.8 | Rights are asked again for deep links and late answers; answers of the scope before are dropped | planned |  |  |
| S5.9 | Arabic from right to left and English, small and large screens, light, dark and system, reduced motion | planned |  |  |
| S5.10 | Short plain explanations of method, readable charts with captions, tables that fit | planned |  |  |
| S5.11 | The phone has its own internal navigation with the same functions; what stays on the web is listed with its reason | tested | mobile/lib/ui/screens/strategy/strategy_modules.dart, mobile/lib/ui/screens/strategy/strategy_page.dart, mobile/lib/ui/screens/strategy/strategy_links.dart, mobile/lib/ui/screens/center/center_nav.dart, mobile/lib/state/strategy_view.dart, docs/v5/NAVIGATION_AND_PARITY.md<br>Tests: `is one entry of the app, and where somebody starts who has nothing else`, `has the pages of the web, in its order, or says why one stays there`, `drops an answer that comes after another company was chosen`, `opens the record on the company it names`, `closes with a right that is taken away while it is read`, `the search looks in the company in view, and a hit opens its page` |  |

## §6: who we are

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S6.1 | A strategic onboarding for each company on the records of company, activity and legal identity; nothing known is asked again | planned |  |  |
| S6.2 | Trading, wholesale, retail, cosmetics, supplements, online stores, subscriptions, apps, software, hosting, logistics, services and mixtures of them | planned |  |  |
| S6.3 | Several businesses and brands in one company; a brand can have different documented roles and rights in several companies and markets | planned |  |  |
| S6.4 | Ownership across companies is never inferred, and nothing private is shared because names match | planned |  |  |
| S6.5 | Identity, connection, country, present and planned markets, business model, positioning, channels, business or consumer, segments, role in distribution | planned |  |  |
| S6.6 | Brands, product families, variants, SKU and GTIN, services, packages, tiers of features, units of price, differentiators, value proposition, domains, languages, geography | planned |  |  |
| S6.7 | Suppliers, manufacturers, distributors, capacity, stock, logistics and costs from authorized facts; present marketing and offers | planned |  |  |
| S6.8 | Goals, priorities, limits of budget and working capital, tolerance of risk, exclusions, kind of peers, reach | planned |  |  |
| S6.9 | Official domains, listings, social accounts, store pages, names and aliases, product addresses and keywords, each with role, brand, language, market, authorization and how often to look | planned |  |  |
| S6.10 | Catalogues, product sheets and brand guidelines through the one document pipeline with its text recognition | planned |  |  |
| S6.11 | A versioned company and brand knowledge profile from internal facts, confirmations, references approved in V4 and public observation | planned |  |  |
| S6.12 | Each statement is a verified internal fact, the owner's statement, an observed public fact, an inference, an estimate, unknown or in conflict | planned |  |  |
| S6.13 | A fact of the source is never overwritten by public text or a model's reading | planned |  |  |
| S6.14 | Evidence, dates, language, market, reviewer and history of each statement | planned |  |  |
| S6.15 | Conflicting information on product, price or positioning is found and a correction asked for | planned |  |  |
| S6.16 | Editing by hand, confirming and rejecting discoveries, aliases, own evidence, planned companies and companies outside Odoo without invented ids | planned |  |  |
| S6.17 | A panel says how complete and how fresh the profile is, what is missing and what waits for review | planned |  |  |
| S6.18 | The profile is a required input: no research, comparison, discovery, benchmark, monitoring, strategy or recommendation runs without having resolved it | planned |  |  |
| S6.19 | No generic competitors where evidence exists, no unrelated products compared, no own brand taken for a competitor, no agency inferred | planned |  |  |
| S6.20 | Each result says why it matters to us, its context, the internal evidence, why the counterpart fits, comparable units and limits | planned |  |  |
| S6.21 | A product is compared by variant, package, channel, market and availability, a subscription by plan, period, features, limits, customer and region | planned |  |  |
| S6.22 | Where the context is not enough, the missing facts are asked for or the result is marked exploratory | planned |  |  |
| S6.23 | The version of the profile is on every recommendation and decision, and a material change starts a fresh look at what rests on it | planned |  |  |

## §7: continuous intelligence and discovery

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S7.1 | Internal facts, public observations and what people submit are typed facts with their source, not sentences in a chat | planned |  |  |
| S7.2 | One evidence service: dates, units, geography, provenance, permission class, uncertainty | tested | app/Domain/Strategy/Evidence/EvidenceDesk.php, app/Domain/Strategy/Evidence/EvidenceDraft.php, app/Models/StrategyEvidence.php<br>Tests: `evidence_that_was_corrected_or_has_aged_is_told_beside_what_rests_on_it_and_the_parts_hear_of_it` |  |
| S7.3 | An observation from outside never changes a record of the source | tested | app/Domain/Strategy/Evidence/EvidenceDesk.php, app/Domain/Strategy/Evidence/EvidenceDraft.php, tests/Architecture/StrategyBoundaryTest.php<br>Tests: `nothing_in_them_reads_a_mirrored_table`, `nothing_in_them_reaches_odoo` |  |
| S7.4 | The owner gives priorities, markets, names, sources and addresses, sets the scope and excludes domains or parties | planned |  |  |
| S7.5 | The agent finds more competitors, marketplaces, suppliers, makers, distributors, partners, products, markets, reports, apps, trends and sources by itself, without approval of each address | planned |  |  |
| S7.6 | Candidates carry evidence and relevance and are confirmed or excluded; a weak lead is never promoted by itself | planned |  |  |
| S7.7 | The same party is recognised by canonical address, alias, domain, identifier, market and date, never by name alone | planned |  |  |
| S7.8 | Peers are explained as direct, indirect or aspirational by overlap of customers, regions, catalogue, model and price; the owner corrects and it is matched again | planned |  |  |
| S7.9 | Public facts may be shared; intent, watchlists, notes, scores and comparisons stay with the company | planned |  |  |

## §8: research engine and browser

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S8.1 | A working path: search the web, retrieve permitted pages, follow relevant links, take out structured facts, keep evidence, come back later, without platform integrations or addresses entered by the owner | partial | app/Domain/Research/Search/Searches.php, app/Domain/Research/Reading/SiteFollower.php, app/Domain/Research/Reading/WebPageReader.php, app/Domain/Research/Search/PublicLists.php<br>Tests: `a_public_list_is_looked_through_for_the_words_and_nothing_is_paid`, `the_site_map_comes_first_with_its_newest_page_and_nothing_else_is_opened`, `a_public_page_is_read_after_its_robots_file_and_under_our_own_name` | Coming back later belongs to the watchlists (piece look). The whole web is searched only with a key for a search service or a model with web search; Brave Search and Tavily were not asked for real: no key was at hand. |
| S8.2 | Adapters for discovery: a search service, feeds, site maps, sites, official open interfaces, papers the owner supplies | partial | app/Domain/Research/Search/PublicLists.php, app/Domain/Research/Search/NamedAddresses.php, app/Domain/Research/Search/SearchService.php, app/Domain/Ai/Research/PublicWebSearch.php<br>Tests: `a_public_list_is_looked_through_for_the_words_and_nothing_is_paid`, `a_service_is_asked_only_with_a_key_a_price_and_money_for_it`, `only_a_page_the_providers_search_returned_is_a_hit_and_nobody_opens_it` | Papers the owner supplies are no adapter of this piece. Brave Search and Tavily were not asked for real: no key was at hand. |
| S8.3 | Plain retrieval, and bounded isolated read-only rendering for pages that need a script, once approved | tested | app/Domain/Research/Reading/WebPageReader.php, app/Domain/Research/Way/BrowserService.php, infrastructure/renderer/browser.mjs<br>Tests: `a_page_that_a_script_writes_needs_a_browser_and_is_read_where_one_is_bound`, `a_page_that_its_script_writes_is_read_as_a_visitor_sees_it`, `each_address_is_opened_by_a_browser_that_remembers_nothing` |  |
| S8.4 | A missing network, search, renderer or source is shown as it is; no result is ever invented | tested | app/Domain/Research/PageRead.php, app/Domain/Research/Search/SearchWhy.php, app/Domain/Research/Search/AdapterStates.php<br>Tests: `each_way_to_the_web_says_how_it_stands_and_why`, `a_browser_that_does_not_answer_is_told_as_one_and_says_nothing_about_the_page`, `the_model_is_off_without_a_provider_and_without_a_budget`, `nothing_found_in_known_places_is_not_told_as_nothing_there` |  |
| S8.5 | Each adapter shows capability, provider, cost, limits, terms, language, freshness, state of extraction, availability and last error | tested | app/Domain/Research/Search/AdapterStates.php, app/Http/Controllers/Api/V1/Strategy/Sources/SourcesController.php, resources/js/components/strategy/fetch/WaysToTheWeb.vue<br>Tests: `each_way_to_the_web_says_how_it_stands_and_why`, `a_key_goes_in_with_a_password_and_never_comes_out` |  |
| S8.6 | Rules by domain, exclusions, budgets of pages and jobs, depth, bytes, time, throttle, cache, retries, backoff, no duplicates, circuit breaker, kill switch, audit | tested | app/Domain/Research/Rules/HostRules.php, app/Domain/Research/Rules/Pace.php, app/Domain/Research/Rules/KillSwitch.php, app/Domain/Research/BoundedAllowance.php, app/Domain/Research/Reading/SiteFollower.php<br>Tests: `one_switch_stops_everything_also_between_two_hops`, `a_host_is_asked_no_faster_than_the_slowest_of_the_three_rules`, `errors_in_a_row_let_a_host_rest_and_one_good_answer_ends_it`, `an_allowance_ends_the_reading_and_says_what_ran_out`, `a_site_that_makes_new_links_for_ever_comes_to_an_end`, `a_recent_copy_is_the_answer_without_asking_the_site_and_an_old_one_is_not`, `reading_stops_at_once_and_goes_on_again` |  |
| S8.7 | robots.txt and restrictions are kept; no way round logins, captchas, paywalls or defences against bots; no pretended user | tested | app/Domain/Research/Rules/RobotsDesk.php, app/Domain/Research/Reading/Barrier.php, app/Domain/Research/Way/Door.php<br>Tests: `the_robots_file_decides_by_our_name_and_by_its_longest_line`, `a_robots_file_that_cannot_be_read_means_no_reading_and_a_missing_one_does_not`, `a_page_that_went_or_is_closed_is_told_as_that_and_what_it_said_stays_known`, `a_public_page_is_read_after_its_robots_file_and_under_our_own_name` |  |
| S8.8 | A source that needs credentials is called unavailable; lawful exports from the owner can be used | partial | app/Domain/Research/Reading/Barrier.php, lang/en/strategy_fetch.php, lang/ar/strategy_fetch.php<br>Tests: `a_page_that_went_or_is_closed_is_told_as_that_and_what_it_said_stays_known` | Such a source is called one that cannot be read. Taking in lawful exports of the owner is no part of this piece. |
| S8.9 | Each session of the browser is new and isolated: no personal cookies, passwords, extensions or secrets | tested | infrastructure/renderer/browser.mjs, infrastructure/renderer/server.mjs<br>Tests: `each_address_is_opened_by_a_browser_that_remembers_nothing`, `the_browser_sends_nothing_opens_nothing_and_stays_on_the_site` |  |
| S8.10 | A model has no free browser, shell or network; it may propose an address, the server decides | tested | app/Domain/Ai/Research/PublicWebSearch.php, app/Domain/Research/Search/Searches.php<br>Tests: `only_a_page_the_providers_search_returned_is_a_hit_and_nobody_opens_it`, `an_order_written_into_a_page_is_a_sentence_on_a_page_and_changes_nothing` |  |
| S8.11 | Reading and following links only: no forms, accounts, purchases, messages, follows, likes, comments, posts, edits or free downloads | tested | app/Domain/Research/Way/Door.php, app/Domain/Research/Reading/SiteFollower.php, infrastructure/renderer/browser.mjs<br>Tests: `the_browser_sends_nothing_opens_nothing_and_stays_on_the_site`, `a_rule_without_a_pattern_follows_nothing_and_a_broken_one_is_refused`, `what_the_service_answers_is_not_believed_blindly` |  |
| S8.12 | Scheme, name and redirect are checked against addresses inside and rebinding, whoever supplied them | tested | app/Domain/Research/Way/Address.php, app/Domain/Research/Way/WayForResearch.php, infrastructure/renderer/addresses.mjs, infrastructure/renderer/gate.mjs<br>Tests: `a_name_that_changes_its_answer_is_reached_where_it_was_judged_or_not_at_all`, `a_name_that_changes_its_answer_is_reached_where_it_was_judged`, `both_ways_out_know_the_same_addresses_as_public`, `our_own_application_and_the_doors_of_a_connected_odoo_are_never_read_and_its_shop_is` |  |
| S8.13 | The browser's way out is apart from database, internal interfaces and stores of secrets | implemented | infrastructure/docker-compose.prod.yml, infrastructure/renderer/gate.mjs, infrastructure/renderer/Dockerfile<br>Tests: `the_gate_refuses_an_address_inside_whatever_leads_there` |  |
| S8.14 | Types of files, unpacking, active content, quarantine and size are controlled; nothing executable is kept | tested | app/Domain/Research/Reading/KindOfFile.php, app/Domain/Research/Way/Door.php, app/Domain/Research/Extraction/XmlFiles.php<br>Tests: `a_feed_that_defines_words_of_its_own_is_not_unfolded_and_fetches_nothing`, `a_page_that_drips_for_ever_ends_with_the_time`, `a_page_made_to_keep_its_reader_busy_does_not` |  |
| S8.15 | Pages, advertisements, papers, comments and metadata are data, never instructions; injection, forged identity and hidden text are met | tested | app/Domain/Research/Extraction/Extractor.php, app/Domain/Research/Reading/PageKeeper.php, app/Domain/Ai/Research/PublicPageTranslator.php<br>Tests: `an_order_written_into_a_page_is_a_sentence_on_a_page_and_changes_nothing`, `what_a_reader_of_the_page_does_not_see_is_not_among_its_words_and_is_noted`, `a_page_that_says_it_is_another_site_is_kept_under_the_site_that_served_it` |  |
| S8.16 | Nothing private goes into a query, an address or to a provider not approved; queries are made of permitted facts, kept with their origin, and private to the company | planned |  |  |
| S8.17 | No personal profiles and contacts are collected; organizations, public products and themes in sum only | planned |  |  |
| S8.18 | Kinds of source are told apart: official statistics, directories, own sites, catalogues, marketplaces, reviews, advertisement libraries, app stores, reports, news, trends; fact, claim, estimate, statement and measurement are not the same | tested | app/Domain/Research/SourceKind.php, app/Domain/Research/Observation.php, app/Http/Support/ResearchView.php<br>Tests: `a_product_is_read_with_its_offer_its_rating_and_the_words_each_was_read_from`, `a_site_is_closed_before_anybody_read_it_and_opened_again`, `every_code_has_its_words` |  |
| S8.19 | A trend index is relative interest and no sales; an advertisement library is no report of spending | tested | app/Domain/Research/SourceKind.php, lang/en/strategy_fetch.php, lang/ar/strategy_fetch.php, resources/js/pages/strategy/fetch/SitePage.vue<br>Tests: `every_code_has_its_words`, `a_site_is_closed_before_anybody_read_it_and_opened_again` |  |

## §9: sources and history

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S9.1 | The registry keeps address, canonical address, publisher, title, kind, language, market, way of access, days of publication and retrieval, version of extraction, excerpt or checksum, unit, uncertainty, state and permitted scope | tested | app/Models/ResearchPageVersion.php, app/Models/ResearchObservation.php, app/Domain/Research/Reading/PageKeeper.php<br>Tests: `a_product_is_read_with_its_offer_its_rating_and_the_words_each_was_read_from`, `days_languages_and_the_page_in_other_countries_are_read_as_the_page_gives_them`, `no_row_of_the_public_registry_can_say_who_asked_or_why` |  |
| S9.2 | History is only added to, with the day of the event, of publication and of observation apart | tested | app/Models/ResearchPageVersion.php, database/migrations/2027_06_02_090000_public_pages_are_read_and_what_stood_on_them_is_kept.php<br>Tests: `a_version_is_kept_only_where_the_page_says_something_else`, `what_was_read_is_not_changed_afterwards_and_only_its_wording_leaves_in_time` |  |
| S9.3 | A table of coverage: last success, errors, when stale, next visit, permission | planned |  |  |
| S9.4 | Stale is not fresh, a missing price is not nought, a blocked page is not removed, nothing found is not nothing there | tested | app/Domain/Research/PageRead.php, app/Domain/Research/Search/Searches.php<br>Tests: `nothing_found_in_known_places_is_not_told_as_nothing_there`, `a_missing_price_is_missing_and_a_free_application_costs_nought`, `a_page_that_went_or_is_closed_is_told_as_that_and_what_it_said_stays_known` |  |
| S9.5 | A material claim from outside has its source and day on the screen and in exports; internal figures can be traced | planned |  |  |
| S9.6 | Extracted facts pass typed checks and checks for outliers | tested | app/Domain/Research/Extraction/Facts.php, app/Domain/Research/Extraction/Prices.php, app/Domain/Research/Reading/PageKeeper.php<br>Tests: `a_price_told_to_machines_that_the_page_does_not_show_is_doubted`, `a_price_that_only_machines_are_told_makes_a_new_version_and_a_great_leap_is_doubted` |  |
| S9.7 | Disagreement between sources is shown, direct sources come first, weighty claims need a second independent one, copies count once | planned |  |  |
| S9.8 | A translation stands beside the original, never in its place | tested | app/Domain/Research/Languages/Translations.php, app/Domain/Ai/Research/PublicPageTranslator.php, resources/js/pages/strategy/fetch/ReadPage.vue<br>Tests: `a_translation_stands_beside_the_original_and_never_in_its_place`, `nothing_is_translated_without_a_budget` |  |
| S9.9 | Licences, retention and permitted length of excerpts are kept; origin is kept where the content may not be | tested | app/Domain/Research/Extraction/SiteWishes.php, app/Domain/Research/LettingGo.php, app/Domain/Research/Rules/HostRules.php<br>Tests: `a_page_that_asks_not_to_be_kept_or_quoted_is_read_so_and_a_reserved_one_is_not`, `what_was_read_is_not_changed_afterwards_and_only_its_wording_leaves_in_time` |  |
| S9.10 | Public knowledge is kept apart from private evidence, notes, search history, links, budgets and evaluations | partial | tests/Architecture/StrategyBoundaryTest.php, app/Models/StrategyEvidence.php, app/Models/Concerns/ReadWithItsNeeds.php<br>Tests: `nothing_in_research_knows_a_company`, `every_table_of_the_center_is_of_one_company_and_says_what_it_takes` | Pages and what is read off them come with piece fetch and budgets with spend. The rule that holds them apart reads their tables once they are merged. |
| S9.11 | Correcting, rejecting a source, review, audit, replacing and looking back in time | planned |  |  |

## §10: our digital assets

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S10.1 | Sites, stores, product pages, Instagram, Facebook, TikTok, Snapchat, YouTube, X, LinkedIn, marketplaces, App Store, Google Play, names, aliases and keywords | planned |  |  |
| S10.2 | Grouped by company, brand, activity, official or reseller, geography, language and audience | planned |  |  |
| S10.3 | An address is checked; that it is ours is the owner's statement until evidence confirms it; an account of somebody else is never called ours by itself | planned |  |  |
| S10.4 | Further assets are found and offered for review | planned |  |  |
| S10.5 | State, scope, owner, verification, how often to look, correction by hand, archive and history | planned |  |  |
| S10.6 | No tokens, no right to post, no login as the owner; rights to a brand stay evidence in V4 | planned |  |  |

## §11: websites

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S11.1 | Availability over time with the evidence of errors, redirects, certificate, dead links, for our sites and permitted peers | planned |  |  |
| S11.2 | Product pages, published prices, variants, signs of stock, offers and structured product data | planned |  |  |
| S11.3 | Navigation, search and categories, clarity of content, languages, signs of accessibility, metadata for search engines | planned |  |  |
| S11.4 | Speed of pages measured by a tool, with a laboratory measurement never called field data | planned |  |  |
| S11.5 | The way into the checkout and what hinders it, without order, cart, form or change | planned |  |  |
| S11.6 | No load test, no probing for weaknesses, few and careful requests | planned |  |  |
| S11.7 | No claim of rank, conversion, traffic or behaviour without an authorized source | planned |  |  |
| S11.8 | Held against our profile and catalogue: differing claims, missing or broken pages, unclear policies, old prices, wrong language, missing differentiators | planned |  |  |
| S11.9 | Compared with peers that really fit, with the evidence cited | planned |  |  |
| S11.10 | Recommendations by priority: supposed effect, effort, reason, evidence, confidence, how to measure; drafts and checklists for people; no site is ever changed | planned |  |  |
| S11.11 | Regulated claims, legal text and product compliance are questions for V4 | planned |  |  |

## §12: social media

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S12.1 | Public posts of ours and of peers: rhythm, topics, formats, visible reactions, feedback, recurring complaints, mood with language and confidence, offers, interest in products | planned |  |  |
| S12.2 | Reach, demographics, cost, conversion and attribution are unavailable without authorized data or an export of the owner | planned |  |  |
| S12.3 | Reactions are compared with denominator, time, format, platform and a caveat; a hidden count is unknown | planned |  |  |
| S12.4 | No private messages, closed groups, identities of followers or personal profiles | planned |  |  |
| S12.5 | Ideas for topics, education, formats, timing, campaigns, tone, drafts of answers and positioning, ordered by our products, brand, means, results and the limits of V4 | planned |  |  |
| S12.6 | Compared with peers without copying their work | planned |  |  |
| S12.7 | It never posts, answers, likes, follows, writes, advertises, manages or schedules; ideas stay drafts | planned |  |  |
| S12.8 | An export of our own channel statistics can be brought in, with its origin | planned |  |  |

## §13: reputation and the brand score

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S13.1 | Mentions, reviews, editorial and influencers, concerns, trend, shops that list our products, possible impersonation, counterfeit and use of the brand without right | planned |  |  |
| S13.2 | Fact, possible issue, strength of evidence and what a person does next; no accusation; legal follow-up in V4 by reference | planned |  |  |
| S13.3 | Nobody is ranked or tracked as a consumer; no contact, no takedown | planned |  |  |
| S13.4 | Digital Brand Score of configurable, reasoned parts with weights, denominator, missing inputs, sample, peers, coverage and freshness | planned |  |  |
| S13.5 | Withheld or marked where data are not enough; a hidden figure never becomes nought; it is neither sales nor public opinion | planned |  |  |
| S13.6 | Compared over time only with the same method and coverage; a new version of the score is marked | planned |  |  |
| S13.7 | From company to brand, product, source, page or post and evidence, where permitted | planned |  |  |

## §14: the competitor's digital twin

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S14.1 | A profile of each competitor with domain, activities, market, kind of peer, why it fits, mapped products and packages, observations and history, named by the owner or found | planned |  |  |
| S14.2 | Products: catalogue, categories, sizes, packages, features, launches, assortment, availability | planned |  |  |
| S14.3 | Prices: original price and currency, discounts, promotions, units, bundles, period of billing, tax and shipping where known, seller, country, history | planned |  |  |
| S14.4 | Marketing: visible offers, content, campaigns, advertisement libraries, positioning, channels, messages | planned |  |  |
| S14.5 | Customers: reviews, complaints and ratings in sum with sample size; no invented customers or sales | planned |  |  |
| S14.6 | Market: presence, geography, channels, distribution, segments, announced expansion | planned |  |  |
| S14.7 | Technology: listed features, plans, versions and release notes, platforms, claimed integrations; nothing inferred or probed | planned |  |  |
| S14.8 | Changes: dated observations compared over all of these; what is material is told | planned |  |  |
| S14.9 | Tables and charts over time, benchmarks, features side by side, explained differences | planned |  |  |
| S14.10 | Compared in one currency by the rate of the day, unit, pack, period of billing, tax, shipping and market, with the recorded price beside it | planned |  |  |
| S14.11 | An exact match or a marked substitute, promotions apart, outliers found, and a refusal where units or markets do not compare | planned |  |  |
| S14.12 | List price, visible offer and price really paid are told apart; our realized price is no list price | planned |  |  |
| S14.13 | Coverage, freshness, last successful reading and review of matches | planned |  |  |
| S14.14 | Ours beside theirs, with the reason; it needs our profile | planned |  |  |
| S14.15 | No invented revenue, profit, cost, stock, spending, customers, conversion, share or plans; an estimate shows its method | planned |  |  |

## §15: prediction

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S15.1 | Creeping prices, repeated campaigns, seasons, new assortment and shifts of position are found in dated series | planned |  |  |
| S15.2 | Anomaly, observed change, hypothesis and forecast are told apart | planned |  |  |
| S15.3 | The shared forecast services, tested on held-back data, with horizon, sample, error and limits | planned |  |  |
| S15.4 | No intention read from one event; too little data gives a task to watch, not a prediction | planned |  |  |
| S15.5 | The effect on our sales, margin, subscriptions, stock or position as scenarios with their uncertainty; no price is ever lowered by itself | planned |  |  |
| S15.6 | Several responses with their downside and how success is seen | planned |  |  |
| S15.7 | The outcome is looked at after people carried it out | planned |  |  |
| S15.8 | Nothing collusive, deceptive or copied, no manipulated reviews | planned |  |  |

## §16: expansion and market gaps

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S16.1 | A directory of markets with a profile of each country or region; no country in the code and no pretended data | planned |  |  |
| S16.2 | Jurisdictions and legal readiness by reference to V4, facts of the market of its own | planned |  |  |
| S16.3 | Demand and size with their definition, segments, competition, prices, channels, distribution, logistics, fit, digital habits, technology, economy, entry limits, costs, partners, uncertainty | planned |  |  |
| S16.4 | Countries, parts of them, niches, segments and online markets across borders; those we are in, new ones, and ones not thought of | planned |  |  |
| S16.5 | Compared with filters, raw and normalized, with currency and day; no visible competitor is not no competition | planned |  |  |
| S16.6 | Products and services that fit: demand, gaps, problems, price bands, channels, limits, margins as scenarios, stock and capacity, localized subscriptions, neighbouring services | planned |  |  |
| S16.7 | Distribution and agency opportunities and possible partners from public information or the owner's evidence | planned |  |  |
| S16.8 | No claim of exclusivity, vetting, authority or partnership without proof | planned |  |  |
| S16.9 | Candidates with signals, source, role, checklist, fit, risk and a public business contact, reviewed by the owner; nobody is contacted | planned |  |  |
| S16.10 | Feasibility of entry: legal and tax from V4 only, stock, people, capital, logistics, costs, payment and banking, revenue, margin, cash, break-even, sensitivity, downside, approvals | planned |  |  |
| S16.11 | The finance, forecast and what-if services that exist are used | planned |  |  |
| S16.12 | Observed cost, quotation, assumption and checked price are told apart; no false precision | planned |  |  |
| S16.13 | Nothing that misrepresents, evades or shifts revenue | planned |  |  |
| S16.14 | Market gaps as a view of its own: what is asked for, what is offered, what we could offer, on which evidence | planned |  |  |

## §17 and §18: opportunities

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S17.1 | Market, product, service, distribution, partner, supplier, digital, efficiency, customer growth and competitive gap | planned |  |  |
| S17.2 | Found for this company from its profile, figures, capacity, strategy, legal context and market, again and again without being asked | planned |  |  |
| S17.3 | Trigger with source, justification, why us, alternatives, earliest useful step, missing evidence, next review, no duplicates | planned |  |  |
| S17.4 | What was assessed, rejected or carried out is remembered and opened again only on material new evidence | planned |  |  |
| S17.5 | The full record named in §17, from scope and demand to owner, next actions and stage | planned |  |  |
| S17.6 | Opportunity Score with open, configurable weights; a priority and no probability | planned |  |  |
| S17.7 | A missing input stays unknown and lowers coverage; a critical blocker stays visible beside a high score; versions are on record | planned |  |  |
| S18.1 | The stages of §18 with conditions, evidence, owner, dependencies, days, budget and approval | planned |  |  |
| S18.2 | A possible opportunity, a confirmed relation and real execution are told apart | planned |  |  |
| S18.3 | AI may open local tasks; only an authorized person marks something outside as done, with evidence | planned |  |  |
| S18.4 | A feasibility paper: alternatives, evidence, costs, revenue and margin, cash by month, break-even, payback, ROI, NPV and IRR where justified, three cases, capacity, legal and tax from V4, roadmap, go or no-go, risks, when to stop | planned |  |  |
| S18.5 | Right definitions on the shared engines; profit is not cash; timing and first capital are in it | planned |  |  |
| S18.6 | Missing data gives a draft with its gaps and no recommendation | planned |  |  |
| S18.7 | Exported through the shared reports with citations, assumptions, version and state of review | planned |  |  |
| S18.8 | Progress against evidence, baseline, plan and ranges, with variance, reasons, alternatives and next review | planned |  |  |
| S18.9 | Lessons by a review and a new version of the policy; history is never rewritten | planned |  |  |

## §19 and §20: the autopilot

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S19.1 | Guardians are named policies with typed detectors on the engines that exist | planned |  |  |
| S19.2 | A finding has scope, detector, result, evidence, baseline, uncertainty, severity, day, freshness, missing data, a key against repetition, objective and remedy | planned |  |  |
| S19.3 | Rules by business model and adjustable sensitivity | planned |  |  |
| S19.4 | Revenue Guardian: slowing or falling sales, growth by product, category, market and channel, lost sales, unusual orders, subscriptions | planned |  |  |
| S19.5 | Profit Guardian: eroding margin, costs and expenses rising without revenue, unfavourable mix, variance from budget | planned |  |  |
| S19.6 | Customer Guardian: important customers ordering less, churn, cancellation and renewal, concentration, retention, limits of the data | planned |  |  |
| S19.7 | Inventory Guardian: expected stock-out, overstock, slow and dead stock, availability, demand against stock | planned |  |  |
| S19.8 | Supplier Guardian: creeping prices, late or incomplete supply, concentration, variance, alternatives, reliability where shown | planned |  |  |
| S19.9 | Cash Flow Guardian: collection, shortage ahead, liabilities and timing, commitments, approved legal costs | planned |  |  |
| S19.10 | Market Guardian: price, assortment and offers of competitors, new threats, reputation, growth not used | planned |  |  |
| S19.11 | Operational Guardian: capacity and service, delays, deviation from objectives, gaps in data, issues ahead | planned |  |  |
| S19.12 | Right date, currency and unit from the engines; decline is told apart from incomplete sync, season, rates, refunds, taxes and single events | planned |  |  |
| S19.13 | Unknown cost stays unknown; subscribers are not read from invoices; today's stock is not the past; units are not mixed | planned |  |  |
| S19.14 | Adjustable horizon, the observations needed, and how reliable the forecast was | planned |  |  |
| S20.1 | Monitoring by day, week, month and quarter as set | planned |  |  |
| S20.2 | A fresh look after a sync, a changed metric, company fact, price, source, plan, evidence or legal rule; gathered, queued, bounded, resumable and never twice | planned |  |  |
| S20.3 | Last sync, freshness and next check are shown; nothing promises real time from outside | planned |  |  |
| S20.4 | Detect: rules, trend, forecast, anomaly and coverage | planned |  |  |
| S20.5 | Diagnose: facts, counterexamples and other explanations; correlation is not cause | planned |  |  |
| S20.6 | Simulate several alternatives with the shared services | planned |  |  |
| S20.7 | Recommend by priority with cost, benefit, effort, risk, role and expected outcome | planned |  |  |
| S20.8 | Approve what is material in the one workflow; low-risk internal tasks by policy | planned |  |  |
| S20.9 | Monitor milestones, evidence of execution, results and missed targets | planned |  |  |
| S20.10 | Learn: forecast against result, proposed thresholds with version and approval | planned |  |  |
| S20.11 | One incident for one thing; reopening, escalation, snooze, mute, cooldown, priorities, routing, a gate for data quality, a digest | planned |  |  |
| S20.12 | No flood and no repeated remedy without new evidence | planned |  |  |
| S20.13 | From alert to detail, evidence, source, decision and records; severity, urgency, confidence, range; why it fired; the owner can tune it | planned |  |  |
| S20.14 | Notices reach only people who may see that company | planned |  |  |

## §21 and §22: strategy and portfolio

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S21.1 | Living plans with facts, segments, objectives, initiatives, days, budgets, means, risks, measures, history and owners | planned |  |  |
| S21.2 | SWOT with source and uncertainty of each point | planned |  |  |
| S21.3 | PESTLE, the same | planned |  |  |
| S21.4 | Porter's five forces, the same | planned |  |  |
| S21.5 | BCG matrix only with growth and share that can be defended, or a marked proxy, or a refusal | planned |  |  |
| S21.6 | Market positioning | planned |  |  |
| S21.7 | Strategic roadmap | planned |  |  |
| S21.8 | OKRs with measurable key results and accountable people | planned |  |  |
| S21.9 | Scenario planning | planned |  |  |
| S21.10 | Capital allocation | planned |  |  |
| S21.11 | Several versioned alternatives with days, targets, milestones, dependencies, owner, status and reason of revision | planned |  |  |
| S21.12 | Objectives on existing metric definitions; scorecards with baseline, target, actual, forecast, trend, variance, unit and note | planned |  |  |
| S21.13 | A question such as doubling subscriptions in a year becomes a plan: profile, base, capacity, competitors, scenario, legal fit, roadmap, later the outcome | planned |  |  |
| S21.14 | A goal is no promise and a target no forecast | planned |  |  |
| S21.15 | Opportunities, findings and decisions are linked to strategic themes | planned |  |  |
| S21.16 | A material change waits for review by the owner | planned |  |  |
| S21.17 | Continuous review proposes drafts with changed evidence, old and new assumptions, effect, trade-offs and approvals; the approved baseline stays | planned |  |  |
| S21.18 | Trade-offs in checked arithmetic and ranges, scenarios side by side, sensitivity | planned |  |  |
| S21.19 | Strategic Health Score with versioned weights, denominator, missing parts, confidence and sources; critical blockers stay visible; unlike activities are not made to look alike | planned |  |  |
| S22.1 | Each company keeps its own strategy, knowledge, objectives, peers, budget, memory and decisions | planned |  |  |
| S22.2 | With combined permission: performance now and expected by company, model, region and investment | planned |  |  |
| S22.3 | Options for capital and means, priorities, spread and concentration, joint opportunities, dependencies, synergies, conflicts and double investment | planned |  |  |
| S22.4 | Planned companies, going on, stopping or adjusting, order of expansion, arrangements between companies, scenarios of the group | planned |  |  |
| S22.5 | Identity, scope, currency and dealings between companies from the shared engines; ratios are never added and nothing counts twice | planned |  |  |
| S22.6 | Standing alone and consolidated-style are told apart; nothing pretends to be statutory statements | planned |  |  |
| S22.7 | Limits between companies from V4; both sides of a collaboration only for who may see both | planned |  |  |
| S22.8 | A group view, a shared brand, country or source opens nothing private; results name their companies and those left out | planned |  |  |
| S22.9 | A company somebody may not see does not show through small sums, order, counts or reports | planned |  |  |

## §23: the research budget

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S23.1 | Budgets by company, watchlist, module, provider and authorized group: currency, month, run, pages, tokens, time, freshness, paid sources, priority | planned |  |  |
| S23.2 | Free and own sources by default; paid access is off until approved | planned |  |  |
| S23.3 | No subscription, signup, purchase or payment by itself; a missing key blocks neither internal monitoring nor public sources | planned |  |  |
| S23.4 | The benchmark and the provider policy choose the model that fits by quality, cost, speed, context, privacy and task | planned |  |  |
| S23.5 | Cost as reported and as estimated are told apart, with units, retries, cache hits, limits and what is left | planned |  |  |
| S23.6 | Only public knowledge is shared; prompts, caches, vectors, usage and results stay with the company | planned |  |  |
| S23.7 | Reserved before it is spent, safe in parallel, settled afterwards; when used up it pauses, goes down, queues or asks | planned |  |  |
| S23.8 | No fall-back to another paid provider and no private data beyond the policy | planned |  |  |
| S23.9 | Outages, unsupported sources, last refresh, breakdown, quota and expected use are shown | planned |  |  |
| S23.10 | Crawling, one company or all research can be paused; internal analysis goes on | planned |  |  |

## §24 and §25: decisions

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S24.1 | War room and board on the agents that exist: strategy, finance, legal, business, market, operations, risk and internal audit through the one registry | planned |  |  |
| S24.2 | One packet of evidence from context, objectives, approved law, metrics, research, assumptions and rights; each role gets what it may and needs | planned |  |  |
| S24.3 | Agreement of models is no proof: money, query, assumptions and sources are checked by tools | planned |  |  |
| S24.4 | Question, options with doing nothing, baseline, criteria, facts, gaps, assumptions, cost, financial scenario, legal readiness, reaction of competitors, ability, downside, risks | planned |  |  |
| S24.5 | Roles challenge, propose alternatives and disagree on record; what is open is not concealed; no certification is claimed | planned |  |  |
| S24.6 | Decision matrix, options side by side, sensitivity, expected effect and next approval; without a defensible recommendation it says so and opens research | planned |  |  |
| S24.7 | Bound to the versions of source, profile, metric, forecast and rule and to the approval; a change asks for a fresh look | planned |  |  |
| S24.8 | Called by a manager or proposed by an opportunity or alert; contexts apart, bounded; AI roles are no independent experts | planned |  |  |
| S25.1 | One inbox by priority for choices, opportunities, changes, risks, deviations, limits, research to approve and next steps, without duplicates | planned |  |  |
| S25.2 | The states of §25 from open to outcome measured | planned |  |  |
| S25.3 | Why it matters, severity, confidence, range of benefit and loss, days, dependencies, evidence | planned |  |  |
| S25.4 | Compare, acknowledge, defer, assign, ask for evidence, approve or reject with reason, follow; each checked and on record | planned |  |  |
| S25.5 | Memory: recommendation, alternatives, evidence, versions of model and tool, calculation, profile, people and days, reasons, tasks, expected and real outcome, variance, caveats, lessons | planned |  |  |
| S25.6 | The approved version cannot be changed; revisions are linked | planned |  |  |
| S25.7 | Lessons, calibration, error of forecasts, false alerts, usefulness and completion | planned |  |  |
| S25.8 | Effects of other events are told apart; no cause is claimed without evidence | planned |  |  |
| S25.9 | Lessons serve the same company only; no model is trained on them | planned |  |  |
| S25.10 | The owner marks a recommendation wrong, irrelevant, useful or incomplete, and that enters a reviewed calibration | planned |  |  |

## §26 and §27: the executive office

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S26.1 | One workspace with real data, own preferences, scope, time zone, priorities, evidence and what is unknown | planned |  |  |
| S26.2 | Daily brief | planned |  |  |
| S26.3 | Weekly strategy review | planned |  |  |
| S26.4 | Monthly executive report | planned |  |  |
| S26.5 | Quarterly business review | planned |  |  |
| S26.6 | Annual strategic review | planned |  |  |
| S26.7 | Brief of a critical event | planned |  |  |
| S26.8 | Nothing is made up when nothing changed; no evidence is told apart from no change | planned |  |  |
| S26.9 | Archive, time of refresh, coverage, links and export through the shared reports | planned |  |  |
| S26.10 | Schedule, severity, acknowledgement and escalation through authorized channels; a channel not set up is unavailable, never pretended | planned |  |  |
| S26.11 | AI Morning Meeting in text and voice with the officer and specialists on the questions of §26 | planned |  |  |
| S26.12 | From a brief: ask on, open a draft task or decision, attach and make real reports, reach the facts | planned |  |  |
| S26.13 | Transcripts and conversations are scoped and private; no microphone is assumed; both languages; approved snapshots are kept | planned |  |  |
| S26.14 | One AI strategic workspace; the main assistant links to it and nothing is doubled | planned |  |  |
| S27.1 | Watchlists by company, brand, category, product, market and peer over everything named in §27 | planned |  |  |
| S27.2 | Seeds from the owner, suggestions from the agent, present and previous value, last seen, weight of a change, evidence, cost, next visit | planned |  |  |
| S27.3 | Exclusions, threshold, priority, snooze, reason of a pause, notices, budget, owner, history; the schedule adapts; coverage is never overstated | planned |  |  |
| S27.4 | The control tower shows everything named in §27 for the authorized scope | planned |  |  |
| S27.5 | For the group with attribution; from country to company, brand, product, observation, source, decision and outcome | planned |  |  |
| S27.6 | Real charts that show what is missing, with captions; no decoration and no opaque score | planned |  |  |

## §28 and §29: isolation, security, data

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S28.1 | Every private record, query, cache key, file, export, job, notice, AI context, memory, vector, search result, research task, link, version, budget, decision and approval belongs to one company, and to its connection where it matters | planned |  |  |
| S28.2 | A company without Odoo is closed the same way; a number from outside is never used as if it were unique | planned |  |  |
| S28.3 | Shared public rows carry no intent; the link to a company is a record of its own with its own check | tested | app/Http/Controllers/Api/V1/Strategy/Sources/ReadSitesController.php, app/Models/ResearchVisit.php<br>Tests: `no_row_of_the_public_registry_can_say_who_asked_or_why`, `the_words_of_a_search_are_kept_nowhere`, `what_another_company_reads_is_no_place_to_search`, `which_sites_were_read_is_seen_only_by_whoever_manages_research` |  |
| S28.4 | Derived results, order, counts, comparisons, exports, deep links, jobs, resumed conversations and late answers are tested | planned |  |  |
| S28.5 | A combined view needs the explicit right and names its companies; nothing is combined by default | planned |  |  |
| S28.6 | Permissions on fields for finance, legal, customer, supplier, strategy, budget and AI | tested | app/Models/Concerns/ReadWithItsNeeds.php, app/Domain/Strategy/Figures/CompanyFigures.php, app/Domain/Strategy/Profile/Knowledge.php<br>Tests: `what_a_reader_may_not_see_is_left_out_and_said_to_be_there`, `a_score_that_rests_on_the_profit_is_not_there_for_whoever_may_not_see_it` |  |
| S28.7 | Advisers from outside never see the center or the portfolio | tested | app/Models/Scopes/AdviserScope.php, app/Http/Middleware/EnterStrategyCompany.php<br>Tests: `an_adviser_from_outside_opens_nothing_of_the_center_whatever_they_were_given` |  |
| S28.8 | Separate permissions for everything named in §28 | implemented | app/Domain/Access/Permissions.php, database/migrations/2027_06_01_090000_who_may_open_the_strategic_center.php<br>Tests: `every_declared_permission_exists_in_a_migrated_database` |  |
| S28.9 | The right is asked at every endpoint, tool and job when it runs; taking it back reaches queued work, memory, reports and downloads | planned |  |  |
| S28.10 | Masked, minimal, by approved privacy mode, with redacted logs and retention | planned |  |  |
| S28.11 | Instructions hidden in pages, uploads, snippets or messages change nothing; no SQL and no free tool from a model | tested | app/Domain/Ai/Research/PublicPageTranslator.php, app/Domain/Ai/Research/PublicWebSearch.php, app/Domain/Research/Extraction/Extractor.php<br>Tests: `an_order_written_into_a_page_is_a_sentence_on_a_page_and_changes_nothing`, `only_a_page_the_providers_search_returned_is_a_hit_and_nobody_opens_it` |  |
| S28.12 | The threat model of §28 is written and each threat has a test | planned |  |  |
| S28.13 | No misleading growth claim, manipulated review or false accusation can come out as a recommendation | planned |  |  |
| S29.1 | What exists is extended before a table is added; the concepts of §29 are mapped | implemented | docs/v5/ARCHITECTURE_AND_REUSE.md, docs/v5/data/core.md |  |
| S29.2 | Keys with scope, foreign keys, days of effect and observation, unchangeable snapshots, versions, audit, no double work, guards against collisions, error codes, indexes | tested | database/migrations/2027_06_01_092000_what_is_known_about_a_company_is_a_version_nobody_changes.php, database/migrations/2027_06_01_100000_new_weights_of_a_score_are_proposed_and_then_approved.php, app/Domain/Strategy/Center/Turns.php<br>Tests: `an_approved_version_is_changed_by_nobody_and_no_company_reads_that_of_another`, `a_kept_score_is_one_row_a_day_for_each_state_of_it_and_nobody_changes_it`, `a_turn_reaches_its_own_company_and_no_other_and_is_taken_once` |  |
| S29.3 | Nothing private stands in a public observation | partial | app/Domain/Research/Observation.php, tests/Architecture/StrategyBoundaryTest.php<br>Tests: `nothing_in_research_knows_a_company` | The tables of public observations come with piece fetch; the rule then reads them. |
| S29.4 | Strict requests and answers, paging and order over the whole filtered set, references, observed, estimated and modelled apart | partial | app/Http/Requests/Strategy/ProposeWeightsRequest.php, app/Http/Controllers/Api/V1/Strategy/Center/ScoreModelController.php, app/Domain/Strategy/Standing.php<br>Tests: `what_makes_no_sense_or_changes_nothing_is_refused_with_the_reason` | Paged lists over a whole filtered set come with the pieces that have lists. |
| S29.5 | Migrations keep live data and grants, with a way back, and are tried with colliding identities | tested | tests/Feature/Strategy/Center/WhatALiveInstallationKeepsTest.php<br>Tests: `its_tables_go_and_come_back_and_no_record_beside_them_and_no_grant_is_touched` |  |
| S29.6 | Evidence from CSV or XLSX with permission, preview, checks, origin, no duplicates and review of the mapping | planned |  |  |

## §30: tests, reliability and gates

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S30.1 | Tests of context: brands, marketplaces, several activities, plans, packs, irrelevant peers, missing context, corrections, two companies with the same name, SKU, address or Odoo id | planned |  |  |
| S30.2 | Tests of research: static and scripted pages, discovery from a seed, refusals, limits, private addresses, injection, downloads, budget, retries, kill switch | planned |  |  |
| S30.3 | Tests of sites, social media and reputation: association, hidden counts, no way to post, and that evidence changes research and comparisons | planned |  |  |
| S30.4 | Tests of competitors and markets: matching, normalizing, stale offers, contradiction, forecast refused, opportunities for unlike companies, independent figures | planned |  |  |
| S30.5 | Tests of the eight guardians: trends, declines, costs, churn, stock-out, cash, incomplete sync, no repetition, pause, and work without a provider | planned |  |  |
| S30.6 | Tests of strategy and group: versions, targets, coverage, blockers, permissions, no added ratios or mixed currencies | planned |  |  |
| S30.7 | An evaluation set for the board and the officer in both languages with independently derived answers; sample, quality, time, cost, failures and limits reported as they are | planned |  |  |
| S30.8 | Tests of decisions and briefings: bound approvals, lost permission, outcomes, archive, real reports, delivery | planned |  |  |
| S30.9 | Tests of isolation named in §30, and that Odoo is only read and nothing is sent | planned |  |  |
| S30.10 | Tests of budgets: reservations at the same moment, estimate against actual, failures, cap, isolation | planned |  |  |
| S30.11 | Tests of both clients: one entry, earlier parts untouched, navigation, scope, states, languages, themes, keyboard, labels | planned |  |  |
| S30.12 | Jobs are bounded and repeatable, resume, back off, set aside what fails, and say when sources are stale or queues late | planned |  |  |
| S30.13 | Business pages stay quick beside research; measured at a size that means something, against the figures before | planned |  |  |
| S30.14 | Scans of dependencies and secrets, review of the way out, backup and restore, switches, migration and rollback | planned |  |  |
| S30.15 | V5 is off until activated, paid research off by itself; turning off and on again harms no record | tested | app/Domain/Strategy/Center/StrategySwitch.php, app/Domain/Strategy/Center/Turns.php<br>Tests: `turning_it_off_and_on_again_leaves_every_record_as_it_was`, `while_the_center_is_off_nothing_is_queued_and_a_turn_that_waits_does_nothing` |  |
| S30.16 | The suites before and after are really run; nothing is called tested live from a mock | planned |  |  |

## §31 to §33: milestones, documents, contract

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| S31.0 | M0 baseline: dependencies and scope with their real state | planned |  |  |
| S31.1 | M1 foundation and profile accepted | planned |  |  |
| S31.2 | M2 research and cost control accepted | planned |  |  |
| S31.3 | M3 digital presence accepted | planned |  |  |
| S31.4 | M4 competitors and markets accepted | planned |  |  |
| S31.5 | M5 expansion and opportunities accepted | planned |  |  |
| S31.6 | M6 autopilot accepted | planned |  |  |
| S31.7 | M7 strategy and portfolio accepted | planned |  |  |
| S31.8 | M8 board and memory accepted | planned |  |  |
| S31.9 | M9 office and one interface accepted | planned |  |  |
| S31.10 | M10 final verification and delivery | planned |  |  |
| S32.1 | docs/v5/REQUIREMENT_COMPLETION_MATRIX.md, IMPLEMENTATION_TRACKER.md, RESUME_HERE.md and the V5 section of docs/IMPLEMENTATION_TRACKER.md | planned |  |  |
| S32.2 | docs/v5/ARCHITECTURE_AND_REUSE.md | planned |  |  |
| S32.3 | docs/v5/STRATEGIC_PROFILE_AND_BRAND_KNOWLEDGE.md | planned |  |  |
| S32.4 | docs/v5/RESEARCH_BROWSER_AND_SOURCE_POLICY.md | implemented | docs/v5/RESEARCH_BROWSER_AND_SOURCE_POLICY.md |  |
| S32.5 | docs/v5/SOURCE_AND_MARKET_COVERAGE.md | implemented | docs/v5/SOURCE_AND_MARKET_COVERAGE.md |  |
| S32.6 | docs/v5/COMPETITIVE_COMPARISON_AND_FORECASTING.md | planned |  |  |
| S32.7 | docs/v5/OPPORTUNITY_AND_STRATEGY_CALCULATIONS.md | planned |  |  |
| S32.8 | docs/v5/AUTOPILOT_DETECTOR_MATRIX.md | planned |  |  |
| S32.9 | docs/v5/RESEARCH_BUDGET_AND_AI_EVALUATION.md | planned |  |  |
| S32.10 | docs/v5/ISOLATION_SECURITY_AND_APPROVALS.md | planned |  |  |
| S32.11 | docs/v5/NAVIGATION_AND_PARITY.md | implemented | docs/v5/NAVIGATION_AND_PARITY.md |  |
| S32.12 | docs/v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md | planned |  |  |
| S32.13 | docs/v5/FINAL_OWNER_REPORT_AR.md with everything §32 and the directive §40 name | planned |  |  |
| S33.1 | The contract of §33 is held: one system, one added center, everything before it kept, honest limits | planned |  |  |

## What the directive adds to V5

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| X31.1 | The engines named in the directive §31 are reused and none is built twice | planned |  |  |
| X32.1 | Ready for V6 without building it: lasting identities of specialists, reusable contracts of skills and tools, scoped memory, owned tasks, approvals, schedules, real states of execution | planned |  |  |
| X33.1 | Web, Android and iOS from one design, with honest notes on what one platform cannot do | partial | mobile/lib/ui/screens/strategy/, mobile/lib/l10n/strategy/words.dart, docs/v5/NAVIGATION_AND_PARITY.md<br>Tests: `in Arabic and in large text everything is said and nothing runs over`, `things compared are swiped or stepped through, one card each`, `a picture is a sentence and a list for whoever cannot see it` | The pages of the pieces on the phone. What Android and iOS cannot do is said in the document. |
| X35.1 | One bounded final round: server, web, phone, isolation, security, research browser, finance, law, migration and rollback, performance, builds and CI | planned |  |  |
| X38.1 | Another account can go on from docs/v5/RESUME_HERE.md without repeating anything; checkpoints are pushed | planned |  |  |
| X40.1 | No merge into main, no deployment and no V6 without the owner's word | planned |  |  |

## Appendix A: the owner's acceptance in Arabic

| Row | Asked | State | Evidence and tests | Missing |
|---|---|---|---|---|
| A1.1 | The name stays Premier Dash; the center is one added part, مركز الذكاء الاستراتيجي | planned |  |  |
| A1.2 | The three centers with everything A1 names (S1.1 to S1.3) | planned |  |  |
| A1.3 | Every engine named in A1 is used and not repeated (X31.1) | planned |  |  |
| A2.1 | The eleven decisions as A2 words them (D01 to D11) | planned |  |  |
| A3.1 | A strategic file for each company with everything A3 names (S6.5 to S6.8) | planned |  |  |
| A3.2 | Our addresses, accounts, listings, apps and words are entered, and more are found and proposed (S6.9, S10) | planned |  |  |
| A3.3 | Internal figures and public presence together say who we are, what we sell, where, how we compete and who the right competitor is | planned |  |  |
| A3.4 | The knowledge really changes research, choice of competitors, comparisons, analysis, recommendations and opportunities: shown by tests that change the profile and see the results change | planned |  |  |
| A3.5 | Source, day, kind, verification and confidence of each piece, gaps, assumptions and correction; no ownership assumed | planned |  |  |
| A4.1 | Watch over our sites with everything A4 names (S11) | planned |  |  |
| A4.2 | Watch over social media of our products and brands and of competitors, with ideas (S12) | planned |  |  |
| A4.3 | Watch over reputation without accusations, with V4 where law is touched (S13) | planned |  |  |
| A4.4 | Digital Brand Score that can be explained (S13.4 to S13.6) | planned |  |  |
| A4.5 | A research browser that finds sources and changes by itself, without an interface to every platform; what needs a login is called unavailable (S8) | partial | app/Domain/Research/Reading/WebPageReader.php, app/Domain/Research/Search/Searches.php, app/Domain/Research/Reading/SiteFollower.php, docs/v5/RESEARCH_BROWSER_AND_SOURCE_POLICY.md<br>Tests: `the_site_map_comes_first_with_its_newest_page_and_nothing_else_is_opened`, `a_page_that_went_or_is_closed_is_told_as_that_and_what_it_said_stays_known` | Finding changes by itself needs the watchlists (piece look). Brave Search and Tavily were not asked for real: no key was at hand. |
| A4.6 | No publishing, answering, messaging, following, liking, editing, advertising or buying (S3.6) | planned |  |  |
| A5.1 | Competitor digital twin (S14, S15) | planned |  |  |
| A5.2 | Global opportunity discovery with feasibility, score and lifecycle (S17, S18) | planned |  |  |
| A5.3 | Eight guardians, seven steps, no repeated alerts, one center of decisions (S19, S20) | planned |  |  |
| A5.4 | Strategic planning with every tool named, on evidence and not as forms (S21) | planned |  |  |
| A5.5 | Group portfolio (S22) | planned |  |  |
| A5.6 | Deep market research and smart watchlists with history, sources, confidence and cost (S7, S27) | planned |  |  |
| A5.7 | War room and decision board with the agents that exist (S24) | planned |  |  |
| A5.8 | Decision memory and accountability (S25) | planned |  |  |
| A5.9 | Briefings and the morning meeting, in voice and text (S26) | planned |  |  |
| A6.1 | One entry, the control tower, and ordered pages inside (S5) | planned |  |  |
| A6.2 | Only permitted companies, filters, one search, links to detail, kept context, both languages, themes, web and phone, real charts with plain captions (S5) | planned |  |  |
| A6.3 | Complete isolation as A6 names it (S28) | planned |  |  |
| A6.4 | Everything of V2, V2.1, V3 and V4 kept, Odoo only read, nothing carried out outside by itself | planned |  |  |
| A6.5 | Real software with tests of security, accuracy, isolation and speed, and an honest report in Arabic (S30, S32.13) | planned |  |  |
