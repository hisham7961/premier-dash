<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Tax\ProfitBand;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What a rule version has to answer before it may be put in force.
 *
 * A case is evidence somebody made up, with the answer the text gives for it: whether the rule
 * applies, and, where it does, the last day it counts to, the tax it comes to or any part of what it
 * states. Cases are declared by whoever writes the rule and read from the source beside it, so a
 * rule that was typed wrongly is caught by a person's reading of the law and not by its own.
 *
 * The evidence is invented and says so by standing here. It names nobody, and nothing of an entity's
 * is ever read to try a rule out.
 */
final class RuleCases
{
    /** More than this and nobody reads them. */
    public const MOST = 40;

    private const FROM = 'from';

    private const DATE = 'date';

    private const OF = 'of';

    private const COMES_TO = 'comes_to';

    public function __construct(private DeadlineResolver $deadlines) {}

    /**
     * What is wrong with these cases for a rule that asks this and answers that, or an empty list.
     *
     * @param  array<string, mixed>  $inputs
     * @param  array<string, mixed>  $outcome
     * @return list<string>
     */
    public static function problemsWith(mixed $cases, string $kind, mixed $expression, array $inputs, array $outcome): array
    {
        if (! is_array($cases) || ! array_is_list($cases)) {
            return ['a_case_is_not_readable:cases'];
        }

        if (count($cases) > self::MOST) {
            return ['too_many_cases:'.self::MOST];
        }

        $problems = [];
        $names = [];

        foreach ($cases as $at => $case) {
            $number = $at + 1;

            if (! is_array($case) || array_diff(array_keys($case), ['name', 'name_ar', 'evidence', 'expects', 'gives']) !== []) {
                $problems[] = 'a_case_is_not_readable:'.$number;

                continue;
            }

            $name = $case['name'] ?? null;

            if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 160) {
                $problems[] = 'a_case_needs_a_name:'.$number;
            } elseif (in_array($name, $names, true)) {
                $problems[] = 'two_cases_have_one_name:'.$number;
            } else {
                $names[] = $name;
            }

            if (! in_array($case['expects'] ?? null, RuleEvaluator::ANSWERS, true)) {
                $problems[] = 'a_case_says_what_it_expects:'.$number;
            }

            array_push(
                $problems,
                ...self::problemsWithEvidence($case['evidence'] ?? [], $expression, $inputs, $number),
                ...self::problemsWithResult($case, $kind, $outcome, $number),
            );
        }

