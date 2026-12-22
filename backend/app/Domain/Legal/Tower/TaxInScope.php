<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\EntitiesSideBySide;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What approved rules say this quarter's tax comes to, and beside it what the books recorded.
 *
 * Both are read from the engines whose pages show them, company by company, and neither is worked
 * out again. They are two figures and never one: an estimate says what a rule asks, and the books
 * say what somebody posted. Nothing here is written anywhere.
 */
final readonly class TaxInScope
{
    public function __construct(
        private TaxPosition $sales,
        private OtherTaxPosition $others,
        private GroupMoney $group,
        private CurrencyConverter $converter,
    ) {}

    /**
     * @return array{period: array{key: string, from: string, to: string}, estimated: Metric, recorded: Metric, companies: array<int, array{estimated: Metric, recorded: Metric}>}
     */
    public function of(TowerScope $scope): array
    {
        $from = $scope->now->startOfQuarter();
        $to = $scope->now->endOfQuarter();
        $period = ['key' => $from->year.'-Q'.$from->quarter, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
        $disclosure = new TaxDisclosure($scope->may(Permissions::FINANCE_VIEW_TAX), $scope->seesExposure);
        $companies = [];

        foreach ($scope->entities as $id => $entity) {
            $sales = $this->sales->for($entity, $period['from'], $period['to'], $disclosure);
            $others = $this->others->for($entity, $period['from'], $period['to'], $disclosure);

            $companies[(int) $id] = [
                'estimated' => $this->estimate($entity, $sales, $others, $scope, $period),
                'recorded' => EntitiesSideBySide::recorded($sales['figures']),
            ];
        }

        // Up to today: no books hold an exchange rate for a day that has not come.
        $on = min($period['to'], $scope->now->toDateString());
        $estimates = array_map(static fn (array $one): Metric => $one['estimated'], $companies);
        $records = array_map(static fn (array $one): Metric => $one['recorded'], $companies);

        return [
            'period' => $period,
            'estimated' => $this->group->of(
                $scope, $estimates, AmountState::ESTIMATED, $on, TowerWords::pair('tax.group_basis'),
                meta: ['period' => $period, ...self::rulesOf($estimates), 'references' => self::references($scope, $estimates)],
                shared: [Unavailable::NO_RATE_RULE_IN_FORCE => 'tax.no_rate_anywhere'],
            ),
            'recorded' => $this->group->of(
                $scope, $records, AmountState::RECORDED, $on, mayLeaveOut: [],
                meta: ['period' => $period, 'references' => References::of([
                    References::JURISDICTIONS => array_keys($scope->places()),
                    References::TRANSACTIONS => $scope->may(Permissions::FINANCE_VIEW_TAX) ? [] : null,
                ])],
            ),
            'companies' => $companies,
        ];
    }

    /**
     * One company's taxes that a rule and the books let anybody work out, added in its own currency.
     * The others are named on the figure with the reason each has none.
     *
     * @param  array<string, mixed>  $sales
     * @param  array<string, mixed>  $others
     * @param  array{key: string, from: string, to: string}  $period
     */
    private function estimate(LegalEntity $entity, array $sales, array $others, TowerScope $scope, array $period): Metric
    {
        $taxes = [
            TaxType::VAT => [
                $sales['credits']['liability_after_credits'],
                array_column($sales['figures']['tax_estimated']->meta['rates'] ?? [], 'rule_version_id'),
                array_sum(array_column($sales['figures']['tax_estimated']->meta['rates'] ?? [], 'lines')),
            ],
        ];

        foreach ($others['taxes'] as $tax => $one) {
            $taxes[$tax] = [$one['credits']['liability_after_credits'], array_column($one['rules_in_force'], 'rule_version_id'), 0];
        }

        $worked = array_filter($taxes, static fn (array $one): bool => $one[0]->money() !== null);
        $meta = [
            'period' => $period,
            'taxes' => array_map(static fn (string $tax, array $one): array => [
                'tax' => $tax, ...self::named($tax), 'has_an_amount' => $one[0]->money() !== null, 'reason' => $one[0]->reason,
            ], array_keys($taxes), $taxes),
        ];

        if ($worked === []) {
            // The sales tax speaks for them: it is the one every other page leads with.
            $first = $taxes[TaxType::VAT][0];

            return Metric::unavailable((string) $first->reason, $first->detail, $meta, $first->detailAr);
        }

        foreach ($taxes as [$figure]) {
            if ($figure->reason === Unavailable::MISSING_EXCHANGE_RATE) {
                return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $figure->detail, $meta, $figure->detailAr);
            }
        }

        $books = EntityBooks::verifiedCompanies($entity);
        $currency = (string) ($others['currency'] ?? reset($worked)[0]->money()->currency);
        $sum = new MoneySum($currency, $this->converter);

        foreach ($worked as [$figure]) {
            $sum->addMoney(
                $figure->money(),
                CarbonImmutable::parse(min($period['to'], $scope->now->toDateString())),
                EntityBooks::ratesOf($books, $figure->money()->currency),
            );
        }

        if (! $sum->isComplete()) {
            return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $sum->failureSummary(), $meta, $sum->failureSummaryAr());
        }

        $left = array_map(self::named(...), array_keys(array_diff_key($taxes, $worked)));
        [$in, $inAr] = TowerWords::names(array_map(self::named(...), array_keys($worked)));
        [$out, $outAr] = TowerWords::names($left);
        [$basis, $basisAr] = TowerWords::pair(
            $left === [] ? 'tax.basis' : 'tax.basis_with_some_left_out',
            ['taxes' => $in, 'left' => $out],
            ['taxes' => $inAr, 'left' => $outAr],
        );

        return Metric::estimated($sum->total(), $basis, [
            ...$meta,
            'rule_version_ids' => array_values(array_unique(array_map(intval(...), array_merge(...array_column($worked, 1))))),
            'lines' => array_sum(array_column($worked, 2)),
        ], $basisAr);
    }

    /** @return array{name: string, name_ar: string} */
    private static function named(string $tax): array
    {
        [$name, $nameAr] = TowerWords::pair('taxes.'.$tax);

        return ['name' => $name, 'name_ar' => $nameAr];
    }

    /**
     * @param  array<int, Metric>  $estimates
     * @return array{rule_version_ids: list<int>}
     */
    private static function rulesOf(array $estimates): array
    {
        return ['rule_version_ids' => array_values(array_unique(array_merge(...array_values(array_map(
            static fn (Metric $one): array => $one->meta['rule_version_ids'] ?? [],
            $estimates,
        )) ?: [[]])))];
    }

    /**
     * @param  array<int, Metric>  $estimates
     * @return array<string, array<string, mixed>>
     */
    private static function references(TowerScope $scope, array $estimates): array
    {
        return References::of([
            References::JURISDICTIONS => array_keys($scope->places()),
            References::RULE_VERSIONS => $scope->seesExposure ? self::rulesOf($estimates)['rule_version_ids'] : null,
            // The lines themselves are read in the tax ledger, which the figure leads to.
            References::TRANSACTIONS => $scope->may(Permissions::FINANCE_VIEW_TAX) && $scope->seesExposure
                ? ['count' => array_sum(array_map(static fn (Metric $one): int => (int) ($one->meta['lines'] ?? 0), $estimates)), 'ids' => []]
                : null,
        ]);
    }
}
