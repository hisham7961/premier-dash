<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What the approved rules of one place would charge on a profit.
 *
 * The what-if engine works out a profit and asks this what the law takes from it. The engine knows
 * no rule and this knows no lever; what passes between them is one figure and its answer.
 *
 * ## The whole profit has to be spoken for
 *
 * A rule may charge a band of the profit. If the bands in force leave part of it uncovered, there is
 * no total: a missing band is a rate nobody has written down, and adding up the rest would read as
 * though the missing part were free.
 *
 * ## The books are not a tax return
 *
 * The profit is the one in the ledger. A return adjusts it, and those adjustments are not here, so
 * every figure says what it was worked out on.
 */
final class ProfitTax
{
    /** The subject a profit tax is written under. */
    private const TOPIC = 'corporate_tax';

    /**
     * @param  CarbonImmutable  $from  the first day the profit covers
     * @param  CarbonImmutable  $to  the last
     * @return array{tax: Metric, trace: list<array<string, mixed>>}
     */
    public function on(ScenarioRun $run, int $place, Metric $profit, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $money = $profit->money();

        if (! $profit->isAvailable() || $money === null) {
            // The profit's own reason. A tax on a figure that is withheld is withheld with it.
            return ['tax' => $profit, 'trace' => []];
        }

        $bands = [];
        $undecided = [];

        $rates = $run->read(
            $place, [RuleOutcome::RATE], $this->profitOf($money), $run->entity,
            about: static fn (LegalRuleVersion $version): bool => RuleReading::topicOf($version) === self::TOPIC,
        );

        foreach ($rates as $reading) {
            if (($reading->outcome()['unit'] ?? null) !== 'percent') {
                continue;
            }

            if ($reading->verdict->isUnknown()) {
                $undecided[] = $reading;
            } elseif ($reading->verdict->isYes()) {
                $bands[] = [$reading, ChargeBasis::band($reading->outcome()['basis'] ?? null)];
            }
        }

        $bands = self::inOrder($bands);
        $why = $this->cannotCharge($run, $bands, $undecided, $money, $from, $to);

        if ($why !== null) {
            return ['tax' => $why, 'trace' => []];
        }

        $charged = $money->amount->isPositive() ? $money->amount : BigDecimal::zero();
        $sum = BigDecimal::zero();
        $trace = [];

        foreach ($bands as [$reading, $band]) {
            $rate = BigDecimal::of((string) $reading->outcome()['rate']);
            $top = $band['to'] === null || $charged->isLessThan($band['to']) ? $charged : $band['to'];
            $part = $top->isGreaterThan($band['from']) ? $top->minus($band['from']) : BigDecimal::zero();
            $sum = $sum->plus($part->multipliedBy($rate));

            $trace[] = [
                ...ScenarioEntries::cite($reading),
                'component' => 'profit_tax',
                'label' => (string) $reading->rule->title,
                'label_ar' => (string) $reading->rule->title_ar,
                'base' => $run->disclosure->text((string) $part),
                'base_currency' => $money->currency,
                'band_from' => (string) $band['from'],
                'band_to' => $band['to'] === null ? null : (string) $band['to'],
                'rate_percent' => (string) $rate,
                'amount' => $run->disclosure->text((string) $part->multipliedBy($rate)->dividedBy(100, 6, RoundingMode::HalfUp)),
                'base_is_an_assumption' => true,
                'base_is_the_profit_in_the_books' => true,
                'rate_is_from_an_approved_rule' => true,
            ];
        }

        return [
            'tax' => $run->disclosure->modelled(SimulatedBasis::estimated(
                // One division, at the end. Rounding each band would lose a fraction per band.
                Money::of($sum->dividedBy(100, 6, RoundingMode::HalfUp), $money->currency),
                [
                    'from' => $from->toDateString(),
                    'to' => $to->toDateString(),
                    'rule_version_ids' => array_map(static fn (array $b): int => (int) $b[0]->version->id, $bands),
                    'undecided_rule_version_ids' => array_map(static fn (RuleReading $r): int => (int) $r->version->id, $undecided),
                    'charged_on' => 'the_profit_in_the_books',
                ],
            )),
            'trace' => $trace,
        ];
    }

