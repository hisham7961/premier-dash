<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\Versions\HeldPeriod;
use App\Domain\Money\Money;

/** One period of an outlook: what happened of it, or what is seen to come. */
final readonly class SeenPeriod
{
    /** @param  string  $kind  one of `BudgetOutlookPeriod` */
    public function __construct(public HeldPeriod $planned, public string $kind, public Metric $amount, public ?Money $low = null, public ?Money $high = null) {}
}
