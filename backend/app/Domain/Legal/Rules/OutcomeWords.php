<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\Worded;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * What one rule version states, in a line, from the fields a person approved.
 *
 * A field it does not know is left out and never guessed at. The rule's own page shows them all.
 */
final class OutcomeWords
{
    /** @return array{en: string, ar: string} */
    public static function kind(string $kind): array
    {
        return self::both('kind.'.$kind);
    }

    /**
     * @param  array<string, mixed>|null  $outcome
     * @return array{en: string, ar: string}|null null where the fields do not add up to a statement
     */
    public static function of(string $kind, ?array $outcome): ?array
    {
        $outcome ??= [];
        $figure = self::figure($outcome['amount'] ?? $outcome['rate'] ?? $outcome['share'] ?? $outcome['limit'] ?? null, $outcome['unit'] ?? null);
        $cap = self::figure($outcome['cap'] ?? null, $outcome['unit'] ?? null);

        return match ($kind) {
            RuleOutcome::APPLICABILITY => self::both('says.applicability'),
            RuleOutcome::REGISTRATION_THRESHOLD => $figure === null ? null : self::both(($outcome['ends_when_below'] ?? null) === true ? 'says.threshold_ends_below' : 'says.threshold', ['figure' => $figure, 'period' => self::over($outcome['measured_over'] ?? null)]),
            RuleOutcome::RATE => match (true) {
                $figure === null => null,
                isset($outcome['applies_per']) => self::both('says.rate_per', ['figure' => $figure, 'period' => self::over($outcome['applies_per'])]),
                default => self::both('says.rate', ['figure' => $figure]),
            },
            RuleOutcome::PENALTY => match (true) {
                $figure === null => null,
                $cap !== null => self::both('says.penalty_up_to', ['figure' => self::per($figure, $outcome['per'] ?? null), 'cap' => $cap]),
                default => self::per($figure, $outcome['per'] ?? null),
            },
            RuleOutcome::EXEMPTION => match (true) {
                ! isset($outcome['scope']) => null,
                ($outcome['full'] ?? null) === true => self::both('says.exempt_full', ['scope' => (string) $outcome['scope']]),
                $figure !== null => self::both('says.exempt_rate', ['scope' => (string) $outcome['scope'], 'figure' => $figure]),
                default => self::both('says.exempt', ['scope' => (string) $outcome['scope']]),
            },
            RuleOutcome::DEDUCTIBLE_COST => ! isset($outcome['evidence']) ? null : self::both(isset($outcome['restriction']) ? 'says.cost_limited' : 'says.cost', [
                'evidence' => ['en' => (string) $outcome['evidence'], 'ar' => (string) ($outcome['evidence_ar'] ?? $outcome['evidence'])],
                'restriction' => ['en' => (string) ($outcome['restriction'] ?? ''), 'ar' => (string) ($outcome['restriction_ar'] ?? $outcome['restriction'] ?? '')],
            ]),
            RuleOutcome::DUE_DATE => self::due($outcome),
            RuleOutcome::FILING_REQUIREMENT => ! isset($outcome['form']) ? null : self::both('says.filing', ['form' => (string) $outcome['form'], 'period' => self::over($outcome['frequency'] ?? null)]),
            RuleOutcome::RECORD_KEEPING => self::kept($outcome),
            RuleOutcome::PRODUCT_REQUIREMENT => match (true) {
                ! isset($outcome['names']) => null,
                $figure !== null => self::both('says.limit', ['names' => RuleWords::namedNeed((string) $outcome['names']), 'figure' => $figure]),
                default => RuleWords::namedNeed((string) $outcome['names']),
            },
            RuleOutcome::CROSS_BORDER_TREATMENT => ! isset($outcome['answer']) ? null : self::both(isset($outcome['names']) ? 'says.cross_names' : 'says.cross', [
                'answer' => trans()->has('legal_rules.cross_border_answer.'.$outcome['answer'], 'en') ? RuleWords::say('cross_border_answer.'.$outcome['answer']) : (string) $outcome['answer'],
                'names' => (string) ($outcome['names'] ?? ''),
            ]),
            RuleOutcome::LOSS_RELIEF => match ($outcome['carry_forward'] ?? null) {
                RuleOutcome::CARRY_NONE => self::both('says.loss_none'),
                RuleOutcome::CARRY_INDEFINITE => $cap === null ? null : self::both('says.loss_indefinite', ['cap' => $cap]),
                RuleOutcome::CARRY_YEARS => $cap === null || ! is_int($outcome['carry_forward_years'] ?? null) ? null
                    : self::both('says.loss_years', ['cap' => $cap, 'length' => self::counted('years', $outcome['carry_forward_years'])]),
                default => null,
            },
            RuleOutcome::MEETING_QUORUM => match (true) {
                $figure === null => null,
                is_int($outcome['notice_days'] ?? null) => self::both('says.quorum_notice', ['figure' => $figure, 'length' => self::counted('days', $outcome['notice_days'])]),
                default => self::both('says.quorum', ['figure' => $figure]),
            },
            RuleOutcome::ENTITY_FORM, RuleOutcome::EVENT_DUTY, RuleOutcome::RENEWAL_CYCLE, RuleOutcome::PROFIT_DIVISION,
            RuleOutcome::DOUBLE_TAX_RELIEF => self::partByPart($kind, $outcome),
            default => null,
        };
    }

