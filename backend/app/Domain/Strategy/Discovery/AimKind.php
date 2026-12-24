<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Research\SearchRequest;
use App\Domain\Strategy\Parties\PartyRole;

/** What the center can go looking for. */
final class AimKind
{
    public const PRODUCT = 'product';

    public const MARKET = 'market';

    public const REPORT = 'report';

    public const APP = 'app';

    public const TREND = 'trend';

    public const SOURCE = 'source';

    public const ALL = [
        PartyRole::COMPETITOR, PartyRole::SUPPLIER, PartyRole::MANUFACTURER, PartyRole::DISTRIBUTOR, PartyRole::PARTNER, PartyRole::MARKETPLACE,
        self::PRODUCT, self::MARKET, self::REPORT, self::APP, self::TREND, self::SOURCE,
    ];

    /** What it is to the company, or null for something that is no party. A reseller is found as a distributor. */
    public static function role(string $kind): ?string
    {
        return in_array($kind, PartyRole::ALL, true) ? $kind : null;
    }

    public static function placesToSearch(string $kind): string
    {
        return match ($kind) {
            self::PRODUCT, PartyRole::MARKETPLACE => SearchRequest::SHOPS,
            self::TREND => SearchRequest::NEWS,
            default => SearchRequest::PAGES,
        };
    }
}
