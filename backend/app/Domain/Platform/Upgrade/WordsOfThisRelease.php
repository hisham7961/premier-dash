<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

use Illuminate\Support\Facades\Schema;

/**
 * Which records in tables that an older release reads say something it has no word for.
 *
 * Everything of a center in an older table carries the name of its module: `workforce.` or `enterprise.` before a kind,
 * an operation or a permission, `workforce_` or `enterprise_` before a notice, a report or what a talk is about. A word
 * that does not is found by WhatTheOlderReleaseIsNotShownTest, against what the release before knew. V6 has every word of
 * the workforce, V5 and V4 have none.
 *
 * Not among them, on purpose: the lines of what was spent, which count against the limit of the whole installation
 * whoever spent them and are shown nowhere by a word; limits of the center, which the release before asks for by scopes
 * it knows; and the trail, of which nothing is ever taken away.
 */
final class WordsOfThisRelease
{
    /** The modules whose words an older release lacks. */
    private const NEW_TO = [WorkSetAside::TO_V6 => 'enterprise', WorkSetAside::TO_V5 => 'workforce|enterprise', WorkSetAside::TO_V4 => 'workforce|enterprise'];

    /** History that nobody may edit. The door is opened for the move, inside its transaction. */
    public const HISTORY = [
        'legal_guardrail_decisions' => 'legal_guardrail_decisions_are_history', 'strategy_guardian_versions' => 'strategy_guardian_versions_are_kept',
        'strategy_findings' => 'strategy_findings_are_kept', 'strategy_incident_steps' => 'strategy_incident_steps_are_kept',
    ];

    /** The guardians that came with the connected companies. An older release has no name for them, nor for what they ask. */
    public const GUARDIANS = "('sources', 'marketing', 'commerce', 'treasury', 'supply', 'technology', 'excellence', 'enterprise')";

