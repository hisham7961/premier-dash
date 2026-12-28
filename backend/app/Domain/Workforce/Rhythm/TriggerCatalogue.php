<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Workforce\Work\Method;
use App\Domain\Workforce\Work\Methods;

/**
 * What an employee can be woken by, as a closed list: what happened, in which version it is told, with which facts,
 * and which kinds of work it is a reason for, the nearest first. Facts are codes and numbers, never words of a record.
 */
final class TriggerCatalogue
{
    public const SYNC_DONE = 'sync_done';

    public const FACT_NEW = 'fact_new';

    public const LAW_CHANGED = 'law_changed';

    public const PUBLIC_CHANGED = 'public_changed';

    public const ALERT_RAISED = 'alert_raised';

    public const MILESTONE_DUE = 'milestone_due';

    public const APPROVAL_GIVEN = 'approval_given';

    public const DAY_DUE = 'day_due';

    public const SOURCE_TOLD = 'source_told';

    /** @var array<string, array{version: int, facts: list<string>, methods: list<string>}> */
    private const ALL = [
        self::SYNC_DONE => ['version' => 1, 'facts' => ['read_at'], 'methods' => ['coverage_check', 'data_check', 'figures_examined', 'before_the_closing']],
        self::FACT_NEW => ['version' => 1, 'facts' => ['kind'], 'methods' => ['state_of_the_strategy', 'follow_up_of_plans', 'opportunities', 'area_brief']],
        self::LAW_CHANGED => ['version' => 1, 'facts' => ['kind'], 'methods' => ['health_of_compliance', 'licences_and_papers', 'risk_check', 'tax_position']],
        self::PUBLIC_CHANGED => ['version' => 1, 'facts' => ['kind'], 'methods' => ['price_watch', 'reputation_check', 'opportunities', 'state_of_the_strategy']],
        self::ALERT_RAISED => ['version' => 1, 'facts' => ['severity', 'guardian'], 'methods' => ['area_brief', 'risk_check', 'finance_picture', 'operations_brief', 'cash_outlook', 'sales_review']],
        self::MILESTONE_DUE => ['version' => 1, 'facts' => ['on'], 'methods' => ['follow_up_of_plans', 'state_of_the_strategy', 'area_brief']],
        self::APPROVAL_GIVEN => ['version' => 1, 'facts' => ['operation'], 'methods' => ['follow_up_of_plans', 'state_of_the_strategy', 'area_brief']],
        self::DAY_DUE => ['version' => 1, 'facts' => ['on'], 'methods' => ['licences_and_papers', 'health_of_compliance', 'follow_up_of_plans', 'area_brief']],
        self::SOURCE_TOLD => ['version' => 2, 'facts' => ['type', 'severity'], 'methods' => [
            'area_brief', 'data_check', 'operations_brief', 'finance_picture', 'cash_outlook', 'sales_review',
            'campaign_check', 'margin_check', 'settlement_review', 'cash_trail', 'consignment_check', 'carrier_review', 'service_check', 'source_check', 'loss_search',
        ]],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::ALL);
    }

    public static function isKnown(string $trigger): bool
    {
        return isset(self::ALL[$trigger]);
    }

    public static function version(string $trigger): int
    {
        return self::ALL[$trigger]['version'];
    }

    /** Whether the Chief of Staff makes a plan of it where it is critical. Its words stand under `workforce_ops.plans`. */
    public static function isPlannedFor(string $trigger): bool
    {
        return $trigger === self::ALERT_RAISED;
    }

    /** @return array{en: string, ar: string} */
    public static function names(string $trigger): array
    {
        return ['en' => (string) __('workforce_ops.triggers.'.$trigger, [], 'en'), 'ar' => (string) __('workforce_ops.triggers.'.$trigger, [], 'ar')];
    }

    /** Whether it says what it has to and nothing besides: codes, numbers and days. */
    public static function takes(Heard $change): bool
    {
        return self::isKnown($change->trigger) && array_diff(array_keys($change->facts), [...self::ALL[$change->trigger]['facts'], 'critical']) === []
            && array_all($change->facts, static fn (mixed $one): bool => ! is_string($one) || preg_match('/^[a-z0-9_.:-]{1,80}$/iD', $one) === 1);
    }

    /**
     * What somebody with these skills does about it, or null where it is nothing for them.
     *
     * @param  list<string>  $skills
     */
    public static function workFor(string $trigger, array $skills): ?Method
    {
        $all = Methods::all();

        return array_find(array_map(static fn (string $key): Method => $all[$key], self::ALL[$trigger]['methods']), static fn (Method $one): bool => $one->isFor($skills));
    }
}
