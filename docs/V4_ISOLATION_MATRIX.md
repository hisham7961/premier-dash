# How one company's legal records are kept from another

One row for each way to reach a record, with the tests that prove it is closed. Every row names a
test that exists: `SecurityDocumentsTest` reads this file and fails when one has gone, so a line
here cannot outlive its proof. What could go wrong, and what answers it, is in
[V4_THREAT_MODEL.md](V4_THREAT_MODEL.md).

The whole suite runs these tests on every change. To run this gate by itself:

```bash
scripts/isolation-gate.sh
```

Last run: 2026-12-22, 82 server tests passed (148,100 assertions) and 5 in the browser's suite, none failed.

## What the tests are made of

**Two of everything.** Two Odoo accounts whose numbers clash on purpose, two companies, two legal
entities, and one record of every kind for each. The reader holds every permission there is and one
of the two companies, so what stops them is the boundary and never a missing permission.

**The routes and the tables are found and not listed.** The walks read them from the router and from
the database. A page, a table, a job or a cached answer that somebody adds tomorrow is walked, or
asked about by name, without anybody remembering to add it here.

**Two experiments.** One changes everything a reader is not told and asks every page again. The
other gives another company a full set of records and asks every page again. In both, no answer may
move. This is what covers totals, orderings, counts and messages, which no list of routes can.

## The matrix

