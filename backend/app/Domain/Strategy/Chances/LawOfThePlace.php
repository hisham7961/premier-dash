<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Models\StrategyOpportunity;

/** The law of the country an opportunity is in, or of the country of its company where it names none. */
final readonly class LawOfThePlace
{
    public function __construct(private ReadsTheLaw $law) {}

    public function standing(StrategyOpportunity $one): LegalStanding
    {
        $country = self::country($one);

        // Where nobody said which country it is, nobody can have looked into its law.
        return $country === null ? new LegalStanding(LegalStanding::NOT_RESEARCHED) : $this->law->standing($one->loadMissing('legalEntity')->legalEntity, $country);
    }

    public static function country(StrategyOpportunity $one): ?string
    {
        return $one->country ?? $one->loadMissing('legalEntity')->legalEntity->country_code;
    }
}
