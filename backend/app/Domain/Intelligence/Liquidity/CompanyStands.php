<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;

/** What one company may use, and what it has to pay soon, in one currency. */
final readonly class CompanyStands
{
    public function __construct(public int $company, public Metric $free, public Metric $due) {}
}
