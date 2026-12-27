<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Views\Ask;

/** Parcels, the days they take and what they cost in the weeks ahead. */
final class SupplyAhead extends TellsWhatMayCome
{
    protected function area(): string
    {
        return 'supply';
    }

    protected function answers(): array
    {
        return ['D06.14', 'D06.15'];
    }

    protected function datasets(): array
    {
        return ['parcels'];
    }

    protected function question(): string
    {
        return 'supply';
    }

    protected function needs(): array
    {
        return [P::ENTERPRISE_VIEW_SUPPLY];
    }

    protected function coverageOf(Ask $ask): array
    {
        return app(SupplyCoverage::class)->of($ask->companies, ['parcels']);
    }
}
