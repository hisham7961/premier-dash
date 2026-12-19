<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How often a subscription bills, and what one month of it is worth.
 *
 * Recurring revenue is the one figure in this platform that cannot be read off a record: Odoo
 * stores an amount and a cycle ("1,200 every year", "35 every 2 weeks"), and monthly recurring
 * revenue is that amount restated per month. §17 asks for it in one sentence — "Normalize
 * recurring billing periods correctly" — and the whole difficulty is in the word correctly.
 *
 * Two of the four cycles restate exactly. A yearly amount divided by twelve is arithmetic, and
 * so is a quarterly amount divided by three: a month is a defined part of a year. The other two
 * do not. There is no exact number of weeks in a month and no exact number of days, so "35 every
 * 2 weeks" has no exact monthly equivalent, only a convention. This class uses the mean Gregorian
 * month — 365.2425 ÷ 12 = 30.436875 days — and `isExactInMonths()` says which of the two a cycle
 * is.
 *
 * **What this class does not compute.** No money figure this platform publishes goes through
 * `monthlyFrom()` or `annualFrom()`. `recurring_monthly` is Odoo's own monthly amount, read from
 * the record and not derived from it (see `MetricRegistry`'s `recurring_revenue`, and
 * `BillingPeriodNormalisationTest`, which fails if that stops being true). So the convention above
 * is the convention this class WOULD apply, and `isExactInMonths()` travels on the period payload
 * through `toArray()` — it is not a caveat attached to each published figure. The docblock here
 * used to say it was disclosed "on every figure it produces", which read as a promise about the
 * reported amounts, and the report's methodology made the same claim in the owner's own words.
 *
 * Two shapes of input arrive, because Odoo changed its mind between versions:
 *
 *   - **Odoo 16 and older** put `recurring_rule_type` ('daily', 'weekly', 'monthly',
 *     'monthlylastday', 'quarterly', 'yearly') and `recurring_interval` on the subscription or
 *     its template.
 *   - **Odoo 17 and newer** put `billing_period_unit` ('week', 'month', 'year') and
 *     `billing_period_value` on `sale.subscription.plan`.
 *
 * `tryFrom()` takes either and answers `null` for anything it cannot read. That null is load
 * bearing: a sale line with no recurrence is a one-time purchase, and §17 is explicit that
 * one-time purchases are excluded from recurring revenue. A line this class cannot place is
 * therefore never counted as recurring — it is not guessed at, and it is not treated as monthly.
 */
final class BillingPeriod
{
    public const DAY = 'day';

    public const WEEK = 'week';

    public const MONTH = 'month';

    public const YEAR = 'year';

    /** @var list<string> */
    public const UNITS = [self::DAY, self::WEEK, self::MONTH, self::YEAR];

    /**
     * The mean Gregorian month in days: 365.2425 ÷ 12.
     *
     * Used only for the two cycles that have no exact monthly equivalent. 30 would be simpler
     * and would overstate a daily plan by 1.4%; 365/12 ignores the leap rule. This is the mean
     * length of a month in the calendar the invoices are dated in.
     */
    public const DAYS_PER_MONTH = '30.436875';

    /** Months per cycle, carried to this many places before any money is rounded. */
    public const SCALE = 12;

    /**
     * What Odoo's own vocabularies mean, in this one.
     *
     * `monthlylastday` is a monthly cycle billed on the last day of the month, which is a billing
     * date and not a different length. `quarterly` appears on older databases and is three
     * months; it is multiplied rather than given a unit of its own, so a quarterly plan with an
     * interval of 2 is six months rather than two quarters of unknown length.
     *
     * @var array<string, array{0: string, 1: int}>
     */
    private const VOCABULARY = [
        'day' => [self::DAY, 1],
        'days' => [self::DAY, 1],
        'daily' => [self::DAY, 1],
        'week' => [self::WEEK, 1],
        'weeks' => [self::WEEK, 1],
        'weekly' => [self::WEEK, 1],
        'month' => [self::MONTH, 1],
        'months' => [self::MONTH, 1],
        'monthly' => [self::MONTH, 1],
        'monthlylastday' => [self::MONTH, 1],
        'quarter' => [self::MONTH, 3],
        'quarterly' => [self::MONTH, 3],
        'semester' => [self::MONTH, 6],
        'semesterly' => [self::MONTH, 6],
        'year' => [self::YEAR, 1],
        'years' => [self::YEAR, 1],
        'yearly' => [self::YEAR, 1],
        'annual' => [self::YEAR, 1],
        'annually' => [self::YEAR, 1],
    ];

    private function __construct(
        public readonly string $unit,
        public readonly int $interval,
    ) {}

    /**
     * @throws \InvalidArgumentException when the unit is not one this class knows
     */
    public static function of(string $unit, int $interval = 1): self
    {
        if (! in_array($unit, self::UNITS, true)) {
            throw new \InvalidArgumentException("'{$unit}' is not a billing period unit.");
        }

        if ($interval < 1) {
            throw new \InvalidArgumentException("A billing period cannot repeat every {$interval} {$unit}.");
        }

        return new self($unit, $interval);
    }

    /**
     * Read whatever this database calls its cycle, or answer null.
     *
     * Null is returned for an absent unit, an unrecognised one, a non-positive interval and
     * Odoo's `false` for an empty field. Nothing is inferred from a missing value.
     */
    public static function tryFrom(mixed $unit, mixed $interval = 1): ?self
    {
        if (! is_string($unit) || trim($unit) === '') {
            return null;
        }

        $known = self::VOCABULARY[strtolower(trim($unit))] ?? null;

        if ($known === null) {
            return null;
        }

        $count = match (true) {
            is_int($interval) => $interval,
            is_float($interval) && floor($interval) === $interval => (int) $interval,
            is_string($interval) && ctype_digit(trim($interval)) => (int) trim($interval),
            $interval === null => 1,
            default => 0,
        };

        if ($count < 1) {
            return null;
        }

        return new self($known[0], $known[1] * $count);
    }

