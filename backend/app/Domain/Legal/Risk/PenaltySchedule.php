<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What a penalty rule charges, read out of the rule and worked out for one breach.
 *
 * Every number comes from the approved outcome: the amount or the percentage, what it is counted
 * in, the most it can reach, and how a part of a period is treated. What the business supplies is
 * how late it was, how much was unpaid or how many times it happened. Nothing here knows a rate.
 *
 * ## Where the rule does not say, the answer is a range
 *
 * A charge for each month, forty days late, is one month or two. A rule that does not say which is
 * answered with both ends and not with the one that reads better.
 *
 * Exact throughout: every multiplication first, one division, one rounding to the currency's own
 * places at the end.
 */
final readonly class PenaltySchedule
{
    /**
     * The number of this way of reading a schedule. Kept on every estimate, so that a later change
     * to the arithmetic cannot quietly restate an earlier figure.
     */
    public const METHOD = '1';

    /**
     * What a penalty is commonly a percentage of. A rule may name another, and it is shown as written.
     *
     * @var array<string, array{en: string, ar: string}>
     */
    public const BASES = [
        'unpaid_tax' => ['en' => 'the tax not paid', 'ar' => 'الضريبة غير المسددة'],
        'tax_due' => ['en' => 'the tax due', 'ar' => 'الضريبة المستحقة'],
        'tax_understated' => ['en' => 'the tax understated', 'ar' => 'الضريبة المصرَّح بأقل منها'],
        'turnover' => ['en' => 'the turnover', 'ar' => 'الإيرادات'],
        'transaction_value' => ['en' => 'the value of the transaction', 'ar' => 'قيمة المعاملة'],
        'customs_value' => ['en' => 'the declared value', 'ar' => 'القيمة المصرَّح بها'],
    ];

    private function __construct(
        public ?BigDecimal $amount,
        public ?BigDecimal $rate,
        public ?string $currency,
        public ?string $per,
        public ?BigDecimal $cap,
        public ?string $chargedOn,
        public ?string $partPeriod,
        public ?int $periodDays,
    ) {}

    /**
     * @param  array<string, mixed>  $outcome
     * @return array{0: self|null, 1: list<string>}
     */
    public static function read(array $outcome): array
    {
        $unit = (string) ($outcome['unit'] ?? '');
        $currency = str_starts_with($unit, 'currency:') ? substr($unit, 9) : null;
        $amount = isset($outcome['amount']) ? BigDecimal::of((string) $outcome['amount']) : null;
        $rate = isset($outcome['rate']) ? BigDecimal::of((string) $outcome['rate']) : null;

        // One unit covers every figure in an outcome, so an amount beside a percentage leaves one of
        // the two without a meaning, and choosing which would be reading the law for somebody.
        if (($amount === null) === ($rate === null)
            || ($amount !== null && $currency === null)
            || ($rate !== null && $unit !== 'percent')) {
            return [null, ['this_rule_cannot_be_priced']];
        }

        return [new self(
            amount: $amount,
            rate: $rate,
            currency: $currency,
            per: isset($outcome['per']) ? (string) $outcome['per'] : null,
            cap: isset($outcome['cap']) ? BigDecimal::of((string) $outcome['cap']) : null,
            chargedOn: isset($outcome['basis']) ? (string) $outcome['basis'] : null,
            partPeriod: isset($outcome['part_period']) ? (string) $outcome['part_period'] : null,
            periodDays: isset($outcome['period_days']) ? (int) $outcome['period_days'] : null,
        ), []];
    }

    /** A percentage is of something, and the rule does not know how much of it there was. */
    public function needsABase(): bool
    {
        return $this->rate !== null;
    }

    /** The two dates between which it was late. */
    public function needsDates(): bool
    {
        return $this->per === 'day' || in_array($this->per, RuleOutcome::DATED_PERIODS, true);
    }

    /** How many times it happened, for a charge no pair of dates can count. */
    public function needsACount(): bool
    {
        return $this->per !== null && ! $this->needsDates();
    }

    /**
     * @return array{0: array{low: Money, high: Money, working: array<string, mixed>}|null, 1: list<string>}
     */
    public function charge(?Money $base, ?CarbonImmutable $from, ?CarbonImmutable $until, ?int $times): array
    {
        $problems = [
            ...($this->needsABase() && $base === null ? ['missing:base_amount'] : []),
            ...($this->needsDates() && ($from === null || $until === null) ? ['missing:late_until'] : []),
            ...($this->needsACount() && $times === null ? ['missing:times'] : []),
            ...($times !== null && $times < 1 ? ['missing:times'] : []),
            ...($base !== null && $base->isNegative() ? ['a_base_is_not_negative'] : []),
            ...($from !== null && $until !== null && ! $until->greaterThan($from) ? ['nothing_is_late_yet'] : []),
        ];

        if ($problems !== []) {
            return [null, $problems];
        }

        [$fewest, $most, $counted] = $this->periods($from, $until, $times);
        $currency = $this->currency ?? (string) $base?->currency;

        [$low, $lowCapped] = $this->total($fewest, $base);
        [$high, $highCapped] = $this->total($most, $base);

        $round = static fn (BigRational $figure): Money => Money::of(
            $figure->toScale(CurrencyPrecision::for($currency), RoundingMode::HalfUp),
            $currency,
        );

        return [[
            'low' => $round($low),
            'high' => $round($high),
            'working' => [
                ...$this->terms(),
                'currency' => $currency,
                'base' => $base?->toResponseString(),
                'base_currency' => $base?->currency,
                'late_from' => $from?->toDateString(),
                'late_until' => $until?->toDateString(),
                'days_late' => $from === null || $until === null ? null : self::daysBetween($from, $until),
                'times' => $times,
                'periods' => ['fewest' => self::shown($fewest), 'most' => self::shown($most), 'counted' => $counted],
                'reached_the_cap' => $lowCapped ? 'yes' : ($highCapped ? 'at_the_top_of_the_range' : 'no'),
            ],
        ], []];
    }

    /** What a percentage is taken of, in words, or as the rule wrote it where it uses its own. */
    private function chargedOnIn(string $language): ?string
    {
        if ($this->chargedOn === null) {
            return null;
        }

        return self::BASES[$this->chargedOn][$language] ?? str_replace('_', ' ', $this->chargedOn);
    }

    /**
     * The rule's own words, which are public law and withheld from nobody.
     *
     * @return array<string, mixed>
     */
    public function terms(): array
    {
        return [
            'charge' => $this->amount !== null ? 'amount' : 'percentage',
            'amount' => $this->amount === null ? null : (string) $this->amount,
            'percentage' => $this->rate === null ? null : (string) $this->rate,
            'currency' => $this->currency,
            'per' => $this->per,
            'cap' => $this->cap === null ? null : (string) $this->cap,
            'amount_figure' => $this->asMoney($this->amount),
            'cap_figure' => $this->asMoney($this->cap),
            'charged_on' => $this->chargedOn,
            'charged_on_label' => $this->chargedOnIn('en'),
            'charged_on_label_ar' => $this->chargedOnIn('ar'),
            'part_period' => $this->partPeriod,
            'period_days' => $this->periodDays,
        ];
    }

    /** A figure of the rule's own text, ready to print. Null for one the rule states in no currency. */
    private function asMoney(?BigDecimal $figure): ?Metric
    {
        return $figure === null || $this->currency === null ? null : Metric::ok(Money::of($figure, $this->currency));
    }

    /**
     * How many times the charge falls due, at the fewest and at the most.
     *
     * @return array{0: BigRational, 1: BigRational, 2: string}
     */
    private function periods(?CarbonImmutable $from, ?CarbonImmutable $until, ?int $times): array
    {
        $exactly = static fn (int|BigRational $n, string $how): array => [BigRational::of($n), BigRational::of($n), $how];

        if ($this->per === null) {
            return $exactly(1, 'once');
        }

        if ($from === null || $until === null || ! $this->needsDates()) {
            return $exactly((int) $times, 'as_stated');
        }

        $days = self::daysBetween($from, $until);

        if ($this->per === 'day') {
            return $exactly($days, 'days');
        }

        if ($this->partPeriod === RuleOutcome::PART_BY_THE_DAY) {
            return $exactly(BigRational::ofFraction($days, (int) $this->periodDays), 'by_the_day');
        }

        [$ended, $begun] = $this->endedAndBegun($from, $until);

        return match ($this->partPeriod) {
            RuleOutcome::PART_IN_FULL => $exactly($begun, 'begun'),
            RuleOutcome::PART_NOT_COUNTED => $exactly($ended, 'ended'),
            default => [BigRational::of($ended), BigRational::of($begun), $ended === $begun ? 'ended' : 'the_rule_does_not_say'],
        };
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function endedAndBegun(CarbonImmutable $from, CarbonImmutable $until): array
    {
        $months = match ($this->per) {
            'quarter' => 3,
            'half_year' => 6,
            'year' => 12,
            default => 1,
        };

        $ended = 0;

        // Counted from the first day each time. Stepping from the last answer would drift: the end
        // of January plus one month twice is not the end of January plus two.
        while ($from->addMonthsNoOverflow($months * ($ended + 1))->lessThanOrEqualTo($until)) {
            $ended++;
        }

        $exact = $from->addMonthsNoOverflow($months * $ended)->equalTo($until);

        return [$ended, $exact ? $ended : $ended + 1];
    }

    /**
     * @return array{0: BigRational, 1: bool}
     */
    private function total(BigRational $periods, ?Money $base): array
    {
        $charge = $periods->multipliedBy($this->amount ?? $this->rate ?? BigDecimal::zero());
        $capped = $this->cap !== null && $charge->isGreaterThan($this->cap);

        if ($capped) {
            $charge = BigRational::of($this->cap ?? BigDecimal::zero());
        }

        // The cap of a percentage is itself a percentage, so it is applied before the base is.
        return [
            $this->rate === null || $base === null ? $charge : $charge->multipliedBy($base->amount)->dividedBy(100),
            $capped,
        ];
    }

    private static function daysBetween(CarbonImmutable $from, CarbonImmutable $until): int
    {
        return (int) $from->startOfDay()->diffInDays($until->startOfDay());
    }

    /** Whole where it is whole, and to four places where a part of a period is charged by the day. */
    private static function shown(BigRational $periods): string
    {
        return (string) $periods->toScale(4, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }
}
