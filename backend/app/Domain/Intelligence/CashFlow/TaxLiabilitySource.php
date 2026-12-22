<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;

/**
 * Where a cash statement learns which taxes fall due.
 *
 * Asked by the schedule and answered outside this module, so that every reader of the statement, a
 * page, a report, an alert or an assistant, is given the same taxes.
 */
interface TaxLiabilitySource
{
    /** @return list<TaxLiability> the taxes of the companies in scope that a statement over this horizon has to name */
    public function fallingDue(MetricContext $context, Horizon $horizon): array;
}
