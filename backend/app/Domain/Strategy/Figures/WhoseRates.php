<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Figures;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Money\CurrencyConverter;

/**
 * The company in Odoo at whose exchange rates the amounts of one company are turned, the same whoever is reading.
 * There is none where it has no books there, or has them in two accounts that keep two tables.
 */
final class WhoseRates
{
    public static function of(int $legalEntityId): ?int
    {
        return CurrencyConverter::make()->whoseRates(CompanyAuthority::companiesBehind($legalEntityId));
    }
}
