<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

/** What somebody outside is to the company, and how far a party has come. */
final class PartyRole
{
    public const COMPETITOR = 'competitor';

    public const SUPPLIER = 'supplier';

    public const MANUFACTURER = 'manufacturer';

    public const DISTRIBUTOR = 'distributor';

    public const PARTNER = 'partner';

    public const MARKETPLACE = 'marketplace';

    public const RESELLER = 'reseller';

    public const ALL = [
        self::COMPETITOR, self::SUPPLIER, self::MANUFACTURER, self::DISTRIBUTOR, self::PARTNER, self::MARKETPLACE, self::RESELLER,
    ];
}
