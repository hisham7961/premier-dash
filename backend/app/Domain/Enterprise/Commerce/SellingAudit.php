<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Enterprise\Contracts\WhatWasAgreed;
use App\Domain\Intelligence\Commerce\Audit\Looked;
use App\Domain\Intelligence\Commerce\Audit\Meant;
use App\Domain\Intelligence\Commerce\CommercialAudit as Audit;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use App\Models\EnterprisePriceRule;
use App\Models\User;

/**
 * The audit of selling for a reader: with what the company said of its prices, and only the questions whose answer this
 * person may see. Whoever watches a company by itself asks here too.
 */
final readonly class SellingAudit
{
    /** @var array<string, list<string>> what somebody needs to see the answer to a question */
    public const array NEEDS = [
        Audit::BELOW_COST => [P::FINANCE_VIEW_PROFIT], Audit::OFFER_LOSES => [P::FINANCE_VIEW_PROFIT], Audit::LITTLE_LEFT => [P::FINANCE_VIEW_PROFIT], Audit::DEAR_CUSTOMERS => [P::FINANCE_VIEW_PROFIT, P::ENTERPRISE_VIEW_MARKETING],
        Audit::FEE_ROSE => [P::FINANCE_VIEW_PROFIT, P::ENTERPRISE_VIEW_TREASURY], Audit::RECORDS_APART => [P::FINANCE_VIEW, P::ENTERPRISE_VIEW_TREASURY], Audit::PRICES_APART => [], Audit::STOCK_APART => [], Audit::RETURNS => [],
    ];

    public function __construct(private Audit $audit, private WhatWasAgreed $agreed) {}

    /** @return list<string> */
    public static function shownTo(User $reader): array
    {
        return array_values(array_filter(Audit::KINDS, static fn (string $kind): bool => array_all(self::NEEDS[$kind], static fn (string $one): bool => $reader->hasPermission($one))));
    }

    /**
     * @param  User|null  $reader  nobody where a guardian asks: whoever is told of a finding is asked for `NEEDS` there. What a contract says is
     *                             open to those who may read that paper, which no right says, so a guardian is told of the days before instead.
     * @param  list<string>|null  $kinds
     * @param  list<int>|null  $stores
     * @return array<string, Looked>
     */
    public function over(MetricContext $context, ?User $reader, ?array $kinds = null, ?array $stores = null): array
    {
        $kinds = array_values(array_intersect($kinds ?? Audit::KINDS, $reader === null ? Audit::KINDS : self::shownTo($reader)));

        return ReadOnce::during(fn (): array => $context->entityIds === [] ? [] : $this->audit->over($context, $reader, self::meant($context), $kinds, $stores, $reader === null ? [] : $this->agreed->rates($context->entityIds, $reader, $context->range->startDate(), $context->range->endDate())));
    }

    /** @return list<Meant> */
    public static function meant(MetricContext $context): array
    {
        return $context->entityIds === [] ? [] : array_map(static fn (EnterprisePriceRule $one): Meant => new Meant(
            (int) $one->id, (int) $one->legal_entity_id, $one->about_article === null ? null : (int) $one->about_article, $one->connect_source_id, $one->amount === null ? null : Money::fromDatabase($one->amount, trim((string) $one->currency)), $one->percent, $one->reason,
        ), PriceRules::holding($context->entityIds, $context->range->endDate()));
    }
}
