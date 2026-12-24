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

    /**
     * An address of the center with whose it is in it. Beside the towers of other companies one without it
     * would open whichever company was looked at last.
     */
    public static function naming(?string $link, int $company): ?string
    {
        if ($link === null || preg_match('~^/strategy(?:[/?#]|$)~', $link) !== 1 || preg_match('~[?&]entit(?:y|ies)=~', $link) === 1) {
            return $link;
        }

        [$page, $place] = [...explode('#', $link, 2), null];

        return $page.(str_contains($page, '?') ? '&' : '?').'entity='.$company.($place === null ? '' : '#'.$place);
    }
}
