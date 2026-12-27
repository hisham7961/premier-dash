<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

/** The filters there are, one word for one thing on every page. Companies, days, comparison, currency and tax belong to every view. */
final class Filter
{
    public const SOURCE = 'source';

    public const PROVIDER = 'provider';

    public const BRAND = 'brand';

    public const PROJECT = 'project';

    public const CHANNEL = 'channel';

    public const COUNTRY = 'country';

    public const PRODUCT = 'product';

    public const CAMPAIGN = 'campaign';

    public const CARRIER = 'carrier';

    public const PLACE = 'place';

    public const SUPPLIER = 'supplier';

    public const PROCESS = 'process';

    public const CUSTOMER = 'customer';

    public const ORDER = 'order';

    public const PAYMENT = 'payment';

    public const FIGURE = 'figure';

    public const REPORT = 'report';

    public const STATE = 'state';

    public const SEARCH = 'search';

    public const ALL = [self::SOURCE, self::PROVIDER, self::BRAND, self::PROJECT, self::CHANNEL, self::COUNTRY, self::PRODUCT, self::CAMPAIGN, self::CARRIER, self::PLACE, self::SUPPLIER, self::PROCESS, self::CUSTOMER, self::ORDER, self::PAYMENT, self::FIGURE, self::REPORT, self::STATE, self::SEARCH];
}
