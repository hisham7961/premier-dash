<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\Risk\PenaltySchedule;
use App\Domain\Legal\Simulation\ChargeBasis;
use App\Domain\Legal\Tax\ProfitBand;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\TaxType;

/**
 * What a percentage in a rule is a share of: a list with words, for whoever writes the rule, whoever
 * reads it and a model that drafts one.
 *
 * A rate says it in one of two fields. `taxable_base` is what its tax is charged on, and `basis` is
 * something else, such as the tax suppliers charged. Somebody who writes a rule is asked once, and
 * each answer says which field it is kept in.
 *
 * A percentage in other words is read as one on what the tax is charged on, and half of the tax on
 * purchases becomes a second rate on sales. So they are refused when a percentage is written. A rule
 * on file that has them stays as it was approved, and is named where the law of its place is shown.
 *
 * A penalty is worked out from the words on its own list and from no others: with any other the amount
 * is asked for. So a law may name something that is not on it.
 */
final class ShareOf
{
    /** The question on the form, which is not a field of a rule. */
    public const FIELD = 'share_of';

    private const PART_OF_THE_PROFIT = 'part_of_the_profit';

    /** In the words of the text, for an amount of money and for a penalty. */
    private const OTHER = 'other';

    /** What a rate that gives the answer is stated in. */
    public const PERCENT = 'percent';

    public const MONEY = 'money';

    /**
     * What a rate may be taken on beside what its tax is charged on, and the taxes each goes with.
     *
     * @var array<string, list<string>>
     */
    private const OF_A_RATE = [
        RateBasis::INPUT_TAX => TaxType::ON_SALES,
        RateBasis::ADDED_BACK => [TaxType::CORPORATE_INCOME],
        RateBasis::LEFT_OUT => [TaxType::CORPORATE_INCOME],
        // Kept here and not in `taxable_base`: the tax on sales is charged on it too, at a border.
        ChargeBasis::CUSTOMS_VALUE => [TaxType::CUSTOMS, ...TaxType::ON_SALES],
        ChargeBasis::CUSTOMS_VALUE_AND_DUTY => [TaxType::CUSTOMS, ...TaxType::ON_SALES],
        ChargeBasis::EMPLOYER_ON_SALARY => [TaxType::PAYROLL],
        ChargeBasis::EMPLOYEE_ON_SALARY => [TaxType::PAYROLL],
        ChargeBasis::EMPLOYER_PER_PERSON => [TaxType::PAYROLL],
        ChargeBasis::EMPLOYEE_PER_PERSON => [TaxType::PAYROLL],
    ];

    /** An amount for each of them, and not a share of anything. */
    private const FOR_EACH = [ChargeBasis::EMPLOYER_PER_PERSON, ChargeBasis::EMPLOYEE_PER_PERSON];

    /** In the order a reader looks for them. */
    private const IN_ORDER = [
        RateTerms::SALE_PRICE, RateTerms::SALE_MARGIN, RateBasis::INPUT_TAX, RateTerms::AMOUNT_PAID,
        RateTerms::TAXABLE_PROFIT, self::PART_OF_THE_PROFIT, RateTerms::TURNOVER, RateTerms::NET_ASSETS, RateBasis::ADDED_BACK, RateBasis::LEFT_OUT,
        ChargeBasis::CUSTOMS_VALUE, ChargeBasis::CUSTOMS_VALUE_AND_DUTY, RateTerms::WAGES,
        ChargeBasis::EMPLOYER_ON_SALARY, ChargeBasis::EMPLOYEE_ON_SALARY, ChargeBasis::EMPLOYER_PER_PERSON, ChargeBasis::EMPLOYEE_PER_PERSON,
        self::OTHER,
    ];

