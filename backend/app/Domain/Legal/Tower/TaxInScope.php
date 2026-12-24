<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\EntitiesSideBySide;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\OtherTaxPosition;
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
     * @param  array<int, array{estimated: Metric, recorded: Metric}>  $companies  each company's own two amounts, {@see twoOf()}
     * @return array{period: array{key: string, from: string, to: string}, estimated: Metric, recorded: Metric, companies: array<int, array{estimated: Metric, recorded: Metric}>}
     */
    public function of(TowerScope $scope, array $companies): array
    {
        $period = self::quarterOf($scope->now);
        $disclosure = $scope->tax();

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
                    References::TRANSACTIONS => $disclosure->recorded ? [] : null,
                ])],
            ),
            'companies' => $companies,
        ];
    }

    /** @return array{estimated: Metric, recorded: Metric} one company's two amounts, without what they are made of */
    public function twoOf(LegalEntity $entity, TowerScope $scope): array
    {
        ['estimated' => $estimated, 'recorded' => $recorded] = $this->ofOne($entity, $scope);

        return ['estimated' => $estimated, 'recorded' => $recorded];
    }

    /**
     * One company's two amounts, and what each is made of: every tax with the rules and the number of
     * lines behind it, and what the books say was collected and paid.
     *
     * @return array{
     *     period: array{key: string, from: string, to: string}, estimated: Metric, recorded: Metric,
     *     taxes: array<string, array{0: Metric, 1: list<int>, 2: int}>, collected: Metric, paid: Metric,
     * }
     */
    public function ofOne(LegalEntity $entity, TowerScope $scope): array
    {
        $period = self::quarterOf($scope->now);
        $sales = $this->sales->for($entity, $period['from'], $period['to'], $scope->tax());
        $others = $this->others->for($entity, $period['from'], $period['to'], $scope->tax());
        $rates = $sales['figures']['tax_estimated']->meta['rates'] ?? [];
        $taxes = [TaxType::VAT => [
            $sales['credits']['liability_after_credits'], array_column($rates, 'rule_version_id'), array_sum(array_column($rates, 'lines')),
        ]];

        foreach ($others['taxes'] as $tax => $one) {
            $taxes[$tax] = [$one['credits']['liability_after_credits'], array_column($one['rules_in_force'], 'rule_version_id'), 0];
        }

        return [
            'period' => $period,
            'estimated' => $this->estimate($entity, $taxes, $others['currency'], $scope, $period),
            'recorded' => EntitiesSideBySide::recorded($sales['figures']),
            'taxes' => $taxes,
            'collected' => $sales['figures']['tax_collected'],
            'paid' => $sales['figures']['tax_paid'],
        ];
    }

    /** @return array{key: string, from: string, to: string} */
    private static function quarterOf(CarbonImmutable $day): array
    {
        $from = $day->startOfQuarter();

        return ['key' => $from->year.'-Q'.$from->quarter, 'from' => $from->toDateString(), 'to' => $day->endOfQuarter()->toDateString()];
    }

    /**
     * One company's taxes that a rule and the books let anybody work out, added in its own currency.
     * The others are named on the figure with the reason each has none.
     *
     * @param  array<string, array{0: Metric, 1: list<int>, 2: int}>  $taxes
     * @param  array{key: string, from: string, to: string}  $period
     */
    private function estimate(LegalEntity $entity, array $taxes, ?string $inCurrency, TowerScope $scope, array $period): Metric
    {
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

            return Metric::missingAs($first, $meta);
        }

        foreach ($taxes as [$figure]) {
            if ($figure->reason === Unavailable::MISSING_EXCHANGE_RATE) {
                return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $figure->detail, $meta, $figure->detailAr);
            }
        }

        $books = EntityBooks::verifiedCompanies($entity);
        $currency = $inCurrency ?? reset($worked)[0]->money()->currency;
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
    public static function named(string $tax): array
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
        $may = $scope->tax();

        return References::of([
            References::JURISDICTIONS => array_keys($scope->places()),
            References::RULE_VERSIONS => $may->modelled ? self::rulesOf($estimates)['rule_version_ids'] : null,
            // The lines themselves are read in the tax ledger, which the figure leads to.
            References::TRANSACTIONS => $may->recorded && $may->modelled
                ? ['count' => array_sum(array_map(static fn (Metric $one): int => (int) ($one->meta['lines'] ?? 0), $estimates)), 'ids' => []]
                : null,
        ]);
    }
}
