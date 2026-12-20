<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

/**
 * How often a cost repeats, and how regular it has to be before anyone says so.
 *
 * V3 §35 asks for recurring expenses. The hard part is not the projection — a monthly cost repeats
 * monthly — it is deciding that a sequence of payments *is* a monthly cost rather than a series of
 * unrelated charges that happen to be a few weeks apart. Get that wrong in the permissive direction
 * and the forecast grows an outflow nobody owes; get it wrong in the strict direction and the rent
 * is missing. Both are wrong, and §58 forbids fabricating a forecast more firmly than it forbids an
 * incomplete one, so the bands here are narrow and the rules below are all conjunctions.
 *
 * Each cadence is a band of days, a label, and the figure a projection steps by. The bands do not
 * touch: nine days apart is not weekly and it is not fortnightly, and a cost that arrives at nine-day
 * intervals is not recurring in any sense a cash statement can use.
 */
final class Cadence
{
    public const WEEKLY = 'weekly';

    public const FORTNIGHTLY = 'fortnightly';

    public const MONTHLY = 'monthly';

    public const QUARTERLY = 'quarterly';

    public const HALF_YEARLY = 'half_yearly';

    public const YEARLY = 'yearly';

    /**
     * Lowest interval, highest interval, and the period a projection steps by.
     *
     * The monthly band is 27 to 35 days because a calendar month is 28 to 31 and a bill dated by
     * hand drifts a few days either side. A projection steps by a fixed number of days rather than
     * by a calendar month, which puts a long-running monthly series a day or two off its real date
     * by the end of a year — acceptable in a cash statement bucketed by week or month, and reported
     * as an assumption rather than presented as a date somebody promised.
     *
     * @var array<string, array{0: int, 1: int, 2: int}>
     */
    private const BANDS = [
        self::WEEKLY => [6, 8, 7],
        self::FORTNIGHTLY => [13, 16, 14],
        self::MONTHLY => [27, 35, 30],
        self::QUARTERLY => [85, 95, 91],
        self::HALF_YEARLY => [175, 190, 182],
        self::YEARLY => [355, 375, 365],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::BANDS);
    }

    /**
     * Which cadence a sequence of intervals is, or null if it is not one.
     *
     * Every interval must fall inside one band — not the average of them, and not most of them.
     * An average hides the series that arrived monthly for a year and then twice in a week, and
     * "most of them" has no honest threshold. A cost that skipped a month is not monthly for the
     * purposes of a figure somebody is going to act on; it is reported as irregular and left out.
     *
     * @param  list<int>  $intervals  days between consecutive occurrences, in order
     */
    public static function of(array $intervals): ?string
    {
        if ($intervals === []) {
            return null;
        }

        foreach (self::BANDS as $cadence => [$low, $high]) {
            $fits = true;

            foreach ($intervals as $interval) {
                if ($interval < $low || $interval > $high) {
                    $fits = false;

                    break;
                }
            }

            if ($fits) {
                return $cadence;
            }
        }

        return null;
    }

    /** The number of days a projection of this cadence steps by. */
    public static function periodDays(string $cadence): int
    {
        return self::BANDS[$cadence][2] ?? 0;
    }

    /**
     * How long a series of this cadence may go quiet before it is treated as finished.
     *
     * Half a period of grace. A monthly cost last seen 40 days ago is still a monthly cost whose
     * bill is late or not yet mirrored; one last seen 70 days ago has stopped, and projecting it
     * forward would put money in the statement for a contract that may well have ended.
     */
    public static function staleAfterDays(string $cadence): int
    {
        return (int) ceil(self::periodDays($cadence) * 3 / 2);
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function labels(): array
    {
        return [
            self::WEEKLY => ['en' => 'Weekly', 'ar' => 'أسبوعي'],
            self::FORTNIGHTLY => ['en' => 'Fortnightly', 'ar' => 'كل أسبوعين'],
            self::MONTHLY => ['en' => 'Monthly', 'ar' => 'شهري'],
            self::QUARTERLY => ['en' => 'Quarterly', 'ar' => 'ربع سنوي'],
            self::HALF_YEARLY => ['en' => 'Half-yearly', 'ar' => 'نصف سنوي'],
            self::YEARLY => ['en' => 'Yearly', 'ar' => 'سنوي'],
        ];
    }
}
