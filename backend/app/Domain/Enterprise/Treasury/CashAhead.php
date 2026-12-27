<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\CashFlowStatement;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Models\LegalEntity;
use App\Models\User;

/** The one forecast of cash of a company, as the page of the forecast would tell it to this reader: what they may not see is left out of it by its name. */
final readonly class CashAhead
{
    public function __construct(private CashFlowEngine $engine, private CompanyContext $context, private AuthorityInView $authority) {}

    /** @param  non-empty-list<int>  $books  of the company, all of them in one connection */
    public function statement(User $reader, LegalEntity $company, array $books, string $currency, int $days, string $grain = 'week'): CashFlowStatement
    {
        app(SaysHowFarItIsRead::class)->ahead([(int) $company->id], ['payouts', 'balances', 'movements', 'subscriptions']);

        return $this->context->preserving(function () use ($reader, $books, $currency, $days, $grain): CashFlowStatement {
            $this->context->resolve($reader, $books);
            $today = BusinessTime::today();

            return $this->authority->about($books, fn (): CashFlowStatement => $this->engine->statement(MetricContext::from($this->context, DateRange::of($today, $today), $currency), Horizon::of($today, $days, $grain)));
        });
    }
}
