<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;

/**
 * Where a cash statement learns of money that payers, carriers and banks tell of and the books do not.
 *
 * Asked by the schedule and answered outside this module, as the taxes and the legal costs are.
 */
interface ToldMoneySource
{
    /**
     * Money on its way that falls due by the end of this horizon, or on a day nobody told.
     *
     * @return array{receipts: list<ToldReceipt>, hidden: int} hidden is how many companies have some that this reader may not see
     */
    public function onItsWay(MetricContext $context, Horizon $horizon): array;

    /** @return list<array{key: string, account: string, entity: string, entity_ar: string, companyId: ?int, amount: Metric, reasons: list<string>, page: ?string}> what stands at the banks and may not be used */
    public function restricted(MetricContext $context): array;

    /** Another text as soon as any of it is another. */
    public function mark(MetricContext $context): string;
}