    /**
     * Why no figure can be given, or null.
     *
     * @param  list<array{0: RuleReading, 1: array{from: BigDecimal, to: BigDecimal|null, currency: string|null}|null}>  $bands
     * @param  list<RuleReading>  $undecided
     */
    private function cannotCharge(
        ScenarioRun $run,
        array $bands,
        array $undecided,
        Money $profit,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): ?Metric {
        if ($bands === []) {
            return $undecided === []
                ? SimulatedBasis::noCoverage(
                    'No approved rule states a rate of tax on profits here. The tax is unknown, which is not nought.',
                    'لا توجد هنا قاعدة معتمدة تنصّ على نسبة ضريبة على الأرباح. والضريبة غير معروفة، وهذا ليس صفراً.',
                )
                : SimulatedBasis::unavailable(
                    Unavailable::RATE_NOT_SETTLED,
                    'Which rate of tax on profits applies depends on questions this scenario has not answered yet.',
                    'أيُّ نسبة من ضريبة الأرباح تنطبق يتوقّف على أسئلة لم يُجب عنها هذا السيناريو بعد.',
                );
        }

        foreach ($bands as [$reading, $band]) {
            if ($band === null) {
                [$named, $namedAr] = RuleName::of($reading->rule);

                return SimulatedBasis::unavailable(
                    Unavailable::RATE_NOT_SETTLED,
                    'The rule '.$named.' states a rate and does not say what part of the profit it is charged on.',
                    'تنصّ القاعدة '.$namedAr.' على نسبة ولا تذكر أيّ جزء من الربح تُحتسب عليه.',
                );
            }

            if ($band['currency'] !== null && $band['currency'] !== $profit->currency) {
                return SimulatedBasis::unavailable(
                    Unavailable::UNITS_DO_NOT_CONVERT,
                    'The bands of this tax are stated in '.$band['currency'].' and the profit is in '.$profit->currency.'. They are not compared on an unstated rate.',
                    'شرائح هذه الضريبة منصوصة بعملة '.$band['currency'].' والربح بعملة '.$profit->currency.'. ولا تُجرى المقارنة بسعر صرف غير مذكور.',
                );
            }

            if ($band['currency'] !== null && ! self::isAWholeYear($from, $to)) {
                return SimulatedBasis::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'The bands of this tax are for a year and these figures cover '.PeriodName::between($from->toDateString(), $to->toDateString(), 'en', within: true).'. Choose a whole year.',
                    'شرائح هذه الضريبة لسنة كاملة وهذه الأرقام تغطي '.PeriodName::between($from->toDateString(), $to->toDateString(), 'ar').'. اختر سنة كاملة.',
                );
            }
        }

        return $this->bandsDoNotAddUp($bands, $profit);
    }

    /**
     * Whether the bands leave part of this profit out, or claim part of it twice.
     *
     * @param  list<array{0: RuleReading, 1: array{from: BigDecimal, to: BigDecimal|null, currency: string|null}}>  $bands
     */
    private function bandsDoNotAddUp(array $bands, Money $profit): ?Metric
    {
        $reached = BigDecimal::zero();

        foreach ($bands as [, $band]) {
            if ($reached === null || $band['from']->isLessThan($reached)) {
                return SimulatedBasis::unavailable(
                    Unavailable::RATE_NOT_SETTLED,
                    'Two approved rules state different rates for the same part of this profit, so none is applied.',
                    'تنصّ قاعدتان معتمدتان على نسبتين مختلفتين للجزء نفسه من هذا الربح، فلا تُطبَّق أيٌّ منهما.',
                );
            }

            if ($band['from']->isGreaterThan($reached) && $profit->amount->isGreaterThan($reached)) {
                return self::unspokenFor($reached, $band['from'], $profit->currency);
            }

            $reached = $band['to'];
        }

        return $reached !== null && $profit->amount->isGreaterThan($reached)
            ? self::unspokenFor($reached, null, $profit->currency)
            : null;
    }

    private static function unspokenFor(BigDecimal $from, ?BigDecimal $to, string $currency): Metric
    {
        return SimulatedBasis::unavailable(
            Unavailable::NO_RATE_RULE_IN_FORCE,
            'No approved rule states the rate on the part of the profit '
                .($to === null ? 'above '.$from : 'between '.$from.' and '.$to).' '.$currency.', so no total is given.',
            'لا توجد قاعدة معتمدة تنصّ على النسبة للجزء من الربح '
                .($to === null ? 'فوق '.$from : 'بين '.$from.' و'.$to).' '.$currency.'، فلا يُعطى إجمالي.',
        );
    }

    /**
     * From the first unit of profit upwards, with one rate written in two packs read once.
     *
     * @param  list<array{0: RuleReading, 1: array{from: BigDecimal, to: BigDecimal|null, currency: string|null}|null}>  $bands
     * @return list<array{0: RuleReading, 1: array{from: BigDecimal, to: BigDecimal|null, currency: string|null}|null}>
     */
    private static function inOrder(array $bands): array
    {
        $seen = [];

        foreach ($bands as $pair) {
            [$reading, $band] = $pair;
            $key = $band === null ? 'unread:'.$reading->version->id : implode('|', [
                $band['from']->strippedOfTrailingZeros(),
                $band['to']?->strippedOfTrailingZeros() ?? '',
                BigDecimal::of((string) ($reading->outcome()['rate'] ?? '0'))->strippedOfTrailingZeros(),
            ]);

            $seen[$key] ??= $pair;
        }

        $bands = array_values($seen);

        usort($bands, static fn (array $a, array $b): int => ($a[1]['from'] ?? BigDecimal::zero())
            ->compareTo($b[1]['from'] ?? BigDecimal::zero()));

        return $bands;
    }

    private function profitOf(Money $profit): Supposition
    {
        return new Supposition(named: [
            SuppositionName::TAXABLE_PROFIT => Supposition::money($profit->toDecimalString(), $profit->currency),
        ]);
    }

    private static function isAWholeYear(CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return $from->startOfDay()->addYearNoOverflow()->subDay()->isSameDay($to);
    }
}
