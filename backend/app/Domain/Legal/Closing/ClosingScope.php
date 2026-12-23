<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use Carbon\CarbonImmutable;

/**
 * The three spans a company closes over, and the exact bounds each one resolves to — V4 §12 R12.2.
 *
 * The owner's §12 names three closes (Monthly, Quarterly, Annual) and the normative text calls them
 * "scoped closing workspaces for month/quarter/year". One vocabulary, declared here, and a `scope`
 * column with a CHECK against it.
 *
 * ## Why this is not `DateRange`
 *
 * `DateRange`'s presets (in `Domain\Analytics\Support`) are calendar-anchored: `this_quarter`
 * calls `firstOfQuarter()` and `this_year` calls `startOfYear()`. That is right for an analytics
 * question — "how are we doing this quarter" means the calendar quarter a reader is living in —
 * and wrong for a close, because a company whose fiscal year opens in April closes a quarter
 * running April to June. Those two answers differ by a month on both ends, which is three months
 * of revenue in the wrong period and a filing window that does not exist.
 *
 * So the bounds are resolved from the **fiscal anchor** rather than from the calendar, and this
 * class takes the anchor as an argument rather than reading it: {@see FiscalAnchor} is what finds
 * it, and what refuses when the entity has not recorded one.
 *
 * ## A month is a month
 *
 * `month` is the one scope whose bounds the anchor cannot move. November runs from the 1st to the
 * 30th whatever month the fiscal year opens in, so `month` resolves without an anchor at all — and
 * that is why `legal_closing_periods.fiscal_year_start_month` is nullable. What the anchor *does*
 * change for a month is its **label**: the fifth month of a year opening in April is November, and
 * a company reporting "period 8" means something a calendar month number does not. The label
 * carries the fiscal year the month falls in for that reason.
 *
 * ## A fiscal year that opens on a day its month may not have
 *
 * An anchor of 29 February, or of the 31st of a 30-day month, is resolved by clamping to the last
 * day the month has. That is what every calendar does with it, and `ObligationPeriod` already does
 * it in those words — stated in both places rather than left for a date library to decide quietly,
 * because the alternative (Carbon rolling into the next month) moves a fiscal year's opening by a
 * day and nobody would see it.
 */
final class ClosingScope
{
    public const MONTH = 'month';

    public const QUARTER = 'quarter';

    public const YEAR = 'year';

    /** @var list<string> */
    public const ALL = [self::MONTH, self::QUARTER, self::YEAR];

    /** Does the scope's span depend on where the fiscal year opens? */
    public static function needsAnAnchor(string $scope): bool
    {
        return $scope !== self::MONTH;
    }

    public static function exists(string $scope): bool
    {
        return in_array($scope, self::ALL, true);
    }

    /**
     * The scope's bilingual name, for a screen that lists what can be closed.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function describe(string $scope): ?array
    {
        return match ($scope) {
            self::MONTH => ['Month', 'شهر'],
            self::QUARTER => ['Quarter', 'ربع سنة'],
            self::YEAR => ['Year', 'سنة'],
            default => null,
        };
    }

    /**
     * The span of this scope containing `$day`, under `$anchor`.
     *
     * Returns null for an unknown scope, and for a scope that needs an anchor when none was
     * recorded — never a calendar fallback. §1 forbids inventing the date an obligation starts and
     * a fiscal year assumed to begin in January is that invention with a close hanging off it.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, label: string}|null
     */
    public static function containing(string $scope, CarbonImmutable $day, ?FiscalAnchor $anchor): ?array
    {
        if (! self::exists($scope)) {
            return null;
        }

        if ($anchor === null && self::needsAnAnchor($scope)) {
            return null;
        }

        $day = $day->startOfDay();

        return match ($scope) {
            self::MONTH => self::month($day, $anchor),
            self::QUARTER => self::quarter($day, $anchor),
            default => self::year($day, $anchor),
        };
    }

    /**
     * The last whole year before this day, or null where nobody recorded when the year opens.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, label: string}|null
     */
    public static function yearBefore(CarbonImmutable $day, ?FiscalAnchor $anchor): ?array
    {
        $now = self::containing(self::YEAR, $day, $anchor);

        return $now === null ? null : self::containing(self::YEAR, $now['start']->subDay(), $anchor);
    }

