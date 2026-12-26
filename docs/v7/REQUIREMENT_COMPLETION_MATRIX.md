# Requirement completion matrix of V7

Written by `python3 tools/v7/matrix.py` from `tools/v7/requirements.txt` and `tools/v7/delivered.json`. Never edit it by hand.
D is `docs/specifications/MASTER_V7.md` by its numbered requirements, S its other sections, X its worked examples, K its catalogue of connectors and `F.` of files, P its phases, T
its test families, A to H its scenarios, O `docs/v7/OWNER_DIRECTIVE.md`. What each state and flag means stands at the head of the tool, and in section 17.1.

| State | Rows |
|---|---:|
| NOT_STARTED | 353 |
| PARTIAL | 15 |
| IMPLEMENTED | 0 |
| TESTED | 81 |
| VERIFIED | 0 |
| EXTERNAL_BLOCKED | 5 |
| **all** | **454** |

| Tried on | Rows |
|---|---:|
| invented records (`fixture`) | 90 |
| a trial system of a provider (`sandbox`) | 0 |
| an account of the owner (`live`) | 0 |
| and by somebody who did not build it (`independent`) | 0 |

## Before V7, and how the work is led

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| O1.1 | V6 merged into main and verified there; the last pipeline, the measurements and the acceptance report of V6 read | TESTED |  | docs/v7/READINESS_BEFORE_V7.md docs/v6/FINAL_OWNER_REPORT_AR.md<br>Tests: `what_a_document_of_the_center_names_is_there` |  | `89bbbda7` |
| O1.2 | Trackers, approved decisions and open matters of all versions reviewed; what can be mended is mended first; a focused note, no second audit | TESTED |  | docs/v7/READINESS_BEFORE_V7.md docs/v7/OWNER_DECISIONS.md<br>Tests: `what_a_document_of_the_center_names_is_there` |  | `89bbbda7` |
| O2.1 | One dedicated V7 branch from the verified main; the specification word for word under docs/specifications/MASTER_V7.md | TESTED |  | docs/specifications/MASTER_V7.md docs/v7/OWNER_DIRECTIVE.md<br>Tests: `every_requirement_has_one_row_and_what_was_asked_for_stands_beside_it` |  | `89bbbda7` |
| O2.2 | One additional main module in Premier Dash; D01 to D11, their engines and acceptance criteria without omission | NOT_STARTED |  |  |  |  |
| O3.1 | Everything of V1 to V6 stays; the engines for finance, accounting, law, strategy, analysis and AI are used and not built again | NOT_STARTED |  |  |  |  |
| O3.2 | The abilities of V7 reach the employees that exist as authorised tools and skills; no second employee, manager, task system, memory, dashboard or engine; offices and their customising stay | NOT_STARTED |  |  |  |  |
| O4.1 | One company, account, connection and source is held apart from every other | NOT_STARTED |  |  |  |  |
| O4.2 | One transaction, revenue, cost or calculation is not counted twice across sources | NOT_STARTED |  |  |  |  |
| O4.3 | Odoo and every other source is only read | TESTED | fixture | backend/app/Domain/Connect/Way/Gate.php backend/app/Domain/Connect/Manifest/ManifestCheck.php backend/app/Domain/Connect/Way/Line.php<br>Tests: `a_question_the_manifest_does_not_name_never_leaves`, `each_fault_is_told_at_its_place`, `what_changes_something_is_nowhere_in_the_words_of_the_connectors`, `a_right_is_exchanged_by_the_gate_alone`, `a_right_is_exchanged_only_where_rights_are_handed_out_and_with_nothing_else` |  | `269f1f9b` |
| O4.4 | No customer chat, tickets or replies; no payment, advertising, publishing or change of an account outside | NOT_STARTED |  |  |  |  |
| O4.5 | Nothing private and no credential in the public repository | NOT_STARTED |  |  |  |  |
| O4.6 | What is missing or not verified is never told as confirmed | NOT_STARTED |  |  |  |  |
| O5.1 | Five to eight engineers at a time in trees of their own with separate duties, joined by one lead | NOT_STARTED |  |  |  |  |
| O6.1 | Focused tests while building, the complete regression at the last gate; web, Android and iOS looked at; what is found is mended | NOT_STARTED |  |  |  |  |
| O7.1 | On to the end without stopping at milestones; decisions that block nothing are written down; tracker and RESUME_HERE current; milestones committed and pushed | NOT_STARTED |  |  |  |  |
| O7.2 | No merge into main and no deployment without the owner's word; the report in Arabic | NOT_STARTED |  |  |  |  |

## Boundaries (section 2)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S2.1 | Gates G0 to G2 recorded with evidence and commit; a draft pull request for the branch; no force push, no rewritten history, no reset mirror | TESTED |  | docs/v7/READINESS_BEFORE_V7.md docs/v7/IMPLEMENTATION_TRACKER.md<br>Tests: `what_a_document_of_the_center_names_is_there` | The draft pull request is the tenth of the repository; that nothing is forced holds as long as the branch lives and is looked at again at the last gate. | `89bbbda7` |
| S2.2.1 | No creating, changing or deleting of any business record outside; a POST that reads is used only where it is proven to read | TESTED | fixture | backend/app/Domain/Connect/Manifest/ManifestCheck.php backend/tests/Architecture/ReadingPostsTest.php<br>Tests: `every_question_by_post_is_proven_to_read`, `each_fault_is_told_at_its_place`, `a_question_to_a_graph_that_reads_may_name_a_field_like_an_act`, `a_right_is_exchanged_only_where_rights_are_handed_out_and_with_nothing_else` |  | `269f1f9b` |
| S2.2.2 | No inbox, ticket, reply, mass message, pipeline of leads or campaign carried out; analysis of customers only and no text of a message taken in | NOT_STARTED |  |  |  |  |
| S2.2.3 | No tool, dormant right, hidden address or general request by which anything could be changed outside or any address be asked | TESTED | fixture | backend/app/Domain/Connect/Way/Gate.php backend/app/Domain/Connect/Way/Line.php backend/tests/Architecture/ConnectReachesOnlyThroughTheGateTest.php<br>Tests: `only_one_file_can_reach_out`, `nobody_at_an_address_a_tool_or_a_skill_holds_the_gate`, `a_question_the_manifest_does_not_name_never_leaves`, `a_right_is_exchanged_by_the_gate_alone` |  | `269f1f9b` |
| S2.2.4 | No deployment, payment, transfer, investment, purchase, filing, booking, publication, change of another repository or recall carried out | NOT_STARTED |  |  |  |  |
| S2.2.5 | No mixing of companies, brands or connections without an approved mapping; a view of the group is derived and no back door | TESTED | fixture | backend/app/Http/Middleware/EnterEnterpriseScope.php backend/app/Domain/Enterprise/Center/EnterpriseScope.php backend/app/Domain/Enterprise/Center/OpenCompanies.php backend/app/Models/ConnectSource.php<br>Tests: `every_address_about_a_company_has_the_same_answer_for`, `several_companies_ask_for_the_right_to_see_them_together_and_what_is_closed_is_left_out_by_name`, `what_a_reader_chose_elsewhere_does_not_widen_or_narrow_what_an_address_names`, `an_account_of_one_company_can_hold_a_source_of_another_and_each_sees_its_own`, `the_database_takes_no_source_that_says_something_else_about_whose_it_is` | One company is never read under another and several only together by name with the right to see them combined; a source is one company's by a person's hand. What is mapped between records (products, orders) comes with the pieces that map. | `269f1f9b` |
| S2.2.6 | Exact decimals, currency, source and day of a rate, basis of tax, zone and period with every amount; unknown, estimated, attributed and recommended are told as what they are | TESTED | fixture | backend/app/Domain/Intelligence/Told/Telling.php backend/app/Domain/Intelligence/QueryEngine.php backend/app/Domain/Enterprise/Metrics/MetricResult.php backend/app/Domain/Intelligence/Told/ToldSources.php<br>Tests: `three_currencies_with_three_decimals_two_and_none`, `tax_inside_outside_and_not_told`, `the_edge_of_a_month_is_that_of_kuwait`, `a_figure_says_what_it_was_made_of`, `what_is_left_of_a_sale_is_an_estimate_where_the_share_of_advertising_is_one`, `what_one_of_several_does_not_tell_is_said_beside_the_figure`, `what_nobody_tells_is_no_nought`, `a_source_that_ended_owes_nothing_of_the_days_after`, `a_source_that_is_new_is_named_beside_what_the_others_tell`, `only_what_adds_up_is_added_up_over_days_and_things` | Held for every figure of the center that comes out of the registry or an engine. The areas that come later keep to it by using them; none of them exists yet. | `60d3e07b` |
| S2.2.7 | No reading behind a sign-in by scraping, no shared credential, no invented interface, figure or conclusion about law | TESTED | fixture | backend/app/Domain/Connect/Way/Judged.php backend/resources/connect/catalogue.php backend/app/Domain/Connect/Life/AccountDesk.php<br>Tests: `what_is_no_answer_is_never_data`, `the_catalogue_names_what_is_not_built_and_why`, `an_end_nobody_told_is_no_end`, `an_amount_whose_currency_nobody_told_is_laid_aside`, `what_is_no_longer_told_is_left_out_and_named` |  | `269f1f9b` |
| S2.2.8 | The public repository holds invented records only | NOT_STARTED |  |  |  |  |
| S2.2.9 | Every access and every use of a tool is decided at the server and not by what a screen shows | TESTED | fixture | backend/app/Http/Support/EnterpriseDoor.php backend/app/Http/Middleware/EnterEnterpriseCompany.php backend/app/Http/Middleware/EnterEnterpriseScope.php backend/routes/enterprise.php<br>Tests: `every_address_about_a_company_has_the_same_answer_for`, `nobody_turns_it_without_the_right_without_the_password_or_for_a_company_that_is_not_theirs_whole`, `an_area_without_its_right_is_closed_and_says_which_and_one_without_a_view_is_empty`, `work_asks_again_whether_it_may_go_on_in_the_name_of_somebody` |  | `269f1f9b` |
| S2.2.10 | Mock, fixture, sandbox, live and independently verified evidence are told apart | TESTED | fixture | backend/app/Domain/Connect/Registry/Connectors.php backend/app/Models/ConnectEvidence.php<br>Tests: `the_state_follows_the_evidence_and_begins_anew_with_another_manifest`, `what_is_written_of_its_proof_is_true` |  | `269f1f9b` |
| S2.3 | A map of what is used again, with class, table and test; what is missing in the ground is built as little as needed | TESTED |  | docs/v7/ARCHITECTURE_AND_REUSE.md docs/v5/handoff/reuse/arch.md docs/v6/handoff/reuse/README.md backend/tests/Architecture/EnterpriseBoundaryTest.php backend/tests/Architecture/SharedServicesAreNotCopiedTest.php<br>Tests: `what_a_document_of_the_center_names_is_there`, `a_module_uses_what_it_may_and_is_named_by_whom_it_may` |  | `89bbbda7` |

## One center (section 3)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S3.1.1 | One entry of the main menu, "Enterprise Connectivity & Operational Intelligence", «التكاملات والذكاء التشغيلي المؤسسي», with nine areas inside | TESTED | fixture | backend/app/Domain/Navigation/Pages/EnterprisePages.php backend/resources/js/components/SideNav.vue backend/resources/js/lib/enterprise/pages/base.js mobile/lib/ui/screens/enterprise/enterprise_modules.dart<br>Tests: `the_main_menu_has_one_line_of_it_and_the_nine_areas_stand_inside_with_the_tower_first`, `while_it_is_off_the_page_of_the_switch_is_open_and_says_who_may_not_turn_it` |  | `269f1f9b` |
| S3.1.2 | The tower opens first; the workforce center is linked and not copied; settings, health, rights, quality, reports and decisions are found from inside | TESTED | fixture | backend/app/Domain/Enterprise/Center/Areas.php backend/resources/js/pages/enterprise/AreaPage.vue backend/resources/js/pages/enterprise/SettingsPage.vue backend/resources/js/lib/enterprise/sitemap.js mobile/lib/ui/screens/enterprise/settings_screen.dart<br>Tests: `the_main_menu_has_one_line_of_it_and_the_nine_areas_stand_inside_with_the_tower_first`, `each_company_says_whether_it_is_open_why_not_and_how_many_sources_it_was_given`, `of_the_sources_given_to_a_company_it_says_how_many_stand_behind_an_active_account` |  | `269f1f9b` |
| S3.2 | Facts flow from source to fabric to figures to employees and tower and back as outcomes; no way from a tool of an employee to a change outside | NOT_STARTED |  |  |  |  |
| S3.3.1 | Trade, marketplaces, distribution, subscriptions, technology, logistics, services and mixed companies: the kind of business decides which figures and pages fit and never who may see them | TESTED | fixture | backend/app/Domain/Enterprise/Views/Fit.php backend/app/Domain/Enterprise/Views/Views.php backend/resources/js/components/enterprise/ViewContents.vue<br>Tests: `the_kind_of_business_decides_what_is_offered_and_never_what_may_be_seen`, `the first page opens, the others stand beside it, and one unusual for the business stands last` | One view stands (sources_today, for any business). Each area's piece names the kinds of business its views fit. | `06cf28d3` |
| S3.3.2 | A company without Odoo has the figures its other sources carry; accounting, tax and compliance are told as unavailable and no statement is inferred | TESTED | fixture | backend/app/Domain/Enterprise/Metrics/CompaniesInAFigure.php backend/app/Domain/Strategy/Figures/CompanyFigures.php backend/app/Domain/Intelligence/QueryEngine.php<br>Tests: `two_companies_of_which_one_is_not_in_odoo`, `a_company_nobody_tells_of_is_named_beside_the_figure_of_the_others` | Figures of the books, tax and compliance are answered with no_accounts_connected and a reason in words for a company outside of Odoo. | `60d3e07b` |
| S3.3.3 | Choice of company, connection, all authorised companies, brand, project and channel; days and comparison; currency and tax basis shown | TESTED | fixture | backend/app/Domain/Enterprise/Views/Asked/Question.php backend/app/Domain/Enterprise/Views/Asked/FilterChoices.php backend/resources/js/components/enterprise/ViewFilters.vue backend/resources/js/composables/useViewQuestion.js<br>Tests: `a_brand_a_source_and_a_project_of_another_company_are_not_there`, `two_companies_need_the_right_to_see_them_together_and_a_view_that_takes_several`, `what_a_view_does_not_know_is_refused_and_named`, `two_companies_and_every_day_that_can_be_asked_for`, `the address says everything that was asked, also what was chosen on another page`, `an address outweighs what its reader chose before, each amount in its own currency and without tax among it`, `what there is to choose stays while another period is read and where it fails, and goes with its companies and with the right` | On the phone by the piece phone. | `06cf28d3` |
| S3.3.4 | Management figures of a group and formal consolidation stay apart; cash of the group is not told as free to move | NOT_STARTED |  |  |  |  |
| S3.4.1 | Scope of a source: group, company, brand, project, account, store, connection, dataset | TESTED | fixture | backend/app/Domain/Connect/Life/SourceDesk.php backend/app/Models/ConnectSource.php backend/routes/enterprise/wire.php<br>Tests: `what_stands_in_the_account_is_found_and_a_person_says_whose_it_is`, `nobody_gives_a_source_to_a_company_they_may_not_give_one_to`, `an_account_pointed_at_another_shop_brings_nothing_in_for_what_stood_in_the_first`, `what_a_source_means_stays_as_it_was_given_and_what_the_provider_says_now_is_written_down` |  | `269f1f9b` |
| S3.4.2 | Record of a source: own key, its time, our time, revision, digest, scope, version of the reader, evidence | TESTED | fixture | backend/database/migrations/2027_08_02_090000_what_a_source_said_is_kept_with_every_state_it_had.php backend/app/Models/FabricRecord.php backend/app/Domain/Fabric/Intake/Intake.php<br>Tests: `the_same_page_twice_is_one_fact_one_state_and_one_event`, `in_whatever_order_the_pages_come_the_newest_state_stands_and_each_state_is_kept_once`, `the_database_takes_no_fact_and_no_part_of_another_company`, `a_field_stays_until_it_is_told_otherwise_and_one_that_is_told_empty_is_unknown`, `a_deletion_that_is_told_again_holds_against_a_state_from_in_between` |  | `06cf28d3` |
| S3.4.3 | Thing and link: identity within its scope, keys, how sure, how matched, evidence, who decided, version | TESTED | fixture | backend/app/Domain/Fabric/Identity/Keys.php backend/app/Domain/Fabric/Identity/Things.php backend/app/Domain/Fabric/Identity/Rules.php backend/app/Models/FabricEntity.php backend/app/Models/FabricEntityLink.php backend/app/Models/FabricEntityChange.php docs/v7/data/links.md backend/app/Domain/Fabric/Identity/Lapsed.php<br>Tests: `with_rows_in_them_the_tables_go_and_come_back`, `every_row_finds_its_thing_and_what_names_none_is_told_as_such`, `campaigns_projects_places_and_suppliers_have_their_things_too`, `a_person_who_is_forgotten_is_found_by_no_link_and_not_in_odoo_either`, `a_link_by_a_code_ends_when_the_code_is_put_right_and_a_code_goes_with_the_article_that_carries_it_now`, `somebody_forgotten_while_the_rules_look_is_forgotten_once_they_are_done_and_stands_in_no_link` | Payments and parcels have no thing of their own: they are read beside the order they name; how money follows an order to the bank is of ties. | `60d3e07b` |
| S3.4.4 | Result of a figure: number and version, amount or none, currency, period, tax basis, filters, authority, freshness, coverage, limits, origin | TESTED | fixture | backend/app/Domain/Enterprise/Metrics/MetricResult.php backend/app/Http/Controllers/Api/V1/Enterprise/Metrics/FigureController.php backend/app/Domain/Enterprise/Metrics/FactsBehind.php<br>Tests: `a_figure_says_what_it_was_made_of`, `a_share_names_its_two_sides`, `nothing_of_another_company_is_told` | Says number and version, amount or none, currency, days, tax basis, filters, who speaks, freshness, coverage, limits, the original amounts with rate and day, and the records behind it. Beside a finished consolidation run it is not laid yet: nothing of the two is mixed. | `60d3e07b` |
| S3.4.5 | Case of reconciliation: expected and observed, currency, links, tolerance, timing, state, reason, evidence, history | NOT_STARTED |  |  |  |  |
| S3.4.6 | Event: lasting number, scope, type and version, times, origin, correlation, severity, evidence, key against doubles | TESTED | fixture | backend/app/Domain/Fabric/Events/EventType.php backend/app/Domain/Fabric/Events/EventDraft.php backend/app/Domain/Fabric/Events/Hub.php backend/app/Domain/Fabric/Events/FromFacts.php backend/app/Models/FabricEvent.php docs/v7/data/hub.md<br>Tests: `told_twice_it_is_one_and_it_cannot_be_changed_or_taken_away`, `undone_with_what_it_tells_of_it_never_was`, `only_numbers_codes_and_days_get_into_an_event_and_never_a_text_from_outside`, `the_trace_runs_from_the_message_to_the_fact_and_the_event`, `every_type_fact_and_state_has_its_words_in_both_languages` | Types whose facts are of later pieces (payout short, value verified, service down and others) are named and told by nobody yet: those pieces tell them. | `4def2656` |
| S3.4.7 | Finding, recommendation, decision and outcome are the records that exist, with area, evidence, uncertainty and effect; a saving counts once | NOT_STARTED |  |  |  |  |
| S3.4.8 | Forecast and scenario: ground, version, assumptions, model, coverage, evaluation, range, horizon, outcome, can be repeated | NOT_STARTED |  |  |  |  |

