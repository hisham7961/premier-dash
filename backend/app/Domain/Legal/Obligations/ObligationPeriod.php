<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\Profile\FiscalCalendar;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use Carbon\CarbonImmutable;

/**
 * The stretch of time one obligation covers, and the key that makes it unique.
 *
 * §9 deduplicates on "canonical legal entity, jurisdiction, obligation type/rule identity, period and
 * trigger", so the period key is half of an obligation's identity: get it wrong and the same VAT
 * return is either filed twice or silently overwritten. It is a string rather than a pair of dates
 * because a unique index over `(entity, jurisdiction, key, period, trigger)` has to compare something
 * short and exact, and because `2026-Q4` is what a person recognises.
 *
 * ## Only the period containing the date asked about
 *
 * One call yields one period: the one containing the date it is given. It does not enumerate a
 * history. An engine that generated every quarter since incorporation would write thousands of rows
 * nobody asked for, and the next run would have to decide which of them to update. Running daily
 * instead produces today's period, which is the same row every day until the period turns over —
 * which is exactly what M3's "scheduled evaluations are idempotent" requires.
 *
 * ## The fiscal year is the entity's, not the calendar's
 *
 * A `fiscal_year` period is read off the entity's own `fiscal_period` fact — `start_month` and
 * `start_day`. Where no such fact is recorded there is no fiscal year to compute, and this returns
 * null rather than quietly using January. §1 forbids inventing the date an obligation starts, and a
 * fiscal year assumed to begin in January is precisely that invention, with a filing deadline
 * hanging off it.
 *
 * A quarter and a half of that year, `fiscal_quarter` and `fiscal_half_year`, are cut from the same
 * year. A plain `quarter` is one of the calendar's.
 *
 * ## An authority's own periods go before the rule's
 *
 * What an authority gave one company, on its registration, is read by {@see FilingCycles}, which asks
 * here for the rest. Whoever wants the period of a rule for a company asks there.
 *
 * ## Periods that are not periods
 *
 * `rolling_12_months`, `since_inception` and `per_transaction` describe how something is measured,
 * not a window to file for. A registration threshold measured over a rolling twelve months produces
 * one obligation — register, once — not one per window. Those answer {@see self::once()}, whose key
 * is `once` and whose bounds are null, and the recurrence column records which of them it was.
 */
