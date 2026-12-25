<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\Permissions as P;

/**
 * Everything that can be done in an office, as a closed list, and from which level on an employee may do it: when a
 * person asked for the work, and when nobody did but a schedule, something that happened or the employee itself. A
 * level opens acts and never a figure, a permission or money.
 *
 * What is in {@see self::NEVER} is done by nobody here: no level, grant, policy, instruction, skill or approval
 * opens it, and there is no code behind any of it.
 */
final class Acts
{
    /** Money for a model or a search, in a policy. It is no act: it goes along with one. */
    public const SPEND = 'spend';

    /**
     * The level it takes when a person asked for it, and when nobody did. `null`: never by itself.
     *
     * @var array<string, array{0: int, 1: int|null}>
     */
    private const LEVELS = [
        'read_records' => [1, 2],
        'read_figures' => [1, 2],
        'simulate' => [1, 2],
        'research_public' => [1, 2],
        'find_knowledge' => [1, 2],
        'draft_document' => [1, 3],
        'make_report' => [1, 2],
        'ask_approval' => [1, 2],
        'notify' => [2, 2],
        'review_work' => [1, null],
        'propose_decision' => [1, 3],
        'propose_strategy' => [1, 3],
        'propose_purchase' => [1, 3],
        'propose_staff' => [1, 3],
        'open_task' => [3, 3],
        'ask_colleague' => [3, 3],
        'send_message' => [3, 3],
        'open_meeting' => [3, 3],
        'hand_over' => [4, 4],
        'plan_work' => [4, 4],
    ];

    /** @var list<string> */
    public const NEVER = [
        'write_odoo', 'publish', 'reply_outside', 'contact_outside', 'buy', 'pay', 'invest', 'sign', 'file_with_government', 'advertise', 'change_website',
        'change_account', 'change_rights', 'raise_own_budget', 'approve', 'make_employee', 'run_code', 'read_table',
    ];

    /**
     * What the person behind the work has to hold for it, beside what a skill reads.
     *
     * @var array<string, string>
     */
    private const TAKES = [
        'open_task' => P::WORKFORCE_ASSIGN, 'hand_over' => P::WORKFORCE_ASSIGN, 'open_meeting' => P::WORKFORCE_ASSIGN,
        'plan_work' => P::WORKFORCE_PLAN, 'review_work' => P::WORKFORCE_REVIEW, 'propose_staff' => P::WORKFORCE_STAFF,
    ];

    /** @return list<string> what can be done at all */
    public static function all(): array
    {
        return array_keys(self::LEVELS);
    }

    public static function isKnown(string $act): bool
    {
        return isset(self::LEVELS[$act]);
    }

    /** The least level for it. Null: at no level. */
    public static function from(string $act, bool $byItself = false): ?int
    {
        return self::LEVELS[$act][$byItself ? 1 : 0] ?? null;
    }

    public static function takes(string $act): ?string
    {
        return self::TAKES[$act] ?? null;
    }
}
