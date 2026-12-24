<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Goals;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * How far a goal has come: where it began, where it should be by now if the way were even, where it is, and what
 * is left. Every difference is told in the unit of the goal, and one that rests on something unknown is unknown.
 */
final readonly class GoalProgress implements JsonSerializable
{
    public const REACHED = 'reached';

    public const ON_TRACK = 'on_track';

    public const BEHIND = 'behind';

    /** Its day has passed and it was not reached. */
    public const MISSED = 'missed';

    public const NOT_KNOWN = 'not_known';

    public const STATES = [self::REACHED, self::ON_TRACK, self::BEHIND, self::MISSED, self::NOT_KNOWN];

    /**
     * How many days a reading says how something stands. A plan is looked at by the month; what nobody looked at for
     * half a month longer is not known, whatever it was then.
     */
    public const READING_HOLDS_DAYS = 45;

    private function __construct(
        public string $state,
        public Metric $target,
        public Metric $expectedNow,
        public Metric $variance,
        public Metric $left,
        public Metric $reachedPercent,
        public Metric $trend,
        public Metric $forecastAgainstTarget,
        public ?bool $isGettingBetter,
    ) {}

    /**
     * @param  CarbonImmutable  $today  the day the number is of
     * @param  bool  $upIsBetter  more of it is what is wanted
     * @param  CarbonImmutable|null  $asked  the day on which somebody wants to know, where that is not the day of the number
     */
    public static function of(
        Metric $baseline, CarbonImmutable $baselineOn, string $target, CarbonImmutable $targetOn, Metric $actual, Metric $before, Metric $forecast,
        CarbonImmutable $today, bool $upIsBetter, ?string $currency = null, ?CarbonImmutable $asked = null,
    ): self {
        $asked ??= $today;
        $isOver = $asked->isAfter($targetOn);
        $isOld = self::isOld($today, $asked, $targetOn);
        $by = $isOver || $isOld ? $asked->min($targetOn) : $today;
        $told = static fn (BigDecimal $value, Metric ...$of): Metric => Metric::ok($currency === null ? $value->strippedOfTrailingZeros() : Money::of($value, $currency))->asSureAs(...$of);
        $evenly = static fn (Metric $one): Metric => $one->doubted('As if every day on the way brought the same.', 'كأن كل يوم على الطريق يجلب المقدار نفسه.');
        $unknown = static fn (Metric ...$of): Metric => collect($of)->first(static fn (Metric $one): bool => ! $one->isAvailable() || $one->decimal() === null) ?? Metric::unavailable(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN);
        [$from, $now, $was, $then] = array_map(static fn (Metric $one): ?BigDecimal => $one->isAvailable() && $one->decimal() !== null ? BigDecimal::of($one->decimal()) : null, [$baseline, $actual, $before, $forecast]);
        $to = BigDecimal::of($target);
        $aim = $currency === null ? Metric::ok($to->strippedOfTrailingZeros()) : Metric::ok(Money::of($to, $currency));

        $whole = (int) $baselineOn->diffInDays($targetOn);
        $gone = max(0, min($whole, (int) $baselineOn->diffInDays($by, false)));
        $expected = $from === null ? null : ($whole <= 0 ? $to : $from->plus($to->minus($from)->multipliedBy($gone)->dividedBy($whole, 6, RoundingMode::HalfUp)));
        $isAsGood = static fn (BigDecimal $one, BigDecimal $as): bool => $upIsBetter ? $one->isGreaterThanOrEqualTo($as) : $one->isLessThanOrEqualTo($as);
        $way = $from === null ? null : $to->minus($from);
        // What is left and how far it is off are told of today, or of the day of the goal. An old number says neither.
        [$read, $now] = [$now, $isOld ? null : $now];
        $reading = $actual;
        $actual = $isOld && $read !== null ? Metric::missing(Unavailable::NOT_YET_MEASURED, 'Its last reading is too old to say how it stands.', 'آخر قراءة له أقدم من أن تدل على وضعه.') : $actual;

        return new self(
            match (true) {
                $now === null => self::NOT_KNOWN,
                $isAsGood($now, $to) => self::REACHED,
                $isOver => self::MISSED,
                $expected === null => self::NOT_KNOWN,
                $isAsGood($now, $expected) => self::ON_TRACK,
                default => self::BEHIND,
            },
            $aim,
            $expected === null ? Metric::missingAs($unknown($baseline)) : $evenly($told($expected, $baseline)),
            $expected === null || $now === null ? Metric::missingAs($unknown($baseline, $actual)) : $evenly($told($now->minus($expected), $baseline, $actual)),
            $now === null ? Metric::missingAs($unknown($actual)) : $told($to->minus($now), $actual),
            $now === null || $way === null || $way->isZero() ? Metric::missingAs($now === null || $way === null ? $unknown($baseline, $actual) : Metric::unavailable(Unavailable::NOTHING_TO_COMPARE))
                : Metric::ok($now->minus($from)->multipliedBy(100)->dividedBy($way, 1, RoundingMode::HalfUp))->asSureAs($baseline, $actual),
            $read === null || $was === null ? Metric::missingAs($unknown($reading, $before)) : $told($read->minus($was), $reading, $before),
            $then === null ? Metric::missingAs($unknown($forecast)) : $told($then->minus($to), $forecast),
            $read === null || $was === null || $read->isEqualTo($was) ? null : $read->isGreaterThan($was) === $upIsBetter,
        );
    }

    /** Whether a reading was too long ago to say how a goal stands when somebody asks, or stood on its day. */
    public static function isOld(CarbonImmutable $of, CarbonImmutable $asked, CarbonImmutable $targetOn): bool
    {
        return $of->diffInDays($asked->min($targetOn), false) > self::READING_HOLDS_DAYS;
    }

    /**
     * Points on an even way, for the milestones between two days. They say what an even way would take and nothing of
     * what will be.
     *
     * @param  list<CarbonImmutable>  $days
     * @return list<array{on: string, value: string}>
     */
    public static function evenWay(string $from, CarbonImmutable $begins, string $to, CarbonImmutable $ends, array $days): array
    {
        $whole = max(1, (int) $begins->diffInDays($ends));

        return array_map(static fn (CarbonImmutable $day): array => ['on' => $day->toDateString(), 'value' => (string) BigDecimal::of($from)->plus(
            BigDecimal::of($to)->minus($from)->multipliedBy(max(0, min($whole, (int) $begins->diffInDays($day, false))))->dividedBy($whole, 3, RoundingMode::HalfUp),
        )->strippedOfTrailingZeros()], $days);
    }

    /** What a number is after so many times itself, or so many per cent more. Exact, and rounded to what a unit is told in. */
    public static function wanted(string $from, string $how, string $by): string
    {
        $from = BigDecimal::of($from);

        $wanted = match ($how) {
            'times' => $from->multipliedBy($by),
            'percent' => $from->plus($from->abs()->multipliedBy($by)->dividedBy(100, 6, RoundingMode::HalfUp)),
            default => BigDecimal::of($by),
        };

        return (string) $wanted->toScale(3, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }

    /** How much every month has to bring from now on, for what is left until a day. Null where less than a month is left. */
    public static function perMonth(string $left, CarbonImmutable $today, CarbonImmutable $until): ?string
    {
        $months = (int) $today->diffInMonths($until);

        return $months < 1 ? null : (string) BigDecimal::of($left)->abs()->dividedBy($months, 3, RoundingMode::Up)->strippedOfTrailingZeros();
    }

    /** Whether a number lies further from what was expected than somebody said it may, in per cent of what was expected. */
    public static function isFarFrom(string $expected, string $now, string $tolerance): bool
    {
        $expected = BigDecimal::of($expected);
        $off = BigDecimal::of($now)->minus($expected)->abs();

        return $off->multipliedBy(100)->isGreaterThan($expected->abs()->multipliedBy($tolerance)) || ($expected->isZero() && ! $off->isZero());
    }

    /** One number as so many per cent of another, or null where there is no whole to take a part of. */
    public static function share(?string $part, ?string $whole): ?string
    {
        return $part === null || $whole === null || ! BigDecimal::of($whole)->isPositive() ? null
            : (string) BigDecimal::of($part)->multipliedBy(100)->dividedBy($whole, 1, RoundingMode::HalfUp);
    }

    /** By how many per cent one number is more than another, or null where there is nothing to compare with. */
    public static function changePercent(?string $was, ?string $now): ?string
    {
        return $was === null || $now === null || BigDecimal::of($was)->isZero() ? null
            : (string) BigDecimal::of($now)->minus($was)->multipliedBy(100)->dividedBy(BigDecimal::of($was)->abs(), 1, RoundingMode::HalfUp);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'state' => $this->state, 'target' => $this->target, 'expected_now' => $this->expectedNow, 'variance' => $this->variance, 'left' => $this->left,
            'reached_percent' => $this->reachedPercent, 'trend' => $this->trend, 'is_getting_better' => $this->isGettingBetter,
            'forecast_against_target' => $this->forecastAgainstTarget,
        ];
    }
}
