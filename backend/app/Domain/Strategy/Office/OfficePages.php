<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Models\StrategyBrief;

/** Where the pages of the executive office stand. */
final class OfficePages
{
    public const TOWER = '/strategy';

    public const TODAY = '/strategy/briefing';

    public const ARCHIVE = '/strategy/briefings';

    public const OFFICE = '/strategy/office';

    public static function brief(StrategyBrief $brief): string
    {
        return self::ARCHIVE.'/'.$brief->id.'?entity='.$brief->legal_entity_id;
    }

    public static function of(string $page, int $company): string
    {
        return $page.'?entity='.$company;
    }
}
