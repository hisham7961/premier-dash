<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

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
    private const GUARDIANS = "guardian in ('sources', 'marketing', 'commerce', 'treasury', 'supply', 'technology', 'excellence', 'enterprise')";

    /** Records without a number of their own. They go with what they stand between. */
    public const BETWEEN = ['ai_message_attachments'];

    /** Rights of a person or a role. One comes back only where the account still stands as it stood. */
    public const OF_A_PERSON = ['permission_user', 'user_company_permissions', 'user_entity_permissions'];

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

        $guardian = 'guardian_id in (select id from strategy_guardians where '.self::GUARDIANS.')';
        $matter = "incident_id in (select id from strategy_incidents where {$guardian})";

        return [
            'permissions' => "key {$key}",
            'permission_role' => $permission,
            'permission_user' => $permission,
            'user_company_permissions' => $permission,
            'user_entity_permissions' => $permission,
            // The kinds that came after the legal ones carry the name of their module before a dot.
            'tasks' => $to === WorkSetAside::TO_V4 ? "(kind like '%.%'{$office})" : "(kind {$key}{$office})",
            'approvals' => $operation,
            'approval_events' => "approval_id in (select id from approvals where {$operation})",
            'legal_guardrail_decisions' => $decision,
            'legal_guardrail_releases' => "legal_guardrail_decision_id in (select id from legal_guardrail_decisions where {$decision})",
            'notifications' => $notice,
            'notification_deliveries' => "notification_id in (select id from notifications where {$notice})",
            'notification_rules' => "type {$code}",
            // One of a model of the business. Asked of the whole row, because the schema of an older release has no such column.
            'what_if_scenarios' => "(to_jsonb(what_if_scenarios) ->> 'model') is not null",
            'report_exports' => "report_key {$code}",
            // One that is planned names what it makes inside its question.
            'report_schedules' => "(definition ->> 'report' {$code})",
            'ai_conversations' => $talk,
            'ai_attachments' => $talks,
            'ai_messages' => "({$talks} or {$said})",
            'ai_message_sources' => $messages,
            'ai_message_attachments' => $messages,
            'strategy_guardians' => self::GUARDIANS,
            'strategy_guardian_versions' => $guardian,
            'strategy_guardian_proposals' => $guardian,
            'strategy_guard_runs' => $guardian,
            'strategy_forecasts' => $guardian,
            'strategy_incidents' => $guardian,
            'strategy_findings' => $matter,
            'strategy_incident_steps' => $matter,
            'strategy_remedies' => $matter,
        ];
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
            'ai_conversations' => 'talks about them', 'ai_attachments' => 'files in them', 'ai_messages' => 'messages', 'ai_message_sources' => 'what those rest on',
            'ai_message_attachments' => 'files on a message',
            'strategy_guardians' => 'guardians of the connected areas', 'strategy_guardian_versions' => 'how they were set', 'strategy_guardian_proposals' => 'what they proposed',
            'strategy_guard_runs' => 'their looks', 'strategy_forecasts' => 'forecasts of theirs', 'strategy_incidents' => 'matters they found', 'strategy_findings' => 'findings in them',
            'strategy_incident_steps' => 'what became of them', 'strategy_remedies' => 'ways out of them',
        ];
    }
}