    /**
     * A kind that says several things of equal weight, each with its name.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{en: string, ar: string}|null
     */
    private static function partByPart(string $kind, array $outcome): ?array
    {
        $parts = RuleWords::outcome($kind, $outcome);
        $line = static fn (string $language, string $between): string => implode($between, array_map(
            static fn (array $part): string => $part['label'][$language].': '.$part['value'][$language],
            $parts,
        ));

        return $parts === [] ? null : ['en' => $line('en', '; '), 'ar' => $line('ar', '؛ ')];
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @return array{en: string, ar: string}|null
     */
    private static function due(array $outcome): ?array
    {
        if (! is_string($outcome['anchor'] ?? null)) {
            return null;
        }

        $offsets = [];

        if (is_int($outcome['day_of_month'] ?? null)) {
            $offsets[] = is_int($outcome['month_of_year'] ?? null)
                ? self::both('says.day_and_month', ['day' => (string) $outcome['day_of_month'], 'month' => (string) $outcome['month_of_year']])
                : self::both('says.day_of_month', ['n' => (string) $outcome['day_of_month']]);
        }

        foreach (['offset_months' => 'months', 'offset_days' => 'days'] as $field => $word) {
            if (is_int($outcome[$field] ?? null) && $outcome[$field] !== 0) {
                $offsets[] = self::counted($word, abs($outcome[$field]));
            }

            if ($field === 'offset_months' && ($outcome['last_day_of_month'] ?? null) === true) {
                $offsets[] = is_int($outcome['month_of_year'] ?? null) && $offsets === []
                    ? self::both('says.last_day_of_a_month', ['month' => (string) $outcome['month_of_year']])
                    : self::both('says.last_day_of_month');
            }
        }

        $anchor = Worded::of('anchor', $outcome['anchor']);

        return $offsets === []
            ? self::both('says.due_same', ['anchor' => $anchor])
            : self::both('says.due', ['offset' => ['en' => implode(', ', array_column($offsets, 'en')), 'ar' => implode('، ', array_column($offsets, 'ar'))], 'anchor' => $anchor]);
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @return array{en: string, ar: string}|null
     */
    private static function kept(array $outcome): ?array
    {
        $length = match (true) {
            is_int($outcome['years'] ?? null) => self::counted('years', $outcome['years']),
            is_int($outcome['months'] ?? null) => self::counted('months', $outcome['months']),
            default => null,
        };

        return match (true) {
            $length === null => null,
            is_string($outcome['from'] ?? null) => self::both('says.keep_from', ['length' => $length, 'anchor' => Worded::of('anchor', $outcome['from'])]),
            default => self::both('says.keep', ['length' => $length]),
        };
    }

    /** @return array{en: string, ar: string} */
    private static function per(string $figure, mixed $period): array
    {
        return is_string($period) ? self::both('says.rate_per', ['figure' => $figure, 'period' => self::over($period)]) : ['en' => $figure, 'ar' => $figure];
    }

    /** @return array{en: string, ar: string} */
    private static function over(mixed $period): array
    {
        return is_string($period) && in_array($period, RuleOutcome::PERIODS, true) ? self::both('over.'.$period) : ['en' => (string) $period, 'ar' => (string) $period];
    }

    /** @return array{en: string, ar: string} */
    private static function counted(string $word, int $count): array
    {
        return [
            'en' => trans_choice('legal_outcomes.says.'.$word, $count, [], 'en'),
            'ar' => trans_choice('legal_outcomes.says.'.$word, $count, [], 'ar'),
        ];
    }

    /** A figure as it is written, with its unit and nothing rounded. */
    public static function figure(mixed $amount, mixed $unit): ?string
    {
        if (! is_string($amount) && ! is_int($amount)) {
            return null;
        }

        try {
            $exact = (string) BigDecimal::of($amount)->strippedOfTrailingZeros();
        } catch (MathException) {
            return null;
        }

        [$whole, $part] = [...explode('.', $exact, 2), null];
        $written = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $whole).($part === null ? '' : '.'.$part);

        return match (true) {
            $unit === 'percent' => $written.'%',
            // `currency:KWD` is how a rule keeps it, and nobody reads the first half.
            is_string($unit) && $unit !== '' => $written.' '.(str_starts_with($unit, 'currency:') ? substr($unit, 9) : $unit),
            default => $written,
        };
    }

    /**
     * @param  array<string, string|array{en: string, ar: string}>  $with
     * @return array{en: string, ar: string}
     */
    private static function both(string $key, array $with = []): array
    {
        $in = static fn (string $locale): string => (string) __('legal_outcomes.'.$key, array_map(static fn (string|array $value): string => is_array($value) ? $value[$locale] : $value, $with), $locale);

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }
}
