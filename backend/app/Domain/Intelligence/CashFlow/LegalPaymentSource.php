<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;

/**
 * Where a cash statement learns which legal costs are agreed and still to pay.
 *
 * Asked by the schedule and answered outside this module, as the taxes are.
 */
interface LegalPaymentSource
{
    /** @return list<LegalPayment> those of the companies in scope that fall due by the end of this horizon */
    public function agreed(MetricContext $context, Horizon $horizon): array;
}
