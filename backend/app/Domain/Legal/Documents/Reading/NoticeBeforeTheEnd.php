<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

use App\Domain\Support\Reading\DatesInText;
use App\Domain\Support\Reading\Folded;
use Carbon\CarbonImmutable;

/**
 * How long before its end a contract has to be told that it will not go on, where the passage says
 * so in as many words: "ninety (90) days written notice before the end of the term".
 *
 * A length and what it is counted back from, and nothing else. A length of working days is left
 * alone, and so is a sentence that states two lengths, or has a figure in it that could not be read:
 * which one is meant is for its reader.
 */
final readonly class NoticeBeforeTheEnd
{
    public const DAYS = 'days';

    public const MONTHS = 'months';

    /** @var list<string> */
    public const UNITS = [self::DAYS, self::MONTHS];

    private const WORDS = [
        'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'six' => 6, 'nine' => 9, 'twelve' => 12,
        'ten' => 10, 'fourteen' => 14, 'fifteen' => 15, 'twenty' => 20, 'thirty' => 30, 'forty-five' => 45, 'sixty' => 60, 'ninety' => 90,
        'شهرين' => 2, 'ثلاثه' => 3, 'ثلاث' => 3, 'اربعه' => 4, 'سته' => 6, 'تسعه' => 9,
        'عشره' => 10, 'خمسه عشر' => 15, 'عشرين' => 20, 'ثلاثين' => 30, 'خمسه واربعين' => 45, 'ستين' => 60, 'تسعين' => 90, 'مايه وعشرين' => 120,
    ];

    /** What the length is counted back from, where the passage names it and not a date. */
    private const END = '(?:the\s+)?(?:\S+\s+){0,3}?(?:end|expiry|expiration|termination|renewal|anniversary)\b';

    private const END_AR = '(?:تاريخ\s+)?(?:انتهاء|انتهايه|انتهايها|نهايه|انقضاء|تجديد)';

    private function __construct(
        public int $count,
        public string $unit,
        /** The day it is counted back from, where the passage itself names one. */
        public ?string $before,
    ) {}

    public static function in(string $passage): ?self
    {
        if (str_contains($passage, DocumentText::LEFT_OUT)) {
            return null;
        }

        $text = preg_replace('/\s+/u', ' ', Folded::text($passage)) ?? '';
        $words = implode('|', array_map(static fn (string $word): string => preg_quote($word, '/'), array_keys(self::WORDS)));
        $length = '(?:(?<word>'.$words.')\s*)?\(?\s*(?<digits>\d{1,3})?\s*\)?\s*';
        $found = [];

        foreach ([
            '/(?<![\p{L}\d])'.$length."(?<kind>working |business |calendar )?(?<unit>days?|months?)['’]?(?:\s+\S+){0,8}?\s+(?:before|prior\s+to)\s+(?=(?<rest>.{0,60}))/ui",
            '/(?<![\p{L}\d])(?:ب|ل)?(?:مده\s+)?(?:لا\s+تقل\s+عن\s+)?'.$length.'(?<unit>يوما?|ايام|شهرا?|اشهر|شهور)?(?<kind>\s+عمل)?(?:\s+\S+){0,4}?\s+(?:قبل|من)\s+(?=(?<rest>.{0,60}))/ui',
            '/قبل\s+(?<rest>'.self::END_AR.'(?:\s+\S+){0,4}?)\s+ب(?:مده\s+)?(?:لا\s+تقل\s+عن\s+)?'.$length.'(?<unit>يوما?|ايام|شهرا?|اشهر|شهور)?(?<kind>\s+عمل)?/ui',
        ] as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER) === false) {
                continue;
            }

            foreach ($matches as $m) {
                $one = self::read($m);

                if ($one !== null) {
                    $found[$one->count.$one->unit] ??= $one;
                }
            }
        }

        return count($found) === 1 ? reset($found) : null;
    }

    /** The last day to say so, counted back from this day. */
    public function countedFrom(string $end): string
    {
        $day = CarbonImmutable::parse($end);

        return ($this->unit === self::DAYS ? $day->subDays($this->count) : $day->subMonthsNoOverflow($this->count))->toDateString();
    }

    /** @param  array<int|string, string>  $m */
    private static function read(array $m): ?self
    {
        $word = mb_strtolower($m['word'] ?? '');
        $digits = $m['digits'] ?? '';
        $spelled = self::WORDS[$word] ?? 0;
        $unit = $word === 'شهرين' ? 'شهر' : mb_strtolower($m['unit'] ?? '');
        // "A month before", which Arabic says with the word for a month and no number.
        $count = $digits !== '' ? (int) $digits : ($spelled === 0 && $unit === 'شهر' ? 1 : $spelled);
        $rest = trim($m['rest'] ?? '');

        // "Sixty (30) days" contradicts itself, and a day of work is not a day of the calendar.
        if ($count === 0 || $unit === '' || ($digits !== '' && $spelled !== 0 && $spelled !== $count)
            || preg_match('/working|business|عمل/ui', $m['kind'] ?? '') === 1) {
            return null;
        }

        $dates = DatesInText::in($rest);
        $before = $dates !== [] && $dates[0]['at'] <= 24 && ! $dates[0]['ambiguous'] ? $dates[0]['date'] : null;

        if ($before === null && preg_match('/^(?:'.self::END.'|'.self::END_AR.')/ui', $rest) !== 1) {
            return null;
        }

        return new self($count, preg_match('/^(?:day|يوم|ايام)/ui', $unit) === 1 ? self::DAYS : self::MONTHS, $before);
    }
}
