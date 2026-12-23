<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use Carbon\CarbonImmutable;

/**
 * One amount for several of the owner's companies, where there honestly is one.
 *
 * There is none where their books come from two Odoo accounts, where a rate is missing, or where an
 * amount that has to be in it is not known. Then each company's own amount is all there is, and the
 * figure says so. What the total leaves out is named on it with the reason, never dropped.
 *
 * It adds up what other engines worked out for each company, one kind of amount at a time, and
 * consolidates nothing: what the companies owe each other has not been taken out.
 */
final readonly class GroupMoney
{
    public function __construct(private CurrencyConverter $converter) {}

    /**
     * @param  array<int, Metric>  $figures  by legal entity, each in a currency of its own
     * @param  string  $is  one of {@see AmountState}
     * @param  string  $on  the day whose exchange rates bring them together
     * @param  array{0: string, 1: string}|null  $basis  what an estimate rests on, in both languages
     * @param  list<string>|null  $mayLeaveOut  reasons a company may be without an amount and the
     *                                          total still stand; null is every one but a missing rate,
     *                                          or books in several accounts, where there is an amount
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $shared  what to say of several companies that are all without an
     *                                         amount for one reason: a sentence's key, by reason
     */
    public function of(
        TowerScope $scope,
        array $figures,
        string $is,
        string $on,
        ?array $basis = null,
        ?array $mayLeaveOut = null,
        array $meta = [],
        array $shared = [],
    ): Metric {
        $amounts = array_filter($figures, self::hasAmount(...));
        $without = array_diff_key($figures, $amounts);

        $meta = [
            ...$meta,
            ...AmountState::said($is),
            'as_of' => $on,
            'currency' => null,
            'conversion' => self::conversion('nothing_to_convert'),
            'left_out' => array_values(array_map(
                static fn (int $id, Metric $why): array => [...TowerScope::named($scope->everyone[$id]), 'why' => $why],
                array_keys($without),
                $without,
            )),
        ];

        if ($amounts === []) {
            return self::none($figures, $meta, $shared);
        }

        foreach ($without as $id => $why) {
            if ($why->reason === Unavailable::MISSING_EXCHANGE_RATE) {
                return Metric::unavailable(
                    Unavailable::MISSING_EXCHANGE_RATE, $why->detail, [...$meta, 'conversion' => self::conversion('a_rate_is_missing')], $why->detailAr,
                );
            }

            if ($why->reason === Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS || ($mayLeaveOut !== null && ! in_array($why->reason, $mayLeaveOut, true))) {
                $named = TowerScope::named($scope->everyone[$id]);
                [$en, $ar] = TowerWords::pair('money.not_everybody_has_one', ['name' => $named['name']], ['name' => $named['name_ar']]);

                return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, $en, $meta, $ar);
            }
        }

        if (count($amounts) === 1) {
            $only = reset($amounts);

            return $only->withMeta([...$meta, 'currency' => self::bounds($only)[0]->currency]);
        }

        $companies = [];

        foreach (array_keys($amounts) as $id) {
            $companies[$id] = EntityBooks::verifiedCompanies($scope->everyone[$id]);
        }

        return EntityBooks::whyKeptApart(array_merge(...array_values($companies)), EntityBooks::EACH_IS_LISTED)?->withMeta($meta)
            ?? $this->added($scope, $amounts, $companies, $is, $on, $basis, $meta);
    }

    /**
     * @param  non-empty-array<int, Metric>  $amounts
     * @param  array<int, list<int>>  $companies
     * @param  array{0: string, 1: string}|null  $basis
     * @param  array<string, mixed>  $meta
     */
    private function added(TowerScope $scope, array $amounts, array $companies, string $is, string $on, ?array $basis, array $meta): Metric
    {
        $currencies = array_values(array_unique(array_map(
            static fn (Metric $one): string => self::bounds($one)[0]->currency,
            $amounts,
        )));
        // The one they share, or the one this reader works in.
        $currency = count($currencies) === 1 ? $currencies[0] : ($scope->reader?->effectiveReportingCurrency()
            ?? (string) config('premier.default_reporting_currency', 'KWD'));

        $day = CarbonImmutable::parse($on);
        $low = new MoneySum($currency, $this->converter);
        $high = new MoneySum($currency, $this->converter);
        $rates = [];

        foreach ($amounts as $id => $one) {
            [$from, $to] = self::bounds($one);
            $ratesOf = EntityBooks::ratesOf($companies[$id], $from->currency);
            $low->addMoney($from, $day, $ratesOf);
            $high->addMoney($to, $day, $ratesOf);

            if ($from->currency !== $currency) {
                $rates[] = [
                    'legal_entity_id' => $id,
                    'from' => $from->currency,
                    'to' => $currency,
                    'steps' => $this->converter->legs($from->currency, $currency, $day, $ratesOf),
                ];
            }
        }

        if (! $low->isComplete() || ! $high->isComplete()) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                $low->failureSummary() ?? $high->failureSummary(),
                [...$meta, 'conversion' => self::conversion('a_rate_is_missing')],
                $low->failureSummaryAr() ?? $high->failureSummaryAr(),
            );
        }

        $meta = [
            ...$meta,
            'currency' => $currency,
            'contributions' => $low->contributions(),
            'conversion' => $rates === [] ? $meta['conversion'] : [
                ...self::conversion('converted', ['on' => $on]),
                'to' => $currency,
                'on' => $on,
                'oldest_rate_age_days' => $low->oldestRateAgeDays(),
                'rates' => $rates,
            ],
        ];

        if (in_array($is, [AmountState::RECORDED, AmountState::IMPOSED], true)) {
            return Metric::ok($low->total(), $meta);
        }

        [$en, $ar] = $basis ?? TowerWords::pair('money.estimate');

        return $low->total()->amount->isEqualTo($high->total()->amount)
            ? Metric::estimated($low->total(), $en, $meta, $ar)
            : Metric::range($low->total(), $high->total(), $en, $meta, $ar);
    }

    /**
     * None of them has an amount. The reason they share, or that they do not share one.
     *
     * @param  array<int, Metric>  $figures
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $shared
     */
    private static function none(array $figures, array $meta, array $shared): Metric
    {
        $first = reset($figures);

        if ($first === false) {
            [$en, $ar] = TowerWords::pair('nobody_in_view');

            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE, $en, $meta, $ar);
        }

        $reasons = array_unique(array_map(static fn (Metric $one): string => (string) $one->reason, $figures));

        if (count($reasons) === 1 && isset($shared[(string) $first->reason])) {
            [$en, $ar] = TowerWords::pair($shared[(string) $first->reason]);

            return Metric::unavailable((string) $first->reason, $en, $meta, $ar);
        }

        $said = array_unique(array_map(static fn (Metric $one): string => $one->reason.'|'.$one->detail, $figures));

        if (count($said) === 1) {
            return Metric::missingAs($first, $meta);
        }

        [$en, $ar] = TowerWords::pair('money.nobody_has_one');

        return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, $en, $meta, $ar);
    }

    /**
     * An amount this reader may not see, in the same words whether there is one or not.
     *
     * @param  Metric|null  $because  a figure that already says which permission is missing
     */
    public static function withheld(string $is, string $on, ?Metric $because = null): Metric
    {
        [$en, $ar] = $because === null ? TowerWords::pair('money.not_permitted') : [(string) $because->detail, (string) $because->detailAr];

        return Metric::unavailable(Unavailable::NOT_PERMITTED, $en, [
            ...$because->meta ?? [],
            ...AmountState::said($is),
            'as_of' => $on,
            'currency' => null,
            'conversion' => self::conversion('withheld'),
            'references' => References::of(array_fill_keys(References::KINDS, null)),
        ], $ar);
    }

    /**
     * @param  array<string, string>  $with
     * @return array{state: string, said: string, said_ar: string}
     */
    public static function conversion(string $state, array $with = []): array
    {
        [$en, $ar] = TowerWords::pair('conversion.'.$state, $with);

        return ['state' => $state, 'said' => $en, 'said_ar' => $ar];
    }

    public static function hasAmount(Metric $figure): bool
    {
        return $figure->isRange() || $figure->money() !== null;
    }

    /** @return array{0: Money, 1: Money} */
    public static function bounds(Metric $figure): array
    {
        /** @var Money $low */
        $low = $figure->isRange() ? $figure->low : $figure->money();
        /** @var Money $high */
        $high = $figure->isRange() ? $figure->high : $figure->money();

        return [$low, $high];
    }
}
