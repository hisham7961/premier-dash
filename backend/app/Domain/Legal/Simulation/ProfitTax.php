<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\ProfitBands;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What the approved rules of one place would charge on a profit.
 *
 * The what-if engine works out a profit and asks this what the law takes from it. The engine knows
 * no rule and this knows no lever; what passes between them is one figure and its answer.
 *
 * The bands of the profit and what each comes to are {@see ProfitBands}'s, which the tax centre
 * charges by as well.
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
        return $this->chargedTo($run, $run->entity, new Supposition, $place, $profit, $from, $to);
    }

    /**
     * The same, of whoever would pay it: the other side of a move, a company under another legal
     * form, or one nobody has formed, for which only what is supposed answers.
     *
     * @return array{tax: Metric, trace: list<array<string, mixed>>}
     */
    public function chargedTo(
        ScenarioRun $run,
        ?LegalEntity $payer,
        Supposition $shape,
        int $place,
        Metric $profit,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): array {
        $money = $profit->money();

        if (! $profit->isAvailable() || $money === null) {
            // The profit's own reason. A tax on a figure that is withheld is withheld with it.
            return ['tax' => $profit, 'trace' => []];
        }

        $rates = [];
        $undecided = [];

        $found = $run->read(
            $place, [RuleOutcome::RATE], $shape->with($this->profitOf($money)), $payer, about: self::isARateOnProfit(...),
        );

        foreach ($found as $reading) {
            if ($reading->verdict->isUnknown()) {
                $undecided[] = $reading;
            } elseif ($reading->verdict->isYes()) {
                $rates[] = self::rateOf($reading);
            }
        }

        $bands = $rates === [] ? self::noRate($undecided) : ProfitBands::of($rates);
        $why = $bands instanceof Metric ? $bands : $bands->whyNot($money, $from->toDateString(), $to->toDateString());

        if ($why !== null) {
            return ['tax' => $why, 'trace' => []];
        }

        [$parts, $sum] = ProfitBands::charging($bands->withRates(), $money->amount);
        $trace = [];

        foreach ($bands->rates as $at => $rate) {
            [$reading, $band] = [$rate['reading'], $rate['terms']->band];

            $trace[] = [
                ...ScenarioEntries::cite($reading),
                'component' => 'profit_tax',
                'label' => (string) $reading->rule->title,
                'label_ar' => (string) $reading->rule->title_ar,
                'base' => $run->disclosure->text((string) $parts[$at]),
                'base_currency' => $money->currency,
                'band_from' => (string) $band->from,
                'band_to' => $band->to === null ? null : (string) $band->to,
                'rate_percent' => $rate['rate'],
                'amount' => $run->disclosure->text((string) $parts[$at]->multipliedBy($rate['rate'])->dividedBy(100, 6, RoundingMode::HalfUp)),
                'base_is_an_assumption' => true,
                'base_is_the_profit_in_the_books' => true,
                'rate_is_from_an_approved_rule' => true,
            ];
        }

        return [
            'tax' => $run->disclosure->tax(SimulatedBasis::estimated(
                // One division, at the end. Rounding each band would lose a fraction per band.
                Money::of($sum->dividedBy(100, 6, RoundingMode::HalfUp), $money->currency),
                [
                    'from' => $from->toDateString(),
                    'to' => $to->toDateString(),
                    'rule_version_ids' => array_column($bands->rates, 'rule_version_id'),
                    'undecided_rule_version_ids' => array_map(static fn (RuleReading $r): int => (int) $r->version->id, $undecided),
                    'charged_on' => 'the_profit_in_the_books',
                ],
            )),
            'trace' => $trace,
        ];
    }

    /**
     * Whether a rule states what a profit is charged at.
     *
     * A pack about this tax also states how much of a cost is put back onto the profit, and may state
     * a rate of another tax. Neither is a rate on the profit.
     */
    private static function isARateOnProfit(LegalRuleVersion $version): bool
    {
        $outcome = (array) $version->outcome;

        return RuleReading::topicOf($version) === self::TOPIC
            && ($outcome['unit'] ?? null) === 'percent'
            && isset($outcome['rate'])
            && RateBasis::of($outcome) === null
            && in_array($outcome['tax'] ?? TaxType::CORPORATE_INCOME, [TaxType::CORPORATE_INCOME, ''], true);
    }

    /** @return array<string, mixed> as {@see ProfitBands} reads one, with the reading it came from */
    private static function rateOf(RuleReading $reading): array
    {
        return [
            'rate' => (string) $reading->outcome()['rate'],
            'rule_key' => $reading->key(),
            'rule_version_id' => (int) $reading->version->id,
            'pack_version' => (string) $reading->version->packVersion?->version_label,
            'title' => (string) $reading->rule->title,
            'title_ar' => (string) $reading->rule->title_ar,
            'terms' => RateTerms::of($reading->outcome(), TaxType::CORPORATE_INCOME),
            'reading' => $reading,
        ];
    }

    /** @param  list<RuleReading>  $undecided */
    private static function noRate(array $undecided): Metric
    {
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

    private function profitOf(Money $profit): Supposition
    {
        return new Supposition(named: [
            SuppositionName::TAXABLE_PROFIT => Supposition::money($profit->toDecimalString(), $profit->currency),
        ]);
    }
}
