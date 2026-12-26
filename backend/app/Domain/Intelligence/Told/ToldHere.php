<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\CompaniesOfTheCenter;

/**
 * Whether anything beside the books can answer where somebody looks. Where nothing can, no page offers the figures and
 * the ways to divide them that only a connected source knows: the lists are then those of a product without the center.
 */
final class ToldHere
{
    public static function anything(): bool
    {
        return app(CompaniesOfTheCenter::class)->of(app(CompanyContext::class)) !== [];
    }
}
