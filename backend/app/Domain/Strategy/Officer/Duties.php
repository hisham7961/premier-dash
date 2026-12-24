<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Access\Permissions;

/**
 * What the officer does without being asked, as a closed list. Each piece of unattended work belongs to one of
 * them, so that the mandate of a company can say of each whether it is done alone, asked for or left.
 */
final class Duties
{
    public const INTERNAL_ANALYSIS = 'internal_analysis';

    public const DATA_CHECKS = 'data_checks';

    public const PUBLIC_RESEARCH = 'public_research';

    public const CHANGE_DETECTION = 'change_detection';

    public const MONITORING = 'monitoring';

    public const OPPORTUNITY_DISCOVERY = 'opportunity_discovery';

    public const DRAFTS = 'drafts';

    public const SCORECARDS = 'scorecards';

    public const LOCAL_TASKS = 'local_tasks';

    public const FOLLOW_UP = 'follow_up';

    public const BRIEFS = 'briefs';

    public const ALL = [
        self::INTERNAL_ANALYSIS, self::DATA_CHECKS, self::PUBLIC_RESEARCH, self::CHANGE_DETECTION, self::MONITORING, self::OPPORTUNITY_DISCOVERY,
        self::DRAFTS, self::SCORECARDS, self::LOCAL_TASKS, self::FOLLOW_UP, self::BRIEFS,
    ];

    /** Whoever may see all of these may see whatever a piece of work says it came to. */
    public const EVERY_FIGURE = [
        Permissions::STRATEGY_VIEW_FINANCE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES, Permissions::STRATEGY_VIEW_SOURCES,
    ];

    /**
     * The pieces of work: the duty each belongs to, and its weight; the lighter number goes first on the same day.
     * A piece that opens public pages names that duty as well, and is done only as far as both are.
     */
    private const PARTS = [
        'strategy.guard.look' => [self::MONITORING, 1],
        'strategy.office.events' => [self::MONITORING, 1],
        // Before anything is written about either of two that a person joined.
        'strategy.parties.follow' => [self::FOLLOW_UP, 1],
        'strategy.guard.follow' => [self::FOLLOW_UP, 2],
        'strategy.board.follow' => [self::FOLLOW_UP, 2],
        'strategy.board.again' => [self::FOLLOW_UP, 2],
        'strategy.officer.remind' => [self::FOLLOW_UP, 2],
        'strategy.parties.follow' => [self::DATA_CHECKS, 2],
        'strategy.know.books' => [self::DATA_CHECKS, 2],
        'strategy.know.assets' => [self::MONITORING, 3, self::PUBLIC_RESEARCH],
        'strategy.plans.read' => [self::SCORECARDS, 3],
        'strategy.look.watch' => [self::CHANGE_DETECTION, 3, self::PUBLIC_RESEARCH],
        'strategy.rivals.read' => [self::CHANGE_DETECTION, 3, self::PUBLIC_RESEARCH],
        'strategy.presence.read' => [self::CHANGE_DETECTION, 4, self::PUBLIC_RESEARCH],
        'strategy.rivals.think' => [self::INTERNAL_ANALYSIS, 4],
        'strategy.markets.think' => [self::INTERNAL_ANALYSIS, 4],
        'strategy.presence.think' => [self::INTERNAL_ANALYSIS, 4],
        'strategy.look.match' => [self::INTERNAL_ANALYSIS, 4],
        'strategy.chances.look' => [self::OPPORTUNITY_DISCOVERY, 4],
        'strategy.chances.follow' => [self::FOLLOW_UP, 4],
        'strategy.chances.again' => [self::OPPORTUNITY_DISCOVERY, 4],
        'strategy.plans.review' => [self::DRAFTS, 5],
        'strategy.look.runs' => [self::PUBLIC_RESEARCH, 5],
        'strategy.look.discovery' => [self::PUBLIC_RESEARCH, 6],
        'strategy.markets.official' => [self::PUBLIC_RESEARCH, 6],
        'strategy.presence.door' => [self::PUBLIC_RESEARCH, 6],
        'strategy.presence.mentions' => [self::PUBLIC_RESEARCH, 6],
        // The briefs come after what they tell of.
        'strategy.office.briefs' => [self::BRIEFS, 7],
    ];

    public static function of(string $part): string
    {
        return self::PARTS[$part][0] ?? self::INTERNAL_ANALYSIS;
    }

    /**
     * Every duty a piece of work takes; the one it belongs to comes first.
     *
     * @return list<string>
     */
    public static function allOf(string $part): array
    {
        return array_values(array_filter([self::of($part), self::PARTS[$part][2] ?? null]));
    }

    /**
     * What a reader has to hold to be told what a piece of work came to.
     *
     * @return list<string>
     */
    public static function needsOf(string $part): array
    {
        return in_array(self::of($part), [self::PUBLIC_RESEARCH, self::CHANGE_DETECTION], true) ? [Permissions::STRATEGY_VIEW_SOURCES] : self::EVERY_FIGURE;
    }

    public static function weightOf(string $part): int
    {
        return self::PARTS[$part][1] ?? 5;
    }

    public static function knows(string $part): bool
    {
        return isset(self::PARTS[$part]);
    }
}
