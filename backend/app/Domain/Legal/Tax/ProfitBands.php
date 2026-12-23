<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The approved rates of a tax on profit, each on the part of the profit it is charged on.
 *
 * One reader for what the books earned and for what a scenario supposes, so that one profit under
 * one law is charged one tax wherever it is asked.
 *
 * ## The whole profit has to be spoken for
 *
 * A rule may charge a band of the profit. Where the bands in force leave part of it out there is no
 * total: a missing band is a rate nobody has written down, and adding up the rest would read as
 * though that part were free. Where two of them claim one part it is not settled which is charged.
 *
 * @phpstan-type Rate array{rate: string, rule_key: string, rule_version_id: int, pack_version: string, title: string, title_ar: string, terms: RateTerms, ...}
 */
final readonly class ProfitBands
{
    /** @param  non-empty-list<Rate>  $rates  from the first unit of profit upwards */
    private function __construct(public array $rates) {}

    /**
     * @param  non-empty-list<Rate>  $rates  every approved percentage on the profit that covers the business
     */
    public static function of(array $rates): self|Metric
    {
        foreach ($rates as $rate) {
            $named = RuleName::of($rate);

            if (! $rate['terms']->isOnTheUsualBase(TaxType::CORPORATE_INCOME)) {
                return Metric::missing(Unavailable::BASE_NOT_MIRRORED, ...[...$rate['terms']->whyNotApplied($named), ['rule_version_id' => $rate['rule_version_id']]]);
            }

            if ($rate['terms']->band === null) {
                return Metric::missing(
                    Unavailable::RATE_NOT_SETTLED,
                    'The rule '.$named[0].' states a rate and does not say what part of the profit it is charged on.',
                    'تنصّ القاعدة '.$named[1].' على نسبة ولا تذكر أيّ جزء من الربح تُحتسب عليه.',
                    ['rule_version_id' => $rate['rule_version_id']],
                );
            }
        }

        return new self(self::inOrder($rates));
    }

    /**
     * Why no tax can be stated on this profit, or null.
     *
     * A profit of nothing is charged nothing by whichever of them, so only the currency is asked of it.
     */
    public function whyNot(Money $profit, string $from, string $to): ?Metric
    {
        $yearly = false;

        foreach ($this->rates as ['terms' => $terms]) {
            $yearly = $yearly || ! $terms->band->isTheWhole();

            if ($terms->band->currency !== null && $terms->band->currency !== $profit->currency) {
                return Metric::missing(
                    Unavailable::UNITS_DO_NOT_CONVERT,
                    'The bands of this tax are stated in '.$terms->band->currency.' and the profit is in '.$profit->currency.'. They are not compared on an unstated rate.',
                    'شرائح هذه الضريبة منصوصة بعملة '.$terms->band->currency.' والربح بعملة '.$profit->currency.'. ولا تُجرى المقارنة بسعر صرف غير مذكور.',
                );
            }
        }

        return match (true) {
            ! $profit->isPositive() => null,
            $yearly && ! self::isAWholeYear($from, $to) => Metric::missing(
                Unavailable::DATA_NOT_AVAILABLE,
                'The bands of this tax are for a year and these figures cover '.PeriodName::between($from, $to, 'en', within: true).'. Choose a whole year.',
                'شرائح هذه الضريبة لسنة كاملة وهذه الأرقام تغطي '.PeriodName::between($from, $to, 'ar').'. اختر سنة كاملة.',
            ),
            default => $this->whatTheyLeaveOpen($profit),
        };
    }

    /**
     * How much of a profit each of them is charged on, and what they come to in hundredths.
     *
     * The division is left to the caller and is made once, at the end. Rounding each part would lose
     * a fraction of every one of them.
     *
     * @param  list<array{0: ProfitBand, 1: string}>  $bands  each with its rate
     * @return array{0: list<BigDecimal>, 1: BigDecimal}
     */
    public static function charging(array $bands, BigDecimal $profit): array
    {
        $parts = [];
        $sum = BigDecimal::zero();

        foreach ($bands as [$band, $rate]) {
            $parts[] = $part = $band->of($profit);
            $sum = $sum->plus($part->multipliedBy($rate));
        }

        return [$parts, $sum];
    }

    /** @return list<array{0: ProfitBand, 1: string}> */
    public function withRates(): array
    {
        return array_map(static fn (array $rate): array => [$rate['terms']->band, $rate['rate']], $this->rates);
    }

    /** Whether they leave part of this profit out, or claim part of it twice. */
    private function whatTheyLeaveOpen(Money $profit): ?Metric
    {
        $reached = BigDecimal::zero();
        $before = null;

        foreach ($this->rates as $rate) {
            $band = $rate['terms']->band;

            if ($reached === null || $band->from->isLessThan($reached)) {
                [$both, $bothAr] = RuleName::withRates(array_map(static fn (array $one): array => [$one], array_filter([$before, $rate])));

                return Metric::missing(
                    Unavailable::RATE_NOT_SETTLED,
                    'Two approved rules state different rates for the same part of this profit, so none is applied: '.$both.'.',
                    'تنصّ قاعدتان معتمدتان على نسبتين مختلفتين للجزء نفسه من هذا الربح، فلا تُطبَّق أيٌّ منهما: '.$bothAr.'.',
                    ['rule_version_ids' => array_values(array_filter([$before['rule_version_id'] ?? null, $rate['rule_version_id']]))],
                );
            }

            if ($band->from->isGreaterThan($reached) && $profit->amount->isGreaterThan($reached)) {
                return self::unspokenFor($reached, $band->from, $profit->currency);
            }

            [$reached, $before] = [$band->to, $rate];
        }

        return $reached !== null && $profit->amount->isGreaterThan($reached)
            ? self::unspokenFor($reached, null, $profit->currency)
            : null;
    }

    private static function unspokenFor(BigDecimal $from, ?BigDecimal $to, string $currency): Metric
    {
        [$part, $partAr] = ProfitBand::kept(['from' => (string) $from, 'to' => $to === null ? null : (string) $to, 'currency' => $currency])->inWords();

        return Metric::missing(
            Unavailable::NO_RATE_RULE_IN_FORCE,
            'No approved rule states the rate on '.$part.', so no total is given.',
            'لا توجد قاعدة معتمدة تنصّ على نسبة '.$partAr.'، فلا يُعطى إجمالي.',
        );
    }

    /**
     * From the first unit of profit upwards, with one rate written in two packs read once.
     *
     * @param  non-empty-list<Rate>  $rates
     * @return non-empty-list<Rate>
     */
    private static function inOrder(array $rates): array
    {
        $seen = [];

        foreach ($rates as $rate) {
            $band = $rate['terms']->band;

            $seen[implode('|', [
                $band->from->strippedOfTrailingZeros(), $band->to?->strippedOfTrailingZeros() ?? '', $band->currency ?? '',
                BigDecimal::of($rate['rate'])->strippedOfTrailingZeros(),
            ])] ??= $rate;
        }

        $rates = array_values($seen);

        usort($rates, static fn (array $one, array $other): int => $one['terms']->band->from->compareTo($other['terms']->band->from));

        return $rates;
    }

    private static function isAWholeYear(string $from, string $to): bool
    {
        return CarbonImmutable::parse($from)->startOfDay()->addYearNoOverflow()->subDay()->toDateString() === CarbonImmutable::parse($to)->toDateString();
    }
}