    /** What can be done about a matter, as far as it came with them. */
    private const WAYS = "('go_through_the_campaigns', 'tell_who_advertises', 'check_the_price', 'ask_why_it_comes_back', 'ask_who_has_not_paid', 'ask_the_payer', 'answer_the_dispute', 'look_at_the_service',
        'give_back_what_is_idle', 'decide_before_it_ends', 'set_a_new_day', 'close_the_warnings', 'look_at_the_step', 'ask_what_was_agreed', 'ask_the_carrier')";

    /** What the history of a matter says since several guardians share one. */
    private const STEPS = "('part_new', 'part_over', 'told_somebody_else')";

    /** The figures of the connected companies, by the names a budget, a goal and a saved analysis keep them under. */
    private const FIGURES = 'ad_claims_per_click ad_click_rate ad_clicks ad_cost_per_claimed_order ad_cost_per_click ad_cost_per_new_customer ad_cost_per_thousand ad_days_shown ad_frequency ad_impressions ad_reached
        ad_share_of_sales ad_spend attributed_orders attributed_revenue average_parcel_cost average_parcel_days average_store_order average_subscriber_months average_subscriber_revenue bank_fees
        bank_net captured captured_with_fee cod_collected cod_handed_over cod_to_collect cod_with_carriers dispute_fees disputed_amount disputes_lost disputes_opened disputes_recovered
        disputes_waiting marketing_efficiency paid_from_bank parcel_cost parcel_days parcel_delivery_rate parcel_first_try_rate parcel_return_rate parcels_delivered parcels_first_try parcels_lost
        parcels_priced parcels_returned parcels_sent parcels_timed parcels_tries_told payment_failure_rate payment_fee_rate payment_fees payment_refunds payments_failed payments_not_settled
        payments_only_held payments_refunded payments_taken payments_tried payout_fees payout_parts payouts_coming payouts_held payouts_paid platform_roas received received_from_payouts
        service_calls service_cost service_error_rate service_errors service_seconds_up service_seconds_watched service_uptime service_use settled stock_with_others stock_with_others_damaged
        stock_with_others_free stock_with_others_value store_article_back_rate store_article_cost store_article_margin store_article_pieces store_article_pieces_back store_article_pieces_given_back store_article_profit
        store_article_sales store_article_sales_with_cost store_cancel_rate store_cost_of_goods store_customers store_delivery_cost store_given_back_of_orders store_goods_cost store_items_sold
        store_line_sales store_lost_to_disputes store_marketplace_fees store_new_customers store_order_count store_orders_cancelled store_orders_placed store_orders_unpaid store_orders_with_cost store_payment_fees
        store_reductions store_refunded store_return_rate store_returns store_sales store_sales_kept store_sales_net store_sales_unpaid store_shipping_charged store_tax store_way_back_cost
        subscriber_months subscriber_revenue_monthly subscribers subscribers_leaving subscribers_on_trial subscribers_overdue';

    /** Records without a number of their own. They go with what they stand between. */
    public const BETWEEN = ['ai_message_attachments'];

    /** Rights of a person or a role. One comes back only where the account still stands as it stood. */
    public const OF_A_PERSON = ['permission_user', 'user_company_permissions', 'user_entity_permissions'];

    /** A matter whose guardian of before sees it no more, while a new one does: what the former said of it is kept beside. Asked of the whole row, because not every schema has it. */
    public const TAKEN_OVER = "((to_jsonb(strategy_incidents) -> 'as_before' ->> 'guardian') is not null)";

    /**
     * What is behind another record stands after it: it goes first and comes back last.
     *
     * @param  string  $to  the release that is to run
     * @return array<string, string> the condition by table
     */
    public static function in(string $to): array
    {
        $key = "~ '^(".self::NEW_TO[$to].")[.]'";
        $code = "~ '^(".self::NEW_TO[$to].")_'";
        // An office is something V6 knows.
        $office = $to === WorkSetAside::TO_V6 ? '' : " or scope_kind = 'office'";

        $operation = "(operation {$key}{$office})";
        $decision = "(operation {$key} or request_summary ->> 'approved_operation' {$key})";
        $notice = "(type {$code} or deep_link ~ '^/(".self::NEW_TO[$to].")')";
        $permission = "permission_id in (select id from permissions where key {$key})";

        // A question about one of the centers, and what was answered to it. A talk goes whole where it was about nothing else.
        $said = "(coalesce(asked_about ->> 'kind', '') {$code} or (role <> 'user' and coalesce((select before.asked_about ->> 'kind' from ai_messages before
            where before.ai_conversation_id = ai_messages.ai_conversation_id and before.role = 'user' and before.id < ai_messages.id order by before.id desc limit 1), '') {$code}))";
        $talk = "(exists (select 1 from ai_messages asked where asked.ai_conversation_id = ai_conversations.id and coalesce(asked.asked_about ->> 'kind', '') {$code})
            and not exists (select 1 from ai_messages asked where asked.ai_conversation_id = ai_conversations.id and asked.role = 'user' and not coalesce(asked.asked_about ->> 'kind', '') {$code}))";
        $talks = "ai_conversation_id in (select id from ai_conversations where {$talk})";
        $messages = "ai_message_id in (select id from ai_messages where {$talks} or {$said})";

        $guardian = 'guardian_id in (select id from strategy_guardians where guardian in '.self::GUARDIANS.')';
        $matter = 'incident_id in (select id from strategy_incidents where '.self::matter().')';
        $way = "({$matter} or way in ".self::WAYS.')';
        // What was asked and given to somebody about one of these goes with it: the older release opens the record behind each.
        // A piece of work names its record by the class, a request by the table.
        $about = "(coalesce(subject_type, '') in ('App\\Models\\StrategyRemedy', 'strategy_remedies') and subject_id in (select id from strategy_remedies where {$way}))";
        $asked = "({$operation} or {$about} or (coalesce(subject_type, '') = 'strategy_guardian_proposals' and subject_id in (select id from strategy_guardian_proposals where {$guardian})))";
        $led = "(deep_link ~ '^/strategy/incidents/[0-9]+' and substring(deep_link from '^/strategy/incidents/([0-9]+)')::bigint in (select id from strategy_incidents where ".self::matter().'))';
        // Whoever reads one has to hold what its sentence rests on. With a right of the center there, it says something of it.
        $needs = "also_requires::text ~ '\"(".self::NEW_TO[$to].")[.]'";
        $notice = "({$notice} or {$needs} or coalesce({$led}, false) or coalesce(deep_link ~ '^/strategy/guardians/(".implode('|', explode("', '", trim(self::GUARDIANS, "()'"))).")([?]|$)', false))";

        // A figure somebody planned, aimed at or saved a question about. The older release would name it bare, and refuse the question.
        $figure = "in ('".implode("', '", self::figures())."')";
        $figures = "(jsonb_exists_any(coalesce(definition -> 'metrics', '[]'), array['".implode("', '", self::figures())."']) or coalesce(definition ->> 'report', '') {$code})";

        return [
            'permissions' => "key {$key}",
            'permission_role' => $permission,
            'permission_user' => $permission,
            'user_company_permissions' => $permission,
            'user_entity_permissions' => $permission,
            // The kinds that came after the legal ones carry the name of their module before a dot.
            'tasks' => $to === WorkSetAside::TO_V4 ? "(kind like '%.%'{$office})" : "(kind {$key}{$office} or {$about})",
            'approvals' => $asked,
            'approval_events' => "approval_id in (select id from approvals where {$asked})",
            'legal_guardrail_decisions' => $decision,
            'legal_guardrail_releases' => "legal_guardrail_decision_id in (select id from legal_guardrail_decisions where {$decision})",
            'notifications' => $notice,
            'notification_deliveries' => "notification_id in (select id from notifications where {$notice})",
            'notification_rules' => "type {$code}",
            // One of a model of the business. Asked of the whole row, because the schema of an older release has no such column.
            'what_if_scenarios' => "(to_jsonb(what_if_scenarios) ->> 'model') is not null",
            'report_exports' => "report_key {$code}",
            'budget_plans' => "measure {$figure}",
            'budgets' => "measure {$figure}",
            'sales_targets' => "metric {$figure}",
            'saved_analyses' => $figures,
            // One that is planned names what it makes inside its question.
            'report_schedules' => $figures,
            'ai_conversations' => $talk,
            'ai_attachments' => $talks,
            'ai_messages' => "({$talks} or {$said})",
            'ai_message_sources' => $messages,
            'ai_message_attachments' => $messages,
            'strategy_guardians' => 'guardian in '.self::GUARDIANS,
            'strategy_guardian_versions' => $guardian,
            'strategy_guardian_proposals' => $guardian,
            'strategy_guard_runs' => $guardian,
            'strategy_forecasts' => $guardian,
            'strategy_incidents' => self::matter(),
            // One of theirs may stand in a matter of a guardian of before, as may a word of it.
            'strategy_findings' => "({$matter} or run_id in (select id from strategy_guard_runs where {$guardian}))",
            'strategy_incident_steps' => "({$matter} or step in ".self::STEPS." or needs::text ~ '\"enterprise[.]')",
            'strategy_remedies' => $way,
        ];
    }

    /** @return list<string> */
    public static function figures(): array
    {
        return (array) preg_split('/\s+/', self::FIGURES);
    }

    /**
     * A matter none of the guardians of before ever had a part in. One of them that has only a new guardian by now is still
     * a record of the older release. An older schema keeps no parts, and a matter there is of the one that found it.
     */
    public static function matter(): string
    {
        return ! Schema::hasColumn('strategy_incidents', 'parts') ? 'guardian in '.self::GUARDIANS
            : '(guardian in '.self::GUARDIANS.' and not '.self::seen('not in').' and not '.self::TAKEN_OVER.')';
    }

    /** Whether one of the new guardians has a part in a matter, or one that is not new. Only where the schema keeps the parts. */
    public static function seen(string $in): string
    {
        return "(jsonb_typeof(strategy_incidents.parts) = 'object' and exists (select 1 from jsonb_object_keys(strategy_incidents.parts) as seen(by_whom) where seen.by_whom {$in} ".self::GUARDIANS.'))';
    }

    /** What a job, an event or a record of those modules looks like in the payload of a lane. */
    public static function inAPayload(string $to): string
    {
        $modules = ['enterprise' => 'Connect|Enterprise|Fabric', 'workforce' => 'Workforce'];

        return '/App\\\\+(?:[A-Za-z]+\\\\+)*(?:'.implode('|', array_intersect_key($modules, array_flip(explode('|', self::NEW_TO[$to])))).')/';
    }

    /** @return array<string, string> what each is called to whoever runs the command */
    public static function called(): array
    {
        return [
            'permissions' => 'permissions of the centers', 'permission_role' => 'given to a role', 'permission_user' => 'given to a person',
            'user_company_permissions' => 'given to a person for one company', 'user_entity_permissions' => 'given to a person for one set of books',
            'tasks' => 'pieces of work', 'approvals' => 'requests for approval', 'approval_events' => 'what happened to them',
            'legal_guardrail_decisions' => 'guardrail decisions about them', 'legal_guardrail_releases' => 'releases of those',
            'notifications' => 'notices', 'notification_deliveries' => 'ways they were sent', 'notification_rules' => 'rules for them', 'what_if_scenarios' => 'scenarios of the business', 'report_exports' => 'files that were made of them', 'report_schedules' => 'files that are planned of them',
            'budget_plans' => 'plans of figures they brought', 'budgets' => 'budgets of those', 'sales_targets' => 'goals for those', 'saved_analyses' => 'questions somebody saved about them',
            'ai_conversations' => 'talks about them', 'ai_attachments' => 'files in them', 'ai_messages' => 'messages', 'ai_message_sources' => 'what those rest on',
            'ai_message_attachments' => 'files on a message',
            'strategy_guardians' => 'guardians of the connected areas', 'strategy_guardian_versions' => 'how they were set', 'strategy_guardian_proposals' => 'what they proposed',
            'strategy_guard_runs' => 'their looks', 'strategy_forecasts' => 'forecasts of theirs', 'strategy_incidents' => 'matters they found', 'strategy_findings' => 'findings in them',
            'strategy_incident_steps' => 'what became of them', 'strategy_remedies' => 'ways out of them',
        ];
    }
}
