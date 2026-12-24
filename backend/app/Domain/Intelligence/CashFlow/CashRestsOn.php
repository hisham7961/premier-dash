<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;

/** Tells one state of everything a statement of cash is made of from the next, for the statement that is kept. */
interface CashRestsOn
{
    /** A text that is another one once anything behind the statement changed, or once somebody else reads it. */
    public function of(MetricContext $context): string;
}
