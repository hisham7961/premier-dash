<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Models\LegalEntityRegistration;
use Carbon\CarbonImmutable;

/**
 * How often an authority asks one registration for a return, and which of its periods holds a day.
 *
 * Months are counted from the first day somebody recorded one of the periods to begin on, so quarters
 * that begin in February are quarters that begin in February for good. A cycle of a number of days that
 * no number of months has is counted in days.
 */
final readonly class FilingCycle
{
    /** What an authority may give a registration, in months. */
    public const MONTHS = ['month' => 1, 'two_months' => 2, 'quarter' => 3, 'four_months' => 4, 'half_year' => 6, 'year' => 12];

    /** How many days that many months can have. One written down as days is read as what it is. */
    private const AS_DAYS = [
        'month' => [28, 31], 'two_months' => [59, 62], 'quarter' => [89, 92],
        'four_months' => [120, 123], 'half_year' => [181, 184], 'year' => [365, 366],
    ];

    private function __construct(
        public int $registrationId,
        public ?string $every,
        public ?int $days,
        public ?CarbonImmutable $from,
    ) {}

    /** What a registration says of it, or null where nobody recorded a cycle. */
    public static function of(LegalEntityRegistration $registration): ?self
    {
        $days = $registration->filing_period_days;
        $every = $registration->filing_frequency ?? self::monthsIn($days);

        return $every === null && $days === null ? null : new self(
            (int) $registration->id,
            $every,
            $every === null ? (int) $days : null,
            $registration->filing_periods_from === null ? null : CarbonImmutable::parse($registration->filing_periods_from->toDateString()),
        );
    }

    private static function monthsIn(?int $days): ?string
    {
        foreach (self::AS_DAYS as $word => [$least, $most]) {
            if ($days !== null && $days >= $least && $days <= $most) {
                return $word;
            }
        }

        return null;
    }

    public function months(): ?int
    {
        return $this->every === null ? null : self::MONTHS[$this->every];
    }

    /** Whether it can only be placed where somebody recorded a day one of its periods begins. */
    public function needsAFirstDay(): bool
    {
        return $this->from === null && $this->months() !== 1;
    }

    /**
     * The first and the last day of the period a day falls in, or null for a cycle counted in days
     * from a day nobody recorded.
     *
     * Months nobody recorded a first day for are those of the calendar year. {@see self::needsAFirstDay()}
     * says that this was supposed, and no date is counted from it.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function around(CarbonImmutable $day): ?array
    {
        $day = $day->startOfDay();
        $months = $this->months();
        $first = $this->from ?? CarbonImmutable::create(2000, 1, 1)->startOfDay();

        if ($months === null) {
            if ($this->from === null || $this->days === null) {
                return null;
            }

            $begins = $first->addDays((int) floor((int) $first->diffInDays($day, false) / $this->days) * $this->days);

            return [$begins, $begins->addDays($this->days - 1)];
        }

        // From the first day each time: a period that begins on the 31st would slip to the 28th for
        // good after one February.
        $begins = static fn (int $n): CarbonImmutable => $first->addMonthsNoOverflow($n * $months);
        $n = (int) floor((($day->year - $first->year) * 12 + $day->month - $first->month) / $months);

        while ($begins($n)->greaterThan($day)) {
            $n--;
        }

        while (! $begins($n + 1)->greaterThan($day)) {
            $n++;
        }

        return [$begins($n), $begins($n + 1)->subDay()];
    }

    /** What is kept beside a duty whose period it gave. @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'registration_id' => $this->registrationId, 'every' => $this->every, 'days' => $this->days, 'from' => $this->from?->toDateString(),
        ], static fn (mixed $value): bool => $value !== null);
    }
}
