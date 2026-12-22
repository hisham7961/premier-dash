<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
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
    public const CALENDAR = ['day', 'month', 'quarter', 'half_year', 'year', 'calendar_year', 'fiscal_year'];

    private function __construct(
        public string $key,
        public ?CarbonImmutable $start,
        public ?CarbonImmutable $end,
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
            'since_inception', 'per_transaction' => self::once(),
            default => RuleOutcome::rollingMonths($frequency) === null ? null : self::once(),
        };
    }

    /**
     * The recurrence this frequency amounts to, in the vocabulary the obligation column holds.
     *
     * The two vocabularies are deliberately different. A rule's `frequency` says how often the law
     * asks; an obligation's `recurrence` says what kind of duty this is, which is what a person
     * filters and sorts by. Mapping between them in one place keeps the next reader from inventing a
     * third vocabulary.
     */
    public static function recurrenceFor(string $frequency): string
    {
        return match ($frequency) {
            'year', 'calendar_year', 'fiscal_year' => 'annual',
            'day', 'month', 'quarter', 'half_year' => 'periodic',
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
     * The entity's own fiscal year containing this date, labelled by the year it opens in.
     *
     * A fiscal year starting 1 April and containing 20 December 2026 runs from 2026-04-01 to
     * 2027-03-31 and is keyed `FY2026`. Labelling by the opening year rather than the closing one is
     * a choice, not a standard — jurisdictions differ — so it is written down here and nowhere else,
     * and the period's own start and end carry the fact of the matter.
     */
    /**
     * The entity's own financial year containing this date, or null where none is recorded.
     *
     * Public because a `financial_year_end` deadline anchor needs the same window this places around
     * a `fiscal_year` obligation, and two implementations of "when does this company's year end"
     * would eventually disagree — with a filing deadline hanging off whichever one the caller
     * happened to use.
     */
    public static function financialYearOf(CarbonImmutable $day, LegalEntity $entity): ?self
    {
        $fact = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind(LegalFactKey::FISCAL_PERIOD)
            ->authoritative()
            ->effectiveOn($day)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if (! $fact instanceof LegalEntityFact) {
            return null;
        }

        /** @var array<string, mixed> $value */
        $value = is_array($fact->value) ? $fact->value : [];
        $month = $value['start_month'] ?? null;
        $dayOfMonth = $value['start_day'] ?? null;

        if (! self::isWholeNumber($month) || ! self::isWholeNumber($dayOfMonth)) {
            return null;
        }

        $month = (int) $month;
        $dayOfMonth = (int) $dayOfMonth;

        if ($month < 1 || $month > 12 || $dayOfMonth < 1 || $dayOfMonth > 31) {
            return null;
        }

        $opensThisYear = $day->setDate($day->year, $month, 1)->startOfDay();

        // A fiscal year opening on the 31st of a 30-day month: the recorded day does not exist in
        // that month. Clamping to the month's last day is what every calendar does with it, and it
        // is stated here rather than left to the date library to decide silently.
        $opensThisYear = $opensThisYear->setDay(min($dayOfMonth, $opensThisYear->daysInMonth));

        $opens = $day->lessThan($opensThisYear) ? $opensThisYear->subYear() : $opensThisYear;

        return new self(
            'FY'.$opens->format('Y'),
            $opens,
            $opens->addYear()->subDay()->endOfDay(),
        );
    }

    private static function isWholeNumber(mixed $value): bool
    {
        return is_int($value) || (is_string($value) && preg_match('/^\d{1,2}$/', trim($value)) === 1);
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