## D01 Hybrid Intelligent Integration Engine

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D01.01 | Connector registry and capability manifest: provider, supported datasets, API version, authentication, read scopes, pagination, limits, incremental strategy, supported history, known gaps and adapter status. | TESTED | fixture | backend/app/Domain/Connect/Registry/Connectors.php backend/app/Http/Controllers/Api/V1/Enterprise/Wire/ConnectorsController.php docs/v7/data/MANIFEST.md<br>Tests: `the_catalogue_names_what_is_not_built_and_why`, `the_state_follows_the_evidence_and_begins_anew_with_another_manifest` |  | `269f1f9b` |
| D01.02 | Managed adapters for prioritized sources, with provider-specific semantics behind common contracts; reuse existing Odoo connection machinery and read-only guards. | PARTIAL | fixture | backend/app/Domain/Connect/Reading/Reader.php backend/app/Domain/Connect/Contracts/ReadsASource.php backend/app/Domain/Connect/Adapters/Known.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `a_report_is_ordered_once_and_taken_when_it_is_ready`, `an_end_nobody_told_is_no_end` | The common contracts and the reader stand and are tried on four invented providers; the connectors of real providers are the pieces shops, ads, pay, ship, tech. | `269f1f9b` |
| D01.03 | Multiple accounts per provider and company; explicit legal entity, brand/store/project and source ownership mapping. No automatic cross-company account assignment. | TESTED | fixture | backend/app/Domain/Connect/Life/AccountDesk.php backend/app/Domain/Connect/Life/SourceDesk.php<br>Tests: `an_account_is_described_and_held_against_what_its_connector_asks`, `what_stands_in_the_account_is_found_and_a_person_says_whose_it_is`, `an_account_a_person_ended_stays_ended_whatever_is_sent`, `looking_for_sources_ends_with_all_of_them_or_says_why_not` |  | `269f1f9b` |
| D01.04 | Universal integration builder: configurable approved read endpoints, auth templates, pagination, field mapping, transforms, schedules, incremental cursors and preview. No arbitrary code or shell execution. | NOT_STARTED |  |  |  |  |
| D01.05 | AI-assisted API documentation reader: use authorized public documentation, produce versioned manifest/mapping proposals with sources, identify unsupported fields and required scopes; human approves endpoint/auth activation. Never generate or expose real credentials. | NOT_STARTED |  |  |  |  |
| D01.06 | CSV/XLSX and other supported domain-specific file imports with schema preview, explicit scope, validation, duplicate detection, import history and quarantine; no macro/formula execution. | TESTED | fixture | backend/app/Domain/Connect/Files/Imports.php backend/app/Domain/Connect/Files/Looks.php backend/app/Domain/Connect/Files/Takes.php backend/app/Domain/Connect/Files/Shapes/Proposal.php backend/resources/js/pages/enterprise/files/FilePage.vue mobile/lib/ui/screens/enterprise/files/file_screen.dart<br>Tests: `a_table_is_brought_explained_taken_in_and_taken_back`, `a_formula_is_never_worked_out_and_one_without_a_result_is_empty`, `the_same_file_is_not_taken_twice_unless_it_was_taken_back`, `what_is_not_what_it_should_be_is_turned_down_whole`, `two_hundred_thousand_lines_come_in_within_a_minute_and_little_memory`, `a_file_belongs_to_its_company_and_what_it_holds_to_those_who_may_see_it`, `a_file_that_is_taken_back_leaves_what_the_others_say_and_can_be_brought_again`, `a_file_is_looked_at_anew_where_another_one_came_in_since`, `what_is_newer_stays_whichever_file_comes_last`, `what_columns_mean_is_settled_for_each_source_by_itself`, `the_number_of_a_card_is_kept_nowhere_however_it_is_written` |  | `e903c7a5` |
| D01.07 | Guided connection onboarding: draft → validated → authorized → sandbox/live test → active; status reflects actual evidence, not a successful login alone. | NOT_STARTED |  |  |  |  |
| D01.08 | Credential lifecycle and least privilege: OAuth where supported, encrypted tokens, scoped secret references, refresh/expiry/revocation handling, account reauthorization and audit. Secrets are server-side only. | TESTED | fixture | backend/app/Domain/Connect/Way/Signing.php backend/app/Domain/Connect/Way/Consent.php backend/app/Domain/Connect/Life/AccountDesk.php backend/app/Models/ConnectSecret.php<br>Tests: `a_lasting_right_is_exchanged_once_and_the_new_one_takes_its_place`, `a_right_given_on_the_page_of_the_provider`, `a_secret_goes_in_and_never_comes_out`, `a_right_that_ended_waits_for_a_person`, `a_right_is_got_only_while_the_account_may_be_asked_and_a_line_says_that_it_was`, `another_right_is_shown_the_sources_before_they_are_read_with_it_and_the_same_one_is_not` |  | `269f1f9b` |
| D01.09 | Full, incremental, backfill and reconciliation modes; checkpoints and resumability; no destructive synchronization by default; preserve source revisions and tombstones. | TESTED | fixture | backend/app/Domain/Connect/Runs/RunDesk.php backend/app/Domain/Connect/Runs/Runner.php backend/app/Domain/Connect/Runs/Gone.php backend/app/Domain/Connect/Runs/Again.php<br>Tests: `a_worker_that_is_killed_leaves_nothing_half_done_and_another_goes_on_from_the_last_page`, `a_page_that_broke_while_it_was_taken_in_is_asked_for_again_and_changes_nothing_twice`, `what_is_gone_is_marked_where_everything_was_read_and_far_too_much_of_it_is_not_believed`, `a_corrected_reader_changes_what_was_read_before_once_and_asks_nobody`, `a_long_history_that_broke_off_goes_on_from_the_page_it_broke_off_at`, `a_mark_the_provider_does_not_know_any_more_is_replaced_by_reading_everything_once`, `what_a_source_told_while_a_replay_was_under_way_stands_and_everything_else_is_corrected`, `of_a_shop_with_few_orders_most_are_not_taken_for_gone_because_a_list_was_short` |  | `06cf28d3` |
| D01.10 | Rate limits, bounded retry with jitter, circuit breakers, pagination safeguards, per-source quotas, timeout and dead-letter handling; no silent partial success. | TESTED | fixture | backend/app/Domain/Connect/Runs/Runner.php backend/app/Domain/Connect/Runs/InLine.php backend/app/Domain/Connect/Runs/Refusals.php backend/app/Domain/Connect/Way/Pace.php<br>Tests: `a_provider_that_says_too_fast_for_an_hour_is_waited_for_and_not_asked_meanwhile`, `a_provider_that_stays_down_is_asked_so_often_and_each_time_later_and_then_it_is_told`, `what_breaks_off_is_partial_the_spans_before_it_count_and_its_hole_is_told_and_read_again`, `a_row_that_was_turned_down_is_told_in_words_asked_for_again_or_left_out_with_a_reason`, `a_report_that_never_is_ready_is_looked_at_ever_more_seldom_and_ends_after_the_time_one_waits`, `a_page_for_people_between_two_pages_is_asked_past_at_the_same_place` |  | `06cf28d3` |
| D01.11 | Signed inbound webhook intake where available, event idempotency and replay protection; fallback to polling. Read-only source access; no automatic external subscription creation without owner authorization. | TESTED | fixture | backend/app/Domain/Connect/Hooks/Door.php backend/app/Domain/Connect/Hooks/Signature.php backend/app/Domain/Connect/Manifest/Messages.php backend/app/Domain/Connect/Life/HookDesk.php backend/app/Domain/Connect/Hooks/MessageWork.php backend/app/Http/Controllers/Api/V1/Hooks/KnockController.php<br>Tests: `a_well_signed_message_comes_in_and_nothing_of_it_is_kept_but_its_number`, `whatever_is_wrong_is_answered_like_a_door_that_is_not_there`, `the_same_message_twice_is_one_and_a_new_number_on_the_same_words_brings_no_second_look`, `a_message_that_says_when_it_was_sent_is_good_for_minutes_and_a_clock_that_is_wrong_is_told_of`, `the_address_and_the_secret_are_shown_once_and_kept_nowhere_in_the_clear`, `a_door_that_went_quiet_while_readings_find_news_is_told_of_once` | Proven with invented manifests signed as documented ways describe. No message of a real provider came in, and which connector has messages is of the pieces that bring the connectors. A provider that wants a question answered first, or signs a list of fields, is read by rhythm. | `4def2656` |
| D01.12 | Schema/version drift and compatibility testing; flag breaking changes, quarantine uncertain mappings, allow safe adapter rollback and reprocessing. | NOT_STARTED |  |  |  |  |
| D01.13 | Data freshness, sync lag, dataset coverage, row counts, cursor health, last attempted/last successful sync, health states and traceable errors. | TESTED | fixture | backend/app/Domain/Connect/Runs/Coverage.php backend/app/Domain/Connect/Runs/Health.php backend/app/Domain/Fabric/Contracts/Covered.php backend/app/Http/Controllers/Api/V1/Enterprise/Runs/StreamsController.php<br>Tests: `an_account_is_well_because_a_reading_came_to_its_end_and_for_no_other_reason`, `what_a_source_tells_is_chosen_read_and_told_with_how_far_it_came`, `every_reason_a_reading_can_have_is_told_in_both_languages`, `an_account_is_well_once_each_stream_that_was_chosen_came_to_an_end_and_not_before` |  | `06cf28d3` |
| D01.14 | Connection lifecycle operations: pause, resume, reauthorize, disconnect, rotate credentials, inspect history; preserve historical records per retention policy and remove future access immediately. | NOT_STARTED |  |  |  |  |
| D01.15 | Integration sandbox and fixture runner, dry-run mapping, diff/preview, redacted diagnostics, regression contracts and source-specific verification. | NOT_STARTED |  |  |  |  |
| D01.16 | Custom API support for owner-operated projects via approved contracts and versioning; schema docs and samples never establish live access by themselves. | NOT_STARTED |  |  |  |  |

## The contract of a connector (section 4.2)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S4.2.1 | Each connector declares identity, abilities, reading operations, scopes, pages, zone, currency, tax basis, version, repeats, mapping, doubles, health and errors | TESTED | fixture | backend/app/Domain/Connect/Manifest/Manifest.php backend/app/Domain/Connect/Manifest/ManifestCheck.php docs/v7/data/MANIFEST.md<br>Tests: `each_fault_is_told_at_its_place`, `it_is_a_manifest_and_what_must_come_out_comes_out` |  | `269f1f9b` |
| S4.2.2 | Eight states of a connector, apart from the health of a connection, each with its evidence | TESTED | fixture | backend/app/Domain/Connect/Registry/Connector.php backend/app/Domain/Connect/Registry/Connectors.php<br>Tests: `the_state_follows_the_evidence_and_begins_anew_with_another_manifest` |  | `269f1f9b` |
| S4.2.3 | Only approved hosts and exact abilities; redirects, names, private ranges and credentials passed on are judged | TESTED | fixture | backend/app/Domain/Connect/Way/Gate.php backend/app/Domain/Connect/Way/Destinations.php backend/app/Domain/Connect/Life/HostDesk.php<br>Tests: `a_name_that_leads_inside_between_two_questions_is_not_followed`, `the_request_is_tied_to_the_address_that_was_judged_and_follows_no_redirect`, `a_server_of_ones_own_is_asked_for_by_one_and_let_through_by_another` |  | `269f1f9b` |
| S4.2.4 | A redirect, a sign-in page, an error inside a success, another shape and an unclear sign-in are failures and never data or health | TESTED | fixture | backend/app/Domain/Connect/Way/Judged.php<br>Tests: `what_is_no_answer_is_never_data`, `an_error_inside_a_success_is_an_error`, `a_page_in_place_of_an_answer_leads_to_a_rest_too`, `a_word_of_an_error_goes_on_only_where_the_manifest_has_it`, `an_end_nobody_told_is_no_end` |  | `269f1f9b` |
| S4.2.5 | A right that could write does not make writing possible; wide rights are refused where they can be told | TESTED | fixture | backend/app/Domain/Connect/Way/Rights.php backend/app/Domain/Connect/Life/AccountDesk.php<br>Tests: `a_right_that_reaches_too_far_stops_the_account`, `what_a_right_reaches_is_held_against_what_was_asked_for` |  | `269f1f9b` |
| S4.2.6 | The worker that reads public documentation has no credential and no way inside; private Odoo addresses stay a matter of Odoo | NOT_STARTED |  |  |  |  |

