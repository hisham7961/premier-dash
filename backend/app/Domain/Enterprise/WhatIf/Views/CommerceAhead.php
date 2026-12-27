<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Commerce\Views\OfCommerce;
use App\Domain\Enterprise\Views\Ask;

/** Orders, pieces and the value of an order in the weeks ahead. */
final class CommerceAhead extends TellsWhatMayCome
{
    use OfCommerce;

    protected function area(): string
    {
        return 'commerce';
    }

    protected function answers(): array
    {
        return ['D04.13', 'D04.15'];
    }

    protected function datasets(): array
    {
        return ['orders'];
    }

    protected function question(): string
    {
        return 'commerce';
    }

    protected function needs(): array
    {
        return [P::ENTERPRISE_VIEW_COMMERCE];
    }

    protected function coverageOf(Ask $ask): array
    {
        return self::coverage($ask);
    }
}
