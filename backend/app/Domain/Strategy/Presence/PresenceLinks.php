<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

/** Where each record of the public presence is opened, as the table of pages has it. */
final class PresenceLinks
{
    public const ALL = '/strategy/presence';

    public const CHANNELS = '/strategy/channels';

    public const REPUTATION = '/strategy/reputation';

    public const SCORE = '/strategy/brand-score';

    public const ADVICE = '/strategy/presence-advice';

    public static function site(int $id): string
    {
        return self::ALL.'/'.$id;
    }

    public static function finding(int $site, int $id): string
    {
        return self::site($site).'?finding='.$id;
    }

    public static function channel(int $id): string
    {
        return self::CHANNELS.'?channel='.$id;
    }

    public static function mention(int $id): string
    {
        return self::REPUTATION.'?mention='.$id;
    }

    public static function advice(int $id): string
    {
        return self::ADVICE.'?advice='.$id;
    }
}
