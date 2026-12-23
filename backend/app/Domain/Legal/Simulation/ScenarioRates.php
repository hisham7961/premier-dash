<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\ShareOf;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;

/**
 * Which approved rate a supposed situation falls under, and what it comes to.
 *
 * Decided the way `RateDecision` decides a measured sale, in the same four words: when every rule
 * that answers yes states one rate, that is the rate, and a rule that could not be settled is named
 * beside it. Two that disagree decide nothing, because choosing between two approved rates is a
 * finding about the facts and not about the arithmetic.
 */
final class ScenarioRates
{
    /** No approved rule of this tax exists here at all, which is not the same as none applying. */
    public const NOBODY_WROTE_ONE = 'no_rate_rule';

    /**
     * The rate rules of these taxes put to a situation. No other rate is read, so a duty on goods
     * asks nothing of somebody who is thinking of hiring.
     *
     * @param  list<string>  $taxes
     * @param  (Closure(LegalRuleVersion): bool)|null  $about  which of them, where it is not every one
     * @return list<RuleReading>
     */
    public static function read(
        ScenarioRun $run,
        int $place,
        array $taxes,
        Supposition $supposition,
        ?LegalEntity $entity = null,
        bool $asks = true,
        ?Closure $about = null,
    ): array {
        return $run->read($place, [RuleOutcome::RATE], $supposition, $entity, $asks, static fn (LegalRuleVersion $version): bool => in_array(
            TaxType::of(is_array($version->outcome) ? $version->outcome : [], (string) $version->rule?->key),
            $taxes,
            true,
        ) && ($about === null || $about($version)));
    }

    /**
     * The percentage rates of these taxes among these readings.
     *
     * @param  list<RuleReading>  $readings
     * @return list<RuleReading>
     */
    public static function ofTax(array $readings, string ...$taxes): array
    {
        return array_values(array_filter(
            $readings,
            static fn (RuleReading $r): bool => $r->kind() === RuleOutcome::RATE
                && in_array(TaxType::of($r->outcome(), $r->key()), $taxes, true),
        ));
    }

    /**
     * @param  list<RuleReading>  $readings  rate rules of one tax, already put to the situation
     * @return array{status: string, rate: string|null, reading: RuleReading|null, applying: list<RuleReading>, undecided: list<RuleReading>}
     */
    public static function decide(array $readings): array
    {
        $rates = array_values(array_filter(
            $readings,
            static fn (RuleReading $r): bool => ($r->outcome()['unit'] ?? null) === 'percent' && isset($r->outcome()['rate']),
        ));

        $applying = array_values(array_filter($rates, static fn (RuleReading $r): bool => $r->verdict->isYes()));
        $undecided = array_values(array_filter($rates, static fn (RuleReading $r): bool => $r->verdict->isUnknown()));

        $answer = ['status' => self::NOBODY_WROTE_ONE, 'rate' => null, 'reading' => null, 'applying' => $applying, 'undecided' => $undecided];

        if ($rates === []) {
            return $answer;
        }

        if ($applying === []) {
            return [...$answer, 'status' => $undecided === [] ? RateDecision::NO_RULE_APPLIES : RateDecision::NOT_SETTLED];
        }

        $first = BigDecimal::of((string) $applying[0]->outcome()['rate']);

        foreach ($applying as $reading) {
            // Compared as numbers: `5` and `5.00` are one rate written twice.
            if (! BigDecimal::of((string) $reading->outcome()['rate'])->isEqualTo($first)) {
                return [...$answer, 'status' => RateDecision::SEVERAL_RATES_APPLY];
            }
        }

        return [...$answer, 'status' => RateDecision::DECIDED, 'rate' => (string) $applying[0]->outcome()['rate'], 'reading' => $applying[0]];
    }

