<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;

/** What was agreed with marketplaces, payment companies, carriers, providers and whoever sells beside the company. */
final class SellingAgreements implements View
{
    use OfAgreements;

    public const string KEY = 'commerce.agreements';

    private const bool OF_SUPPLY = false;

    private const array RESTS_ON = ['orders'];

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'commerce', self::say('view.selling_title'), self::say('view.selling_about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D11.02', 'D11.02.c'], ['orders', 'charges', 'parcels', 'service_checks']);
    }
}
