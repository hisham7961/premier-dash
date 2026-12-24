<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

/** Where the plans are read on the web. */
final class PlanPages
{
    public const ALL = '/strategy/plans';

    public const OBJECTIVES = '/strategy/objectives';

    public const INITIATIVES = '/strategy/initiatives';

    public const ANALYSES = '/strategy/analyses';

    public const HEALTH = '/strategy/health';

    public static function plan(int $id): string
    {
        return self::ALL.'/'.$id;
    }

    public static function version(int $plan, int $version): string
    {
        return self::ALL.'/'.$plan.'?version='.$version;
    }

    public static function analysis(int $id): string
    {
        return self::ANALYSES.'/'.$id;
    }
}