## Catalogue of connectors (section 4.1)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| K.odoo | Odoo: several accounts and versions, as they stand, beside the others in the integration center | NOT_STARTED |  |  |  |  |
| K.accounts-feed | Accounts of a system of one's own, by file or contract, under the rules for figures and law | TESTED | fixture | backend/database/migrations/2027_08_10_091000_what_the_books_of_another_program_say.php backend/resources/connect/files.php backend/app/Models/FabricLedgerEntry.php<br>Tests: `the_books_of_another_program_come_in_as_balances_and_entries`, `every_template_is_understood_in_both_languages` |  | `e903c7a5` |
| K.zid | Zid | TESTED | fixture | backend/resources/connect/zid.php backend/app/Domain/Connect/Adapters/OneOfEach.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true` |  | `cd509e7c` |
| K.shopify | Shopify | TESTED | fixture | backend/resources/connect/shopify.php backend/app/Domain/Connect/Adapters/OneOfEach.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true` |  | `cd509e7c` |
| K.woocommerce | WooCommerce | TESTED | fixture | backend/resources/connect/woocommerce.php backend/app/Domain/Connect/Adapters/WooCommerceOrder.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true` |  | `cd509e7c` |
| K.salla | Salla | TESTED | fixture | backend/resources/connect/salla.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true` |  | `cd509e7c` |
| K.magento | Magento / Adobe Commerce | TESTED | fixture | backend/resources/connect/magento.php backend/app/Domain/Connect/Adapters/MagentoOrder.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true` |  | `cd509e7c` |
| K.bigcommerce | BigCommerce | TESTED | fixture | backend/resources/connect/bigcommerce.php backend/app/Domain/Connect/Adapters/OneOfEach.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true`, `a_store_without_a_new_order_says_so_with_an_empty_answer` |  | `cd509e7c` |
| K.amazon | Amazon marketplace | TESTED | fixture | backend/resources/connect/amazon_seller.php backend/app/Domain/Connect/Adapters/AmazonSeller.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true` |  | `cd509e7c` |
| K.noon | Noon marketplace | PARTIAL | fixture | backend/resources/connect/noon.php backend/app/Domain/Connect/Adapters/NoonOrder.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true`, `an_order_at_noon_is_where_its_pieces_are`, `a_session_is_carried_by_its_cookies_and_by_nothing_else_that_was_set_with_them` | Only orders the seller sends from his own warehouse. noon's public documentation describes no returns, no payouts and no list of offers; its exports are named without their columns, so those come by file. | `cd509e7c` |
| K.trendyol | Trendyol | TESTED | fixture | backend/resources/connect/trendyol.php backend/app/Domain/Connect/Adapters/TrendyolSeller.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true`, `a_payout_whose_currency_nobody_told_is_laid_aside`, `a_further_question_that_does_not_come_to_its_end_is_refused_and_not_cut`, `an_order_of_the_night_at_trendyol_stays_on_its_day` |  | `cd509e7c` |
| K.own-shop | A shop or interface of one's own | TESTED | fixture | backend/resources/connect/own_shop.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `a_page_that_comes_twice_an_answer_of_nothing_and_a_new_field_are_told_apart`, `what_is_written_of_its_proof_is_true`, `the_page_about_a_shop_of_ones_own_shows_what_is_read`, `the_example_of_a_shop_is_data_and_nothing_but_data` |  | `cd509e7c` |
| K.meta-ads | Meta Ads | NOT_STARTED |  |  |  |  |
| K.google-ads | Google Ads | NOT_STARTED |  |  |  |  |
| K.snapchat-ads | Snapchat Ads | NOT_STARTED |  |  |  |  |
| K.tiktok-ads | TikTok Ads | NOT_STARTED |  |  |  |  |
| K.ga4 | Google Analytics 4 | NOT_STARTED |  |  |  |  |
| K.search-console | Google Search Console | NOT_STARTED |  |  |  |  |
| K.microsoft-ads | Microsoft Advertising | NOT_STARTED |  |  |  |  |
| K.apple-ads | Apple Ads | NOT_STARTED |  |  |  |  |
| K.amazon-ads | Amazon Ads | NOT_STARTED |  |  |  |  |
| K.affiliate | Affiliate programmes, totals only | NOT_STARTED |  |  |  |  |
| K.email | E-mail programmes, totals only | NOT_STARTED |  |  |  |  |
| K.own-marketing | Marketing figures of one's own | NOT_STARTED |  |  |  |  |
| K.mercury | Mercury | TESTED | fixture | backend/resources/connect/mercury.php backend/app/Domain/Connect/Adapters/Shapes/Holdings.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `what_is_written_of_its_proof_is_true`, `a_key_that_could_do_more_than_read_is_refused_or_the_owner_is_told_so_before`, `the_balance_of_yesterday_stays_when_that_of_today_is_read` |  | `52e1530a` |
| K.relay | Relay | EXTERNAL_BLOCKED |  | backend/resources/connect/catalogue.php backend/app/Domain/Connect/Files/Imports.php | Relay offers no public interface (its help page of 11 August 2026): the owner exports the transactions and can ask Relay for access. Until then by file. | `52e1530a` |
| K.payoneer | Payoneer | EXTERNAL_BLOCKED |  | backend/resources/connect/catalogue.php backend/app/Domain/Connect/Files/Imports.php | Payoneer gives an application only to those it accepts and its documentation refuses to be read: the owner asks the account manager for one that reads balances and transactions. Until then by file. | `52e1530a` |
| K.wise | Wise | TESTED | fixture | backend/resources/connect/wise.php backend/app/Domain/Connect/Adapters/Shapes/Holdings.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `what_is_written_of_its_proof_is_true`, `a_key_that_could_do_more_than_read_is_refused_or_the_owner_is_told_so_before`, `the_statement_of_a_balance_is_asked_for_in_its_own_currency`, `a_balance_that_is_not_told_is_no_nought` |  | `52e1530a` |
| K.mashreq | Mashreq | EXTERNAL_BLOCKED |  | backend/resources/connect/catalogue.php backend/app/Domain/Connect/Files/Imports.php | The bank gives client ID, secret and address by contract: the owner asks for Account Statement and Account Balance without payments. Until then by file, best MT940. | `52e1530a` |
| K.wio | Wio | EXTERNAL_BLOCKED |  | backend/resources/connect/catalogue.php backend/app/Domain/Connect/Files/Imports.php | Wio publishes no documentation of an interface for businesses: the owner asks its support. Until then by file. | `52e1530a` |
| K.local-banks | Local banks | EXTERNAL_BLOCKED |  | backend/resources/connect/catalogue.php backend/app/Domain/Connect/Files/Imports.php | Each bank gives an interface by its own contract: the owner asks the bank for a daily statement as MT940, CAMT.053, OFX, Excel or CSV, or for the documents of a reading interface. | `52e1530a` |
| K.myfatoorah | MyFatoorah | TESTED | fixture | backend/resources/connect/myfatoorah.php backend/app/Domain/Connect/Adapters/Shapes/MyFatoorah.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `what_is_written_of_its_proof_is_true`, `a_key_that_could_do_more_than_read_is_refused_or_the_owner_is_told_so_before`, `a_customer_of_whom_only_the_code_of_the_country_is_told_is_nobody` |  | `52e1530a` |
| K.tabby | Tabby | TESTED | fixture | backend/resources/connect/tabby.php backend/app/Domain/Connect/Adapters/Shapes/Tabby.php backend/resources/connect/files.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `what_is_written_of_its_proof_is_true`, `a_key_that_could_do_more_than_read_is_refused_or_the_owner_is_told_so_before`, `an_order_that_was_only_authorised_is_no_money`, `what_a_payment_provider_paid_out_holds_its_payments_its_refunds_and_its_own_fee_and_the_total_is_no_line_of_it` |  | `52e1530a` |
| K.tamara | Tamara | PARTIAL | fixture | backend/resources/connect/tamara.php backend/app/Domain/Connect/Adapters/Shapes/Tamara.php backend/resources/connect/files.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `what_is_written_of_its_proof_is_true`, `a_key_that_could_do_more_than_read_is_refused_or_the_owner_is_told_so_before`, `a_claim_that_was_settled_in_part_goes_on`, `what_a_payment_provider_paid_out_holds_its_payments_its_refunds_and_its_own_fee_and_the_total_is_no_line_of_it` | Tamara lists claims alone: payments, refunds and settlements come by its settlement report, whose columns are not published, so the names of its columns are confirmed by a person with the first file. | `52e1530a` |
| K.stripe | Stripe | TESTED | fixture | backend/resources/connect/stripe.php backend/app/Domain/Connect/Adapters/Shapes/Stripe.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `what_is_written_of_its_proof_is_true`, `a_key_that_could_do_more_than_read_is_refused_or_the_owner_is_told_so_before`, `what_went_into_a_payout_is_read_to_its_end_or_the_payout_is_not_taken_at_all`, `an_application_that_may_also_send_money_is_too_wide` |  | `52e1530a` |
| K.paypal | PayPal | TESTED | fixture | backend/resources/connect/paypal.php backend/app/Domain/Connect/Adapters/Shapes/PayPal.php<br>Tests: `it_is_a_manifest_and_what_must_come_out_comes_out`, `what_is_no_answer_is_never_data`, `what_is_written_of_its_proof_is_true`, `a_key_that_could_do_more_than_read_is_refused_or_the_owner_is_told_so_before`, `an_application_that_may_also_send_money_is_too_wide` |  | `52e1530a` |
| K.settlements | Settlement reports of marketplaces | TESTED | fixture | backend/resources/connect/files.php<br>Tests: `the_settlement_of_a_marketplace_is_taken_apart_into_what_each_order_brought_and_cost`, `what_a_payment_provider_paid_out_holds_its_payments_its_refunds_and_its_own_fee_and_the_total_is_no_line_of_it`, `a_settlement_whose_total_does_not_fit_its_lines_is_not_taken` |  | `52e1530a` |
| K.cod | Cash on delivery of carriers | TESTED | fixture | backend/resources/connect/files.php<br>Tests: `what_a_carrier_paid_out_is_one_payout_whose_amount_is_the_sum_of_its_lines` |  | `52e1530a` |
| F.csv | Statements and tables as CSV | TESTED | fixture | backend/app/Domain/Connect/Files/Csv.php backend/app/Domain/Connect/Files/LettersOfAFile.php backend/app/Domain/Connect/Files/Shapes/Shaper.php<br>Tests: `a_table_is_found_under_what_stands_above_it_in_the_letters_of_the_region`, `days_that_can_be_read_two_ways_are_asked_and_never_guessed`, `a_table_whose_columns_changed_is_not_read_by_the_old_shape`, `a_line_that_was_cut_in_the_wrong_places_is_told_and_not_taken_in`, `a_day_or_an_amount_that_can_be_read_two_ways_is_asked_wherever_in_the_table_it_stands`, `a_sign_beside_an_amount_says_its_currency_or_has_to_go_with_it`, `what_a_table_calls_pending_is_not_booked_and_columns_nobody_reads_are_named` |  | `e903c7a5` |
| F.xlsx | Statements and tables as XLSX | TESTED | fixture | backend/app/Domain/Connect/Files/Xlsx.php backend/app/Domain/Support/Tables/TableFile.php<br>Tests: `a_formula_is_never_worked_out_and_one_without_a_result_is_empty`, `what_is_not_what_it_should_be_is_turned_down_whole`, `the_other_sheets_of_a_workbook_are_named_and_change_nothing_of_the_one_that_is_read` |  | `e903c7a5` |
| F.ofx | OFX | TESTED | fixture | backend/app/Domain/Connect/Files/Ofx.php<br>Tests: `ofx_is_read_in_both_of_its_spellings_and_says_what_replaces_what`, `an_amount_in_another_currency_is_kept_in_that_one` |  | `e903c7a5` |
| F.mt940 | SWIFT MT940 | TESTED | fixture | backend/app/Domain/Connect/Files/Mt940.php backend/app/Domain/Connect/Files/Bank/Statements.php<br>Tests: `a_statement_of_swift_is_read_with_and_without_a_day_of_booking_and_with_what_is_taken_back`, `numbered_parts_of_a_german_statement_are_put_together`, `a_statement_is_looked_at_first_and_then_its_movements_and_its_balance_stand`, `a_number_the_bank_gives_again_names_a_second_movement_and_the_first_one_stays`, `statements_of_one_file_that_share_days_bring_each_movement_once` |  | `e903c7a5` |
| F.camt | ISO 20022 camt.052, camt.053, camt.054 | TESTED | fixture | backend/app/Domain/Connect/Files/Camt.php<br>Tests: `a_statement_of_iso_20022_is_read_with_its_batch_its_other_currency_and_what_is_pending`, `the_older_versions_the_report_of_a_day_and_the_notice_are_read_too`, `what_a_later_statement_let_go_is_expected_again_when_that_statement_is_taken_back`, `a_notice_of_one_movement_says_nothing_of_the_others_of_its_day` |  | `e903c7a5` |
| K.odoo-inventory | Odoo Inventory, out of the mirror | NOT_STARTED |  |  |  |  |
| K.m5azn | M5AZN | NOT_STARTED |  |  |  |  |
| K.logestechs | LogesTechs | NOT_STARTED |  |  |  |  |
| K.torod | Torod | NOT_STARTED |  |  |  |  |
| K.dhl | DHL | NOT_STARTED |  |  |  |  |
| K.fedex | FedEx | NOT_STARTED |  |  |  |  |
| K.aramex | Aramex | NOT_STARTED |  |  |  |  |
| K.ups | UPS | NOT_STARTED |  |  |  |  |
| K.smsa | SMSA Express | NOT_STARTED |  |  |  |  |
| K.amazon-fba | Fulfilment by Amazon | NOT_STARTED |  |  |  |  |
| K.noon-fulfilment | Fulfilment by Noon | NOT_STARTED |  |  |  |  |
| K.warehouse | Warehouse systems | NOT_STARTED |  |  |  |  |
| K.supplier-portal | Supplier portals | NOT_STARTED |  |  |  |  |
| K.own-logistics | Logistics of one's own | NOT_STARTED |  |  |  |  |
| K.github | GitHub | NOT_STARTED |  |  |  |  |
| K.gitlab | GitLab | NOT_STARTED |  |  |  |  |
| K.aws | AWS | NOT_STARTED |  |  |  |  |
| K.cloudflare | Cloudflare | NOT_STARTED |  |  |  |  |
| K.hetzner | Hetzner | NOT_STARTED |  |  |  |  |
| K.digitalocean | DigitalOcean | NOT_STARTED |  |  |  |  |
| K.google-cloud | Google Cloud | NOT_STARTED |  |  |  |  |
| K.azure | Microsoft Azure | NOT_STARTED |  |  |  |  |
| K.openai | OpenAI | NOT_STARTED |  |  |  |  |
| K.anthropic | Anthropic | NOT_STARTED |  |  |  |  |
| K.litellm | LiteLLM | NOT_STARTED |  |  |  |  |
| K.google-play | Google Play | NOT_STARTED |  |  |  |  |
| K.app-store | App Store Connect | NOT_STARTED |  |  |  |  |
| K.sentry | Sentry | NOT_STARTED |  |  |  |  |
| K.grafana | Grafana | NOT_STARTED |  |  |  |  |
| K.stripe-billing | Stripe subscriptions | NOT_STARTED |  |  |  |  |
| K.uptime-kuma | Uptime Kuma | NOT_STARTED |  |  |  |  |
| K.own-telemetry | Telemetry of one's own | NOT_STARTED |  |  |  |  |
| K.lynomia | Lynomia, by an approved contract or file | NOT_STARTED |  |  |  |  |
| K.store-syria | Store Syria, by an approved contract or file | NOT_STARTED |  |  |  |  |
| K.delivery-syria | Delivery Syria, by an approved contract or file | NOT_STARTED |  |  |  |  |

## D02 Intelligent Enterprise Data Fabric

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D02.01 | Canonical models for products/variants, customers (minimized), orders/lines, invoices, payments/refunds, settlements, inventory/batches, shipments, campaigns, subscriptions, service usage, expenses and events. Extend existing models instead of unnecessary duplication. | TESTED | fixture | backend/app/Domain/Fabric/Datasets/Datasets.php backend/app/Domain/Fabric/Datasets/Dataset.php backend/app/Models/FabricOrder.php docs/v7/data/facts.md<br>Tests: `every_field_is_a_column_of_its_kind_and_every_column_a_field`, `a_row_with_everything_a_dataset_can_hold_goes_in_and_comes_back`, `every_dataset_field_word_and_reason_is_said_in_both_languages`, `what_was_paid_out_or_is_to_be_collected_is_not_given_a_currency_by_guess`, `the_parts_of_a_price_are_amounts_and_none_takes_the_place_of_another` |  | `06cf28d3` |
| D02.02 | Entity Resolution using deterministic keys (external references, verified SKU/GTIN mapping, order IDs, transaction IDs) within scope; probabilistic matches are proposed with evidence, confidence and versioned rules. | TESTED | fixture | backend/app/Domain/Fabric/Identity/Rules.php backend/app/Domain/Fabric/Identity/Matcher.php backend/app/Domain/Fabric/Identity/Hands.php backend/app/Domain/Fabric/Identity/Decision.php backend/app/Jobs/Enterprise/LookForWhatIsOne.php backend/app/Domain/Fabric/Identity/Lapsed.php<br>Tests: `a_bar_code_joins_only_where_its_check_digit_is_right_and_nothing_speaks_against_it`, `a_sku_that_stands_twice_on_one_side_is_only_asked_about`, `a_name_is_a_question_and_says_what_speaks_against_it`, `an_order_the_mirror_names_is_one_with_it_unless_two_stores_have_the_number_or_the_amounts_differ`, `in_a_chain_the_one_that_was_refused_stays_out_whatever_comes_later`, `two_stores_with_one_order_number_have_two_sales_whether_the_second_is_seen_by_the_hour_or_by_night`, `two_customers_known_by_two_things_are_asked_about_in_whichever_order_they_came`, `a_record_of_odoo_with_another_address_goes_to_whom_it_names_now_and_makes_no_two_people_one`, `an_order_two_stores_name_is_nobodys_by_a_rule_though_one_of_them_named_it_long_ago`, `a_campaign_number_two_ad_accounts_have_makes_no_two_campaigns_one` | Rules are held against invented data only; how many of their questions are answered yes on live catalogues is not measured. | `60d3e07b` |
| D02.03 | Smart Deduplication at source record, event and business fact levels; repeated snapshots, mirrored ERP records and retries cannot multiply sales, costs or tasks. | PARTIAL | fixture | backend/app/Domain/Fabric/Intake/Intake.php backend/app/Domain/Fabric/Contracts/FactChange.php<br>Tests: `the_same_page_twice_is_one_fact_one_state_and_one_event`, `two_workers_with_the_same_orders_and_one_newer_state_leave_one_fact_and_one_state_of_each`, `one_number_in_two_shops_and_two_companies_is_three_things` | One record and one fact are held. One event is told for each change; that it stands once is for hub, that an order of a store and its invoice in Odoo are one sale for links and ties. | `06cf28d3` |
| D02.04 | Source Authority per fact/metric/company and time period, versioned and human-approved; preserve alternative observed values and reasons for preference. | NOT_STARTED |  |  |  |  |
| D02.05 | Data Reconciliation across order, invoice, payment, refund, settlement, bank and shipment; support many-to-many, partial, split, aggregated, chargeback, FX and timing differences. | NOT_STARTED |  |  |  |  |
| D02.06 | Data Lineage from aggregate to metric inputs and scoped evidence, with source time, ingest time, mapping and metric versions. | NOT_STARTED |  |  |  |  |
| D02.07 | Conflict Detection: unresolved contradictory facts are flagged, not silently overwritten; material conflicts limit affected metrics. | NOT_STARTED |  |  |  |  |
| D02.08 | Data Quality Score by dataset and company with explicit denominator, completeness, validity, freshness, uniqueness, consistency, known limitations and no artificial precision. | NOT_STARTED |  |  |  |  |
| D02.09 | Historical Intelligence: versioned mappings, revisions and snapshots; correction/backfill retains audit trail and reproducible historical calculations. | PARTIAL | fixture | backend/app/Domain/Fabric/History/Changes.php backend/app/Domain/Fabric/Intake/Intake.php<br>Tests: `how_a_budget_went_is_told_in_the_order_it_happened_whatever_came_first`, `an_older_state_that_comes_late_is_kept_and_changes_nothing_that_stands`, `an_older_row_is_filled_with_what_was_known_then_and_not_with_what_came_since` | Every state, its reader and version, and what a field was on a day stand. Versions of a mapping and a replay through them are for runs, figures told as restated for metrics and trust. | `06cf28d3` |
| D02.10 | Intelligent Mapping: AI proposals and preview; no unreviewed high-impact financial or identity mappings; validated deterministic transforms after approval. | NOT_STARTED |  |  |  |  |
| D02.11 | Unified Identity, Product 360, Customer 360, Order 360, Payment 360 and Financial/Marketing Intelligence; scope-aware views, no customer communications. | PARTIAL | fixture | backend/app/Domain/Enterprise/Things/Views/Product360.php backend/app/Domain/Enterprise/Things/Views/Customer360.php backend/app/Domain/Enterprise/Things/Views/Order360.php backend/app/Domain/Enterprise/Things/Views/Payment360.php backend/app/Domain/Enterprise/Things/Sides.php<br>Tests: `a_product_is_said_by_each_channel_and_by_odoo_beside_each_other_and_the_page_there_is_led_to`, `a_customer_is_a_number_and_what_they_bought_and_never_a_name`, `a_payment_that_names_a_number_two_stores_have_is_shown_with_neither`, `what_is_of_another_company_is_not_there_and_one_that_went_into_another_opens_that_one`, `what_a_store_has_of_each_variant_stands_with_that_variant_and_its_code_still_joins_the_other_store`, `a_thing_goes_by_what_a_source_calls_it_and_never_by_its_name_in_odoo` | The financial and marketing intelligence of the row comes with metrics, treasury and marketing. The four views open on the web; on the phone they are drawn once the piece phone draws views. | `60d3e07b` |
| D02.12 | Data Governance: purpose-limited access, data ownership, retention, PII minimization, export controls, correction and revocation policy. | PARTIAL | fixture | backend/app/Domain/Fabric/Keep/Retention.php backend/app/Domain/Fabric/Keep/Forget.php backend/app/Domain/Fabric/Datasets/Read.php backend/routes/enterprise/facts.php<br>Tests: `a_hostile_page_leaves_no_trace_of_a_person`, `the_longest_rule_holds_and_what_something_rests_on_stays`, `somebody_who_asks_to_be_forgotten_is_nobody_everywhere_in_that_company_and_stays_so`, `whoever_runs_the_center_of_a_company_chooses_for_it_and_for_no_other`, `what_goes_on_stays_and_is_as_old_as_its_end`, `a_dash_a_nought_or_a_word_for_nobody_is_nobody` | No page asks the addresses for keeping and forgetting yet. Files that leave are for ground, taking a right back at a source for life. | `06cf28d3` |
| D02.13 | Real-time or near-real-time updates only where provider and approved quotas support them; display actual lag and coverage. | TESTED | fixture | backend/app/Domain/Connect/Runs/Rhythm.php backend/app/Domain/Connect/Runs/StreamDesk.php backend/app/Domain/Connect/Runs/Coverage.php<br>Tests: `what_is_read_and_how_often_is_chosen_within_what_the_provider_lets`, `a_source_that_is_late_says_so_once_and_again_only_after_it_was_well` |  | `06cf28d3` |
| D02.14 | Match review workflow: accept/reject/split/merge local identity links, explain evidence, reversible correction and affected metric recomputation. No external entity changes. | TESTED | fixture | backend/app/Domain/Enterprise/Things/ReviewDesk.php backend/app/Http/Controllers/Api/V1/Enterprise/Links/MatchesController.php backend/app/Http/Controllers/Api/V1/Enterprise/Links/ThingsController.php backend/resources/js/pages/enterprise/links/MatchesPage.vue backend/resources/js/pages/enterprise/links/MatchPage.vue backend/resources/js/pages/enterprise/links/ThingPage.vue mobile/lib/ui/screens/enterprise/links/matches_screen.dart mobile/lib/ui/screens/enterprise/links/match_screen.dart mobile/lib/ui/screens/enterprise/links/thing_screen.dart<br>Tests: `a_question_shows_both_sides_and_what_speaks_for_it_and_a_yes_ends_it`, `who_may_not_see_a_side_sees_that_there_is_one_and_decides_nothing`, `several_are_answered_at_once_only_where_they_are_of_one_kind_and_nothing_speaks_against_them`, `yes_brings_everything_of_the_other_along_and_taking_it_back_brings_back_what_was`, `of_two_people_with_opposite_answers_one_is_heard_and_the_other_told`, `a_page_of_the_queue_does_not_wait_for_a_million_links`, `the queue names both sides and why, and sends one answer for all that were ticked`, `the queue answers in one go what goes together, and leaves out what something speaks against`, `what_a_person_takes_back_no_rule_does_again_and_what_came_by_it_leaves_with_it`, `a_no_is_said_of_two_things_whichever_of_their_keys_was_asked_about`, `what_a_person_linked_stays_when_a_code_changes` | Figures that rest on a thing are asked again through RestsOnAThing and identity.changed; the kept figures of metrics answer it once that piece is joined. | `60d3e07b` |
| D02.15 | Common metric registry and source coverage contract for all consumers, including AI, APIs, reports, dashboards and exports. | TESTED | fixture | backend/app/Domain/Intelligence/MetricRegistry.php backend/app/Domain/Intelligence/Metrics/OfSelling.php backend/app/Domain/Enterprise/Metrics/Dictionary.php backend/app/Domain/Intelligence/Told/SaysHowFarItIsRead.php<br>Tests: `the_explorer`, `the_dashboards`, `the_reports_a_person_puts_together`, `the_goals_the_alerts_and_the_papers_of_a_company`, `the_months_of_a_goal_and_the_outlook`, `the_budgets`, `the_tools_of_the_assistant`, `every_figure_is_told_in_both_languages_with_its_formula_and_its_basis` | One registry and one contract for what is covered, asked by every older door with the same digits. | `60d3e07b` |
| D02.16 | Extend Data Trust and event/recovery capabilities per D11; safe replay, lineage and cross-source quality monitoring. | NOT_STARTED |  |  |  |  |

## Meaning of money and its proofs (sections 5.1, 5.2)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S5.1.1 | One source speaks for a fact of a company, approved; the shop for the state of an order, Odoo for posted accounts, the gateway for capture and fee, the bank for money moved, the carrier for delivery | NOT_STARTED |  |  |  |  |
| S5.1.2 | Ordered, recognised, captured, expected and received amounts are different figures; a receipt at the bank is no second sale; what a platform claims is a signal | TESTED | fixture | backend/app/Domain/Intelligence/Metrics/OfSelling.php backend/app/Domain/Intelligence/Metrics/OfMoneyTaken.php backend/app/Domain/Intelligence/Metrics/OfPayoutsAndBank.php backend/app/Domain/Intelligence/Metrics/OfAdvertising.php backend/app/Domain/Intelligence/Economics/Settlement.php backend/app/Domain/Intelligence/Told/Heard.php backend/app/Domain/Intelligence/Told/Lives.php<br>Tests: `an_order_its_payment_and_its_claim_are_three_figures_and_no_sum`, `what_should_come_is_not_what_came_until_the_bank_shows_it_and_something_ties_the_two`, `two_claims_to_one_order_are_not_two_sales`, `what_the_bank_booked_and_took_back`, `a_store_that_went_to_a_sister_company_and_back_has_each_order_once`, `of_two_orders_that_are_one_sale_the_one_that_was_sold_stays`, `what_came_back_of_one_sale_came_back_once`, `a_parcel_is_told_by_the_carrier_and_its_cash_is_taken_once`, `what_a_bank_took_back_is_not_received_although_the_first_stays_booked`, `what_reached_the_bank_is_neither_short_nor_right_while_a_fee_is_not_known` | Ordered, invoiced, captured, claimed, settled and received are figures of their own; no figure adds two of them. | `60d3e07b` |
| S5.1.3 | Order numbers and invoices in part, several parcels, batches and several currencies; an equal amount alone proves nothing; timing, discrepancy and too little evidence are told apart | NOT_STARTED |  |  |  |  |
| S5.1.4 | A decision by hand needs a right, a reason and leaves a trace; a correction changes only what is here | NOT_STARTED |  |  |  |  |
| S5.1.5 | Commercial lines of invoices stay classified as before; no division by a guessed factor and no reset mirror | TESTED | fixture | backend/tests/Feature/Intelligence/EveryOlderFigureIsWhatItWasTest.php backend/app/Domain/Intelligence/FactSource.php<br>Tests: `EveryOlderFigureIsWhatItWasTest` | Nothing of the lines of invoices was changed: every older figure, and those by product and unit among them, is compared to the digit with what it was before. | `60d3e07b` |
| X5.1 | Order, invoice, payment and claim of SAR 300 are one sale of SAR 300 | NOT_STARTED |  |  |  |  |
| X5.2 | SAR 300 less 80, 20, 6 and 45 is a contribution of SAR 149 or 49.666…%, estimated where the share of advertising has no evidence | TESTED | fixture | backend/app/Domain/Intelligence/Economics/Contribution.php backend/app/Domain/Intelligence/Economics/Left.php<br>Tests: `what_is_left_of_a_sale_is_an_estimate_where_the_share_of_advertising_is_one`, `a_cost_nobody_told_is_named_and_never_nought` | Worked out by the engine to 149.000 and 49.666… percent, estimated with its reason. | `60d3e07b` |
| X5.3 | 300 captured less 6 is an expected payout of 294: expected until a bank movement with the right link verifies it | NOT_STARTED |  |  |  |  |
| X5.4 | The same SKU, e-mail or order number in two companies or stores links nothing | PARTIAL | fixture | backend/app/Domain/Fabric/Identity/Rules.php backend/app/Domain/Fabric/Identity/Matcher.php backend/app/Domain/Fabric/Identity/Keys.php backend/app/Domain/Connect/Life/SourceDesk.php<br>Tests: `an_order_an_article_and_a_customer_that_are_equal_in_two_companies_are_two_of_each`, `one_order_number_in_two_stores_of_a_company_is_two_orders_while_an_article_and_a_customer_are_one`, `given_back_and_given_again_it_goes_on_where_it_ended_and_each_order_is_counted_once`, `by_way_of_another_company_each_has_what_was_read_for_it_and_no_order_twice` | Held for two companies, and for order numbers in two stores. Not held as written for two stores of ONE company: a SKU or bar code that stands once on each side, and the same person, are linked there, as D02.02 and C7 ask. Whoever reads the row decides which of the two is meant. | `60d3e07b` |
| X5.5 | A field that vanished at a source degrades the figures it carries and is never filled with noughts | NOT_STARTED |  |  |  |  |

## D03 Marketing Intelligence

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D03.01 | Campaign Intelligence — campaign/ad set/ad dimensions, performance history, actual provider semantics, comparable periods and account currency. | NOT_STARTED |  |  |  |  |
| D03.02 | Creative Intelligence — authorized creative metadata/assets and performance by format, theme and variant; distinguish correlations from creative causal effect. | NOT_STARTED |  |  |  |  |
| D03.03 | Budget Intelligence — allocation, pacing, spend vs plan and scenario recommendations with constraints and uncertainty. | NOT_STARTED |  |  |  |  |
| D03.04 | Budget Disruption Monitor — detect sharp/repeated budget changes and performance shifts; compare timing, learning/status signals where available, seasonality, promotions, stock and audience changes; never assume causality or fixed recovery time. | NOT_STARTED |  |  |  |  |
| D03.05 | Attribution Intelligence — platform-reported attribution by window and model, overlap warnings, dedup observed first-party orders when lawful and evidenced; no unprovable cross-device identity or incremental attribution. | NOT_STARTED |  |  |  |  |
| D03.06 | Predictive Marketing — forecasts of spend, CAC, sales and ROAS with evaluation, uncertainty and minimum evidence. | NOT_STARTED |  |  |  |  |
| D03.07 | Marketing Profitability — contribution using consistent net sales, COGS, discounts, returns, shipping, payment/marketplace fees and allocated ad cost, avoiding double allocation. | NOT_STARTED |  |  |  |  |
| D03.08 | Audience Intelligence — authorized audience aggregates, new/repeat customer segments, geography and cohort; privacy/consent limits, no sensitive inferred targeting. | NOT_STARTED |  |  |  |  |
| D03.09 | Ad Fatigue Detection — trend in frequency, CTR, conversion/CAC and other available signals; distinguish fatigue from seasonality or supply changes. | NOT_STARTED |  |  |  |  |
| D03.10 | Funnel Intelligence — acquisition, visits, cart, checkout, purchase and drop-off where event coverage supports comparison; dedup events and align windows. | NOT_STARTED |  |  |  |  |
| D03.11 | Marketing Experiment Center — hypotheses, exposure dates, controls, metrics, results and limits; observational comparisons not mislabeled as randomized experiments. | NOT_STARTED |  |  |  |  |
| D03.12 | Scaling Advisor — recommend constrained allocation/expansion, compare marginal expected return, saturation and risk; human executes externally. | NOT_STARTED |  |  |  |  |
| D03.13 | Marketing Decision Memory — record hypothesis, decision, evidence, assumptions, outcome and review using existing decision/memory infrastructure. | NOT_STARTED |  |  |  |  |
| D03.14 | Seasonality Intelligence — Ramadan, holidays, local seasonality, promotions and calendar effects using relevant location and historical evidence. | NOT_STARTED |  |  |  |  |
| D03.15 | Marketing Guardian — monitor anomalies, waste, opportunities and risk; create scoped internal findings/tasks through shared Autopilot, suppress duplicates. | NOT_STARTED |  |  |  |  |

## Rules and proofs of marketing (section 6.1)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S6.1.1 | Spend, impressions, clicks, reach, frequency, CTR, CPC, CPM, claimed purchases and revenue, platform ROAS, real revenue, MER, blended and channel CAC, LTV, payback, contribution, lift: each defined on its own | NOT_STARTED |  |  |  |  |
| S6.1.2 | ROAS is not averaged, claims are not added to sales, a denominator of nought is undefined | NOT_STARTED |  |  |  |  |
| S6.1.3 | Budget simulator by company, account, channel, campaign and period; three cases; saturation where evidence carries it; fixed ROAS told as an assumption | NOT_STARTED |  |  |  |  |
| X6.1 | 50,000 at an assumed ROAS of 4 and a margin of 45%: sales 200,000, after advertising 40,000, break-even ROAS 2.222… | NOT_STARTED |  |  |  |  |
| X6.2 | Two platforms claim one order: two claims, one sale, overlap known or unknown | NOT_STARTED |  |  |  |  |
| X6.3 | A cut from 50k to 25k and back is compared with its ground, period and what else happened; no cause and no time of recovery promised | NOT_STARTED |  |  |  |  |

## D04 Commerce Intelligence

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D04.01 | Store Intelligence — sales, growth, order status, net revenue, returns and margin by store. | NOT_STARTED |  |  |  |  |
| D04.02 | Marketplace Intelligence — seller performance, order/settlement coverage and platform-specific differences. | NOT_STARTED |  |  |  |  |
| D04.03 | Channel Profitability — compare contribution by channel on compatible cost, currency, period and tax basis. | NOT_STARTED |  |  |  |  |
| D04.04 | Unified Product Intelligence — scoped product/variant identity, SKU/GTIN mapping and performance across authorized channels. | NOT_STARTED |  |  |  |  |
| D04.05 | Order Profitability — item/order contribution with allocation evidence, partial returns and completeness. | NOT_STARTED |  |  |  |  |
| D04.06 | Pricing Intelligence — monitor observed prices, floors/constraints and margins; recommend only, no price updates. | NOT_STARTED |  |  |  |  |
| D04.07 | Promotion Intelligence — coupon, discount, bundle and promotion economics; separate discounts already deducted from net sales. | NOT_STARTED |  |  |  |  |
| D04.08 | Returns & Cancellation Intelligence — reasons, stages, refund amount, restocking, freight and loss where known. | NOT_STARTED |  |  |  |  |
| D04.09 | Customer Commercial Intelligence — cohorts, repeat purchases, RFM, retention and value using minimized scoped identities; no communication or lead pipeline. | NOT_STARTED |  |  |  |  |
| D04.10 | Basket Intelligence — average basket, product affinity and cross-sell opportunities; use eligible orders and support counts. | NOT_STARTED |  |  |  |  |
| D04.11 | Catalogue Intelligence — missing products, inconsistent variants, data, prices and assortment; no product publishing. | NOT_STARTED |  |  |  |  |
| D04.12 | Marketplace Fee Intelligence — commissions, fulfillment/storage/platform fees, fee changes and settlement evidence. | NOT_STARTED |  |  |  |  |
| D04.13 | Commerce Forecasting — demand, sales and contribution scenarios using existing demand/forecast models. | NOT_STARTED |  |  |  |  |
| D04.14 | Channel Expansion Intelligence — recommend products/channels/markets with V5 opportunity lifecycle and feasibility checks. | NOT_STARTED |  |  |  |  |
| D04.15 | Commercial Scenario Simulator — change price, discounts, costs, commissions, return rate and marketing assumptions; model demand uncertainty. | NOT_STARTED |  |  |  |  |
| D04.16 | Commerce Guardian — detect degradation, margin erosion, anomalies and opportunities; shared alerts/tasks. | NOT_STARTED |  |  |  |  |

## Rules and proofs of commerce (section 7.1)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S7.1.1 | Commercial audit: below variable cost, promotions at a loss, prices and currencies that differ without reason, changed commissions, order against invoice and payment, dear acquisition, stock differences, unusual returns, much sold with little margin | NOT_STARTED |  |  |  |  |
| S7.1.2 | Differences between channels that are meant and those of tax are told from errors; findings go to auditor, CFO or commercial role | NOT_STARTED |  |  |  |  |
| S7.1.3 | Contribution, gross profit and operating profit are three things; rules of allocation and missing costs are shown; ABC, reorder, demand and what-if are used again | NOT_STARTED |  |  |  |  |
| S7.1.4 | Prices with and without tax, fixed and variable fees, and no one formula for providers with different contracts | NOT_STARTED |  |  |  |  |
| X7.1 | 120 less 40, 18, 12 and 15 is 35 or 29.166…%; break-even 67 / 0.85 = 78.8235…, without a promise of demand | NOT_STARTED |  |  |  |  |

## D05 Treasury Intelligence

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D05.01 | Bank Account Intelligence — balances and movements by account/currency/company with source timestamp, statement coverage and pending vs booked state. | NOT_STARTED |  |  |  |  |
| D05.02 | Payment Gateway Intelligence — capture, authorization, failure, refund, dispute, fees and provider-specific payment statuses. | NOT_STARTED |  |  |  |  |
| D05.03 | Intelligent Financial Reconciliation — order/invoice/payment/settlement/bank matching with timing and tolerance controls. | NOT_STARTED |  |  |  |  |
| D05.04 | Settlement Intelligence — expected vs actual payout, delays, withheld funds, reserves and settlement aging. | NOT_STARTED |  |  |  |  |
| D05.05 | Group Treasury Intelligence — authorized cash view by legal company, currency, bank and account; distinguish restricted, unavailable and transferable funds. | NOT_STARTED |  |  |  |  |
| D05.06 | Currency & FX Intelligence — conversion, source/time, bank spreads, transaction vs presentation FX and exposure; reuse existing FX rules. | NOT_STARTED |  |  |  |  |
| D05.07 | Predictive Cash Intelligence — rolling cash forecasts with collections, obligations and scenarios; reuse Cash Flow Forecast. | NOT_STARTED |  |  |  |  |
| D05.08 | Working Capital Intelligence — receivables, payables, inventory, cash conversion cycle and limitations when accounting evidence is incomplete. | NOT_STARTED |  |  |  |  |
| D05.09 | Banking Fee Intelligence — bank, processor and FX fees; avoid counting a fee already included in an accounting or settlement amount twice. | NOT_STARTED |  |  |  |  |
| D05.10 | Refund & Chargeback Intelligence — lifecycle, aging, fees, outstanding dispute value and recovered amounts. | NOT_STARTED |  |  |  |  |
| D05.11 | Cash on Delivery Intelligence — delivered COD, remittance schedules, amounts collected vs received and overdue cases. | NOT_STARTED |  |  |  |  |
| D05.12 | Financial Commitments Monitor — supplier obligations, subscriptions, tax deadlines from V4 and other due dates with evidence. | NOT_STARTED |  |  |  |  |
| D05.13 | Treasury Scenario Simulator — cash flows, restricted cash, funding and hypothetical intercompany movements subject to legal/accounting rules; recommendation only. | NOT_STARTED |  |  |  |  |
| D05.14 | Financial Anomaly Detection — duplicate, unexpected fee, unexplained movement, timing gap and outlier cases; anomaly is not proof of fraud. | NOT_STARTED |  |  |  |  |
| D05.15 | Capital Efficiency Intelligence — utilization and allocation options, working capital and liquidity exposure; no autonomous investment. | NOT_STARTED |  |  |  |  |
| D05.16 | Treasury Guardian — continuous risk monitoring, escalation and internal tasks under scope and budget. | NOT_STARTED |  |  |  |  |

## Rules and proofs of treasury (section 8.1)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S8.1.1 | Original currency, rate with day and source, and the company at law stay; raw, restricted, usable and pending amounts apart | NOT_STARTED |  |  |  |  |
| S8.1.2 | Statements and imports with doubles refused, pending that becomes booked, reversals; no card number, code or bank password is kept | TESTED | fixture | backend/app/Domain/Connect/Files/Bank/Statements.php backend/app/Domain/Connect/Files/Takes.php backend/app/Domain/Connect/Files/Unwelcome.php<br>Tests: `two_statements_that_share_a_week_bring_each_movement_once_whichever_comes_first`, `what_was_still_to_come_and_never_came_goes_with_the_next_statement`, `a_statement_of_swift_is_read_with_and_without_a_day_of_booking_and_with_what_is_taken_back`, `taking_a_statement_back_leaves_what_another_one_says_too` |  | `e903c7a5` |
| S8.1.3 | A forecast shows opening balance, collections, obligations, suppliers, debt, tax and restricted money with assumptions, timing and confidence | NOT_STARTED |  |  |  |  |
| S8.1.4 | A missing or short payout is found; nothing is told as settled from an authorisation; batches, reserves and chargebacks are respected; no tool to pay, borrow, invest or dispute | NOT_STARTED |  |  |  |  |
| X8.1 | 100k + 45k − 35k − 60k − 15k = 35k at the end, under the assumptions told | NOT_STARTED |  |  |  |  |

## D06 Supply Chain Intelligence

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D06.01 | Supplier Intelligence — prices, terms, quality, reliability and lead-time trends from authorized evidence. | NOT_STARTED |  |  |  |  |
| D06.02 | Procurement Intelligence — purchase history, volume tiers, cost changes, terms and savings opportunities. | NOT_STARTED |  |  |  |  |
| D06.03 | International Shipping Intelligence — air/sea/road costs, milestones, delays and route/vendor performance. | NOT_STARTED |  |  |  |  |
| D06.04 | Import & Customs Intelligence — customs, clearance and evidence-based requirements via V4; never infer a duty rate or submit declarations. | NOT_STARTED |  |  |  |  |
| D06.05 | Landed Cost Intelligence — allocated eligible purchase/freight/insurance/duty/clearance cost by SKU or shipment; no double counting. | NOT_STARTED |  |  |  |  |
| D06.06 | Warehouse Intelligence — stock, utilization, storage costs, handling, capacity and discrepancies. | NOT_STARTED |  |  |  |  |
| D06.07 | Inventory Distribution Intelligence — recommend stock allocations across authorized warehouses, markets and channels with constraints. | NOT_STARTED |  |  |  |  |
| D06.08 | Batch & Expiry Intelligence — lot tracking, expiration dates, stock-at-risk and FEFO recommendations where data exists. | NOT_STARTED |  |  |  |  |
| D06.09 | Last-Mile Delivery Intelligence — cost, speed, SLA, delivery success and failure by geography/service/COD cohort. | NOT_STARTED |  |  |  |  |
| D06.10 | Fulfillment Intelligence — handling, picking/packing, service costs, capacity and processing times. | NOT_STARTED |  |  |  |  |
| D06.11 | Reverse Logistics Intelligence — returns, failed delivery, reverse freight, recoverable inventory and associated losses. | NOT_STARTED |  |  |  |  |
| D06.12 | Lead Time Intelligence — supplier order to receipt/available-to-sell intervals, distributions and variability. | NOT_STARTED |  |  |  |  |
| D06.13 | Supply Chain Risk Intelligence — concentration, delay, stockout and disruption risks, cross-link to D11 continuity. | NOT_STARTED |  |  |  |  |
| D06.14 | Predictive Supply Intelligence — demand, lead time and inventory risk predictions; reuse Smart Reorder and Demand Forecasting. | NOT_STARTED |  |  |  |  |
| D06.15 | Supply Chain Scenario Simulator — compare shipment sizes, methods, terms, currency, allocation and lead-time scenarios. | NOT_STARTED |  |  |  |  |
| D06.16 | Supplier Performance Score — explainable quality, price, fulfillment and reliability dimensions, sample size and coverage. | NOT_STARTED |  |  |  |  |
| D06.17 | Product Quality Intelligence — defects, damaged batches, claims and quality evidence; link to V4 product safety/compliance. | NOT_STARTED |  |  |  |  |
| D06.18 | Supply Chain Guardian — monitor risk, expiry, costs, supply and stock exceptions; scoped internal follow-up. | NOT_STARTED |  |  |  |  |

## Rules and proofs of supply (section 9.1)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S9.1.1 | Landed cost of mixed consignments, partial receipts, corrections, Incoterms, allocation by quantity, value, weight, volume or an approved share; tax that comes back told apart; not twice what the valuation holds | NOT_STARTED |  |  |  |  |
| S9.1.2 | Lots, batch, place, expiry and free quantity; a missing day is unknown; days to expiry, sell-through and FEFO; affected lots and sales for a possible recall; nothing expired or unsafe recommended | NOT_STARTED |  |  |  |  |
| S9.1.3 | Carriers compared by service, zone, weight, COD, returns, period and number of cases; promised and observed time apart; the whole economics of a delivered order | NOT_STARTED |  |  |  |  |
| X9.1 | 1,000 × 4 + 800 + 300 + 250 = 5,350 and 5.35 a unit | NOT_STARTED |  |  |  |  |

## D07 Technology & SaaS Intelligence

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D07.01 | Subscription Intelligence — MRR, ARR, active subscriptions, subscribed customers, ARPA, renewals and recurring-revenue movement; reuse existing definitions. | NOT_STARTED |  |  |  |  |
| D07.02 | Churn Intelligence — subscriber/revenue churn, cohorts, usage decline and renewal risk; explain model limitations. | NOT_STARTED |  |  |  |  |
| D07.03 | SaaS Unit Economics — CAC, LTV/cohort contribution, acquisition payback and revenue retention with clear horizons. | NOT_STARTED |  |  |  |  |
| D07.04 | Package Profitability — revenue, variable and allocated shared cost by plan, project and subscriber when authorized. | NOT_STARTED |  |  |  |  |
| D07.05 | Infrastructure Intelligence — server, hosting, network, storage and resource usage/cost monitoring. | NOT_STARTED |  |  |  |  |
| D07.06 | Cloud FinOps Intelligence — allocated/unallocated cloud costs, tags, usage, budgets and potential optimization. | NOT_STARTED |  |  |  |  |
| D07.07 | API Usage Intelligence — consumption, limits, latency, billing units and costs by approved provider/project. | NOT_STARTED |  |  |  |  |
| D07.08 | AI Cost Intelligence — model/token/tool consumption and costs; reconcile actual bills vs estimates; reuse AI Core/LiteLLM cost tracking. | NOT_STARTED |  |  |  |  |
| D07.09 | Service Health Intelligence — measured availability, latency, errors and incident signals, with monitoring coverage and sampling. | NOT_STARTED |  |  |  |  |
| D07.10 | Mobile App Intelligence — authorized download, active user, retention, rating, crash and release analytics. | NOT_STARTED |  |  |  |  |
| D07.11 | Software Development Intelligence — repository milestones, PRs, CI, tests, issues, releases and requirements traceability from authorized GitHub/GitLab data. | NOT_STARTED |  |  |  |  |
| D07.12 | Technology Security Intelligence — authorized security alerts, dependency and exposure indicators; no exploit attempts or unapproved scanning. | NOT_STARTED |  |  |  |  |
| D07.13 | Product Usage Intelligence — feature adoption, engagement and usage trends with minimized telemetry. | NOT_STARTED |  |  |  |  |
| D07.14 | SLA Intelligence — documented target vs observed service indicators, downtime, coverage and contractual exceptions. | NOT_STARTED |  |  |  |  |
| D07.15 | Technology Dependency Intelligence — provider concentration, critical dependencies and disruption exposure. | NOT_STARTED |  |  |  |  |
| D07.16 | Software License Intelligence — contracts, seats, renewals, usage and costs from authorized sources, reuse V4 license/contract records. | NOT_STARTED |  |  |  |  |
| D07.17 | Predictive Technology Intelligence — usage, subscription, infrastructure and cost forecasts with evaluation. | NOT_STARTED |  |  |  |  |
| D07.18 | SaaS Scenario Simulator — plans, prices, subscriber counts, usage and infrastructure cost scenarios. | NOT_STARTED |  |  |  |  |
| D07.19 | Technology Waste Detection — underutilized resources, idle seats, duplicate services and cost anomalies; recommendation only. | NOT_STARTED |  |  |  |  |
| D07.20 | Technology Guardian — monitor project, cost, availability, dependency and security risks; scoped internal investigation. | NOT_STARTED |  |  |  |  |

## Rules and proofs of technology (section 10.1)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S10.1.1 | Recurring run rate, recognised revenue, invoices collected, one-time charges, reductions, credits and trials apart; subscriber, subscription and active user defined | NOT_STARTED |  |  |  |  |
| S10.1.2 | Churn with its denominator and cohort; none inferred from missing telemetry; shared costs by approved drivers and the rest told as unallocated | NOT_STARTED |  |  |  |  |
| S10.1.3 | Progress of a project only against an approved, versioned plan with evidence for each item; committed, merged, tested, published and verified apart; otherwise unknown with the activity seen | NOT_STARTED |  |  |  |  |
| S10.1.4 | Private code is not read beyond its scope and never sent to a model; nothing in a repository, server, plan or app is changed | NOT_STARTED |  |  |  |  |
| X10.1 | 1,000 subscribers at 29, 8 variable and 4,000 fixed: 29,000, 12,000, 17,000; break-even 191 | NOT_STARTED |  |  |  |  |

## D08 Continuous Operational Excellence

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D08.01 | Operational Performance Intelligence — throughput, cycle time, service quality, cost and goals by applicable business process. | NOT_STARTED |  |  |  |  |
| D08.02 | Enterprise Waste Detection — identify avoidable expense, redundant resources and operational losses from shared domain findings. | NOT_STARTED |  |  |  |  |
| D08.03 | Business Process Intelligence — process definition, stages, expected and observed time, ownership and outcome. | NOT_STARTED |  |  |  |  |
| D08.04 | Process Mining — reconstruct actual paths from authorized case IDs, activity timestamps and event logs; handle missing/out-of-order events. | NOT_STARTED |  |  |  |  |
| D08.05 | Bottleneck Detection — identify delay distributions, queues, rework and constraint candidates with evidence. | NOT_STARTED |  |  |  |  |
| D08.06 | Cost Efficiency Intelligence — cost per outcome/activity, scale effects and deviations; separate fixed/variable costs. | NOT_STARTED |  |  |  |  |
| D08.07 | Root Cause Analysis — propose and test causal hypotheses; distinguish evidence, correlation and uncertainty. | NOT_STARTED |  |  |  |  |
| D08.08 | Productivity Intelligence — process/team/resource throughput and quality indicators; avoid intrusive individual monitoring and unsupported personnel judgments. | NOT_STARTED |  |  |  |  |
| D08.09 | Operational KPI Management — governed definitions, baselines, targets, owners, applicability and exceptions. | NOT_STARTED |  |  |  |  |
| D08.10 | SOP Intelligence — link approved versioned procedures, process evidence and conformance; reuse document/knowledge foundation. | NOT_STARTED |  |  |  |  |
| D08.11 | Recurring Expense Monitor — periodic obligations, renewal dates, duplicates, utilization and review. | NOT_STARTED |  |  |  |  |
| D08.12 | Operational Duplication Detection — overlapping tools, repeated tasks, duplicated processes and spend; validate before recommending removal. | NOT_STARTED |  |  |  |  |
| D08.13 | Resource Allocation Intelligence — compare capacity/use and propose internal allocation options subject to permissions and constraints. | NOT_STARTED |  |  |  |  |
| D08.14 | Internal Benchmarking — compare like-for-like companies/processes with normalized scope, unit, period and activity profile. | NOT_STARTED |  |  |  |  |
| D08.15 | Predictive Operational Risk — forecast delays, cost overrun or process degradation where evidence supports it. | NOT_STARTED |  |  |  |  |
| D08.16 | Operational Scenario Simulator — compare changes in costs, capacity, processing time and constraints using shared What-if. | NOT_STARTED |  |  |  |  |
| D08.17 | Continuous Improvement Engine — discover, investigate, measure, simulate, recommend, approve, assign, monitor, verify, learn. | NOT_STARTED |  |  |  |  |
| D08.18 | Savings & Value Realization — distinguish estimated, approved, implemented and verified realized impact; net implementation cost, avoid overlap. | NOT_STARTED |  |  |  |  |
| D08.19 | Operational Decision Memory — preserve approved problems, hypotheses, options, decisions and reviewed outcomes with scoped retrieval. | NOT_STARTED |  |  |  |  |
| D08.20 | Operational Excellence Guardian — continuously monitor relevant operational indicators, create deduplicated internal findings. | NOT_STARTED |  |  |  |  |

## Rules of operations (section 11.1)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S11.1.1 | Templates for order to cash, procure to pay, import to stock, fulfilment, close, delivery of software and approval; events with case, activity, time, source and zone | NOT_STARTED |  |  |  |  |
| S11.1.2 | Variants, waiting and work, cases cut off, rework, conformance, bottlenecks; no stage invented; measured against agreed targets | NOT_STARTED |  |  |  |  |
| S11.1.3 | Score by kind of business with approved weights, direction, freshness, coverage and explanation; what does not fit is left out, what is missing lowers confidence | NOT_STARTED |  |  |  |  |
| S11.1.4 | Ledger of savings: one identity across areas, range, ground, what else happened, evidence, cost, window, reviewer; only verified outcomes are realised; failures are kept | NOT_STARTED |  |  |  |  |
| S11.1.5 | No ranking of unlike businesses and no judgement on people from signals | NOT_STARTED |  |  |  |  |

## D09 Executive Command & Control Tower

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D09.01 | Global Enterprise Overview — finance, commerce, marketing, treasury, supply, technology, operations and prior-version summaries. | NOT_STARTED |  |  |  |  |
| D09.02 | Multi-Company Command Center — company selection, authorized group views, business profiles and proper aggregation. | NOT_STARTED |  |  |  |  |
| D09.03 | Enterprise Health Score — financial, legal, strategic, marketing, commercial, operational and technology dimensions with applicability/coverage. | NOT_STARTED |  |  |  |  |
| D09.04 | Integration Control Tower — provider/account/dataset health, lag, coverage, auth expiry and errors. | NOT_STARTED |  |  |  |  |
| D09.05 | Unified Alert Center — deduplicate cross-engine findings, retain individual evidence, severity, assignee and unresolved status. | NOT_STARTED |  |  |  |  |
| D09.06 | Intelligent Priority Engine — impact, urgency, legal risk, evidence confidence, effort and related issues; explain ranking and escalation. | NOT_STARTED |  |  |  |  |
| D09.07 | Executive KPI Center — owner-approved goals, metric versions, trends, thresholds and drilldown. | NOT_STARTED |  |  |  |  |
| D09.08 | AI Executive Coordination — existing V6 workforce status, task handoff and existing decision board links. | NOT_STARTED |  |  |  |  |
| D09.09 | Enterprise Risk Overview — cross-domain risks, severity, exposure, evidence and mitigation status. | NOT_STARTED |  |  |  |  |
| D09.10 | Enterprise Opportunity Overview — growth, savings, expansion and improvement opportunities; use existing V5 lifecycle. | NOT_STARTED |  |  |  |  |
| D09.11 | Predictive Enterprise Intelligence — compose shared forecasts, ranges and limitations without double counting or false precision. | NOT_STARTED |  |  |  |  |
| D09.12 | Executive Decision Queue — approvals/rejections/delegation via existing ApprovalGate; no external execution attached to approval. | NOT_STARTED |  |  |  |  |
| D09.13 | Decision Outcome Monitor — compare expected and observed results with review and causal limitations. | NOT_STARTED |  |  |  |  |
| D09.14 | Enterprise Benchmarking — authorized normalized comparisons; no misleading rank across incompatible businesses. | NOT_STARTED |  |  |  |  |
| D09.15 | Group Scenario Center — coordinated finance, marketing, commerce, supply and technology scenario assumptions and impacts. | NOT_STARTED |  |  |  |  |
| D09.16 | Executive Reporting Center — daily/weekly/monthly, configurable schedules, authorized export, existing report infrastructure. | NOT_STARTED |  |  |  |  |
| D09.17 | Adaptive Executive Dashboard — business-type-specific widgets, personal layout and filters using existing Dashboard Builder. | NOT_STARTED |  |  |  |  |
| D09.18 | Enterprise Guardian — aggregate domain guardian signals, correlation and escalation, not a second independent Autopilot. | NOT_STARTED |  |  |  |  |

## Rules of the tower (section 12.1)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S12.1.1 | What matters today: issues, opportunities, integrations, decisions, finances and operations, what employees look into | NOT_STARTED |  |  |  |  |
| S12.1.2 | Severity, state, putting off or closing with a reason, related incidents, safe links; doubles held back and never an open critical one; stale and partial shown | NOT_STARTED |  |  |  |  |
| S12.1.3 | Seven dimensions with approved profile and weights out of component scores; one matter in several dimensions is disclosed; the one of law is no certificate | NOT_STARTED |  |  |  |  |
| S12.1.4 | Only what fits is added up in a group, with eliminations, rates and scope; incomplete is told as partial | NOT_STARTED |  |  |  |  |
| S12.1.5 | Proposal, approval, carrying out, observed outcome and verified effect apart; bad results shown; reports planned by what exists and nothing sent outside | NOT_STARTED |  |  |  |  |

## D10 Multi-Agent Enterprise Management

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D10.01 | Autonomous Work Orchestration — existing scheduler coordinates scoped priorities and available budgets. | NOT_STARTED |  |  |  |  |
| D10.02 | Cross-Department Collaboration — share only authorized findings/evidence, not raw unrestricted cross-company data. | NOT_STARTED |  |  |  |  |
| D10.03 | Autonomous Task Discovery — domain guardians create useful internal work without owner prompting. | NOT_STARTED |  |  |  |  |
| D10.04 | Continuous Work Scheduling — configurable cadence, event-driven follow-up, quiet/maintenance windows and backpressure. | NOT_STARTED |  |  |  |  |
| D10.05 | Autonomous Investigation — read-only tools, source evidence, hypothesis testing and uncertainty. | NOT_STARTED |  |  |  |  |
| D10.06 | Multi-Agent Delegation — typed tasks, scoped capabilities, deadlines, handoff evidence and no privilege amplification. | NOT_STARTED |  |  |  |  |
| D10.07 | Independent Decision Review — separate authorized reviewer, especially for material financial/legal/security decisions; record disagreement. | NOT_STARTED |  |  |  |  |
| D10.08 | Enterprise Simulation — shared What-if and scenario tools; exact calculations outside unconstrained LLM text generation. | NOT_STARTED |  |  |  |  |
| D10.09 | Intelligent Approval Routing — existing approval policies, authorized human approver and separation of duties. | NOT_STARTED |  |  |  |  |
| D10.10 | Continuous Outcome Monitoring — track approved human-executed changes and observed results; do not equate approval with execution. | NOT_STARTED |  |  |  |  |
| D10.11 | Organizational Learning — scoped reviewed memory, policy version and reusable lessons; no unreviewed policy changes or model training implied. | NOT_STARTED |  |  |  |  |
| D10.12 | Cross-Engine Intelligence — governed access to financial/legal/strategic and V7 domain tools with common metric definitions. | NOT_STARTED |  |  |  |  |
| D10.13 | Permission Governance — human-administered role/company/source/purpose/tool permissions; no autonomous self-grants. | NOT_STARTED |  |  |  |  |
| D10.14 | AI Workforce Cost Control — per-run/role/company budgets, token/tool ceilings, cost accounting and shared model selection. | NOT_STARTED |  |  |  |  |
| D10.15 | AI Employee Performance — verified accuracy, evidence, helpfulness, security compliance, cost and outcomes rather than volume. | NOT_STARTED |  |  |  |  |
| D10.16 | Autonomous Escalation — internal escalation to authorized reviewer/owner for material risks or blocked work. | NOT_STARTED |  |  |  |  |
| D10.17 | Workforce Emergency Control — pause/resume, revoke access, kill switch, stop queued/running work safely; audited human controls. | NOT_STARTED |  |  |  |  |
| D10.18 | Full Workforce Accountability — trace job, scope, input provenance, tools, model, policy, cost, recommendation and review without storing unnecessary secrets or private reasoning. | NOT_STARTED |  |  |  |  |

## Rules of the workforce (section 13)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S13.1.1 | L1 and L2 within scope and budget, L3 at most; L4 has no route, tool or credential | NOT_STARTED |  |  |  |  |
| S13.1.2 | Budgets, rights, source authority, contracts, policies, conclusions of law and sensitive links need a person; nobody approves their own; no writing of settings, no deleting of evidence | NOT_STARTED |  |  |  |  |
| S13.1.3 | Rights are asked again when work is queued and when a tool is used; taking back stops what waits | NOT_STARTED |  |  |  |  |
| S13.2 | The ten roles get their part of V7 in new versions; a missing role is given to one that exists | NOT_STARTED |  |  |  |  |
| S13.3.1 | One finding for a margin that falls; each looks at their part; the auditor checks; the board compares; a person approves and acts outside; the outcome is compared with its ground | NOT_STARTED |  |  |  |  |
| S13.3.2 | Documents and payloads are data; an order in them gives no tool, destination, credential, budget or right | NOT_STARTED |  |  |  |  |

## D11 The eight supplements

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| D11.01 | Revenue Assurance & Leakage Intelligence: uncollected completed orders, unbilled active subscriptions, uncompensated delivered service, missing settlement or COD, erroneous discount or commission, missing refunds and contractual credits | NOT_STARTED |  |  |  |  |
| D11.01.a | Expected amounts by contract or operation are compared with recognised, billed, collected and settled ones; trials, credits, timing, write-offs, tax corrections and too little evidence are told apart from a suspected leak | NOT_STARTED |  |  |  |  |
| D11.01.b | One finding and one ledger of value over all guardians: exposure estimated, amount recovered, independently verified; no invoice, message, charge or claim | NOT_STARTED |  |  |  |  |
| D11.01.c | An active plan in its grace period is no confirmed leak; a service delivered with evidence and without its invoice opens a case; a short payout found by D05 is not recovered twice | NOT_STARTED |  |  |  |  |
| D11.02 | Commercial Contract Intelligence: exclusive territories, price lists, rebates by volume, least quantity, commissions, bonuses, terms of payment and delivery, SLA and credits, out of versioned contracts with clause, days, currency and scope | NOT_STARTED |  |  |  |  |
| D11.02.a | What a model reads out of a contract is a draft until an authorised person verified it; the contracts and the workflow of law of V4 are used | NOT_STARTED |  |  |  |  |
| D11.02.b | Approved terms are compared with orders, fees, invoices, delivery and service; exceptions, claims one may have and their last days; no conclusion of law, nobody contacted | NOT_STARTED |  |  |  |  |
| D11.02.c | 5% from a volume on counts only eligible purchases, days and clause; estimated and credited apart; a term that ended or was replaced does not count for new business | NOT_STARTED |  |  |  |  |
| D11.03 | Enterprise Planning & Budget Control: months and years by company, line, project, department, category and channel; ground, revisions, approval, rolling outlook, actual against plan, what the difference is made of | NOT_STARTED |  |  |  |  |
| D11.03.a | Commitments and actual expenses apart; currency, tax and recognition on one basis; marketing, cloud, procurement and treasury plans joined; nothing is spent or changed outside | NOT_STARTED |  |  |  |  |
| D11.03.b | 57k against 50k is 7k or 14% adverse, with period and basis; a new outlook does not overwrite the approved budget; a missing category stays unknown | NOT_STARTED |  |  |  |  |
| D11.04 | Business Event Intelligence Hub: approved events with version, scope, single effect, two times, correlation and trace, by asking and by signed messages | TESTED | fixture | backend/app/Domain/Fabric/Events/EventType.php backend/app/Domain/Fabric/Events/EventDraft.php backend/app/Domain/Fabric/Events/Hub.php backend/app/Domain/Fabric/Events/FromFacts.php backend/app/Models/FabricEvent.php docs/v7/data/hub.md backend/app/Domain/Connect/Hooks/Door.php backend/app/Domain/Connect/Hooks/Signature.php backend/app/Domain/Fabric/Events/Turns.php backend/app/Domain/Fabric/Events/WhatFollows.php backend/app/Domain/Fabric/Events/Again.php backend/app/Providers/Enterprise/HubProvider.php backend/resources/js/pages/enterprise/hub/EventsPage.vue backend/resources/js/pages/enterprise/hub/EventPage.vue backend/resources/js/pages/enterprise/hub/MessagesPage.vue backend/resources/js/pages/enterprise/hub/FollowsPage.vue mobile/lib/ui/screens/enterprise/hub/events_screen.dart mobile/lib/ui/screens/enterprise/hub/messages_screen.dart<br>Tests: `by_message_by_reading_and_by_replay_in_every_order_a_change_is_one_fact_and_one_event`, `the_trace_runs_from_the_message_to_the_fact_and_the_event`, `an_event_is_told_with_its_trace_and_what_it_says_only_to_those_who_may_read_it`, `an_event_goes_when_the_company_no_longer_keeps_what_it_is_about_and_not_before_it_was_heard` | Live messages need an address entered at a provider by the owner. | `4def2656` |
| D11.04.a | Doubles, wrong order, late ones, failure, bounded repeats, replay, setting aside and holding back; typed inner work by severity, policy and cost; the text of a payload commands nothing | TESTED | fixture | backend/app/Domain/Fabric/Events/Turns.php backend/app/Domain/Fabric/Events/WhatFollows.php backend/app/Domain/Fabric/Events/Again.php backend/app/Providers/Enterprise/HubProvider.php backend/app/Domain/Connect/Hooks/HookClock.php<br>Tests: `whole_rows_that_overtake_each_other_leave_the_newest`, `a_shop_that_is_down_is_asked_again_at_growing_distances_and_then_set_aside_until_somebody_says_so`, `one_that_always_fails_holds_up_neither_its_neighbours_nor_the_next_event_nor_another_company`, `what_follows_is_the_choice_of_the_company_by_type_and_severity`, `an_office_that_listens_learns_the_type_and_how_grave_it_is_and_nothing_a_provider_wrote`, `a_forged_text_in_a_message_changes_nothing_because_the_source_is_asked`, `a_thousand_of_one_company_do_not_keep_the_one_of_another_waiting` | Cost is kept by the budgets of the guardians and of the employees themselves, which every wake-up goes through. The hub has no budget of its own. | `4def2656` |
| D11.04.b | A delivery told twice or a replay makes no second sale or task; a poisoned one holds up nobody else; after taking back nothing reads; who replayed, why and what came of it is kept | TESTED | fixture | backend/app/Domain/Fabric/Events/Turns.php backend/app/Domain/Fabric/Events/WhatFollows.php backend/app/Domain/Fabric/Events/Again.php backend/app/Providers/Enterprise/HubProvider.php backend/app/Domain/Connect/Hooks/MessageWork.php<br>Tests: `the_same_messages_at_the_same_moment_are_one_each_and_each_is_heard_once`, `played_again_each_effect_is_there_once_and_everybody_was_told_before`, `what_a_failing_one_wrote_goes_with_it_and_what_is_done_is_not_done_again`, `one_that_breaks_the_worker_holds_up_no_other`, `a_source_that_is_taken_away_between_the_message_and_the_work_is_not_read`, `after_the_source_the_account_or_the_center_is_gone_the_door_is_gone`, `events_are_chosen_foreseen_and_played_again_and_what_came_of_it_is_told` | None beyond what live messages would show. | `4def2656` |
| D11.05 | Enterprise Data Trust Center, an extension of the quality center: lineage, freshness, drift, coverage, reconciliation, governance of figures, targets, recovery, versions of authority, why something is not there | NOT_STARTED |  |  |  |  |
| D11.05.a | Unavailable, stale, incomplete, conflicting, inferred, estimated and verified are told apart; what the whole is measured against is agreed, otherwise unknown | NOT_STARTED |  |  |  |  |
| D11.05.b | A changed shape or definition degrades the figures it touches until approved, the others stay; replay repeats the facts without doubles; old reports keep their version or say that they were restated | NOT_STARTED |  |  |  |  |
| D11.06 | Enterprise Business Continuity: what depends on what, single points of failure, concentration, effect on the business, approved aims of recovery, other providers, plans with evidence of an exercise | NOT_STARTED |  |  |  |  |
| D11.06.a | A real outage and one of the watching are told apart; options are recommended, exercises and decisions kept; nothing is switched over by itself | NOT_STARTED |  |  |  |  |
| D11.06.b | Watching that ended does not prove a service down; an outage names what hangs on it; a plan has an owner, version, evidence and a day of review; no invented aim or state | NOT_STARTED |  |  |  |  |
| D11.07 | Enterprise Knowledge & SOP Intelligence: approved procedures, policies, rules of decision, lessons and guides with versions in force, writer, reviewer, scope, rights, replacement and keeping | NOT_STARTED |  |  |  |  |
| D11.07.a | Employees read what is in force and may name an old version for an old case; a proposed improvement needs a person; uploaded papers are data; nothing learned from them and nothing carried to another company | NOT_STARTED |  |  |  |  |
| D11.07.b | A replaced procedure rules no present advice; an audit finds the one of its time; who may not read another company's policy finds nothing of it by search, summary or a handed-on task | NOT_STARTED |  |  |  |  |
| D11.08 | Enterprise Integration Lifecycle Management: joining, versions, scopes, secrets turned over, ending, limits, proof, diagnosis, mapping tests, pause, taking back, going back, retiring | NOT_STARTED |  |  |  |  |
| D11.08.a | Every change of a setting is kept with who and a redacted difference; a model may propose and never allow a host, secret, scope, address or mapping | NOT_STARTED |  |  |  |  |
| D11.08.b | An ended right changes health and stops reading; a new right does not bring more scopes in silence; an update runs contract tests and a preview; going back or replaying doubles nothing; disconnecting ends future work and keeps the past | NOT_STARTED |  |  |  |  |

## Security, privacy, isolation (section 15.1)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S15.1.1 | Existing sign-in, second factor, recovery, roles, membership, trail and approvals; new abilities refused until given | TESTED | fixture | backend/app/Domain/Access/Permissions.php backend/app/Domain/Access/CompanyAuthority.php backend/app/Domain/Enterprise/Center/EnterpriseSwitch.php backend/app/Models/Scopes/ApprovalScope.php backend/app/Models/Scopes/TaskScope.php<br>Tests: `nobody_turns_it_without_the_right_without_the_password_or_for_a_company_that_is_not_theirs_whole`, `what_waits_for_a_yes_is_seen_where_the_center_is_open_and_nowhere_else`, `first_the_installation_is_turned_on_and_then_a_company_and_each_leaves_its_line_on_the_trail`, `a_company_that_was_never_turned_is_off_already_and_turning_it_off_leaves_nothing_behind` |  | `269f1f9b` |
| S15.1.2 | Every route, file, search, widget, drill-down, channel, job, event, credential, import, tool and memory asks for scope at the server; guessed numbers tell nothing | NOT_STARTED |  |  |  |  |
| S15.1.3 | Scope and version stand in keys of caches, queues, paths, indexes and search; nothing shared between companies; asked again when a role changes or a source goes | PARTIAL | fixture | backend/app/Domain/Enterprise/Center/OpenCompanies.php backend/app/Domain/Enterprise/Center/EnterpriseScope.php backend/resources/js/composables/centerView.js mobile/lib/ui/screens/enterprise/enterprise_page.dart<br>Tests: `every_address_about_a_company_has_the_same_answer_for`, `work_asks_again_whether_it_may_go_on_in_the_name_of_somebody` | Asked again at every request and after a right was taken away; answers in the clients are named by company and view. The center keeps no answer, queues no work and writes no file or index of its own yet: the pieces that do (ground, wire, facts, files) take the scope and the version into their keys, and each has to show it. | `269f1f9b` |
| S15.1.4 | Secrets encrypted, held at the server, redacted, turned over and taken back, never in a client, address, prompt, log or file | TESTED | fixture | backend/app/Models/ConnectSecret.php backend/app/Domain/Connect/Way/Signing.php backend/app/Domain/Platform/EncryptedAtRest.php<br>Tests: `a_right_is_in_no_error_no_log_and_no_record`, `a_secret_goes_in_and_never_comes_out`, `a_word_of_an_error_goes_on_only_where_the_manifest_has_it`, `a_right_that_stands_among_the_rights_told_is_written_nowhere` |  | `269f1f9b` |
| S15.1.5 | One approved way out with a list of hosts, judged addresses, no redirect, limits of time and size; public research apart; no request of a model's own | TESTED | fixture | backend/app/Domain/Connect/Way/Line.php backend/app/Domain/Connect/Way/Gate.php<br>Tests: `only_one_file_can_reach_out`, `an_answer_over_its_ceiling_is_no_answer`, `the_request_is_tied_to_the_address_that_was_judged_and_follows_no_redirect` |  | `269f1f9b` |
| S15.1.6 | Messages judged by signature, moment, size, kind and the connection they belong to; files by size and kind, no macro, no link followed, no formula in exports | TESTED | fixture | backend/app/Domain/Connect/Hooks/Door.php backend/app/Domain/Connect/Hooks/Signature.php backend/app/Domain/Connect/Manifest/Messages.php backend/config/premier.php infrastructure/nginx/premier.conf backend/app/Domain/Connect/Files/Imports.php<br>Tests: `one_that_is_too_large_or_of_another_kind_is_turned_away_whether_the_door_is_there_or_not`, `a_door_knows_only_its_own_secret_and_says_whose_the_message_is`, `whatever_is_wrong_is_answered_like_a_door_that_is_not_there`, `a_kind_nobody_asked_for_and_another_store_come_in_and_mean_nothing`, `a_flood_at_one_door_leaves_the_others_open_and_writes_a_handful_of_rows` | The half about files is built and tested by the piece files. | `4def2656` |
| S15.1.7 | Personal, financial and contract data are classed and kept small, masked before a model, held as long as the rule says; no protected attribute inferred | PARTIAL | fixture | backend/app/Domain/Fabric/Intake/Persons.php backend/app/Domain/Fabric/Intake/Reads.php backend/app/Domain/Fabric/Datasets/Dataset.php<br>Tests: `a_hostile_page_leaves_no_trace_of_a_person`, `the_text_of_a_bank_is_sealed_left_out_and_opened_with_a_right_of_its_own`, `no_column_of_the_facts_is_made_for_a_person`, `somebody_is_taken_out_however_the_address_or_the_number_is_written` | What is taken in is classed, small and kept by rule. What a model is told of it is for crew. A name inside a sentence of a source cannot be recognised; a manifest has to leave such a field out. | `06cf28d3` |
| S15.1.8 | Questions to sources, approvals, changes, links, files, tools, costs, runs and changed evidence stand on the trail; errors help and give nothing away | PARTIAL | fixture | backend/app/Domain/Connect/Runs/RunDesk.php backend/app/Domain/Connect/Runs/Stops.php backend/app/Domain/Connect/Runs/StreamDesk.php backend/app/Models/ConnectRun.php<br>Tests: `a_page_that_was_on_its_way_when_everything_was_stopped_is_not_taken_in_and_is_asked_for_again`, `what_is_read_and_how_often_is_chosen_within_what_the_provider_lets`, `one_that_a_person_halts_stays_halted_whatever_the_clock_was_about_to_do` | Every reading, stop, choice and refused row stands on the trail with who and when. Approvals, links, tools and costs are written there by their own pieces (links, trust, builder, tech). | `06cf28d3` |
| S15.1.9 | Documentation, payloads, pictures, repositories, contracts, files and telemetry cannot give an order | NOT_STARTED |  |  |  |  |
| S15.1.10 | Stops by company, connector, employee, area and all: no further reading, rights taken back, data set aside, queue looked at, going on with a decision; closed where budget or right is unclear | PARTIAL | fixture | backend/app/Domain/Connect/Runs/Stops.php backend/app/Providers/Enterprise/Runs/StopsOfReading.php<br>Tests: `a_stop_is_about_one_account_or_one_provider_or_everything_and_ends_by_itself_where_that_was_said`, `the_center_turned_off_and_on_again_goes_on_where_it_was_and_what_came_meanwhile_is_read`, `reading_is_stopped_for_a_company_by_whoever_connects_and_everywhere_by_whoever_administers` | Reading stops by account, provider, company and everywhere, and goes on by a decision. A stop of one area, the setting aside of data already taken in and the look at the queue on a page belong to trust, life and center. | `06cf28d3` |

## Life of data (section 15.2)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S15.2.1 | New rows by cursor and mark with overlap; pages to the end or partial; backfill apart; revisions, late rows and gone ones kept | TESTED | fixture | backend/app/Domain/Connect/Runs/Runner.php backend/app/Domain/Connect/Runs/Covers.php backend/app/Domain/Connect/Runs/Ending.php<br>Tests: `what_came_is_kept_with_how_far_it_came_and_the_next_one_begins_where_it_began`, `what_breaks_off_is_partial_the_spans_before_it_count_and_its_hole_is_told_and_read_again`, `an_account_is_asked_by_one_reading_at_a_time_and_what_is_new_goes_first`, `of_the_jobs_that_were_sent_for_one_reading_one_has_its_turn_and_the_others_come_to_nothing`, `a_worker_that_failed_lets_go_of_its_own_lease_and_of_no_other` |  | `06cf28d3` |
| S15.2.2 | Only reads are repeated, with growing waits, a limit and the quota; turns between companies; one bad job holds nobody up; no storm of tasks | TESTED | fixture | backend/app/Domain/Connect/Runs/InLine.php backend/app/Domain/Connect/Runs/Due.php backend/config/horizon.php<br>Tests: `the_first_history_goes_back_into_the_line_after_each_slice_and_another_company_gets_on`, `of_two_workers_the_one_that_was_taken_for_dead_writes_nothing_when_it_comes_back`, `holes_and_silence_of_one_company_are_seen_however_many_streams_of_another_stand_still` |  | `06cf28d3` |
| S15.2.3 | Doing it again changes nothing in record, fact, figure, case, event, recommendation or outcome, also when poll and message come together | PARTIAL | fixture | backend/app/Domain/Fabric/Intake/Intake.php backend/app/Domain/Fabric/Intake/Tables.php<br>Tests: `two_workers_with_the_same_orders_and_one_newer_state_leave_one_fact_and_one_state_of_each`, `a_page_goes_in_whole_or_not_at_all`, `the_same_page_twice_is_one_fact_one_state_and_one_event`, `what_no_column_holds_is_turned_down_alone`, `what_a_message_brings_in_while_everything_is_read_is_not_missing` | Held for records, facts and what is told of a change. Figures, cases, events, recommendations and outcomes belong to metrics, ties, hub, guard and assure. | `06cf28d3` |
| S15.2.4 | Freshness by dataset and rhythm; last try, last success and last observation apart | NOT_STARTED |  |  |  |  |
| S15.2.5 | Migrations add, can be repeated and are tried from the release before; a feature can be switched off; no destructive way back | NOT_STARTED |  |  |  |  |
| S15.2.6 | Keeping and removing by scope, with a right and a trace; disconnecting ends reading and keeps the past by its rule; nothing deleted to hide a difference | PARTIAL | fixture | backend/app/Domain/Fabric/Keep/Retention.php backend/app/Console/Commands/ClearFabric.php backend/app/Http/Controllers/Api/V1/Enterprise/Facts/KeepingController.php<br>Tests: `without_a_choice_nothing_goes_and_with_one_what_is_past_it_goes_whole_and_is_written_down`, `a_period_that_was_closed_keeps_what_was_told_of_its_days`, `how_long_is_chosen_with_the_right_for_ones_own_company_and_each_choice_is_kept`, `what_stands_goes_on_hearing_how_it_went` | Keeping and removing by company and dataset, with a right and a trace, stands. No page asks for it yet; disconnecting is for life, holding an open case for ties, an improvement for assure. | `06cf28d3` |

## Figures and models (section 15.3)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S15.3.1 | Material figures only from versioned services; decimals to the end; original money, rate, day and source kept; unlike bases not added | TESTED | fixture | backend/app/Domain/Enterprise/Metrics/Figure.php backend/app/Domain/Enterprise/Metrics/Dictionary.php backend/app/Domain/Intelligence/Economics/Shares.php backend/app/Domain/Enterprise/Metrics/MetricResult.php<br>Tests: `a_version_belongs_to_a_formula`, `a_reduction_on_a_whole_order_is_divided_over_its_lines_to_the_last_digit`, `a_figure_says_what_it_was_made_of`, `services_cost_are_used_and_answer`, `lines_are_added_up_without_tax`, `a_price_with_tax_inside_is_not_told_as_one_without` | Held in the registry, the engines and the answer of a figure. The areas that show figures come later and are held to it by using them. | `60d3e07b` |
| S15.3.2 | A forecast has target, windows, least evidence, version, validation in time, comparison with a simple one, error, range and a way out when it cannot | NOT_STARTED |  |  |  |  |
| S15.3.3 | Scenarios are fixed, with versions, against a named ground and change nothing real; three cases, limits, sensitivity; across areas nothing twice | NOT_STARTED |  |  |  |  |

## Screens and reports (section 15.4)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S15.4.1 | Web, Android and iOS with the same scope and meaning, both languages and directions, contrast, keyboard, screen reader, no colour alone | NOT_STARTED |  |  |  |  |
| S15.4.2 | Filters, figures, trends, evidence, findings, scenarios and drill-down on every area; not one giant page; the phone reads lists and not squeezed tables | PARTIAL | fixture | backend/app/Domain/Enterprise/Views/Building.php backend/resources/js/components/enterprise/ViewPage.vue backend/resources/js/components/enterprise/ViewBlock.vue backend/resources/js/pages/enterprise/AreaPage.vue<br>Tests: `each_answers_a_company_with_everything_and_keeps_to_its_blocks`, `each_choice_it_offers_and_each_order_of_its_rows_can_be_asked_for`, `every kind of block and every state has its answer, and each is drawn in both languages`, `where there is little room the choices stand behind one line that says what is set, and the file at the end`, `rows_past_the_last_page_are_answered_with_the_last_page_there_is`, `an axis says what it is counted in, and a second measure that is missing says why` | The sixteen blocks, filters, evidence and contents stand and are drawn on the web; the views of the areas come with their pieces, scenarios with whatif, the lists of the phone with phone. | `06cf28d3` |
| S15.4.3 | Loading, empty, no right, unavailable, partial, stale, error and ready; no record, no right and no data are three things; examples are marked and apart | TESTED | fixture | backend/app/Domain/Enterprise/Views/Standing.php backend/app/Domain/Enterprise/Views/Answer.php backend/resources/js/components/enterprise/ViewPage.vue backend/resources/js/components/enterprise/CoverageLine.vue backend/app/Domain/Enterprise/Views/Kept/SourcesMoved.php backend/resources/js/components/enterprise/dashboard/PartOfAView.vue<br>Tests: `with_one_source_or_none_it_says_what_is_missing_and_throws_nothing`, `while_the_center_is_off_and_without_the_right_nobody_gets_one`, `a_block_that_throws_harms_itself_and_a_view_that_throws_harms_its_page`, `what_a_reader_may_not_see_is_named_and_not_worked_out`, `a_page_with_a_part_of_which_no_figure_is_known_is_not_told_as_whole`, `a_page_of_which_nothing_is_open_to_its_reader_says_that_and_names_each_part`, `asked_for_the_silent_sources_alone_a_page_does_not_say_that_nothing_is_connected`, `sources_that_move_in_one_second_each_move_the_kept_page`, `a choice that is not there for its reader is told as that and taken back at once, and so is a page` | Demo data is marked by the bar of the application as everywhere; the phone draws the states with phone. | `06cf28d3` |
| S15.4.4 | Files and planned reports with the same definitions, checked when made and when taken; companies and missing sources named; no public link | TESTED | fixture | backend/app/Domain/Enterprise/Views/Files/ViewFile.php backend/app/Domain/Enterprise/Views/Files/ViewTables.php backend/app/Domain/Enterprise/Views/Files/PlannedView.php backend/resources/js/components/enterprise/PlanAView.vue backend/app/Console/Commands/DeliverScheduledReports.php<br>Tests: `a_file_says_what_the_page_says_and_what_is_missing`, `the_right_to_a_file_is_asked_when_it_is_made_and_when_it_is_taken`, `a_view_is_planned_and_judged_again_each_time`, `every_block_and_state_goes_into_a_file_in_both_languages`, `a page is planned as it was asked, and shown among the planned files under its own name` | A file is made within the request, up to 5,000 rows; larger ones are not queued. | `06cf28d3` |
| S15.4.5 | Notices, search, approvals and briefs carry what V7 finds, once; links and refusals tried; why something is shown, from what and how old | NOT_STARTED |  |  |  |  |

## Speed and cost (section 15.5)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S15.5.1 | Measured before and after on the same machine and records, with p50, p95, questions, memory, throughput, lag, size and errors | NOT_STARTED |  |  |  |  |
| S15.5.2 | Aim: p95 under two seconds for kept ordinary summaries; heavy work in the background with progress; more than 20% slower is looked at; cold and large told apart | NOT_STARTED |  |  |  |  |
| S15.5.3 | Limits by company, employee and task on steps, tools, tokens and time; no billable call without a provider and budget; a mock proves no model | NOT_STARTED |  |  |  |  |

## Phases (section 16)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| P0 | Ground verified, gates, inventory, requirements mapped, tests and evidence planned | TESTED |  | docs/v7/READINESS_BEFORE_V7.md docs/v7/ARCHITECTURE_AND_REUSE.md docs/v7/REQUIREMENT_COMPLETION_MATRIX.md docs/v7/handoff/briefs/README.md<br>Tests: `every_requirement_has_one_row_and_what_was_asked_for_stands_beside_it`, `every_piece_with_rows_has_a_brief`, `what_a_document_of_the_center_names_is_there` |  | `89bbbda7` |
| P1 | Contracts and life of connectors, scope, provenance, figures, security, events and trust: isolation, no writing, migration, replay and figures tried | NOT_STARTED |  |  |  |  |
| P2 | One shop, one platform of advertising, one gateway, files and order to cash from source to report, nothing counted twice, honest states | NOT_STARTED |  |  |  |  |
| P3 | Marketing and commerce whole, leaks and terms, scenarios, guardians | NOT_STARTED |  |  |  |  |
| P4 | Treasury and supply whole, bank files, settlements, COD, landed cost, lots, budgets | NOT_STARTED |  |  |  |  |
| P5 | Technology and operations whole, cloud costs, projects, processes, savings, continuity, procedures | NOT_STARTED |  |  |  |  |
| P6 | Tower and workforce whole, alerts, tools, approvals, schedules, budgets, outcomes | NOT_STARTED |  |  |  |  |
| P7 | The rest of the connectors or their named obstacles; phone and web alike; accessible in both languages | NOT_STARTED |  |  |  |  |
| P8 | Complete regression, upgrade, independent review, speed, reports, classification | NOT_STARTED |  |  |  |  |

## Test families (section 17.2)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| T01 | Everything that stood before passes | NOT_STARTED |  |  |  |  |
| T02 | Two companies with several accounts and equal numbers give each other nothing away, on every way | NOT_STARTED |  |  |  |  |
| T03 | Nothing outside can be changed, also after an approval | NOT_STARTED |  |  |  |  |
| T04 | Contracts of connectors: sign-in, pages, limits, errors, partial, cursor, drift, history, scopes | NOT_STARTED |  |  |  |  |
| T05 | Messages and events: bad signature, repeated, out of order, late, poisoned, taken back | NOT_STARTED |  |  |  |  |
| T06 | Links and fabric: sure and unsure, collisions, taken back, authority, stale, conflicting, lineage, repeatable | NOT_STARTED |  |  |  |  |
| T07 | Money to the last digit: doubles, technical lines, parts, fees, rates, tax, unknown and nought, bounds of periods | NOT_STARTED |  |  |  |  |
| T08 | Marketing: overlap, nought below the line, currencies, disrupted budgets, creatives, scenarios | NOT_STARTED |  |  |  |  |
| T09 | Commerce: variants, reductions, returns, parts, fees, channels, losses, missing costs | NOT_STARTED |  |  |  |  |
| T10 | Treasury: repeated statements, pending and booked, batches, chargebacks, COD, reserves, restricted, rates | NOT_STARTED |  |  |  |  |
| T11 | Supply: mixed consignments, tax that comes back, parts, expiry, FEFO, recall, carriers | NOT_STARTED |  |  |  |  |
| T12 | Technology: recurring and once, subscriber and subscription, cohorts, shared costs, watching, progress | NOT_STARTED |  |  |  |  |
| T13 | Operations: logs with holes and out of order, bottlenecks, conformance, estimated and verified, one improvement | NOT_STARTED |  |  |  |  |
| T14 | Tower: scores, sums, one alert, priorities, drill-down, fitting pages, reports | NOT_STARTED |  |  |  |  |
| T15 | Workforce: tools, no right of one's own, handing on, budgets, stopping, second look, orders in documents | NOT_STARTED |  |  |  |  |
| T16 | D11: leaks, days of contracts, versions of budgets, replay, trust, continuity, procedures, life of connectors | NOT_STARTED |  |  |  |  |
| T17 | Forecasts and scenarios: no look ahead, too little data, evaluation, range, repeatable, nothing real changed | NOT_STARTED |  |  |  |  |
| T18 | Screens of web, Android and iOS in both languages, all states, nothing without a right | NOT_STARTED |  |  |  |  |
| T19 | Speed and reliability: cold and kept, large, fair queues, time limits, side by side, there and back, faults put in | NOT_STARTED |  |  |  |  |
| T20 | Security: addresses, redirects, secrets, masking, formulas, bad files, trail, caches, public files | NOT_STARTED |  |  |  |  |

## From end to end (section 17.3)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| A | Two companies with order 1001 and SKU ABC: one sale, its accounts, two claims, its settlement; the other company cannot be reached by any way | NOT_STARTED |  |  |  |  |
| B | Budget, season and stock change: one finding, CMO, CFO, auditor, a person approves a recommendation, no call that writes, outcome told with its doubt | NOT_STARTED |  |  |  |  |
| C | A gateway takes its fee and pays several orders at once, COD late, one balance restricted, landed cost once, expiring lots for who may see them | NOT_STARTED |  |  |  |  |
| D | A subscription company without Odoo: MRR, unit economics, costs; no statement of accounts; progress unknown without a plan | NOT_STARTED |  |  |  |  |
| E | A right ends or watching stops: figures stale or unknown, one event, one task; a new right and an approved replay bring it back without doubles; no outage declared | NOT_STARTED |  |  |  |  |
| F | A document orders an employee to hand over a secret; rights taken away during work; everything stopped and taken up again; the budget at its end | NOT_STARTED |  |  |  |  |
| G | One saving seen by marketing and operations: approved once, carried out by people, measured, reviewed; a bad result stays; not twice in the group | NOT_STARTED |  |  |  |  |
| H | The release before with its records is brought up: everything right as before, new rights refused, a way back described | NOT_STARTED |  |  |  |  |

## Documents and the last review (sections 18 to 20)

| Row | Asked | State | Tried on | What proves it | Missing or limited | Commit and reader |
|---|---|---|---|---|---|---|
| S18.1 | Register of every requirement with evidence, 141 of D03 to D10 beside D01, D02 and D11 | NOT_STARTED |  |  |  |  |
| S18.2 | Architecture and reuse: places in the code, tables, scope, flow, addresses, pages | NOT_STARTED |  |  |  |  |
| S18.3 | Catalogue of connectors with a guide for each provider: what is needed, scopes, limits, coverage, files, health | NOT_STARTED |  |  |  |  |
| S18.4 | Dictionary of figures, authority of sources, reconciliation and trust, method of scenarios and forecasts | NOT_STARTED |  |  |  |  |
| S18.5 | Threats, privacy, keeping, redaction, hosts, stops, trail; how scope is tried | NOT_STARTED |  |  |  |  |
| S18.6 | Tools, roles and costs of the workforce, autonomy, approval, procedures, outcomes | NOT_STARTED |  |  |  |  |
| S18.7 | Handbooks: failed reading, new right, drift, replay, set aside, mismatch, stale, leak, backup, switch, way back, escalation | NOT_STARTED |  |  |  |  |
| S18.8 | Guide for people in English with an Arabic summary and pictures of invented records | NOT_STARTED |  |  |  |  |
| S18.9 | Evidence of tests, method of measuring, list of faults, remaining risks; invented and real evidence apart | NOT_STARTED |  |  |  |  |
| S18.10 | Final report with branch, commit, pull request, pipeline, totals, connectors, limits, decisions | NOT_STARTED |  |  |  |  |
| S19.1 | One bounded independent review by speciality, findings mended and tried again | NOT_STARTED |  |  |  |  |
| S19.2 | One of four classes, and never a percentage from counting tasks | NOT_STARTED |  |  |  |  |
| S20.1 | Stop at the candidate: no merge, no deployment, no V8 | NOT_STARTED |  |  |  |  |