final readonly class ObligationPeriod
{
    /** The period key of an obligation that recurs on no calendar. */
    public const ONCE = 'once';

    /** Periods a calendar can place. The rest describe measurement, not a filing window. */
    public const CALENDAR = [
        'day', 'month', 'quarter', 'half_year', 'year', 'calendar_year', 'fiscal_year', 'fiscal_quarter', 'fiscal_half_year',
    ];

    /** @param  FilingCycle|null  $cycle  what an authority gave, where the period is one of those */
    private function __construct(
        public string $key,
        public ?CarbonImmutable $start,
        public ?CarbonImmutable $end,
        public ?FilingCycle $cycle = null,
    ) {}

    /** An obligation that is owed once, on no calendar. */
    public static function once(): self
    {
        return new self(self::ONCE, null, null);
    }

    /**
     * The period of this frequency containing this date, or null where there is none to compute.
     *
     * Null means "this frequency does not place a window around this date" — an unknown frequency, or
     * a fiscal year for an entity whose fiscal period nobody recorded. The caller turns that into an
     * obligation it declines to derive, with the reason named, rather than into a guessed window.
     */
    public static function containing(string $frequency, CarbonImmutable $asOf, LegalEntity $entity): ?self
    {
        $day = $asOf->startOfDay();

        return match ($frequency) {
            'day' => new self($day->toDateString(), $day, $day),
            'month' => new self($day->format('Y-m'), $day->startOfMonth(), $day->endOfMonth()),
            'quarter' => new self(
                $day->format('Y').'-Q'.(string) $day->quarter,
                $day->firstOfQuarter(),
                $day->lastOfQuarter(),
            ),
            'half_year' => self::halfYear($day),
            'year', 'calendar_year' => new self(
                $day->format('Y'),
                $day->startOfYear(),
                $day->endOfYear(),
            ),
            'fiscal_year' => self::financialYearOf($day, $entity),
            'fiscal_quarter' => self::partOfTheYear($day, $entity, FiscalCalendar::QUARTER),
            'fiscal_half_year' => self::partOfTheYear($day, $entity, FiscalCalendar::HALF_YEAR),
            'since_inception', 'per_transaction' => self::once(),
            default => RuleOutcome::rollingMonths($frequency) === null ? null : self::once(),
        };
    }

    /**
     * One of the periods an authority gave a registration.
     *
     * Called what the calendar calls the same days, so that a company given the calendar's quarters
     * has the periods it had. Any other goes by where it begins and ends.
     */
    public static function given(FilingCycle $cycle, CarbonImmutable $start, CarbonImmutable $end): self
    {
        $months = $cycle->months();
        $isWhole = $months !== null && $start->day === 1;
        $opens = $isWhole && ($start->month - 1) % $months === 0;

        $key = match (true) {
            $opens && $months === 1 => $start->format('Y-m'),
            $opens && $months === 3 => $start->format('Y').'-Q'.(string) $start->quarter,
            $opens && $months === 6 => $start->format('Y').'-H'.($start->month === 1 ? '1' : '2'),
            $opens && $months === 12 => $start->format('Y'),
            $isWhole => $start->format('Y-m').'-to-'.$end->format('Y-m'),
            default => $start->toDateString().'-to-'.$end->toDateString(),
        };

        return new self($key, $start->startOfDay(), $end->endOfDay(), $cycle);
    }

    /** Whether it holds these days and no others. */
    public function covers(CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return $this->start?->toDateString() === $start->toDateString() && $this->end?->toDateString() === $end->toDateString();
    }

    /**
     * Whether its days were supposed: the authority gave a length and nobody recorded when a period
     * of it begins. It is shown, and no date is counted from it.
     */
    public function isSupposed(): bool
    {
        return $this->cycle?->needsAFirstDay() === true;
    }

    /** How long a period of this frequency is, in months, or null where it is not a number of them. */
    public static function monthsIn(string $frequency): ?int
    {
        return match ($frequency) {
            'month' => 1,
            'quarter', 'fiscal_quarter' => 3,
            'half_year', 'fiscal_half_year' => 6,
            'year', 'calendar_year', 'fiscal_year' => 12,
            default => null,
        };
    }

    /**
     * A day of the period somebody names the way this class names one, or null where it is no name.
     *
     * Whether a rule has a period there is for {@see self::containing()} to say, which is asked with
     * the day and has to come back to the same name.
     */
    public static function dayIn(string $key, LegalEntity $entity): ?CarbonImmutable
    {
        $first = match (true) {
            preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $key, $said) === 1 => [$said[2], $said[3]],
            preg_match('/^(\d{4})-(\d{2})$/D', $key, $said) === 1 => [$said[2], '01'],
            preg_match('/^(\d{4})-Q([1-4])$/D', $key, $said) === 1 => [sprintf('%02d', 3 * (int) $said[2] - 2), '01'],
            preg_match('/^(\d{4})-H([12])$/D', $key, $said) === 1 => [$said[2] === '1' ? '01' : '07', '01'],
            preg_match('/^(\d{4})$/D', $key, $said) === 1 => ['01', '01'],
            preg_match('/^(\d{4})-(\d{2})-to-\d{4}-\d{2}$/D', $key, $said) === 1 => [$said[2], '01'],
            preg_match('/^(\d{4})-(\d{2})-(\d{2})-to-\d{4}-\d{2}-\d{2}$/D', $key, $said) === 1 => [$said[2], $said[3]],
            default => null,
        };

        if ($first === null) {
            return FiscalCalendar::of($entity)->named($key)?->from;
        }

        return checkdate((int) $first[0], (int) $first[1], (int) $said[1])
            ? CarbonImmutable::parse($said[1].'-'.$first[0].'-'.$first[1])
            : null;
    }

    /**
     * The recurrence this frequency amounts to, in the vocabulary the obligation column holds.
     *
     * The two vocabularies are deliberately different. A rule's `frequency` says how often the law
     * asks; an obligation's `recurrence` says what kind of duty this is, which is what a person
     * filters and sorts by. Mapping between them in one place keeps the next reader from inventing a
     * third vocabulary.
     *
     * A period an authority gave recurs as often as that authority says, whatever the rule says.
     */
    public static function recurrenceFor(string $frequency, ?self $period = null): string
    {
        if ($period?->cycle !== null) {
            return $period->cycle->months() === 12 ? 'annual' : 'periodic';
        }

        return match ($frequency) {
            'year', 'calendar_year', 'fiscal_year' => 'annual',
            'day', 'month', 'quarter', 'half_year', 'fiscal_quarter', 'fiscal_half_year' => 'periodic',
            'per_transaction' => 'event_driven',
            'since_inception' => 'rolling_threshold',
            default => RuleOutcome::rollingMonths($frequency) === null ? 'conditional' : 'rolling_threshold',
        };
    }

    private static function halfYear(CarbonImmutable $day): self
    {
        $first = $day->month <= 6;

        return new self(
            $day->format('Y').'-H'.($first ? '1' : '2'),
            $day->setDate($day->year, $first ? 1 : 7, 1)->startOfDay(),
            $day->setDate($day->year, $first ? 6 : 12, 1)->endOfMonth(),
        );
    }

    /**
     * The entity's own financial year containing this date, or null where none is recorded.
     *
     * Public because a `financial_year_end` deadline is counted from the same window a `fiscal_year`
     * obligation covers. {@see FiscalCalendar} is the one place that says when a company's year opens
     * and closes, so the two cannot come to disagree.
     */
    public static function financialYearOf(CarbonImmutable $day, LegalEntity $entity): ?self
    {
        $year = FiscalCalendar::of($entity)->yearOf($day);

        return $year === null ? null : new self($year->name, $year->from, $year->to->endOfDay());
    }

    /** A quarter or a half of the company's own year, or null where nobody recorded when that opens. */
    private static function partOfTheYear(CarbonImmutable $day, LegalEntity $entity, string $grain): ?self
    {
        $part = FiscalCalendar::of($entity)->periodOf($day, $grain);

        return $part === null ? null : new self($part->name, $part->from, $part->to->endOfDay());
    }

    /**
     * Whether a recurrence this class produced is one the obligation table accepts.
     *
     * A guard against the two vocabularies drifting apart: {@see self::recurrenceFor} returns a
     * string and the column has a CHECK, and a mismatch between them would surface as a database
     * error on a nightly run rather than as a failing test.
     */
    public static function recurrenceIsKnown(string $recurrence): bool
    {
        return in_array($recurrence, LegalObligation::RECURRENCES, true);
    }
}
