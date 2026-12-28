<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every table there is, and what keeps one business's rows from another's reader.
 *
 * The other isolation tests ask whether the models that declare a scope hold it. None of them can
 * see the model that forgot to, and that is the one that leaks. So this starts from the database:
 * a table is either held by its own model, which answers nothing to a caller with no grants, or it
 * is written down here with what holds it instead. A new table that is neither fails on the day it
 * is migrated.
 *
 * Nothing here is excused by a sentence alone. A shared table must have nowhere to put an owner. A
 * person's own table must name the person. A child must have the foreign key it claims to be reached
 * by. And everything else names a test that opens the door and is turned away.
 */
final class EveryTableIsIsolatedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The same rows for every reader, because they are about no business.
     *
     * Held to having no column that could say whose a row is, and no foreign key into a table that
     * belongs to somebody.
     *
     * @var array<string, list<string>>
     */
    private const SHARED = [
        'What everybody may know: it names no company, no person and nobody who looked for it' => ['workforce_public_knowledge'],
        'What the law says, which is public and belongs to nobody' => [
            'country_packs', 'country_pack_versions', 'jurisdictions', 'legal_authorities',
            'legal_rules', 'legal_rule_versions', 'legal_rule_version_sources', 'legal_rule_merge_reviews',
            'legal_sources', 'legal_source_versions', 'legal_source_checks', 'legal_source_texts', 'legal_text_comparisons',
            'sanctions_list_versions', 'sanctions_list_entries', 'legal_holiday_years', 'legal_holidays', 'legal_exchange_rate_lists', 'legal_exchange_rates',
            'tax_treaties', 'tax_treaty_parties', 'tax_treaty_versions', 'tax_treaty_rates',
            'expansion_facts', 'expansion_comparable_jurisdictions',
        ],
        'What trying out a draft of the law said: its own declared cases, and no business\'s records' => ['country_pack_dry_runs'],
        'What a model was asked about a place\'s law, over which official texts, and the words its drafts stand on' => [
            'legal_rule_research_runs', 'legal_rule_research_texts', 'legal_rule_research_proposals',
        ],
        'What the web was searched for about a place\'s law, and the public pages that turned up' => ['legal_source_searches', 'legal_source_finds',
            'legal_discoveries', 'legal_discovery_finds', 'legal_observed_sources'],
        'Whose sites the law is read on, and what looking for it took on a day of the installation' => ['legal_host_rules', 'legal_research_usage'],
        'What an authority published to file with: its forms, how their files are laid out, its taxonomies and its address' => [
            'legal_form_definitions', 'legal_form_layouts', 'legal_form_layout_files', 'legal_taxonomies', 'legal_taxonomy_files', 'legal_taxonomy_mappings', 'legal_filing_endpoints',
        ],
        'That a published text has changed, and what was made of it. Whom it touches is on rows of their own' => [
            'legal_source_changes', 'legal_change_recommendations', 'legal_change_suggestions', 'legal_evidence_requests',
        ],
        'Public pages, what stood on them and the rules for reading them. No row says who asked or why' => [
            'research_hosts', 'research_pages', 'research_page_versions', 'research_observations', 'research_visits',
            'research_adapters', 'research_lists', 'research_translations',
        ],
        'How a check of the books works, in its own words' => ['books_audit_methods'],
        'What each skill of an AI employee is and who reviewed it, the same for every office. No row names an office, a company or a figure' => ['workforce_skills'],
        'How this installation is set up' => [
            'app_settings', 'odoo_connections', 'odoo_authorized_hosts', 'odoo_authorized_host_ports', 'platform_integrations', 'locales', 'locale_messages',
            'ai_providers', 'ai_models', 'ai_routing_profiles', 'ai_routing_steps', 'ai_benchmark_cases', 'ai_benchmark_runs',
            'product_brands', 'product_brand_mappings', 'roles', 'permissions', 'permission_role', 'legal_module_switches', 'legal_module_decisions',
        ],
        'The people who may sign in. What each may see is in the two tables of grants' => ['users'],
        'Exchange rates, which every company converts with' => ['currency_rate_days', 'currency_rate_calendar_state'],
        'Faults, grouped by the code that raised them' => ['platform_error_groups'],
        'How often a kind of work gave up on a day. It names nobody and no record' => ['legal_work_failures'],
        'The framework\'s own' => [
            'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations', 'password_reset_tokens', 'personal_access_tokens',
        ],
    ];

    /**
     * One person's own rows, and nobody else's whatever they hold.
     *
     * @var array<string, string> table => the test that asks for somebody else's
     */
    private const ONE_PERSONS = [
        'ai_attachments' => 'tests/Feature/Ai/AttachmentApiTest.php::another_readers_file_is_not_found_rather_than_forbidden',
        'ai_conversations' => 'tests/Feature/Ai/AiConversationTest.php::another_readers_conversation_does_not_exist_as_far_as_this_reader_knows',
        'device_tokens' => 'tests/Feature/Access/PushScopeTest.php::a_push_is_not_sent_once_the_company_grant_is_withdrawn',
        'federated_identities' => 'tests/Architecture/FederatedSignInBoundaryTest.php::nothing_else_is_reachable_without_a_session',
        'insight_decisions' => 'tests/Feature/Intelligence/InsightDecisionTest.php::one_readers_workspace_does_not_hold_anothers',
        'notifications' => 'tests/Feature/Notifications/NotificationRevocationTest.php::the_feed_drops_a_notification_for_a_company_the_reader_has_lost',
        'permission_user' => 'tests/Feature/Access/EffectivePermissionTest.php::every_row_agrees_with_the_answer_the_application_would_give',
        'report_exports' => 'tests/Feature/Reporting/ExportRevocationTest.php::a_file_covering_a_company_the_reader_has_lost_is_no_longer_downloadable',
        'report_schedules' => 'tests/Feature/Reporting/ScheduledReportTest.php::somebody_elses_schedule_does_not_exist',
        'saved_analyses' => 'tests/Feature/Reporting/SavedReportTest.php::somebody_elses_private_setup_does_not_exist',
        'user_company_access' => 'tests/Feature/Access/CompanyIsolationTest.php::a_user_granted_one_company_sees_only_that_company',
        'user_entity_permissions' => 'tests/Feature/Legal/WhoDoesWhatInTheBooksTest.php::a_right_in_the_books_is_given_at_one_company_by_somebody_else',
        'user_company_permissions' => 'tests/Feature/Access/CompanyAuthorityTest.php::a_permission_given_for_one_company_opens_nothing_at_another',
        'user_preferences' => 'tests/Feature/Access/ScopeStickinessTest.php::a_selection_the_reader_may_not_see_is_refused',
        // One that names a legal entity is also held to those who reach it, which SharedScenarioScopeTest asks.
        'what_if_scenarios' => 'tests/Feature/Intelligence/WhatIfScenarioTest.php::another_readers_scenario_is_invisible_until_they_share_it',
        'what_if_scenario_runs' => 'tests/Feature/Legal/ScenarioRunsTest.php::a_run_is_its_runners_alone_and_only_while_they_may_still_see_what_it_rested_on',
    ];

    /**
     * Rows that are only ever reached through the row they hang from.
     *
     * @var array<string, array{0: string, 1: string}> table => [the table it hangs from, the test]
     */
    private const THROUGH = [
        'approval_events' => ['approvals', 'tests/Feature/Legal/LegalApprovalApiTest.php::the_queue_is_scoped_and_an_id_alone_is_not_an_authority'],
        'ai_messages' => ['ai_conversations', 'tests/Feature/Ai/AiConversationTest.php::a_turn_covering_a_company_the_reader_has_lost_is_withheld_not_replayed'],
        'ai_message_sources' => ['ai_messages', 'tests/Feature/Ai/AiConversationTest.php::a_turn_covering_a_company_the_reader_has_lost_is_withheld_not_replayed'],
        'ai_message_attachments' => ['ai_messages', 'tests/Feature/Ai/AttachmentApiTest.php::a_question_cannot_carry_a_file_from_another_conversation'],
        'legal_book_earlier_closes' => ['legal_closing_periods', 'tests/Feature/Legal/ClosingOwnBooksTest.php::three_people_close_a_month_and_nothing_more_is_dated_in_it_until_it_is_opened_again'],
        'notification_deliveries' => ['notifications', 'tests/Feature/Notifications/NotificationRevocationTest.php::the_feed_drops_a_notification_for_a_company_the_reader_has_lost'],
    ];

    /**
     * Rows that name an owner and are not held by a scope on the model, each with why and with the
     * test that shows what does hold it.
     *
     * The first list to look at when something has leaked.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const HELD_BY_ITS_READERS = [
        // Whose grants these are. The scope is computed from this table, so it cannot be bounded by it.
        'user_legal_entity_access' => ['The grant itself, which the scope is worked out from.', 'tests/Feature/Legal/LegalEntityIsolationTest.php::a_standalone_entity_needs_a_direct_grant_and_is_invisible_without_one'],
        // A question about a company nobody has formed names no legal person, and a scope that fails closed on a missing one would hide it from its author.
        'expansion_studies' => ['Bounded by who wrote it, or by the entity it names, in the model\'s own readableBy.', 'tests/Feature/Legal/ExpansionApiTest.php::another_readers_prospect_study_is_a_404_and_not_a_403'],
        // An adviser is one person for every business that asks them, so none of these names a business.
        'advisor_invitations' => ['Who asked somebody from outside in, and a digest of the link they were sent. Read with the adviser, through OutsideAdvisers.', 'tests/Feature/Legal/AdviserEngagementTest.php::an_adviser_is_known_to_whoever_engaged_them_and_to_nobody_else'],
        'advisor_standings' => ['The licence an adviser showed. Read with the adviser, by whoever asked them in and whoever reaches an entity they are engaged for.', 'tests/Feature/Legal/AdviserEngagementTest.php::an_adviser_is_known_to_whoever_engaged_them_and_to_nobody_else'],
        'advisor_account_events' => ['Who had a way into an adviser\'s account, and which colleague says that it is theirs. Read with the adviser, through OutsideAdvisers.', 'tests/Feature/Legal/AdviserVouchingTest.php::an_account_nobody_can_speak_of_yet_is_named_with_the_reason'],

        // The framework's own, and never what a request is answered from: the API reads a token.
        'sessions' => ['Written for the one page a browser is served, which holds no company\'s data.', 'tests/Feature/Access/HardeningTest.php::the_privacy_policy_is_the_only_page_served_without_a_token'],

        // Read across companies by design, by people given a permission that says so.
        'audit_logs' => ['Read behind admin.view_audit_log, and an entry about a company or a legal entity only by somebody who reaches it.', 'tests/Feature/Access/AuditTrailTest.php::the_trail_is_read_under_the_same_grants_as_the_records_it_is_about'],
        'account_recoveries' => ['Who was let back into their account, and how it was made sure that it was them. Behind a permission of its own that no role holds as shipped.', 'tests/Feature/Access/AccountRecoveryTest.php::a_recovery_is_read_only_by_whoever_may_recover_accounts'],
        'audit_seals' => ['Numbers and digests over the trail above, for the check that reads it. No screen shows one.', 'tests/Feature/Access/AuditTrailTest.php::the_seals_answer_for_each_other'],
        'tasks_set_aside' => ['Work as it stood, put away while an older release runs, and gone from here when it is back in its own table. No route and no screen reads it.', 'tests/Feature/Platform/ThereAndBackTest.php::work_an_older_release_cannot_open_waits_beside_it_and_comes_back_whole_with_the_upgrade'],
        'set_aside_for_an_older_release' => ['Records of the workforce center as they stood in tables an older release reads, put away while it runs, and gone from here when they are back in their own. No route and no screen reads it.', 'tests/Feature/Platform/WhatTheOlderReleaseIsNotShownTest.php::nothing_of_the_center_stands_in_a_table_the_older_release_reads_and_all_of_it_comes_back'],
        'set_aside_by_v7' => ['The same for this release, whose own upgrade alone empties it. No route and no screen reads it.', 'tests/Feature/Platform/ThereAndBackTest.php::work_an_older_release_cannot_open_waits_beside_it_and_comes_back_whole_with_the_upgrade'],
        'platform_error_events' => ['Faults of the platform, behind their own permission, and scrubbed before they are stored.', 'tests/Feature/Platform/PlatformApiTest.php::reading_faults_and_triaging_them_are_two_permissions'],
        'research_ceilings' => ['What several companies may take together. Read only by whoever holds every one of them, and one over all companies by an owner.', 'tests/Feature/Strategy/Spend/CeilingOverSeveralTest.php::who_does_not_hold_every_company_under_it_neither_sets_it_nor_learns_of_it'],
        'ai_budgets' => ['A spending limit an administrator sets, for everybody or for one person, or one that was approved for the research of a company and binds that company alone.', 'tests/Feature/Ai/BudgetKeeperTest.php::one_persons_budget_does_not_bind_another'],
        'ai_spend' => ['What one person has spent, summed for the limit above.', 'tests/Feature/Ai/BudgetKeeperTest.php::one_persons_budget_does_not_bind_another'],

        // Where a company\'s books come from and how the reading of them went, for administrators.
        'companies' => ['The list a grant is made from. Every reader of it asks CompanyContext.', 'tests/Feature/Access/CompanyIsolationTest.php::a_user_granted_no_companies_sees_nothing_at_all'],
        'odoo_capabilities' => ['What one Odoo account can do, on the administrators\' own screen.', 'tests/Feature/Odoo/ConnectionRetentionTest.php::purging_one_account_leaves_the_other_untouched'],
        'odoo_private_destinations' => ['An address inside the network, opened for one account, on the administrators\' own screen.', 'tests/Feature/Odoo/PrivateDestinationTest.php::the_way_of_one_account_is_no_other_accounts'],
        'odoo_host_approvals' => ['Who allowed an address, on the administrators\' own screen.', 'tests/Feature/Odoo/ConnectionRetentionTest.php::purging_one_account_leaves_the_other_untouched'],
        'sync_checkpoints' => ['How recent a company\'s figures are, asked for the companies in scope.', 'tests/Feature/Access/ScopeBoundaryTest.php::freshness_is_not_read_from_the_other_accounts_sync'],
        'sync_completeness_checks' => ['Whether an import was whole, on the administrators\' own screen.', 'tests/Feature/Access/IsolationGateTest.php::a_failure_in_one_account_does_not_touch_the_others_checkpoint'],
        'sync_errors' => ['What an import could not read, on the administrators\' own screen.', 'tests/Feature/Access/IsolationGateTest.php::a_failure_in_one_account_does_not_touch_the_others_checkpoint'],
        'sync_jobs' => ['An import that was asked for, on the administrators\' own screen.', 'tests/Feature/Access/IsolationGateTest.php::synchronising_one_account_leaves_the_others_checkpoint_alone'],
        'sync_runs' => ['An import that ran, on the administrators\' own screen.', 'tests/Feature/Access/IsolationGateTest.php::synchronising_one_account_leaves_the_others_checkpoint_alone'],
        'quality_findings_kept' => ['What the checks found in one set of companies of one account, given only to whoever holds that set.', 'tests/Feature/Quality/KeptFindingsTest.php::a_reader_of_one_company_is_never_given_what_was_kept_for_two'],
        'reconciliation_runs' => ['A comparison with one Odoo account.', 'tests/Feature/Reporting/V3ReportFamiliesTest.php::a_reconciliation_report_shows_only_the_companies_in_scope'],
        'reconciliation_checks' => ['One figure of that comparison, filtered to the companies in scope.', 'tests/Feature/Reporting/V3ReportFamiliesTest.php::a_reconciliation_report_shows_only_the_companies_in_scope'],

        // The catalogues of one Odoo account, joined by the account as well as by Odoo\'s own number.
        'currencies' => ['A list of codes one account uses.', 'tests/Feature/Access/ConnectionIsolationTest.php::one_accounts_shared_exchange_rate_cannot_overwrite_the_others'],
        'currency_rates' => ['One account\'s rates, read for the account the money is in.', 'tests/Feature/Access/ConnectionIsolationTest.php::the_converter_reads_only_the_rates_of_the_account_it_is_asked_about'],
        'units_of_measure' => ['One account\'s units, joined by the account.', 'tests/Feature/Access/IsolationGateTest.php::importing_one_account_does_not_overwrite_the_others_rows'],
        'subscription_plans' => ['One account\'s plans, joined by the account.', 'tests/Feature/Access/ScopeBoundaryTest.php::a_renewal_names_the_customer_from_its_own_account'],
        'subscription_observations' => ['What a contract looked like on a day, read for the companies in scope.', 'tests/Feature/Intelligence/SubscriptionGrowthSeriesTest.php::a_company_outside_the_readers_scope_is_not_in_the_book'],
        'subscription_observation_runs' => ['The days one account\'s contracts were looked at.', 'tests/Feature/Intelligence/SubscriptionGrowthSeriesTest.php::a_company_outside_the_readers_scope_is_not_in_the_book'],

        // A company\'s own settings and decisions, each asked for by the companies in scope.
        'cash_flow_assumptions' => ['Plans somebody entered for one company.', 'tests/Feature/Intelligence/CashFlowPlanningAssumptionTest.php::a_plan_for_a_company_outside_the_readers_scope_is_not_found'],
        'company_business_activities' => ['What one company does.', 'tests/Feature/Business/BusinessProfileTest.php::one_companys_profile_is_not_anothers'],
        'company_tax_settings' => ['Whether one company is registered for tax.', 'tests/Feature/Tax/TaxSettingsTest.php::a_reader_cannot_see_or_change_a_company_they_have_no_access_to'],
        'company_tax_setting_versions' => ['What one company\'s tax settings said before somebody changed them.', 'tests/Feature/Tax/EarlierRegistrationsTest.php::whoever_does_not_hold_the_company_reads_none_of_it'],
        'tax_category_assignments' => ['What one company calls each of its taxes.', 'tests/Feature/Tax/TaxSettingsTest.php::a_reader_cannot_see_or_change_a_company_they_have_no_access_to'],
        'dashboards' => ['A layout somebody made, and may share with people who hold the same company.', 'tests/Feature/Access/DashboardRecordScopeTest.php::a_shared_dashboard_about_a_company_the_reader_does_not_hold_is_not_readable_by_its_id'],
        'inventory_thresholds' => ['When stock of something is low, for one company or for all.', 'tests/Feature/Analytics/LowStockScopeTest.php::a_rule_naming_one_company_does_not_set_another_companys_threshold'],
        'notification_rules' => ['Who is told of what, for one company or for all.', 'tests/Feature/Notifications/NotificationEngineTest.php::a_rule_for_one_company_does_not_govern_another'],
        'product_company_costs' => ['What a product costs one company.', 'tests/Feature/Analytics/ProductCostCompanyScopeTest.php::a_reader_granted_one_company_is_not_served_anothers_cost'],
        'reorder_decisions' => ['What was decided about a purchase, for one company.', 'tests/Feature/Intelligence/ReorderDecisionTest.php::another_companys_decision_is_not_in_this_readers_answer'],
        'sales_targets' => ['What one company meant to sell.', 'tests/Feature/Analytics/TargetApiTest.php::another_companys_target_is_not_in_the_list'],
    ];

    /**
     * What a shared row may point at although it is not shared itself.
     *
     * An approval of the law, a new version of a rule or of a country's file, is about the whole
     * group and says so on the row.
     */
    private const MAY_BE_POINTED_AT = ['approvals'];

    /**
     * One shared table pointing into somebody's, with why and the test that shows it gives nothing away.
     *
     * @var array<string, array{0: string, 1: string}> "shared table > the table it points into"
     */
    private const POINTS_INTO_SOMEBODYS = [
        'legal_source_texts > ai_attachments' => ['The copy of a published text somebody brought. It names no company, and the file has no address but its register\'s.', 'tests/Feature/Ai/AttachmentApiTest.php::a_file_another_register_keeps_is_not_reached_through_a_conversation_by_whoever_uploaded_it'],
        'legal_change_suggestions > ai_spend' => ['What asking the model cost, for the ceiling it is held to. Who paid and how much are not shown beside the suggestion.', 'tests/Feature/Legal/PaidResearchTest.php::switched_on_it_holds_the_money_first_and_records_what_was_spent_and_by_whom'],
    ];

    /**
     * Records about several companies at once, which no one column can say the owner of. Each names the table its
     * companies stand in, and the test that shows that holding one of them opens nothing.
     */
    private const OF_SEVERAL = [
        'strategy_group_views' => ['strategy_group_view_members', 'tests/Feature/Strategy/Group/GroupRecordsTest.php::a_record_is_there_for_whoever_holds_every_company_of_it_and_for_nobody_else'],
    ];

    /** Columns that say whose a row is. */
    private const OWNERS = ['legal_entity_id', 'company_id', 'user_id'];

    /** @var array<string, class-string<Model>>|null */
    private ?array $held = null;

    #[Test]
    public function every_table_is_held_by_its_model_or_is_written_down_here(): void
    {
        $held = array_keys($this->heldByTheirModels());
        $listed = $this->listed();
        $tables = array_keys($this->columns());

        self::assertGreaterThan(120, count($tables), 'the sweep reads the live schema');

        self::assertSame([], array_values(array_diff($tables, $held, $listed)), implode("\n", [
            'A table is held by nothing. Give its model the scope its neighbours use, which is the',
            'answer for anything that belongs to a company or to a legal person. If it really is the',
            'same for every reader, or one person\'s own, or reached only through another row, add it',
            'here and name the test that shows it.',
        ]));

        // The other way round as well: a list that names what is gone, or what no longer needs
        // excusing, has stopped describing the database.
        self::assertSame([], array_values(array_diff($listed, $tables)), 'a table listed here is not in the database');
        self::assertSame([], array_values(array_intersect($listed, $held)), 'a table listed here is held by its own model and needs no entry');
        self::assertSame([], array_values(array_diff_assoc($listed, array_unique($listed))), 'a table is listed twice');
    }

    /**
     * A record of a legal person that is not held by its own model, which is one table: the grants
     * the scope is worked out from. Anything else belongs behind the scope.
     */
    #[Test]
    public function a_table_that_must_name_a_legal_person_is_held_by_its_model(): void
    {
        $held = $this->heldByTheirModels();
        $open = [];

        foreach ($this->columns() as $table => $columns) {
            if (($columns['legal_entity_id'] ?? true) === false && ! isset($held[$table])) {
                $open[] = $table;
            }
        }

        self::assertSame(['user_entity_permissions', 'user_legal_entity_access'], $open);
    }

    /** What a scope filters on has to be there on every row, or the row belongs to nobody and to anybody. */
    #[Test]
    public function every_model_that_holds_its_table_can_always_tell_whose_a_row_is(): void
    {
        $columns = $this->columns();
        $checked = 0;

        foreach ($this->heldByTheirModels() as $table => $model) {
            $checked++;
            $has = $columns[$table];

            if (array_key_exists('scope_kind', $has)) {
                // About the group, a legal person or a company, and the database itself refuses a
                // row that says one and names another.
                self::assertFalse($has['scope_kind'], $table);
                self::assertStringContainsString('scope_kind', implode(' ', $this->checksOf($table)), $table.' may say whose it is without naming them');

                continue;
            }

            if (in_array(CompanyScoped::class, class_uses_recursive($model), true)) {
                /** @var Model $instance */
                $instance = new $model;
                $shared = method_exists($instance, 'companyColumnIsNullable') && $instance->companyColumnIsNullable();

                // Of an Odoo company or of the own books of a legal entity that has none. Such a row is not
                // shared: it always names the one or the other, and is read by whoever holds that one.
                if (in_array(KeptOverOneBook::class, class_uses_recursive($model), true)) {
                    self::assertFalse($shared, $table.' is kept over one set of books and shared with nobody');
                    self::assertTrue($has['company_id'] ?? null, $table.' may be of a company that is not on Odoo and has no room for it');
                    self::assertTrue(
                        ($has['legal_entity_id'] ?? true) === false
                        || str_contains(implode(' ', $this->checksOf($table)), 'num_nonnulls(company_id, legal_entity_id) = 1'),
                        $table.' takes a row that names neither a company nor an entity',
                    );

                    continue;
                }

                self::assertSame($shared, $has['company_id'] ?? null, $table.' and its model disagree about whether a row may have no company');
                self::assertTrue(! $shared || ($has['odoo_connection_id'] ?? true) === false, $table.' shares rows and cannot say between whom');

                continue;
            }

            self::assertTrue(
                $table === 'legal_entities' || in_array(false, array_intersect_key($has, array_flip(['legal_entity_id', 'company_id', 'odoo_connection_id'])), true) || $this->hangsFromAHeldTable($table) || $this->namesItsCompaniesBesideIt($table),
                $table.' has no column that always says whose a row is',
            );
        }

        self::assertGreaterThan(50, $checked);
    }

    #[Test]
    public function a_shared_table_has_nowhere_to_put_an_owner(): void
    {
        $columns = $this->columns();
        $shared = array_merge(...array_values(self::SHARED));
        $pointers = [];

        foreach ($shared as $table) {
            self::assertSame([], array_values(array_intersect(self::OWNERS, array_keys($columns[$table] ?? []))), $table.' has a column that says whose a row is, so it is not shared');

            foreach ($this->parentsOf($table) as $parent) {
                if (isset(self::POINTS_INTO_SOMEBODYS[$table.' > '.$parent])) {
                    $pointers[] = $table.' > '.$parent;

                    continue;
                }

                self::assertContains($parent, [...$shared, ...self::MAY_BE_POINTED_AT], $table.' points into '.$parent.', which belongs to somebody');
            }
        }

        self::assertEqualsCanonicalizing(array_keys(self::POINTS_INTO_SOMEBODYS), $pointers, 'a pointer written down here is no longer in the database');
    }

    #[Test]
    public function a_persons_own_table_always_names_the_person_and_a_child_really_hangs_from_its_parent(): void
    {
        $columns = $this->columns();

        foreach (array_keys(self::ONE_PERSONS) as $table) {
            self::assertFalse($columns[$table]['user_id'] ?? true, $table.' may hold a row that names nobody');
        }

        foreach (self::THROUGH as $table => [$parent]) {
            self::assertContains($parent, $this->parentsOf($table), $table.' has no foreign key to '.$parent);
            self::assertNotContains($parent, array_merge(...array_values(self::SHARED)), $parent.' holds nobody back');
        }
    }

    /** Every entry points at a test that is there. */
    #[Test]
    public function every_table_that_is_not_held_by_a_model_names_the_test_that_shows_what_holds_it(): void
    {
        $proofs = [
            ...self::ONE_PERSONS,
            ...array_map(static fn (array $entry): string => $entry[1], self::THROUGH),
            ...array_map(static fn (array $entry): string => $entry[1], self::OF_SEVERAL),
            ...array_map(static fn (array $entry): string => $entry[1], self::HELD_BY_ITS_READERS),
            ...array_map(static fn (array $entry): string => $entry[1], self::POINTS_INTO_SOMEBODYS),
        ];

        foreach ($proofs as $table => $proof) {
            [$file, $method] = explode('::', $proof);
            self::assertFileExists(base_path($file), $table);
            self::assertStringContainsString('function '.$method.'(', (string) file_get_contents(base_path($file)), $table);
        }
    }

    /**
     * Statements that name a private legal table in SQL of their own and say in no column whose rows
     * they want.
     *
     * A model's scope is on the model. `DB::table()` and a validation rule that asks the database
     * whether a number exists go round it, so each has to name the owner itself. One that names a
     * legal person, a company, an account or a person in the same statement needs no entry.
     *
     * @var array<string, string> file::table => why
     */
    private const READ_AROUND_THE_SCOPE = [
        'app/Domain/Access/LegalEntityContext.php::legal_entity_companies' => 'Works out the scope, from the companies this one person was granted.',
        'app/Domain/Legal/Guardrails/GroupAuthority.php::legal_entities' => 'Asks whether one person holds the whole group, which only a look at the whole group can answer. A yes or a no comes out.',
        'app/Domain/Legal/Guardrails/GroupAuthority.php::legal_entity_companies' => 'The same question, about a legal person that no company was matched to. A yes or a no comes out.',
        'app/Domain/Legal/Capabilities/CapabilityStates.php::legal_entity_module_switches' => 'Every decision about which parts of the centre are on, kept together because each request asks. It is only ever asked about a legal person the caller already holds, and only a yes or a no comes out.',
        'app/Domain/Legal/Restore/EntityRestore.php::legal_entities' => 'A command run on the server, asking of one number whether it is still the entity the backup knew by it. Only its day of creation comes out.',
        'app/Domain/Notifications/Detectors/ReadsVerifiedLinks.php::legal_entity_companies' => 'A scheduled check, asking which company each legal person\'s notice is filed under. Only numbers come out, and the dispatcher then asks who may read that company.',
        'app/Providers/Legal/ClosingDeadlineDetector.php::legal_closing_periods' => 'A scheduled check, choosing which books have a period open. Only two numbers a row come out; each is then read under that one company and that one legal person, and the dispatcher asks who may be told.',
        'app/Console/Commands/AuditBooks.php::legal_entity_companies' => 'A scheduled run, asking which companies a legal person answers for. Only their numbers come out, and what a run finds is shown to whoever may open that company.',
        'app/Domain/Legal/EntityBooks.php::legal_entity_companies' => 'Which companies make up each legal person behind a cash statement, found from the companies the statement is about. What is then read of a legal person is held to those the reader reaches.',
        'app/Domain/Access/CompanyAuthority.php::workforce_office_members' => 'Which offices somebody may enter, worked out from the companies they hold. Only numbers of offices whose every company is theirs come out: BudgetsOfAnOfficeOverHttpTest::nobody_reaches_the_costs_of_an_office_that_is_not_theirs.',
        'app/Domain/Approvals/ApprovalGate.php::workforce_office_members' => 'The companies on whose trail an approval of a group is written. It names the office of the request, and nothing comes out.',
        'app/Domain/Access/AdviserAssignments.php::adviser_assignments' => 'It is asked from inside the scope itself, for one adviser and their standing engagements, and only the numbers of what was given to that person come out.',
        'app/Domain/Access/AdviserAssignments.php::legal_documents' => 'The papers one adviser brought in themselves. It is asked from inside the scope itself, for one adviser and their standing engagements, and only the numbers of what was given to that person come out.',
        'app/Domain/Access/AdviserAssignments.php::legal_filings' => 'Which obligation a return that was given answers, so that what it rests on is read with it. It is asked from inside the scope itself, for one adviser and their standing engagements, and only the numbers of what was given to that person come out.',
        'app/Domain/Access/AdviserAssignments.php::legal_obligation_evidence' => 'The proofs of the obligations that were given. It is asked from inside the scope itself, for one adviser and their standing engagements, and only the numbers of what was given to that person come out.',
        'app/Domain/Access/AdviserAssignments.php::tasks' => 'The work of one adviser that is named after a record they were given no longer. Only numbers come out, and they are taken away from what is shown.',
        'app/Http/Support/EngagementView.php::legal_entities' => 'The names of the businesses on engagements the caller already read: an adviser\'s own, so that one that has ended is still named to them, or those of businesses whoever engages people reaches themselves.',
        'app/Providers/Consolidation/PairedByTheRegister.php::intercompany_links' => 'Which documents of two companies somebody linked, asked by the numbers of the documents on both sides, all of them out of books that very consolidation was permitted to read. Only those numbers come out.',
        'app/Domain/Legal/Restore/EntityRestore.php::legal_closing_periods' => 'The same command, asking whether the period an exception out of the copy belongs to is closed here, by the number of that period. Nothing of it comes out.',
        'app/Console/Commands/UpgradeInstallation.php::legal_entity_module_switches' => 'A command run on the server, asking which parts of the centre were ever turned on or off. Only the names of parts come out, and of no business.',
        'app/Console/Commands/UpgradeInstallation.php::legal_monitoring_runs' => 'The same command, counting the businesses nothing was ever worked out for. Only a number comes out.',
        'app/Console/Commands/UpgradeInstallation.php::legal_obligations' => 'The same command, counting the duties that were met before somebody had to accept their evidence. Only a number comes out.',
        'app/Console/Commands/UpgradeInstallation.php::legal_obligation_evidence' => 'The same count, asking whether somebody accepted a proof of the duty. Only a number comes out.',
        'app/Domain/Legal/Workspace/LegalSearch.php::legal_obligations' => 'What a filing is called, by the duty it answers, asked of filings the search already found through their model. It puts the nearest name first.',
        'app/Domain/Legal/Workspace/Search/GroupKinds.php::intercompany_arrangements' => 'The same for a pricing file, by the agreement it is about.',
        'app/Domain/Legal/Workspace/Search/LawKinds.php::legal_guardrail_policy_versions' => 'The same for a guardrail policy, by the title of its latest version.',
        'app/Domain/Platform/Upgrade/MattersInOlderWords.php::strategy_findings' => 'The same command as below, for a matter that guardians of both releases saw: what the older one asked of its reader, taken from that matter\'s own findings. Nothing comes out.',
        'app/Domain/Platform/Upgrade/MattersInOlderWords.php::strategy_incidents' => 'The same matters, each told by its own older guardian and afterwards again as it was. One waits for another only under the same key in the same company. Nothing comes out.',
        'app/Domain/Platform/Upgrade/WordsOfThisRelease.php::approvals' => 'The conditions of the same command: which requests of any company are of the workforce center. Only how many come out.',
        'app/Domain/Platform/Upgrade/WordsOfThisRelease.php::legal_guardrail_decisions' => 'The same conditions, for the guardrail decisions about those requests. Only how many come out.',
        'app/Domain/Platform/Upgrade/WordsOfThisRelease.php::strategy_guardians' => 'The same conditions, for the guardians an older release has no name for. Only how many come out.',
        'app/Domain/Platform/Upgrade/WordsOfThisRelease.php::strategy_guard_runs' => 'The same conditions, for what those guardians looked at. Only how many come out.',
        'app/Domain/Platform/Upgrade/WordsOfThisRelease.php::strategy_guardian_proposals' => 'The same conditions, for the requests about what those guardians proposed. Only how many come out.',
        'app/Domain/Platform/Upgrade/WordsOfThisRelease.php::strategy_remedies' => 'The same conditions, for work and requests about a way out of what those guardians found. Only how many come out.',
        'app/Domain/Platform/Upgrade/WordsOfThisRelease.php::strategy_incidents' => 'The same conditions, for what those guardians found. Only how many come out.',
        'app/Domain/Platform/Upgrade/WorkSetAside.php::strategy_incidents' => 'The same command, for a judgement an older release has no word for: each matter keeps its own, and nothing of it comes out.',
        'app/Domain/Platform/Upgrade/WorkSetAside.php::tasks' => 'A command run on the server, putting away the work of every company that an older release cannot open, and back again whole. Only how many come out.',
        'app/Domain/Platform/Upgrade/WorkSetAside.php::user_legal_entity_access' => 'The same command on the way forward, asking whether the person a right was given to is still let into its books. Nothing comes out but the right.',
        'app/Domain/Connect/Hooks/Door.php::connect_deliveries' => 'One message, written down with the company of the door it was let in by and counted up by that door alone.',
        'app/Domain/Connect/Hooks/HookClock.php::connect_deliveries' => 'The newest message of each door, whosever it is, so that taking old ones away leaves it. Only numbers of messages come out.',
        'app/Domain/Fabric/Events/Hub.php::fabric_events' => 'Events of one company, each row written with it, in its scope. The numbers of those that were new come out.',
        'app/Domain/Connect/Runs/Due.php::connect_storages' => 'Whether somebody has said yes to a storage since a reading stood still for it, asked of the account of that very reading. Nothing but that comes out.',
        'app/Domain/Connect/Runs/Refusals.php::connect_refused' => 'Rows of one page that could not be taken in, each written with the company of the reading, which was itself found within its scope.',
        'app/Domain/Fabric/Intake/Tables.php::fabric_records' => 'The highest number there is, whosever it is, asked before a list is taken in so that what came with it is told from what stood before. Only that number comes out, and the rows after it are read for one company.',
        'app/Domain/Intelligence/Told/Heard.php::connect_accounts' => 'Which connector an account is of, so that what a gateway counted of the calls of models is not added to the bill for them. The lines it is asked about are those of the companies in question.',
        'app/Domain/Intelligence/Told/Heard.php::connect_sources' => 'The same.',
        'app/Domain/Intelligence/Told/Lives.php::connect_sources' => 'When a source of the companies in question was theirs, and when another company of the group had it, so that a fact both rows tell is counted at one. Only days and numbers are used of the others; no name and no fact of them comes out.',
        'app/Domain/Enterprise/Metrics/ThingsOfTheBooks.php::fabric_orders' => 'Not a statement. It is the shape of a join, which a question over the orders of its companies takes in.',
        'app/Domain/Intelligence/Told/OnlyWhatOneSideNames.php::fabric_orders' => 'Not a statement. It is a part of a question over orders, and the other order is of the company the row in that question names.',
        'app/Domain/Intelligence/Told/ToldDimensions.php::legal_entities' => 'Not a statement. It is the part that puts the name of its company beside a row, by the company the row itself names.',
        'app/Domain/Support/LastCounted.php::fabric_stock' => 'Not a statement of its own. It is the part that says which day of a count holds, and it asks for the companies whoever takes it in names, by their numbers and never for all.',
        'app/Providers/Enterprise/Trust/WhatSourcesLack.php::connect_sources' => 'A sign that something moved, made of counts and moments alone, and the sources nobody was given yet, which belong to no company and are read by the company that holds the account.',
        'app/Providers/Enterprise/Trust/WhatSourcesLack.php::connect_streams' => 'The same sign: the latest moment, and nothing of a row.',
        'app/Providers/Enterprise/Trust/WhatSourcesLack.php::connect_refused' => 'The same sign.',
        'app/Domain/Enterprise/Operations/Cases/Approval.php::approvals' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Operations/Cases/CloseOfMonth.php::legal_closing_periods' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Operations/Cases/CloseOfMonth.php::legal_closing_versions' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Operations/Cases/EventsTold.php::fabric_case_events' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Operations/Cases/Fulfilment.php::connect_sources' => 'Which sources of the one company asked about tell of tries at all, by the number of that company; no name and nothing else of a source is read.',
        'app/Domain/Enterprise/Operations/Cases/Fulfilment.php::fabric_parcel_events' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Operations/Cases/Fulfilment.php::fabric_parcels' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Operations/Cases/ImportToStock.php::fabric_freights' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Operations/Cases/OneParcel.php::fabric_parcel_events' => 'Whether another source of the same company tells of the same parcel: the ties and the parcel at their other end are both asked for by the number of the one company whose parcels are read, and its events by that parcel.',
        'app/Domain/Enterprise/Operations/Cases/OneParcel.php::fabric_parcels' => 'Whether another source of the same company tells of the same parcel: the ties and the parcel at their other end are both asked for by the number of the one company whose parcels are read, and its events by that parcel.',
        'app/Domain/Enterprise/Operations/Cases/OneParcel.php::fabric_ties' => 'Whether another source of the same company tells of the same parcel: the ties and the parcel at their other end are both asked for by the number of the one company whose parcels are read, and its events by that parcel.',
        'app/Domain/Enterprise/Operations/Cases/OrderToCash.php::fabric_orders' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Operations/Cases/SoftwareDelivery.php::fabric_work_items' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Operations/Cases/SupplierOrders.php::fabric_supplies' => 'The records of the one company whose process is asked about, by its number in the statement `its()` that every other part of the statement hangs on. It is read through a cursor, which takes no bound values: the number is an integer of the code and the days are written by the code.',
        'app/Domain/Enterprise/Treasury/Movements.php::fabric_movements' => 'The movements of the companies it was given, named in the condition every one of its statements ends with. A movement beside one is joined by its own source and company.',
        'app/Providers/Enterprise/Ties/CasesMoved.php::fabric_cases' => 'One answer for each company of the figure, named by the list that is handed in. Only when something moved comes out, and never whose.',
        'app/Providers/Enterprise/Ties/CasesMoved.php::fabric_tie_looks' => 'The same.',
        'app/Providers/Enterprise/Ties/CasesMoved.php::fabric_case_steps' => 'The same.',
        'app/Domain/Fabric/Reconcile/Cases.php::fabric_cases' => 'The cases of the company it was given, found by it and written by the numbers that came of that.',
        'app/Domain/Fabric/Reconcile/Tying.php::fabric_ties' => 'Ends and writes the ties of the company it was given, by {c} or by the numbers of those it has just read.',
        'app/Domain/Enterprise/Commerce/Countries.php::fabric_orders' => 'One statement, over the companies in view that are handed to it. Each order is read for the company of the row it stands in.',
        'app/Domain/Intelligence/Commerce/LeftOfOrders.php::fabric_campaigns' => 'One statement over orders that were read in their scope: it is handed the company of each, and joins by it.',
        'app/Domain/Intelligence/Commerce/LeftOfOrders.php::fabric_ad_days' => 'The same.',
        'app/Domain/Intelligence/FactSource.php::fabric_orders' => 'The order a line belongs to, joined by its own number to a row that names the company, and the order that a return names, of the company and the source of that return.',
        'app/Domain/Enterprise/Assurance/Leaks.php::enterprise_leaks' => 'The leaks of the company it was given, named in each statement, or by the numbers of those it has just read.',
        'app/Domain/Enterprise/Assurance/Leaks.php::enterprise_improvement_links' => 'Joined to those leaks, of the same company.',
        'app/Domain/Enterprise/Assurance/SalesBehind.php::fabric_ties' => 'Of which sale the cases and leaks of one company are: chosen by {c} in every one of its statements, as the ties and the links they are followed by.',
        'app/Domain/Enterprise/Assurance/SalesBehind.php::enterprise_leaks' => 'The same.',
        'app/Domain/Enterprise/Assurance/SalesBehind.php::fabric_bills' => 'The same.',
        'app/Domain/Enterprise/Assurance/SalesBehind.php::fabric_cases' => 'The same.',
        'app/Domain/Enterprise/Assurance/SalesBehind.php::fabric_charges' => 'The same.',
        'app/Domain/Enterprise/Assurance/SalesBehind.php::fabric_entity_links' => 'The same.',
        'app/Domain/Enterprise/Assurance/SalesBehind.php::fabric_orders' => 'The same.',
        'app/Domain/Enterprise/Assurance/SalesBehind.php::fabric_parcels' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatCameIn.php::fabric_ties' => 'What was paid of the leaks of one company, chosen by {c}, as each payment, bill and refund that is laid beside them.',
        'app/Domain/Enterprise/Assurance/WhatCameIn.php::enterprise_leaks' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatCameIn.php::fabric_bills' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatCameIn.php::fabric_charges' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatCameIn.php::fabric_disputes' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatCameIn.php::fabric_entity_links' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatCameIn.php::fabric_orders' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatCameIn.php::fabric_refunds' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::fabric_ties' => 'Missing money of one company is looked for from its own facts and ties, chosen by {c} in every one of its statements. What stands beside them is joined by its source and key, or by a tie of that company.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::connect_sources' => 'The same.',
        'app/Domain/Enterprise/Value/Overlaps.php::enterprise_improvement_links' => 'The money two improvements of one company hold, chosen by that company on both sides.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::enterprise_leaks' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::fabric_bills' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::fabric_cases' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::fabric_charges' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::fabric_orders' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::fabric_parcels' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::fabric_promotions' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::fabric_returns' => 'The same.',
        'app/Domain/Enterprise/Assurance/WhatIsMissing.php::fabric_subscriptions' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_ties' => 'Cases of one company are looked for from its own facts and ties, chosen by {c}. What stands beside them is joined by its source and key, by the row it is a part of, or by a tie of that company.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_cases' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_charges' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_orders' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_parcels' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_payouts' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_movements' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_refunds' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_disputes' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_payout_items' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_returns' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_entity_links' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_bills' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_supplies' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_freights' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_freight_lines' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatDiffers.php::fabric_supply_lines' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_orders' => 'Statements for one company, which stands in each where it begins ({c}). What is joined to that is joined by the number of a row already chosen, or by its source and key, and a source is one company\'s.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_charges' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_bills' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_payouts' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_parcels' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_payout_items' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_refunds' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_disputes' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_freights' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_freight_lines' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_supplies' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_entity_links' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_movements' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::connect_sources' => 'The same.',
        'app/Domain/Fabric/Reconcile/WhatFollows.php::fabric_ties' => 'The same.',
        'app/Domain/Fabric/Identity/Hands.php::fabric_entities' => 'Writes to things by their numbers, which the caller has read and locked within one company: `Things` through the scope, `Matcher` for the company it was given.',
        'app/Domain/Fabric/Identity/Hands.php::fabric_entity_links' => 'The links of those same things. The database refuses a link of another company than its thing.',
        'app/Domain/Fabric/Identity/Matcher.php::fabric_entities' => 'Names and counts the things its own passing table holds, which `Told` fills for one company and which goes with the transaction.',
        'app/Domain/Fabric/Identity/Matcher.php::fabric_entity_links' => 'The links of the things in that same table.',
        'app/Domain/Fabric/Identity/WhatItTouches.php::fabric_entity_links' => 'Which links hang on a thing whose question or change the caller has read through the scope. Only their numbers come out.',
        'app/Domain/Fabric/Identity/Worth.php::fabric_orders' => 'Not a statement. It is the part two statements are put together from, and each of them names the company.',
        'app/Domain/Enterprise/Things/ReviewDesk.php::fabric_entity_links' => 'The two sides of questions and things that were read through the scope, by their numbers. Each side is then shown to whoever may read it and to nobody else.',
        'app/Domain/Enterprise/Terms/PriceTable.php::enterprise_term_prices' => 'Takes a table in: each row it writes bears the company of the row it comes from, and those were asked for by that company just before.',
        'app/Domain/Enterprise/Things/ReviewDesk.php::connect_sources' => 'The names of the sources those links hang on.',
        'app/Domain/Enterprise/Things/Saying.php::fabric_entity_links' => 'What the mirror says of links the caller has read within one company, by their numbers. Whether the reader may see that side was asked before.',
        'app/Domain/Enterprise/Things/ThingsMoved.php::fabric_entity_links' => 'The highest number of each company a kept answer is about, bound as a list. A mark comes out that nobody reads.',
        'app/Domain/Enterprise/Things/ThingsMoved.php::fabric_entity_changes' => 'The same.',
        'app/Domain/Ai/Tools/Definitions/LegalContractReviewTool.php::legal_documents' => 'Not a statement. It tells the model the name of another tool, which reads through the model.',
    ];

    /** What stands at that place of a list whose entries each have a name. */
    private static function oneOf(string $statement, int $at): string
    {
        $from = strrpos(substr($statement, 0, $at), '=>');

        return explode('=>', substr($statement, $from === false ? 0 : $from + 2))[0];
    }

    /** A question put to the database without the model is a question put without the scope. */
    #[Test]
    public function a_private_legal_table_is_never_read_around_its_scope_without_saying_whose(): void
    {
        $columns = $this->columns();
        $private = array_keys(array_filter(
            $this->heldByTheirModels() + ['user_legal_entity_access' => Model::class],
            static fn (string $model, string $table): bool => isset($columns[$table]['legal_entity_id']) || isset($columns[$table]['scope_kind'])
                || $table === 'legal_entities' || str_starts_with($table, 'legal_'),
            ARRAY_FILTER_USE_BOTH,
        ));
        self::assertGreaterThan(40, count($private));

        $names = implode('|', array_map(preg_quote(...), $private));
        $open = [];
        $probes = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $path = str_replace(base_path().'/', '', $file->getPathname());
            $code = self::withoutComments((string) file_get_contents($file->getPathname()));

            foreach (preg_split('/;/', $code) ?: [] as $statement) {
                // `exists:` and `unique:` answer a stranger's question about a number with yes or no.
                if (preg_match('/(?:exists:|unique:|Rule::(?:exists|unique)\(\s*[\'"])('.$names.')\b/', $statement, $found) === 1) {
                    $probes[] = $path.'::'.$found[1];
                }

                preg_match_all('/(?:DB::table|DB::connection\([^)]*\)->table|->from)\(\s*[\'"]('.$names.')\b|\b(?:from|join|update|into)\s+"?('.$names.')\b/', $statement, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

                foreach ($found as $one) {
                    [$table, $at] = $one[2] ?? $one[1];
                    // Who is asking says whose rows are wanted in the table of grants, and nowhere else.
                    $owner = $table === 'user_legal_entity_access' ? 'user_id|legal_entity_id' : 'legal_entity_id|company_id|odoo_connection_id';

                    // Naming the owner through the row the statement stands inside is naming it: that row was
                    // itself read through the scope.
                    if (preg_match('/[wW]here(?:In|IntegerInRaw)?\(\s*[\'"](?:\w+\.)?(?:'.$owner.')[\'"]|whereColumn\(\s*[\'"]\w+\.('.$owner.')[\'"],\s*[\'"]\w+\.\1[\'"]|insert(?:OrIgnore|GetId)?\(/', $statement) === 1) {
                        continue;
                    }

                    // One that is written out names it by a value bound to it, by place or by name, or by that row. Of several in one list each says its own.
                    if (isset($one[2]) && preg_match('/\b(?:'.$owner.') = (?:any\s?\()?(?:\?|:\w)|\b\w+\.('.$owner.') = (?:\w+|\{\$\w+\})\.\1\b/', self::oneOf($statement, $at)) === 1) {
                        continue;
                    }

                    $open[] = $path.'::'.$table;
                }
            }
        }

        self::assertSame([], $probes, 'a validation rule tells a stranger whether somebody else\'s record exists. Look the record up through its model instead');

        self::assertEqualsCanonicalizing(
            array_keys(self::READ_AROUND_THE_SCOPE),
            array_values(array_unique($open)),
            'A statement reads a private legal table without its scope and does not say whose rows it wants. Use the model, or name the legal person or the company in the statement, or add it here with the reason.',
        );
    }

    // ------------------------------------------------------------------ helpers

    private static function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token;
        }

        return $code;
    }

    /** @return list<string> */
    private function listed(): array
    {
        return [
            ...array_merge(...array_values(self::SHARED)),
            ...array_keys(self::ONE_PERSONS),
            ...array_keys(self::THROUGH),
            ...array_keys(self::HELD_BY_ITS_READERS),
        ];
    }

    /**
     * Tables whose own model gives a caller with no grants nothing.
     *
     * Asked of the query the model writes and not of the trait it uses, so a scope nobody has heard
     * of yet counts as soon as it closes, and one that stopped closing stops counting. A row about
     * the whole group is the one thing such a caller may be answered with, and it names no company.
     *
     * @return array<string, class-string<Model>>
     */
    private function heldByTheirModels(): array
    {
        if ($this->held !== null) {
            return $this->held;
        }

        $held = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Models'), \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $class = 'App\\Models\\'.$file->getBasename('.php');

            if ($file->getExtension() !== 'php' || ! class_exists($class) || ! is_subclass_of($class, Model::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }

            $table = (new $class)->getTable();
            // Kept over one set of books: no company is held, and of the rows without one no entity is.
            $sql = str_replace(sprintf('(1 = 0 or ("%s"."company_id" is null and 0 = 1))', $table), '1 = 0', $class::query()->toBase()->toRawSql());

            if (preg_match('/\bwhere 1 = 0\b|"scope_kind" = \'global\'\)+$/', $sql) === 1) {
                $held[$table] = $class;
            }
        }

        return $this->held = $held;
    }

    /** @return array<string, array<string, bool>> table => column => whether it may be empty */
    private function columns(): array
    {
        $tables = [];

        foreach (DB::table('information_schema.columns')->where('table_schema', 'public')->get(['table_name', 'column_name', 'is_nullable']) as $row) {
            $tables[(string) $row->table_name][(string) $row->column_name] = $row->is_nullable === 'YES';
        }

        ksort($tables);

        return $tables;
    }

    /** @return list<string> */
    private function parentsOf(string $table): array
    {
        return array_map(
            static fn (object $row): string => (string) $row->parent,
            DB::select("select distinct confrelid::regclass::text as parent from pg_constraint where contype = 'f' and conrelid = ?::regclass", [$table]),
        );
    }

    /** @return list<string> */
    private function checksOf(string $table): array
    {
        return array_map(
            static fn (object $row): string => (string) $row->rule,
            DB::select("select pg_get_constraintdef(oid) as rule from pg_constraint where contype = 'c' and conrelid = ?::regclass", [$table]),
        );
    }

    /** Its companies stand in a table of their own, each of them named, and the scope of the model asks for all of them. */
    private function namesItsCompaniesBesideIt(string $table): bool
    {
        [$beside] = self::OF_SEVERAL[$table] ?? [null];

        return $beside !== null && ($this->columns()[$beside]['legal_entity_id'] ?? true) === false && in_array($table, $this->parentsOf($beside), true);
    }

    private function hangsFromAHeldTable(string $table): bool
    {
        return array_intersect($this->parentsOf($table), array_keys($this->heldByTheirModels())) !== [];
    }
}
