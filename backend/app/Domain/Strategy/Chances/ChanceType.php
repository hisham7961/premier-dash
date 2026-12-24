<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

/** What sort of opportunity something is. */
final class ChanceType
{
    public const MARKET = 'market';

    public const PRODUCT = 'product';

    public const SERVICE = 'service';

    public const DISTRIBUTION = 'distribution';

    public const PARTNER = 'partner';

    public const SUPPLIER = 'supplier';

    public const DIGITAL = 'digital';

    public const EFFICIENCY = 'efficiency';

    public const CUSTOMER_GROWTH = 'customer_growth';

    public const COMPETITIVE_GAP = 'competitive_gap';

    public const ALL = [
        self::MARKET, self::PRODUCT, self::SERVICE, self::DISTRIBUTION, self::PARTNER, self::SUPPLIER, self::DIGITAL, self::EFFICIENCY, self::CUSTOMER_GROWTH, self::COMPETITIVE_GAP,
    ];

    /** How far it reaches. */
    public const SCOPES = ['company', 'market', 'brand', 'offer', 'segment', 'customer', 'supplier', 'channel'];
}
