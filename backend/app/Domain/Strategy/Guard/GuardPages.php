<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyIncident;

/** Where the pages of the guardians are, for whatever points at one. */
final class GuardPages
{
    public const ALL = '/strategy/guard';

    public const INCIDENTS = '/strategy/guard/incidents';

    public static function incident(StrategyIncident $incident): string
    {
        return self::INCIDENTS.'/'.$incident->id.'?entity='.$incident->legal_entity_id;
    }

    public static function incidents(Knowledge $who): string
    {
        return self::INCIDENTS.'?entity='.$who->company->id;
    }
}
