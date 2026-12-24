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
 * | brands | `id, name, name_ar, role`: `owner, licensee, distributor, agent, reseller, own_label, exclusive_distributor`, null where nobody said; `roles`: each with `role, country` (null for everywhere), `from, to, is_proven`; `product_brand_id` of the installation. `id` is of `strategy_brands` |
 * | offers | `id, name, name_ar, kind`: `product, service, plan, family, package, app`, and `brand_id`; `category, family, sku, gtin, unit, pack, period` (`every, unit`), `features` and `limits` of a plan, `published`: what the company itself asks for it, each with `price, currency, per, country, address, on, standing`. `price` is null where two sources disagree. What was earned is never in here |
 * | markets | `country, state`: `present` or `planned` |
 * | segments, channels | `name, name_ar, kind` |
 * | positioning, goals | `text` in the language of the statement, or `name, name_ar`; a goal also `by` and `measure` |
 * | limits | `kind`: `budget, working_capital, capacity, risk`, with `amount` and `currency` or `text` |
 * | exclusions | `kind`: `market, party, domain, activity`, and `name` |
 * | assets | `id, kind, address`; `name, name_ar, role, brand_id, country, language, is_supported`. Only what the company calls its own: the page of a reseller is in the register of assets and not here |
 * | aliases | `name, name_ar, of`: the key of the statement it is another name for; `kind`: `alias` or `keyword`. A keyword is nobody's name, and its `of` is null |
 * | operations | `kind`: `best_sellers, price_band, suppliers, stock, lead_time, capacity, logistics, manufacturing, marketing, costs, places`, with `text`, or `items` and `figures` as the books had them on the day `on` |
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

    /** What sells, who supplies, what is held and how long it takes. */
    public const OPERATIONS = 'operations';

    public const ALL = [
        self::IDENTITY, self::ACTIVITIES, self::BRANDS, self::OFFERS, self::MARKETS, self::SEGMENTS, self::CHANNELS,
        self::POSITIONING, self::GOALS, self::LIMITS, self::EXCLUSIONS, self::ASSETS, self::ALIASES,
        self::OPERATIONS,
    ];

    /** The ones a company can truly have none of. That they are empty is no gap. */
    public const MAY_BE_NONE = [self::EXCLUSIONS, self::ALIASES, self::OPERATIONS];
}
