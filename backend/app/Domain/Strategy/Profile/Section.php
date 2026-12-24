<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

/**
 * The parts of a profile, and what stands in a statement of each.
 *
 * | Section | `value` |
 * |---|---|
 * | identity | what `key` names: `legal_name`, `country` (two letters), `form`, `currency`, `model` (how it earns) |
 * | activities | `name, name_ar, code` |
 * | brands | `id, name, name_ar, role`: `owner, licensee, distributor, agent, reseller` |
 * | offers | `id, name, name_ar, kind`: `product, service, plan`, and `brand_id` |
 * | markets | `country, state`: `present` or `planned` |
 * | segments, channels | `name, name_ar, kind` |
 * | positioning, goals | `text` in the language of the statement, or `name, name_ar`; a goal also `by` and `measure` |
 * | limits | `kind`: `budget, working_capital, capacity, risk`, with `amount` and `currency` or `text` |
 * | exclusions | `kind`: `market, party, domain, activity`, and `name` |
 * | assets | `id, kind, address` |
 * | aliases | `name, name_ar, of`: the key of the statement it is another name for |
 */
final class Section
{
    public const IDENTITY = 'identity';

    public const ACTIVITIES = 'activities';

    public const BRANDS = 'brands';

    public const OFFERS = 'offers';

    public const MARKETS = 'markets';

    public const SEGMENTS = 'segments';

    public const CHANNELS = 'channels';

    public const POSITIONING = 'positioning';

    public const GOALS = 'goals';

    public const LIMITS = 'limits';

    public const EXCLUSIONS = 'exclusions';

    public const ASSETS = 'assets';

    public const ALIASES = 'aliases';

    public const ALL = [
        self::IDENTITY, self::ACTIVITIES, self::BRANDS, self::OFFERS, self::MARKETS, self::SEGMENTS, self::CHANNELS,
        self::POSITIONING, self::GOALS, self::LIMITS, self::EXCLUSIONS, self::ASSETS, self::ALIASES,
    ];

    /** The ones a company can truly have none of. That they are empty is no gap. */
    public const MAY_BE_NONE = [self::EXCLUSIONS, self::ALIASES];
}
