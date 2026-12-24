<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\CashFlow\CashRestsOn;
use App\Domain\Legal\Tower\RestsOn;
use App\Models\CashFlowAssumption;
use App\Models\ExpenseAccountCategory;
use App\Models\ExpenseKindClassification;
use App\Models\LegalCost;
use App\Models\LegalRiskFine;

/**
 * Everything a statement of cash rests on: the books of its companies, and every tax, fee and fine of the
 * companies at law behind them.
 *
 * The taxes are those the control tower keeps, so what they rest on is asked at the same place. Named here is
 * what the statement reads besides.
 */
final readonly class WhatCashRestsOn implements CashRestsOn
{
    public const BESIDES = [
        'of_a_company' => [LegalCost::class, LegalRiskFine::class],
        'of_its_books' => [CashFlowAssumption::class, ExpenseAccountCategory::class, ExpenseKindClassification::class],
    ];

    public function __construct(private RestsOn $rests) {}

    public function of(MetricContext $context): string
    {
        return $this->rests->behind($context->companyIds, $context->user, self::BESIDES);
    }
}
