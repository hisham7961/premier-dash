<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;

/** What was agreed with those the company buys from. */
final class SupplyAgreements implements View
{
    use OfAgreements;

    public const string KEY = 'supply.agreements';

    private const bool OF_SUPPLY = true;

    private const array RESTS_ON = ['supplies'];

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('view.supply_title'), self::say('view.supply_about'), [P::ENTERPRISE_VIEW_SUPPLY], ['D11.02', 'D11.02.c'], ['supplies', 'odoo:purchasing', 'odoo:ledger']);
    }
}