| # | The way in | What is held | Proven by |
|---|---|---|---|
| 1 | A table | Every private table is limited by its model, or is written down with what limits it | `EveryTableIsIsolatedTest::every_table_is_held_by_its_model_or_is_written_down_here`, `EveryTableIsIsolatedTest::a_private_legal_table_is_never_read_around_its_scope_without_saying_whose`, `LegalSchemaScopeTest::every_legal_scope_column_is_not_null` |
| 2 | A number in an address | Somebody else's record is answered like one that never was | `LegalEntityIsolationTest::every_legal_route_answers_for_somebody_elses_record_as_for_one_that_never_was`, `CompanyIsolationTest::fetching_another_companys_order_by_id_is_a_404_not_a_403` |
| 3 | A true number under the wrong entity | A record opens only under the entity it belongs to | `LegalEntityIsolationTest::a_record_is_never_opened_under_another_legal_persons_address` |
| 4 | A number in a question | An entity, a company, a period or a policy asked for by number opens no more than in an address | `LegalEntityIsolationTest::a_number_in_a_question_opens_no_more_than_one_in_an_address`, `LegalEntityIsolationTest::an_explicit_request_for_an_entity_the_reader_does_not_hold_resolves_to_nothing` |
| 5 | A country or an authority | Narrowing to a country is not a grant to what is filed in it | `LegalEntityIsolationTest::what_belongs_to_somebody_else_changes_nothing_a_reader_is_told`, `JurisdictionApiTest::removing_a_jurisdiction_in_use_answers_409_with_the_counts` |
| 6 | A permission | A door that needs a permission opens to nobody without it, and looking changes nothing | `RouteGroupPermissionTest::no_legal_door_opens_to_nobody_or_to_a_reader_who_holds_nothing`, `RouteGroupPermissionTest::being_allowed_to_look_changes_nothing_at_any_legal_door` |
| 7 | The view of a group | Several entities or companies together cost their own permission and are written down | `GroupViewTest::naming_several_entities_or_all_of_them_costs_the_permission_to_combine`, `GroupViewTest::a_group_view_reaches_nothing_its_reader_was_not_granted_one_by_one`, `ScopeSelectionTest::naming_several_companies_without_the_permission_is_refused` |
| 8 | An entity no company leads to | Without Odoo it is as closed as any other until somebody is let in. One whose company was left out of the dashboards stays with whoever was given it | `LegalEntityIsolationTest::a_standalone_entity_needs_a_direct_grant_and_is_invisible_without_one`, `LegalEntityAccessTest::whatever_a_person_was_given_is_shown_by_one_of_the_choices_they_have` |
| 9 | A match between a company and an entity | A match nobody verified, or one taken back, opens nothing | `LegalEntityIsolationTest::a_proposed_link_grants_nothing`, `LegalEntityIsolationTest::an_unlinked_link_grants_nothing` |
| 10 | Another Odoo account | A grant in one account does not reach the other, and equal numbers in both stay two records | `LegalEntityIsolationTest::a_grant_on_one_odoo_account_does_not_reach_the_other_accounts_legal_entity`, `IsolationGateTest::importing_one_account_does_not_overwrite_the_others_rows`, `ConnectionIsolationTest::the_same_sku_in_two_accounts_stays_two_products` |
| 11 | Search | Another entity's records are neither found nor counted, and a word that is withheld cannot be found by typing it | `LegalSearchTest::another_legal_persons_records_are_neither_found_nor_counted`, `LegalSearchTest::words_a_register_keeps_back_cannot_be_found_by_typing_them` |
| 12 | An order, a total or a count | What a reader is not told moves nothing else they are told | `LegalEntityIsolationTest::what_a_reader_is_not_told_changes_nothing_else_they_are_told`, `DimensionPermissionTest::every_dimension_in_the_registry_is_classified_as_gated_or_open` |
| 13 | A refusal | A refusal does not say what is in the way when it belongs to somebody else | `JurisdictionApiTest::removing_an_authority_that_issued_something_answers_409_with_the_counts`, `SharedScenarioScopeTest::the_author_loses_it_with_the_access_and_is_told_that_the_name_is_taken` |
| 14 | A report or an export | A file goes with the access to what is in it, at the moment of download | `LegalExportScopeTest::a_file_about_an_entity_goes_with_the_access_and_the_trail_says_whose_it_was`, `LegalExportScopeTest::a_file_about_several_entities_needs_each_of_them_and_the_permission_to_combine`, `ExportRevocationTest::a_file_covering_a_company_the_reader_has_lost_is_no_longer_downloadable` |
| 15 | A stored file | No address opens one by itself, and a file that was swapped is refused | `FilesLeaveByOneDoorTest::no_address_opens_a_stored_file_by_itself`, `LegalDocumentApiTest::the_download_refuses_bytes_that_no_longer_match_the_recorded_hash` |
| 16 | Access given to an adviser | It opens one entity with the papers and letters filed under its own companies and nobody else's, ends on its last day by itself, and closes at once when it is taken back | `LegalEntityAccessTest::a_colleague_is_let_in_by_name_and_reads_that_one_file_and_no_other`, `AccessEndsEverywhereTest::the_access_opens_what_is_filed_under_the_entitys_own_companies_and_nothing_else`, `LegalEntityAccessTest::access_ends_at_the_end_of_its_last_day_without_anybody_doing_anything`, `LegalEntityAccessTest::taking_access_back_closes_the_next_request_and_keeps_the_record_of_it` |
| 17 | Everything a person had already opened | List, page, file, notice, search and stored answer close together with the access | `AccessEndsEverywhereTest::every_way_in_closes_with_the_access` |
| 18 | Work done later | A job is handed numbers, reaches nothing until it is told for whom, and is judged by the access of the day it runs | `LegalQueuedScopeTest::a_worker_begins_with_no_legal_entity_and_reads_nothing_until_it_is_told_for_whom`, `LegalQueuedScopeTest::a_report_about_an_entity_is_not_made_once_the_access_has_ended_while_it_waited`, `WorkWithoutARequestTest::work_done_for_a_person_is_done_with_both_halves_of_their_access` |
| 19 | A cached answer | What depends on the reader says so in its key, the legal entities included | `CachedAnswersNameTheirReaderTest::what_depends_on_the_reader_says_in_its_key_what_they_may_reach`, `CachedAnswersNameTheirReaderTest::nothing_read_from_a_legal_record_is_kept_without_the_legal_scope_in_its_key`, `LegalEntityIsolationTest::the_cache_fingerprint_separates_two_readers_of_the_same_entity_set` |
| 20 | A late answer after a switch | The answer about the entity just left is dropped by the page | `legalScopeSwitch.test.mjs::the late answer of the entity just left is dropped`, `useResource.test.mjs::a payload that arrives after its own request was abandoned never becomes the data` |
| 21 | A notification | A notice about a company somebody has lost is gone from the list and is not sent | `NotificationRevocationTest::the_feed_drops_a_notification_for_a_company_the_reader_has_lost`, `PushScopeTest::a_push_is_not_sent_once_the_company_grant_is_withdrawn` |
| 22 | The assistant's lookups | They run as the person who asked, take no company from the model, and are kept back whole above the limit | `ToolRegistryTest::a_model_supplied_company_never_reaches_a_tool`, `LegalDataLeavesOnlyWithApprovalTest::a_lookup_that_is_over_the_limit_is_kept_back_whole`, `LegalDataLeavesOnlyWithApprovalTest::a_hosted_provider_receives_a_reference_and_never_the_name` |
| 23 | The assistant's memory | A stored answer is judged again each time it is read, by the entities it could have spoken of | `AiMemoryIsolationTest::a_turn_about_legal_records_is_judged_on_the_entities_it_could_have_spoken_of`, `AiMemoryIsolationTest::a_turn_whose_permission_the_reader_has_lost_is_withheld` |
| 24 | Words written by somebody outside | A file that gives orders reaches nothing the reader does not, even when the model obeys it, and an official text that does so is shown as one | `ObeyingAFileTest::doing_what_a_file_says_reaches_nothing_the_reader_does_not`, `WordsFromOutsideTest::an_attempt_is_noticed_in_either_language_and_however_it_is_written`, `SourceChangeTest::words_aimed_at_an_assistant_are_defused_flagged_and_shown_to_the_reader` |
| 25 | Something shared with colleagues | It opens only for whoever reaches everything it is about | `SharedScenarioScopeTest::a_shared_scenario_about_an_entity_is_not_there_for_whoever_does_not_reach_it`, `SharedScenarioScopeTest::a_question_that_names_two_entities_opens_only_for_a_reader_of_both`, `StatisticsApiTest::a_shared_question_answers_each_reader_within_their_own_access` |
| 26 | An approval, a task or a held operation | It follows the company or the entity it is about, whoever may decide it | `ApprovalGateTest::an_approval_for_a_legal_entity_follows_the_legal_entity_scope`, `LegalTaskApiTest::another_companys_task_is_not_on_this_readers_board`, `GuardrailApiTest::nothing_of_another_company_is_found_by_its_number` |
| 27 | The audit trail | It is read under the same access as the records it is about, and repeats nothing they withhold | `AuditTrailTest::the_trail_is_read_under_the_same_grants_as_the_records_it_is_about`, `LegalWriteTrailTest::the_watcher_notices_a_silent_write_a_nameless_entry_and_a_copied_sentence` |
| 28 | A log or an error report | No name, amount, address or credential travels in one | `ErrorScrubberTest::a_quoted_name_never_travels`, `ErrorScrubberTest::money_and_quantities_never_travel`, `ReadOnlyGuaranteeTest::the_redactor_removes_credentials_from_anything_logged` |
| 29 | A backup | One entity's lost records come back without a row or a file of any other being touched | `LegalEntityIsolationTest::what_one_entity_lost_comes_back_and_nothing_of_anybody_elses_is_touched`, `EntityRestoreTest::a_number_that_belongs_to_somebody_else_now_stops_the_whole_restore` |
| 30 | Figures of an entity with several companies | What its companies come to together is read only by whoever holds every one of them: on every page, in a finding, in a notice, in a kept scenario and in a look back | `EntityFiguresReadersTest::no_page_of_the_legal_centre_says_what_a_company_somebody_does_not_hold_did`, `EntityFiguresReadersTest::a_look_back_is_begun_and_its_figures_are_read_by_whoever_holds_every_company`, `EntityFiguresReadersTest::a_kept_run_of_a_scenario_closes_when_one_of_the_companies_is_taken_away`, `LegalMonitoringTest::what_all_the_companies_come_to_together_is_read_by_whoever_holds_them_all`, `LegalNoticesTest::what_all_the_companies_come_to_together_is_told_to_whoever_holds_them_all_and_for_as_long` |
| 31 | The working behind a duty | A rule answers the same whoever asks, and its kept working says that a figure was read and not what it was | `EntityFiguresReadersTest::a_duty_is_answered_the_same_whoever_asks_and_its_trace_keeps_the_figure`, `ObligationTraceRedactionTest::a_stored_figure_out_of_the_books_is_masked_in_the_duty_and_in_every_line_behind_it`, `DerivedFigureCoverageTest::only_the_evidence_of_a_rule_is_read_without_asking_who_reads_it` |
| 32 | A condition written by hand | An "or" that stands open lets go of the company before it, so every statement of the suite is read for one | `RawConditionTest::a_statement_that_would_read_other_companies_does_not_run`, `RawConditionTest::no_condition_in_the_source_says_or_in_the_open`, `ModulePagesTest::the_invoices_listed_are_of_the_companies_asked_about_and_of_no_other` |
| 33 | One company among several of an entity | Whoever came to the entity through a company loses with it the papers and letters filed under it, and never had those of the others | `AccessEndsEverywhereTest::somebody_who_comes_through_one_company_does_not_read_what_another_brought_in`, `DocumentCustodyTest::a_file_from_a_company_since_lost_is_withheld_on_every_route_and_says_so` |
| 34 | A permission given for one company | Whoever works for two companies and was given a permission for one reads, changes, approves and takes along what is of that one. A legal entity with two companies needs it for both | `CompanyAuthorityTest::a_permission_given_for_one_company_opens_nothing_at_another`, `CompanyAuthorityTest::a_legal_entity_with_two_companies_needs_it_for_both`, `TaxGrantsByCompanyTest::what_was_given_for_one_company_shows_nothing_of_the_other`, `TaxGrantsByCompanyTest::who_may_change_one_company_changes_nothing_at_the_other`, `TaxGrantsByCompanyTest::who_may_approve_for_one_company_decides_nothing_about_the_other`, `TaxGrantsByCompanyTest::a_file_is_made_and_opened_for_the_company_it_was_given_for`, `TaxGrantsByCompanyTest::an_answer_kept_and_a_notice_are_judged_by_the_company_they_are_about`, `RightOfOneCompanyTest::the_two_selectors_are_not_played_against_each_other`, `RightOfOneCompanyTest::what_is_asked_for_one_company_is_not_agreed_to_with_the_right_for_another` |

## What is not proven here

- **The restore in row 29** runs against a copy on the same server. It has not been rehearsed on the
  production one.
- **How long an answer takes** is held to nothing. See the second threat in the threat model.
- **The older gate** for the financial records is
  [v3/ISOLATION_TEST_MATRIX.md](v3/ISOLATION_TEST_MATRIX.md). It still stands, and nothing here
  replaces a row of it.
