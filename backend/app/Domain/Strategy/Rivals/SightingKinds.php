<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Strategy\Said;

/** The kinds of things that are seen of a competitor, and which side of it each belongs to. */
final class SightingKinds
{
    public const PRODUCT = 'product';

    public const PRICE = 'price';

    public const MARKETING = 'marketing';

    public const CUSTOMERS = 'customers';

    public const MARKET = 'market';

    public const TECHNOLOGY = 'technology';

    /** What they publish about themselves and nobody else can see. */
    public const CLAIMS = 'claims';

    public const DIMENSIONS = [self::PRODUCT, self::PRICE, self::MARKETING, self::CUSTOMERS, self::MARKET, self::TECHNOLOGY, self::CLAIMS];

    /**
     * The side it belongs to, and whether there is one at a time: a new rating takes the place of the last
     * one, a new channel stands beside the others.
     *
     * @var array<string, array{string, bool}>
     */
    public const KINDS = [
        'availability' => [self::PRODUCT, true],
        'launch' => [self::PRODUCT, false],
        'campaign' => [self::MARKETING, false],
        'advertisement' => [self::MARKETING, false],
        'content' => [self::MARKETING, false],
        'message' => [self::MARKETING, false],
        'channel' => [self::MARKETING, false],
        'announcement' => [self::MARKETING, false],
        'rating' => [self::CUSTOMERS, true],
        'praise' => [self::CUSTOMERS, false],
        'complaint' => [self::CUSTOMERS, false],
        'place' => [self::MARKET, false],
        'segment' => [self::MARKET, false],
        'distribution' => [self::MARKET, false],
        'expansion' => [self::MARKET, false],
        'version' => [self::TECHNOLOGY, true],
        'release_note' => [self::TECHNOLOGY, false],
        'platform' => [self::TECHNOLOGY, false],
        'integration' => [self::TECHNOLOGY, false],
        'claim' => [self::CLAIMS, false],
    ];

    /** Figures nobody can see from outside. They are kept as their word, with the page they stand on, or not at all. */
    public const TOPICS = ['revenue', 'profit', 'cost', 'stock', 'marketing_spend', 'customers', 'market_share', 'employees', 'plans'];

    /** Kinds of which a new one is worth a line in the history of changes. */
    public const NEWS = ['availability', 'launch', 'campaign', 'channel', 'announcement', 'rating', 'place', 'distribution', 'expansion', 'version', 'release_note', 'platform', 'integration', 'claim'];

    /** What a shop may say of whether something is to be had. */
    public const AVAILABILITY = ['in_stock', 'in_store_only', 'limited', 'out_of_stock', 'discontinued', 'pre_order', 'back_order', 'made_to_order', 'reserved'];

    /** What an opinion of a crowd needs behind it before its movement says anything. */
    public const LEAST_OPINIONS = 30;

    public static function dimensionOf(string $kind): string
    {
        return self::KINDS[$kind][0];
    }

    public static function isOneAtATime(string $kind): bool
    {
        return self::KINDS[$kind][1];
    }

    /** Its words where it is one of the values of a list, and what was read as it stands where it is not. */
    public static function said(string $kind, string $value): Said|string
    {
        return $kind === 'availability' && in_array($value, self::AVAILABILITY, true) ? Said::of('strategy_rivals.availability.'.$value) : mb_substr($value, 0, 200);
    }
}