    /**
     * @return array{start: CarbonImmutable, end: CarbonImmutable, label: string}
     */
    private static function month(CarbonImmutable $day, ?FiscalAnchor $anchor): array
    {
        $start = $day->startOfMonth();

        /*
         * The label names the fiscal year the month falls in where there is one, because a company
         * whose year opens in April calls November "FY2026 November" and a reader comparing two
         * closes needs to know which year's November they are looking at. With no anchor the month
         * stands on its own — which is honest: nobody has said what year this business reports on.
         */
        $label = $anchor === null
            ? $start->format('Y-m')
            : 'FY'.self::fiscalYearOpening($start, $anchor)->format('Y').'-'.$start->format('m');

        return [
            'start' => $start,
            'end' => $start->endOfMonth()->startOfDay(),
            'label' => $label,
        ];
    }

    /**
     * @return array{start: CarbonImmutable, end: CarbonImmutable, label: string}
     */
    private static function quarter(CarbonImmutable $day, ?FiscalAnchor $anchor): array
    {
        // Guaranteed non-null by `containing()`; restated for the type checker rather than
        // defaulted, because a default here would be the January assumption by another route.
        $anchor = $anchor ?? throw new \LogicException('A fiscal quarter needs an anchor.');

        $opens = self::fiscalYearOpening($day, $anchor);

        /*
         * Which of the four. `diffInMonths` on the opening is not enough on its own: a year opening
         * on the 15th means the first quarter runs from the 15th of month 1 to the day before the
         * 15th of month 4, so the comparison is against the *quarter boundaries* rather than
         * against whole months from the start of the month.
         */
        $index = 0;

        for ($q = 3; $q >= 1; $q--) {
            if (! $day->lessThan(self::addMonths($opens, $q * 3, $anchor))) {
                $index = $q;

                break;
            }
        }

        $start = self::addMonths($opens, $index * 3, $anchor);
        $end = self::addMonths($opens, ($index + 1) * 3, $anchor)->subDay();

        return [
            'start' => $start,
            'end' => $end,
            'label' => 'FY'.$opens->format('Y').'-Q'.($index + 1),
        ];
    }

    /**
     * @return array{start: CarbonImmutable, end: CarbonImmutable, label: string}
     */
    private static function year(CarbonImmutable $day, ?FiscalAnchor $anchor): array
    {
        $anchor = $anchor ?? throw new \LogicException('A fiscal year needs an anchor.');

        $opens = self::fiscalYearOpening($day, $anchor);

        return [
            'start' => $opens,
            'end' => self::addMonths($opens, 12, $anchor)->subDay(),
            'label' => 'FY'.$opens->format('Y'),
        ];
    }

    /**
     * The opening of the fiscal year containing `$day`.
     *
     * Named for the *calendar year the fiscal year opens in*, which is the convention
     * `ObligationPeriod::financialYearOf()` already uses — a year opening April 2026 is FY2026,
     * whichever year it ends in. Two conventions for this in one codebase would mean two screens
     * disagreeing about which year a close belongs to.
     */
    private static function fiscalYearOpening(CarbonImmutable $day, FiscalAnchor $anchor): CarbonImmutable
    {
        $opensThisYear = self::on($day->year, $anchor->month, $anchor->day);

        return $day->lessThan($opensThisYear) ? self::on($day->year - 1, $anchor->month, $anchor->day) : $opensThisYear;
    }

    /**
     * `$from` plus `$months`, keeping the anchor's day-of-month rather than Carbon's.
     *
     * `addMonths()` on the 31st of January answers the 3rd of March, because it adds to the month
     * and lets the day overflow. For a fiscal quarter that silently moves the boundary and puts
     * two days in two periods at once. Rebuilding the date from the anchor and clamping is the only
     * form that keeps the quarters abutting.
     */
    private static function addMonths(CarbonImmutable $from, int $months, FiscalAnchor $anchor): CarbonImmutable
    {
        // `$from` is always a fiscal opening, so its month is the anchor's and the offset can be
        // counted from it directly. `$months` is 0, 3, 6, 9 or 12 — never negative — so `intdiv`
        // rounds the way this needs without a sign case.
        $zeroBased = ($from->month - 1) + $months;

        return self::on(
            $from->year + intdiv($zeroBased, 12),
            ($zeroBased % 12) + 1,
            $anchor->day,
        );
    }

    /** A date, with the day clamped to the days the month actually has. */
    private static function on(int $year, int $month, int $day): CarbonImmutable
    {
        $first = CarbonImmutable::create($year, $month, 1)?->startOfDay()
            ?? throw new \LogicException("No such month: {$year}-{$month}.");

        return $first->setDay(min($day, $first->daysInMonth));
    }
}