    /**
     * A percentage of an amount: multiplied first and divided once, and rounded only when it is shown.
     */
    public static function percentOf(string|BigDecimal $amount, string $rate): BigDecimal
    {
        return BigDecimal::of($amount)
            ->multipliedBy(BigDecimal::of($rate))
            ->dividedBy(100, 6, RoundingMode::HalfUp);
    }

    /**
     * One rate rule as a line of the answer.
     *
     * @return array<string, mixed>
     */
    public static function entry(RuleReading $reading, string $kind, ?string $side = null): array
    {
        $outcome = $reading->outcome();
        $becomes = $reading->kind() === RuleOutcome::EXEMPTION ? TaxRelief::called($outcome['treatment'] ?? null) : null;
        $on = $reading->kind() === RuleOutcome::RATE ? ShareOf::said($outcome) : null;

        return [
            ...ScenarioEntries::cite($reading),
            'kind' => $kind,
            'topic' => $reading->topic(),
            'category' => ScenarioEntries::TAX,
            'side' => $side,
            'applies' => $reading->answer(),
            'rate_percent' => ($outcome['unit'] ?? null) === 'percent' && isset($outcome['rate']) ? (string) $outcome['rate'] : null,
            'charged_on' => $outcome['basis'] ?? $outcome['taxable_base'] ?? null,
            'charged_on_label' => $on['en'] ?? null,
            'charged_on_label_ar' => $on['ar'] ?? null,
            ...self::fixed($outcome),
            'relief' => $reading->kind() === RuleOutcome::EXEMPTION ? (TaxRelief::takesAllOfIt($outcome) ? 'full' : 'part') : null,
            'relief_label' => $becomes['en'] ?? null,
            'relief_label_ar' => $becomes['ar'] ?? null,
            'tax_type' => TaxType::of($outcome, $reading->key()),
            ...ScenarioEntries::why($reading),
        ];
    }

    /**
     * A charge stated as an amount of money, and what it is owed for: a rate that is not a share.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{amount: string|null, amount_currency: string|null, per: string|null}
     */
    private static function fixed(array $outcome): array
    {
        $unit = (string) ($outcome['unit'] ?? '');
        $isMoney = str_starts_with($unit, 'currency:') && isset($outcome['rate']);

        return [
            'amount' => $isMoney ? (string) $outcome['rate'] : null,
            'amount_currency' => $isMoney ? substr($unit, strlen('currency:')) : null,
            'per' => $outcome['applies_per'] ?? null,
        ];
    }

    /**
     * Why there is no rate, in both languages.
     *
     * @return array{0: string, 1: string}
     */
    public static function whyNone(string $status, string $taxEn, string $taxAr, int $applying = 0): array
    {
        return match ($status) {
            self::NOBODY_WROTE_ONE => [
                'No approved rule states a rate of '.$taxEn.' here. It is unknown, which is not nought.',
                'لا توجد هنا قاعدة معتمدة تنصّ على نسبة '.$taxAr.'. وهي غير معروفة، وهذا ليس صفراً.',
            ],
            RateDecision::NO_RULE_APPLIES => [
                'Approved rules state rates of '.$taxEn.' here, and none of them covers what this scenario supposes. That is not a rate of nought.',
                'تنصّ قواعد معتمدة هنا على نسب '.$taxAr.'، ولا يشمل أيٌّ منها ما يفترضه هذا السيناريو. وهذا ليس نسبةً بصفر.',
            ],
            RateDecision::SEVERAL_RATES_APPLY => [
                $applying.' approved rules state different rates of '.$taxEn.' for what this scenario supposes, so none is applied.',
                'تنصّ '.$applying.' قواعد معتمدة على نسب مختلفة من '.$taxAr.' لما يفترضه هذا السيناريو، فلا تُطبَّق أيٌّ منها.',
            ],
            default => [
                'Which rate of '.$taxEn.' applies depends on questions this scenario has not answered yet.',
                'أيُّ نسبة من '.$taxAr.' تنطبق يتوقّف على أسئلة لم يُجب عنها هذا السيناريو بعد.',
            ],
        };
    }
}
