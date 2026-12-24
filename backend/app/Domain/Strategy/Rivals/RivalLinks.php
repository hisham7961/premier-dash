<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

/** The addresses of the pages of this part, on the web and on the phone. */
final class RivalLinks
{
    public const ALL = '/strategy/rivals';

    public const COMPARE = '/strategy/rivals/compare';

    public const CHANGES = '/strategy/rivals/changes';

    public static function party(int $id): string
    {
        return self::ALL.'/'.$id;
    }

    public static function matches(): string
    {
        return self::COMPARE.'?view=matches';
    }

    public static function response(int $id): string
    {
        return self::CHANGES.'?response='.$id;
    }
}
