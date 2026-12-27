<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Technology\Views\OfTechnology;
use App\Domain\Enterprise\Views\Ask;

/** Subscribers, what they bring and what the services cost in the months ahead. */
final class TechnologyAhead extends TellsWhatMayCome
{
    use OfTechnology;

    protected function area(): string
    {
        return 'technology';
    }

    protected function answers(): array
    {
        return ['D07.17', 'D07.18'];
    }

    protected function datasets(): array
    {
        return ['subscriptions', 'cost_lines', 'usage_days'];
    }

    protected function question(): string
    {
        return 'saas';
    }

    protected function needs(): array
    {
        return [P::ENTERPRISE_VIEW_TECHNOLOGY];
    }

    protected function coverageOf(Ask $ask): array
    {
        return self::coverage($ask, ['subscriptions', 'cost_lines', 'usage_days']);
    }
}