        return array_values(array_unique($problems));
    }

    /**
     * Put a version to its own cases.
     *
     * @return array{passed: int, failed: int, cases: list<array<string, mixed>>}
     */
    public function run(LegalRuleVersion $version, Jurisdiction $place): array
    {
        $cases = array_map(fn (array $case): array => $this->tryOut($version, $place, $case), array_values($version->cases ?? []));
        $passed = count(array_filter($cases, static fn (array $case): bool => $case['passed']));

        return ['passed' => $passed, 'failed' => count($cases) - $passed, 'cases' => $cases];
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array<string, mixed>
     */
    private function tryOut(LegalRuleVersion $version, Jurisdiction $place, array $case): array
    {
        $expected = (string) ($case['expects'] ?? '');
        $said = static fn (bool $passed, ?string $answered, array $why): array => [
            'name' => (string) ($case['name'] ?? ''),
            'name_ar' => $case['name_ar'] ?? null,
            'expects' => $expected,
            'answered' => $answered,
            'passed' => $passed,
            'why' => $why === [] ? [RuleWords::say('case.passed')] : $why,
        ];

        try {
            $verdict = $version->evaluate((array) ($case['evidence'] ?? []));
        } catch (\InvalidArgumentException) {
            return $said(false, null, [RuleWords::say('case.evidence_not_usable')]);
        }

        // A value the rule could not read is a case that tested nothing, whatever came out.
        if ($verdict->refused !== []) {
            return $said(false, $verdict->answer, [RuleWords::say('case.evidence_not_usable')]);
        }

        if ($verdict->answer !== $expected) {
            return $said(false, $verdict->answer, [RuleWords::saying('case.answered_otherwise', [
                'expected' => RuleWords::say('answer.'.$expected),
                'answered' => RuleWords::say('answer.'.$verdict->answer),
            ])]);
        }

        $why = $this->otherwise($version, $place, (array) ($case['gives'] ?? []));

        return $said($why === [], $verdict->answer, $why);
    }

    /**
     * Each part of the result that did not come out as the case says.
     *
     * @param  array<string, mixed>  $gives
     * @return list<array{en: string, ar: string}>
     */
    private function otherwise(LegalRuleVersion $version, Jurisdiction $place, array $gives): array
    {
        $kind = (string) $version->rule?->kind;
        $outcome = (array) ($version->outcome ?? []);
        $why = [];

        if (isset($gives[self::FROM], $gives[self::DATE])) {
            [$due] = $this->deadlines->dateFrom(CarbonImmutable::parse($gives[self::FROM], 'UTC')->startOfDay(), $outcome, $place);

            if ($due->toDateString() !== $gives[self::DATE]) {
                $why[] = self::unlike(
                    RuleWords::saying('case.date', ['from' => RuleWords::day($gives[self::FROM])]),
                    RuleWords::day($gives[self::DATE]),
                    RuleWords::day($due->toDateString()),
                );
            }
        }

        if (isset($gives[self::OF], $gives[self::COMES_TO])) {
            $expected = BigDecimal::of($gives[self::COMES_TO]);
            $came = self::charged($gives[self::OF], $outcome, $expected);

            if (! $came->isEqualTo($expected)) {
                $why[] = self::unlike(
                    RuleWords::saying('case.charge', ['of' => RuleWords::figure($gives[self::OF], '')]),
                    RuleWords::figure($gives[self::COMES_TO], ''),
                    RuleWords::figure((string) $came, ''),
                );
            }
        }

        $stated = array_diff_key($gives, array_flip([self::FROM, self::DATE, self::OF, self::COMES_TO]));
        $fields = RuleOutcome::fieldsFor($kind);

        foreach ($stated as $field => $wanted) {
            if (self::theSame($wanted, $outcome[$field] ?? null)) {
                continue;
            }

            $label = RuleWords::field((string) $field, (string) ($fields[$field]['type'] ?? ''));
            $inWords = static fn (mixed $value): array => RuleWords::outcome($kind, [$field => $value] + $outcome);
            $of = static fn (mixed $value): array => collect($inWords($value))->firstWhere('field', $field)['value'] ?? ['en' => '', 'ar' => ''];

            $why[] = ($outcome[$field] ?? null) === null
                ? RuleWords::saying('case.gave_nothing', ['field' => $label, 'expected' => $of($wanted)])
                : self::unlike($label, $of($wanted), $of($outcome[$field]));
        }

        return $why;
    }

    /**
     * @param  array{en: string, ar: string}  $field
     * @param  array{en: string, ar: string}  $expected
     * @param  array{en: string, ar: string}  $gave
     * @return array{en: string, ar: string}
     */
    private static function unlike(array $field, array $expected, array $gave): array
    {
        return RuleWords::saying('case.gave_otherwise', ['field' => $field, 'expected' => $expected, 'gave' => $gave]);
    }

    /**
     * A percentage of a sum: multiplied first, divided once, to the hundredth.
     *
     * Finer where the case is written finer: a tax charged in dinars is stated to the thousandth, and
     * rounding it to two places would fail the case that has it right.
     *
     * A rate on a band of the profit is charged on what of the sum falls inside the band.
     */
    private static function charged(string $of, array $outcome, BigDecimal $expected): BigDecimal
    {
        $sum = BigDecimal::of($of);
        $band = ProfitBand::isNamedIn($outcome['basis'] ?? null) ? ProfitBand::read($outcome['basis']) : null;

        return ($band?->of($sum) ?? $sum)
            ->multipliedBy(BigDecimal::of((string) $outcome['rate']))
            ->dividedBy(100, max(2, $expected->getScale()), RoundingMode::HalfUp);
    }

    private static function theSame(mixed $wanted, mixed $stated): bool
    {
        if (is_string($wanted) && is_string($stated)) {
            try {
                // `5` and `5.00` are one rate.
                return BigDecimal::of($wanted)->isEqualTo(BigDecimal::of($stated));
            } catch (MathException) {
                return $wanted === $stated;
            }
        }

        return $wanted === $stated;
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @return list<string>
     */
    private static function problemsWithEvidence(mixed $evidence, mixed $expression, array $inputs, int $number): array
    {
        if (! is_array($evidence)) {
            return ['a_case_is_not_readable:'.$number];
        }

        if (array_diff(array_keys($evidence), RuleExpression::inputsRead($expression)) !== []) {
            return ['a_case_asks_nothing_of_the_rule:'.$number];
        }

        // Only once the rule itself is sound: evaluating another is refused by the evaluator.
        if (RuleInputs::problemsWith($inputs) !== [] || RuleExpression::problemsWith($expression, $inputs) !== []) {
            return [];
        }

        return array_map(
            static fn (string $refused): string => 'a_case_is_not_readable:'.$number.':'.$refused,
            RuleEvaluator::evaluate($expression, $inputs, $evidence)->refused,
        );
    }

    /**
     * @param  array<string, mixed>  $case
     * @param  array<string, mixed>  $outcome
     * @return list<string>
     */
    private static function problemsWithResult(array $case, string $kind, array $outcome, int $number): array
    {
        $gives = $case['gives'] ?? [];

        if ($gives === [] || $gives === null) {
            return [];
        }

        if (! is_array($gives) || array_is_list($gives)) {
            return ['a_case_is_not_readable:'.$number];
        }

        if (($case['expects'] ?? null) !== RuleEvaluator::YES) {
            return ['a_case_gives_only_where_the_rule_applies:'.$number];
        }

        $aDate = array_intersect_key($gives, array_flip([self::FROM, self::DATE]));
        $aCharge = array_intersect_key($gives, array_flip([self::OF, self::COMES_TO]));
        $stated = array_diff_key($gives, $aDate, $aCharge);
        $isOfAnotherKind = ($aDate !== [] && $kind !== RuleOutcome::DUE_DATE)
            || ($aCharge !== [] && ($kind !== RuleOutcome::RATE || ($outcome['unit'] ?? null) !== 'percent'))
            || array_diff_key($stated, RuleOutcome::fieldsFor($kind)) !== [];

        if ($isOfAnotherKind) {
            return ['this_kind_of_result_is_not_one_the_rule_gives:'.$number];
        }

        $isAFigure = static fn (mixed $value): bool => RuleInputs::problemsWithValue(RuleInputs::DECIMAL, $value, 'case') === [];
        $isADay = static fn (mixed $value): bool => RuleInputs::problemsWithValue(RuleInputs::DATE, $value, 'case') === [];

        $readable = ($aDate === [] || (count($aDate) === 2 && array_filter($aDate, $isADay) === $aDate))
            && ($aCharge === [] || (count($aCharge) === 2 && array_filter($aCharge, $isAFigure) === $aCharge));

        return $readable ? [] : ['a_case_is_not_readable:'.$number];
    }
}