    /**
     * True when restating this cycle per month is arithmetic rather than convention.
     */
    public function isExactInMonths(): bool
    {
        return $this->unit === self::MONTH || $this->unit === self::YEAR;
    }

    /**
     * How many months one cycle covers.
     */
    public function monthsPerCycle(int $scale = self::SCALE): BigDecimal
    {
        $interval = BigDecimal::of($this->interval);

        return match ($this->unit) {
            self::MONTH => $interval->toScale($scale),
            self::YEAR => $interval->multipliedBy(12)->toScale($scale),
            self::WEEK => $interval->multipliedBy(7)->dividedBy(self::DAYS_PER_MONTH, $scale, RoundingMode::HalfUp),
            default => $interval->dividedBy(self::DAYS_PER_MONTH, $scale, RoundingMode::HalfUp),
        };
    }

    /**
     * One month's worth of an amount billed once per cycle.
     *
     * This is the MRR contribution of a single contractual line, and nothing else: it is what the
     * customer has agreed to pay per month, not what was invoiced, recognised or collected. §17
     * keeps those four apart and so does this class — it never sees an invoice.
     */
    public function monthlyFrom(BigDecimal|string|int $amountPerCycle, int $scale = 6): BigDecimal
    {
        return BigDecimal::of($amountPerCycle)
            ->dividedBy($this->monthsPerCycle(), $scale + self::SCALE, RoundingMode::HalfUp)
            ->toScale($scale, RoundingMode::HalfUp);
    }

    /**
     * Twelve months of it. ARR is defined as the annualised monthly figure rather than as the
     * amount billed in a calendar year, so a plan that bills 1,200 yearly reports 1,200 and a
     * plan that bills 100 monthly reports 1,200 as well.
     */
    public function annualFrom(BigDecimal|string|int $amountPerCycle, int $scale = 6): BigDecimal
    {
        return $this->monthlyFrom($amountPerCycle, $scale + 6)
            ->multipliedBy(12)
            ->toScale($scale, RoundingMode::HalfUp);
    }

    /**
     * A stable key for grouping revenue by billing cycle, which §17 asks for by name.
     */
    public function key(): string
    {
        return $this->interval === 1 ? $this->unit : "{$this->interval}_{$this->unit}";
    }

    /**
     * Read back a key this class wrote, or answer null.
     *
     * The inverse of {@see self::key()}, and deliberately not of {@see self::tryFrom()}: a key is
     * this platform's own vocabulary, written by `SubscriptionPlanMapper` into
     * `subscription_plans.billing_cycle_key`, so anything that is not one of the four units with
     * an optional positive interval in front of it was not written here and is answered with null
     * rather than guessed at.
     */
    public static function fromKey(?string $key): ?self
    {
        if ($key === null || trim($key) === '') {
            return null;
        }

        $parts = explode('_', trim($key), 2);
        $unit = count($parts) === 2 ? $parts[1] : $parts[0];
        $interval = count($parts) === 2 ? $parts[0] : '1';

        if (! in_array($unit, self::UNITS, true) || ! ctype_digit($interval) || (int) $interval < 1) {
            return null;
        }

        return new self($unit, (int) $interval);
    }

    /**
     * True for a cycle that bills once a month, where the monthly amount Odoo records and the
     * amount of the next invoice are the same figure.
     */
    public function isMonthly(): bool
    {
        return $this->unit === self::MONTH && $this->interval === 1;
    }

    public function label(): string
    {
        $plural = ['day' => 'days', 'week' => 'weeks', 'month' => 'months', 'year' => 'years'][$this->unit];

        return $this->interval === 1
            ? ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly'][$this->unit]
            : "Every {$this->interval} {$plural}";
    }

    public function labelAr(): string
    {
        $singular = ['day' => 'يوم', 'week' => 'أسبوع', 'month' => 'شهر', 'year' => 'سنة'][$this->unit];
        $plural = ['day' => 'أيام', 'week' => 'أسابيع', 'month' => 'أشهر', 'year' => 'سنوات'][$this->unit];
        $pair = ['day' => 'يومين', 'week' => 'أسبوعين', 'month' => 'شهرين', 'year' => 'سنتين'][$this->unit];

        if ($this->interval === 1) {
            return ['day' => 'يومي', 'week' => 'أسبوعي', 'month' => 'شهري', 'year' => 'سنوي'][$this->unit];
        }

        // Arabic counts two of a thing with its own form, and three to ten with the plural.
        if ($this->interval === 2) {
            return "كل {$pair}";
        }

        return $this->interval <= 10
            ? "كل {$this->interval} {$plural}"
            : "كل {$this->interval} {$singular}";
    }

    /**
     * @return array{unit:string, interval:int, key:string, label:string, label_ar:string, months_per_cycle:string, exact:bool}
     */
    public function toArray(): array
    {
        return [
            'unit' => $this->unit,
            'interval' => $this->interval,
            'key' => $this->key(),
            'label' => $this->label(),
            'label_ar' => $this->labelAr(),
            'months_per_cycle' => (string) $this->monthsPerCycle(6)->strippedOfTrailingZeros(),
            'exact' => $this->isExactInMonths(),
        ];
    }
}
