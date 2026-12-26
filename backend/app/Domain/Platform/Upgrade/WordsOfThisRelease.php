<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

/**
 * Which records in tables that an older release reads say something it has no word for.
 *
 * Everything of the workforce center in an older table carries the name of its module: `workforce.` before a kind, an
 * operation or a permission, `workforce_` before a notice, a report or what a talk is about. A word that does not is
 * found by WordsOfThisReleaseTest, against what the release before knew.
 *
 * Not among them, on purpose: the lines of what was spent, which count against the limit of the whole installation
 * whoever spent them and are shown nowhere by a word; limits of the center, which the release before asks for by scopes
 * it knows; and the trail, of which nothing is ever taken away.
 */
final class WordsOfThisRelease
{
    private const OPERATION = "(operation like 'workforce.%' or scope_kind = 'office')";

    private const DECISION = "(operation like 'workforce.%' or request_summary ->> 'approved_operation' like 'workforce.%')";

    private const NOTICE = "(type like 'workforce\\_%' or deep_link like '/workforce%')";

    private const PERMISSION = "permission_id in (select id from permissions where key like 'workforce.%')";

    /** A question about the workforce, and what was answered to it. */
    private const SAID = "(coalesce(asked_about ->> 'kind', '') like 'workforce\\_%' or (role <> 'user' and coalesce((select before.asked_about ->> 'kind' from ai_messages before
        where before.ai_conversation_id = ai_messages.ai_conversation_id and before.role = 'user' and before.id < ai_messages.id order by before.id desc limit 1), '') like 'workforce\\_%'))";

    /** A talk that was about nothing else. */
    private const TALK = "(exists (select 1 from ai_messages asked where asked.ai_conversation_id = ai_conversations.id and coalesce(asked.asked_about ->> 'kind', '') like 'workforce\\_%')
        and not exists (select 1 from ai_messages asked where asked.ai_conversation_id = ai_conversations.id and asked.role = 'user' and coalesce(asked.asked_about ->> 'kind', '') not like 'workforce\\_%'))";

    /** History that nobody may edit. The door is opened for the move, inside its transaction. */
    public const HISTORY = ['legal_guardrail_decisions' => 'legal_guardrail_decisions_are_history'];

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
        $talks = 'ai_conversation_id in (select id from ai_conversations where '.self::TALK.')';
        $messages = "ai_message_id in (select id from ai_messages where {$talks} or ".self::SAID.')';

        return [
            'permissions' => "key like 'workforce.%'",
            'permission_role' => self::PERMISSION,
            'permission_user' => self::PERMISSION,
            'user_company_permissions' => self::PERMISSION,
            'user_entity_permissions' => self::PERMISSION,
            // The kinds that came after the legal ones carry the name of their module before a dot.
            'tasks' => $to === WorkSetAside::TO_V4 ? "(kind like '%.%' or scope_kind = 'office')" : "(kind like 'workforce.%' or scope_kind = 'office')",
            'approvals' => self::OPERATION,
            'approval_events' => 'approval_id in (select id from approvals where '.self::OPERATION.')',
            'legal_guardrail_decisions' => self::DECISION,
            'legal_guardrail_releases' => 'legal_guardrail_decision_id in (select id from legal_guardrail_decisions where '.self::DECISION.')',
            'notifications' => self::NOTICE,
            'notification_deliveries' => 'notification_id in (select id from notifications where '.self::NOTICE.')',
            'notification_rules' => "type like 'workforce\\_%'",
            'report_exports' => "report_key like 'workforce\\_%'",
            'ai_conversations' => self::TALK,
            'ai_attachments' => $talks,
            'ai_messages' => "({$talks} or ".self::SAID.')',
            'ai_message_sources' => $messages,
            'ai_message_attachments' => $messages,
        ];
    }

    /** @return array<string, string> what each is called to whoever runs the command */
    public static function called(): array
    {
        return [
            'permissions' => 'permissions of the center', 'permission_role' => 'given to a role', 'permission_user' => 'given to a person',
            'user_company_permissions' => 'given to a person for one company', 'user_entity_permissions' => 'given to a person for one set of books',
            'tasks' => 'pieces of work', 'approvals' => 'requests for approval', 'approval_events' => 'what happened to them',
            'legal_guardrail_decisions' => 'guardrail decisions about them', 'legal_guardrail_releases' => 'releases of those',
            'notifications' => 'notices', 'notification_deliveries' => 'ways they were sent', 'notification_rules' => 'rules for them', 'report_exports' => 'files of a result or of costs',
            'ai_conversations' => 'talks with an employee', 'ai_attachments' => 'files in them', 'ai_messages' => 'messages', 'ai_message_sources' => 'what those rest on',
            'ai_message_attachments' => 'files on a message',
        ];
    }
}
