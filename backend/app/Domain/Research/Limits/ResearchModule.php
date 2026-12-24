<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

/** What research is done for, as budgets and the ledger tell it apart. The words stand in `strategy_spend.modules`. */
final class ResearchModule
{
    public const DISCOVERY = 'discovery';

    public const WATCHLISTS = 'watchlists';

    public const PRESENCE = 'presence';

    public const COMPETITORS = 'competitors';

    public const MARKETS = 'markets';

    public const OPPORTUNITIES = 'opportunities';

    public const LAW = 'law';

    public const AUTOPILOT = 'autopilot';

    public const PLANNING = 'planning';

    public const OFFICER = 'officer';

    public const ALL = [
        self::DISCOVERY, self::WATCHLISTS, self::PRESENCE, self::COMPETITORS, self::MARKETS, self::OPPORTUNITIES,
        self::LAW, self::AUTOPILOT, self::PLANNING, self::OFFICER,
    ];

    /** These work on what the company knows already, and go on while research stands still. */
    public const INTERNAL = [self::AUTOPILOT, self::PLANNING, self::OFFICER];
}
