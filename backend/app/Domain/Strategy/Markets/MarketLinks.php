<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

/** The addresses of the pages of this part, on the web and on the phone. */
final class MarketLinks
{
    public const EXPANSION = '/strategy/expansion';

    public const ALL = '/strategy/markets';

    public const GAPS = '/strategy/gaps';

    public const PARTNERS = '/strategy/partners';

    public static function market(int $id): string
    {
        return self::ALL.'/'.$id;
    }

    public static function entry(int $id): string
    {
        return self::EXPANSION.'/'.$id;
    }

    public static function gap(int $id): string
    {
        return self::GAPS.'?gap='.$id;
    }

    public static function partner(int $id): string
    {
        return self::PARTNERS.'/'.$id;
    }
}
