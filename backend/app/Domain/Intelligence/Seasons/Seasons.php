<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Seasons;

use Carbon\CarbonImmutable;
use IntlCalendar;

/**
 * When the seasons of trade fall in any year: Ramadan and the two feasts by the calendar of Umm al-Qura, national days,
 * and the days shops all over make into sales.
 *
 * It says when a season is and nothing of what it does. No day here is a public holiday by law: those are recorded with
 * their source in the legal calendar. The days of the moon are reckoned, and where it is looked for they may fall one
 * day earlier or later.
 */
final class Seasons
{
    /** Month and day of the first and the last, and the year from which it is kept on these days. */
    private const array NATIONAL = [
        ['national_kw', 'KW', '02-25', '02-26', 1963], ['founding_sa', 'SA', '02-22', '02-22', 2022], ['national_sa', 'SA', '09-23', '09-23', 1965], ['national_ae', 'AE', '12-02', '12-03', 1971],
        ['national_qa', 'QA', '12-18', '12-18', 2007], ['national_bh', 'BH', '12-16', '12-17', 1971], ['national_om', 'OM', '11-20', '11-21', 2025],
    ];

    /** Month and day by the moon of the first and the last. Ramadan ends where the next month begins. */
    private const array BY_THE_MOON = [['ramadan', 9, 1, 10, 0], ['ramadan_last_ten', 9, 21, 10, 0], ['fitr', 10, 1, 10, 3], ['adha', 12, 9, 12, 13]];

    /**
     * What touches these days, in the order it begins.
     *
     * @param  list<string>|null  $countries  null leaves nothing out; otherwise only what is kept in one of them, and what is kept everywhere
     * @return list<Season>
     */
    public static function between(string $from, string $to, ?array $countries = null): array
    {
        $found = [];

        for ($year = (int) substr($from, 0, 4) - 1; $year <= (int) substr($to, 0, 4) + 1; $year++) {
            array_push($found, ...self::ofYear($year));
        }

        $found = array_values(array_filter($found, static fn (Season $one): bool => $one->touches($from, $to) && ($countries === null || $one->countries === [] || array_intersect($one->countries, $countries) !== [])));
        usort($found, static fn (Season $one, Season $other): int => [$one->from, $one->to, $one->key] <=> [$other->from, $other->to, $other->key]);

        return $found;
    }

    /** @return list<Season> those that begin in this year of the common calendar */
    public static function ofYear(int $year): array
    {
        $found = [];

        foreach (self::NATIONAL as [$key, $country, $first, $last, $since]) {
            if ($year >= $since) {
                $found[] = new Season($key, Season::NATIONAL, "{$year}-{$first}", "{$year}-{$last}", [$country]);
            }
        }

        // The Friday after the fourth Thursday of November, with the Monday that follows it.
        $friday = CarbonImmutable::create($year, 11, 1)->firstOfMonth(CarbonImmutable::THURSDAY)->addWeeks(3)->addDay();
        $found[] = new Season('singles_day', Season::SALES, "{$year}-11-11", "{$year}-11-11");
        $found[] = new Season('white_friday', Season::SALES, $friday->toDateString(), $friday->addDays(3)->toDateString());
        $found[] = new Season('twelve_twelve', Season::SALES, "{$year}-12-12", "{$year}-12-12");

        // A year of the moon is shorter, so one season can begin twice in a year of the sun.
        $moon = (int) floor(($year - 622) * 33 / 32);

        for ($at = $moon - 1; $at <= $moon + 2; $at++) {
            foreach (self::BY_THE_MOON as [$key, $month, $day, $lastMonth, $lastDay]) {
                $from = self::day($at, $month, $day);

                if ((int) $from->year === $year) {
                    $to = $lastDay === 0 ? self::day($at, $lastMonth, 1)->subDay() : self::day($at, $lastMonth, $lastDay);
                    $found[] = new Season($key, Season::FAITH, $from->toDateString(), $to->toDateString(), isBySighting: true);
                }
            }
        }

        return $found;
    }

    private static function day(int $year, int $month, int $day): CarbonImmutable
    {
        $calendar = IntlCalendar::createInstance('UTC', 'en@calendar=islamic-umalqura');
        $calendar->clear();
        $calendar->set($year, $month - 1, $day);

        return CarbonImmutable::createFromTimestampUTC((int) ($calendar->getTime() / 1000));
    }
}
