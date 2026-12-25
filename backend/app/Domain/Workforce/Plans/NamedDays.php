<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Support\Reading\Folded;
use Carbon\CarbonImmutable;

/**
 * The days a request names on the calendar: a month, a quarter, half a year, a year, or from one to another, in Arabic
 * and in English. What it names without a year, twice, or in a way that is not read here is not taken for anything: it
 * is asked for, with what comes to mind offered. Days to come are when something shall be, and not what figures are of.
 */
final readonly class NamedDays
{
    private const MONTHS = [
        ['january', 'jan', 'يناير', 'كانون الثاني'], ['february', 'feb', 'فبراير', 'شباط'], ['march', 'mar', 'مارس', 'آذار'], ['april', 'apr', 'أبريل', 'إبريل', 'نيسان'],
        ['may', 'مايو', 'أيار'], ['june', 'jun', 'يونيو', 'يونيه', 'حزيران'], ['july', 'jul', 'يوليو', 'يوليه', 'تموز'], ['august', 'aug', 'أغسطس', 'آب'],
        ['september', 'sept', 'sep', 'سبتمبر', 'أيلول'], ['october', 'oct', 'أكتوبر', 'تشرين الأول'], ['november', 'nov', 'نوفمبر', 'تشرين الثاني'], ['december', 'dec', 'ديسمبر', 'كانون الأول'],
    ];

    /** Common words as well, so that alone they are a month only behind a word that says so. */
    private const ALSO_WORDS = ['march', 'may', 'مارس', 'آب', 'نيسان', 'jan', 'mar', 'dec', 'sep', 'oct'];

    private const ORDER = [['first', '1st', 'الأول'], ['second', '2nd', 'الثاني'], ['third', '3rd', 'الثالث'], ['fourth', '4th', 'last', 'الرابع', 'الأخير']];

    private const YEAR = '(20\d\d)(?!\d|[\/.\-]\d)';

    /** What may stand between a month and its year. */
    private const OF = '\s*,?\s*(?:(?:of|in|من|في|the year|year|لعام|لسنه|عام|سنه|العام|السنه)\s+)*';

    private const TO = '\s*(?:to|until|till|through|–|-|الي|حتي)\s*';

    /** In front of a word in Arabic. */
    private const BEFORE = '(?<![\p{L}\p{N}])(?:[وف]?(?:[بك]?ال|لل|[بلك])?)?';

    private const END = '(?![\p{L}\p{N}])';

    /** A part of a month or a year that nobody measures here: `early 2026`, `the first three months of 2026`, `15 January 2026`. */
    private const A_PART = '/(?:(?<!\d)\d{1,2}(?:st|nd|rd|th)?(?: of)?|(?<!\p{L})(?:months?|weeks?|days?|begin\w*|start|end|early|late|mid|middle|since|after|before|اشهر|شهور|اسابيع|اسبوع|ايام|يوم|بدايه|نهايه|مطلع|اوائل|اواخر|منتصف|منذ|بعد|قبل)[\s\-]*(?:of|in|the|year|من|عام|سنه|في)?)\s*$/u';

    /**
     * @param  array{from: string, to: string}|null  $days  where they are plain
     * @param  bool  $asks  whether something is named that is not
     * @param  list<array{from: string, to: string}>  $offers  what may be meant then
     */
    private function __construct(public ?array $days, public bool $asks = false, public array $offers = []) {}

    /** @param  string  $text  folded and in small letters */
    public static function in(string $text, CarbonImmutable $today): self
    {
        [$found, $open, $offers] = [[], false, []];
        $month = self::months();
        $any = '('.implode('|', array_map(static fn (string $one): string => preg_quote($one, '/'), array_keys($month))).')';
        $quarter = '(?:\bq([1-4])|(first|second|third|fourth|last|1st|2nd|3rd|4th) quarter|'.self::BEFORE.'ربع (الاول|الثاني|الثالث|الرابع|الاخير))'.self::END;
        $half = '(?:\bh([12])|(first|second|last|1st|2nd) half|'.self::BEFORE.'نصف (الاول|الثاني|الاخير))'.self::END;
        $spans = static fn (int $year, int $first, int $months): array => [CarbonImmutable::create($year, $first, 1), CarbonImmutable::create($year, $first, 1)->addMonths($months)->subDay()];

        /** @var array<string, \Closure(list<string>): ?array{0: CarbonImmutable, 1: CarbonImmutable}> what is read, the longest first; null: it names no days as it stands */
        $ways = [
            '/(20\d\d-\d\d-\d\d)'.'\s*(?:to|until|till|through|and|–|-|و|الي|حتي)\s*(20\d\d-\d\d-\d\d)/u' => static fn (array $of): ?array => self::isADay($of[1]) && self::isADay($of[2]) && $of[1] <= $of[2] ? [CarbonImmutable::parse($of[1]), CarbonImmutable::parse($of[2])] : null,
            '/'.$quarter.self::OF.self::YEAR.'/u' => static fn (array $of): array => $spans((int) $of[4], 3 * self::number($of, 4) - 2, 3),
            '/(?<![\d\/.\-])(20\d\d)\s*q([1-4])'.self::END.'/u' => static fn (array $of): array => $spans((int) $of[1], 3 * (int) $of[2] - 2, 3),
            '/'.$half.self::OF.self::YEAR.'/u' => static fn (array $of): array => $spans((int) $of[4], 6 * self::number($of, 2) - 5, 6),
            '/'.self::BEFORE.$any.self::END.'(?:'.self::OF.self::YEAR.')?'.self::TO.self::BEFORE.$any.self::END.self::OF.self::YEAR.'/u' => static function (array $of) use ($month): ?array {
                $year = $of[2] !== '' ? (int) $of[2] : (int) $of[4] - ($month[$of[1]] > $month[$of[3]] ? 1 : 0);
                $days = [CarbonImmutable::create($year, $month[$of[1]], 1), CarbonImmutable::create((int) $of[4], $month[$of[3]], 1)->endOfMonth()->startOfDay()];

                return $days[0]->lessThanOrEqualTo($days[1]) ? $days : null;
            },
            '/'.self::BEFORE.$any.self::END.self::OF.self::YEAR.'/u' => static fn (array $of): array => $spans((int) $of[2], $month[$of[1]], 1),
            '/(?<![\d\/.\-])(0?[1-9]|1[0-2])\s?[\/.\-]\s?'.self::YEAR.'/u' => static fn (array $of): array => $spans((int) $of[2], (int) $of[1], 1),
            '/(?<![\d\/.\-])(20\d\d)[\/\-](0?[1-9]|1[0-2])(?![\d\/\-])/u' => static fn (array $of): array => $spans((int) $of[1], (int) $of[2], 1),
            '/(?<![\d\/.\-])(20\d\d)'.self::TO.self::YEAR.'/u' => static fn (array $of): ?array => (int) $of[1] < (int) $of[2] ? [CarbonImmutable::create((int) $of[1], 1, 1), CarbonImmutable::create((int) $of[2], 12, 31)] : null,
            '/(?<![\d\/.\-#$])'.self::YEAR.'/u' => static fn (array $of): array => $spans((int) $of[1], 1, 12),
        ];
        // The day something is wanted by, and the number of a document, are read elsewhere.
        $text = preg_replace(['/(?:by|before|قبل|حتي|بحلول) 20\d\d-\d\d-\d\d/u', '/(?:document|file|contract|no\.?|number|وثيقه|المستند|مستند|الوثيقه|رقم|العقد|عقد)\s*(?:no\.?|رقم)?\s*#?\s*\d{1,12}(?!\d)/u'], ' | ', $text) ?? $text;

        foreach ($ways as $way => $reads) {
            while (preg_match($way, $text, $of, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL) === 1) {
                [$at, $length] = [$of[0][1], strlen($of[0][0])];
                $days = $reads(array_map(static fn (array $one): string => (string) $one[0], $of));

                if ($days !== null && $days[0]->toDateString() <= $today->toDateString()) {
                    // What is not over yet goes to today.
                    $days = ['from' => $days[0]->toDateString(), 'to' => min($days[1]->toDateString(), $today->toDateString())];
                    $isAPart = preg_match(self::A_PART, substr($text, 0, $at)) === 1 || ($way === array_key_last($ways) && ! self::isSaidAsAYear(substr($text, 0, $at), substr($text, $at + $length)));
                    $isAPart ? [$open, $offers[]] = [true, $days] : $found[] = $days;
                } elseif ($days === null) {
                    $open = true;
                }

                $text = substr_replace($text, ' | ', $at, $length);
            }
        }

        // Named without a year: the last two that have begun are offered.
        foreach ([
            '/'.$quarter.'/u' => static fn (array $of): array => [3 * self::number($of, 4) - 2, 3], '/'.$half.'/u' => static fn (array $of): array => [6 * self::number($of, 2) - 5, 6],
            '/'.self::BEFORE.$any.self::END.'/u' => static fn (array $of): array => [$month[$of[1]], 1],
        ] as $way => $reads) {
            preg_match_all($way, $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

            foreach ($all as $of) {
                $said = array_map(static fn (array $one): string => (string) $one[0], $of);

                // `last quarter` is the one before this, and read as such.
                if ($said[0] === 'last quarter' || in_array($said[1], self::alsoWords(), true) && preg_match('/(?:\b(?:for|in|of|during|since|last|month of)|في|خلال|شهر|لشهر|من|عن)\s*$/u', substr($text, 0, $of[0][1])) !== 1) {
                    continue;
                }

                [$first, $months] = $reads($said);
                $year = $today->year - (CarbonImmutable::create($today->year, $first, 1)->greaterThan($today) ? 1 : 0);
                $open = true;

                foreach ([$year, $year - 1] as $one) {
                    $days = $spans($one, $first, $months);
                    $offers[] = ['from' => $days[0]->toDateString(), 'to' => min($days[1]->toDateString(), $today->toDateString())];
                }
            }
        }

        // Any other date with its year in figures, and a month told by its number.
        $open = $open || preg_match('/(?<!\d)(?:\d{1,2}[\/.\-]\d{1,2}[\/.\-]20\d\d|20\d\d[\/.\-]\d{1,2}[\/.\-]\d{1,2})(?!\d)/u', $text) === 1 || preg_match('/(?:شهر|\bmonth) (?:0?[1-9]|1[0-2])(?!\d)/u', $text) === 1;
        $found = array_values(array_unique($found, SORT_REGULAR));

        return $open || count($found) > 1 ? new self(null, true, array_slice(array_values(array_unique([...$found, ...$offers], SORT_REGULAR)), 0, 4)) : new self($found[0] ?? null);
    }

    /** What these days are called, where they are a whole month or year, and otherwise from when to when. @return array{en: string, ar: string} */
    public static function called(array $days): array
    {
        [$from, $to] = [CarbonImmutable::parse($days['from']), CarbonImmutable::parse($days['to'])];
        $form = match (true) {
            $from->day === 1 && $from->isSameMonth($to) => 'F Y',
            $from->day === 1 && $from->month === 1 && $from->year === $to->year && $to->month === 12 => 'Y',
            default => null,
        };
        $in = static fn (string $locale): string => $form !== null ? $from->locale($locale)->translatedFormat($form) : $from->locale($locale)->translatedFormat('j F Y').' – '.$to->locale($locale)->translatedFormat('j F Y');

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }

    /** A number that could be a year is one where a word says so or nothing is counted by it. */
    private static function isSaidAsAYear(string $before, string $behind): bool
    {
        return preg_match('/(?:\b(?:for|in|of|during|from|year)|عام|سنه|العام|السنه|في|خلال|من|عن|(?<!\p{L})و?[لب])\s*$/u', $before) === 1 && preg_match('/^\s*(?:$|[^\s\p{L}\p{N}]|(?:in|for|at|with|and|please|في|ل|مع|و))/u', $behind) === 1
            || preg_match('/^\s*(?:$|[.,;:!?؟،؛])/u', $behind) === 1;
    }

    private static function isADay(string $day): bool
    {
        return checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4));
    }

    /** @param  list<string>  $of  a figure, a word in English or one in Arabic */
    private static function number(array $of, int $last): int
    {
        if ($of[1] !== '') {
            return (int) $of[1];
        }

        $word = $of[2] !== '' ? $of[2] : $of[3];
        $at = (int) array_find_key(self::ORDER, static fn (array $some): bool => in_array($word, array_map(self::low(...), $some), true));

        return min($last, $at + 1);
    }

    /** @return array<string, int> by the name as it is searched, the longest first */
    private static function months(): array
    {
        $all = [];

        foreach (self::MONTHS as $at => $names) {
            foreach ($names as $name) {
                $all[self::low($name)] = $at + 1;
            }
        }

        uksort($all, static fn (string $one, string $other): int => strlen($other) <=> strlen($one));

        return $all;
    }

    /** @return list<string> */
    private static function alsoWords(): array
    {
        return array_map(self::low(...), self::ALSO_WORDS);
    }

    private static function low(string $word): string
    {
        return mb_strtolower(Folded::text($word));
    }
}
