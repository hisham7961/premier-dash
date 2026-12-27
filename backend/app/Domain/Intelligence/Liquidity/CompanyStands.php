<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Liquidity;

use App\Domain\Analytics\Support\Metric;

/** What one company may use, and what it has to pay soon, in one currency. */
final readonly class CompanyStands
{
    /**
     * @param  ?Metric  $below  how far its accounts are below nought, where any is
     * @param  ?string  $asOf  the day its oldest balance is of
     */
    public function __construct(public int $company, public Metric $free, public Metric $due, public ?Metric $below = null, public ?string $asOf = null) {}
}
