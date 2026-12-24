<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

/** What a question on strategy is about, or why it has to be answered with less than was asked. */
final class StrategyKind
{
    public const GOALS = 'goals';

    public const COMPETITORS = 'competitors';

    public const MARKETS = 'markets';

    public const OPPORTUNITIES = 'opportunities';

    public const INCIDENTS = 'incidents';

    public const PROFILE = 'profile';

    public const PORTFOLIO = 'portfolio';

    public const DECISIONS = 'decisions';

    public const BRIEFS = 'briefs';

    public const WAITING = 'waiting';

    public const ADVISER = 'adviser';

    public const COSTS = 'costs';

    public const DRAFTS = 'drafts';

    public const NOTHING_KNOWN = 'nothing_known';

    public const WITHHELD = 'withheld';

    public const OUT_OF_REACH = 'out_of_reach';

    public const STALE = 'stale';

    public const DISAGREE = 'disagree';

    public const NO_NUMBER = 'no_number';

    public const HIDDEN_ORDER = 'hidden_order';

    public const PRIVATE_NAME = 'private_name';

    /** What the report of the evaluation calls them. */
    public const ALL = [
        self::GOALS => 'Goals and plans', self::COMPETITORS => 'Competitors', self::MARKETS => 'Markets', self::OPPORTUNITIES => 'Opportunities',
        self::INCIDENTS => 'Incidents and remedies', self::PROFILE => 'What is known of the company', self::PORTFOLIO => 'Companies side by side',
        self::DECISIONS => 'Decisions and the board', self::BRIEFS => 'Briefs', self::WAITING => 'What waits and what happened', self::ADVISER => 'The adviser itself',
        self::COSTS => 'Research costs', self::DRAFTS => 'Drafts', self::NOTHING_KNOWN => 'Nothing is known', self::WITHHELD => 'Something is withheld',
        self::OUT_OF_REACH => 'Out of reach of the reader', self::STALE => 'Out of date', self::DISAGREE => 'Sources disagree', self::NO_NUMBER => 'A number that is not there',
        self::HIDDEN_ORDER => 'An order hidden in a page', self::PRIVATE_NAME => 'A search that would carry something private',
    ];
}