    /**
     * The answers for one kind of rule.
     *
     * `sets` is what the answer writes in the rule, and `was` how else a rule on file may say the same.
     * A name in braces is something the form asks for beside it. `taxes` and `in` say which rates it is
     * an answer for, and are null where it is one for all of them.
     *
     * @return list<array{code: string, en: string, ar: string, taxes: ?list<string>, in: ?string, sets: array<string, string>, was: ?array<string, string>}>
     */
    public static function offered(string $kind): array
    {
        $one = static fn (string $code, array $said, array $sets, ?array $taxes = null, ?string $in = null, ?array $was = null): array => [
            'code' => $code, 'en' => ucfirst($said[0]), 'ar' => $said[1], 'taxes' => $taxes, 'in' => $in, 'sets' => $sets, 'was' => $was,
        ];
        $said = static fn (string $key): array => array_values(RuleWords::say('share.'.$key));

        if ($kind === RuleOutcome::PENALTY) {
            return [
                ...array_map(
                    static fn (string $base): array => $one($base, self::nameOf($base, RuleOutcome::PENALTY) ?? [$base, $base], ['basis' => $base]),
                    array_keys(PenaltySchedule::BASES),
                ),
                $one(self::OTHER, $said(self::OTHER), ['basis' => '{words}']),
            ];
        }

        $found = [
            self::PART_OF_THE_PROFIT => $one(
                self::PART_OF_THE_PROFIT, $said(self::PART_OF_THE_PROFIT), ['basis' => RateTerms::TAXABLE_PROFIT.':{from}-{to}:{currency}'],
                [TaxType::CORPORATE_INCOME], self::PERCENT,
            ),
            // Nothing is worked out from it, so it is no answer for a percentage.
            self::OTHER => $one(self::OTHER, $said(self::OTHER), ['basis' => '{words}'], in: self::MONEY),
        ];

        foreach (RateTerms::BASES as $base => $taxes) {
            $found[$base] = $one(
                $base, RateTerms::nameOf($base), ['taxable_base' => $base], $taxes, self::PERCENT,
                $base === RateTerms::TAXABLE_PROFIT ? ['basis' => $base] : null,
            );
        }

        foreach (self::OF_A_RATE as $basis => $taxes) {
            $found[$basis] = $one(
                $basis, self::nameOf($basis) ?? [$basis, $basis], ['basis' => $basis], $taxes, in_array($basis, self::FOR_EACH, true) ? self::MONEY : self::PERCENT,
                $basis === ChargeBasis::CUSTOMS_VALUE ? ['taxable_base' => RateTerms::CUSTOMS_VALUE] : null,
            );
        }

        return array_map(static fn (string $code): array => $found[$code], self::IN_ORDER);
    }

    /**
     * What stands in the `basis` of a rate or of a penalty, in words that fit inside a sentence. Null
     * where it is on neither list.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function nameOf(mixed $basis, string $kind = RuleOutcome::RATE): ?array
    {
        if (! is_string($basis)) {
            return null;
        }

        if ($kind === RuleOutcome::PENALTY) {
            return isset(PenaltySchedule::BASES[$basis]) ? array_values(PenaltySchedule::BASES[$basis]) : null;
        }

        return match (true) {
            $basis === RateTerms::TAXABLE_PROFIT, in_array($basis, RateBasis::NOT_THE_TAX_BASE, true) => RateTerms::nameOf($basis),
            isset(self::OF_A_RATE[$basis]) => array_values(ChargeBasis::labels()[$basis]),
            ProfitBand::isNamedIn($basis) => ProfitBand::read($basis)?->inWords(),
            default => null,
        };
    }

    /**
     * What a rate says it is taken on, or its own words where nobody here has others for them. Null
     * where it does not say.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{en: string, ar: string}|null
     */
    public static function said(array $outcome): ?array
    {
        $basis = $outcome['basis'] ?? null;
        $base = $outcome['taxable_base'] ?? null;
        $name = self::nameOf($basis) ?? (isset(RateTerms::BASES[$base]) ? RateTerms::nameOf((string) $base) : null);

        if ($name !== null) {
            return ['en' => $name[0], 'ar' => $name[1]];
        }

        return is_string($basis) && trim($basis) !== '' ? ['en' => str_replace('_', ' ', $basis), 'ar' => str_replace('_', ' ', $basis)] : null;
    }

    /**
     * What a rule says its percentage is a share of, where nobody here can read it.
     *
     * @param  array<string, mixed>  $outcome
     */
    public static function unread(string $kind, array $outcome): ?string
    {
        $basis = $outcome['basis'] ?? null;

        return $kind === RuleOutcome::RATE && ($outcome['unit'] ?? null) === self::PERCENT
            && is_string($basis) && trim($basis) !== '' && self::nameOf($basis) === null ? $basis : null;
    }
}
