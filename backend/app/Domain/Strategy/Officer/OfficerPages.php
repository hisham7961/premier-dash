<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

/** Where the pages of the officer are. */
final class OfficerPages
{
    public const OFFICER = '/strategy/officer';

    public const WORKSPACE = '/strategy/assistant';

    public static function officer(int $companyId): string
    {
        return self::OFFICER.'?entity='.$companyId;
    }

    public static function mandate(int $companyId, int $mandate): string
    {
        return self::OFFICER.'?entity='.$companyId.'&mandate='.$mandate;
    }

    public static function workspace(int $companyId): string
    {
        return self::WORKSPACE.'?entity='.$companyId;
    }
}
