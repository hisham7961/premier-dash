<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Views;

use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Access\Permissions as P;

/** Sales, spend and what a new customer costs in the weeks ahead. */
final class MarketingAhead extends TellsWhatMayCome
{
    protected function area(): string
    {
        return 'marketing';
    }

    protected function answers(): array
    {
        return ['X6.1', 'S6.1.3', 'D03.06'];
    }

    protected function datasets(): array
    {
        return ['ad_days', 'orders'];
    }

    protected function question(): string
    {
        return 'marketing_budget';
    }

    protected function needs(): array
    {
        return [P::ENTERPRISE_VIEW_MARKETING];
    }

    protected function coverageOf(Ask $ask): array
    {
        return app(AdAccounts::class)->coverage($ask->companies, 'ad_days', 'orders');
    }
}
