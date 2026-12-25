<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Support\Reading\Folded;
use Carbon\CarbonImmutable;

/**
 * A request as it is read by rules, in Arabic and in English: the same word however it is written, with or without the
 * article in front of it. It finds words and says where they stand. What they mean is said by {@see Asked}.
 */
final class WordsOfARequest
{
    /** How a country is called beside its name in the language data. */
    private const ALSO = [
        'SA' => ['saudi', 'saudi arabia', 'ksa', 'السعودية'], 'AE' => ['uae', 'emirates', 'الإمارات'], 'US' => ['usa', 'united states', 'america', 'أمريكا', 'الولايات المتحدة'],
        'GB' => ['uk', 'britain', 'england', 'بريطانيا'], 'OM' => ['سلطنة عمان'], 'TR' => ['turkey', 'تركيا'], 'KR' => ['south korea', 'كوريا الجنوبية'],
    ];

    /** In Arabic the name of the country is a common word as well: `مالي` is what has to do with money. */
    private const NOT_BY_NAME = ['ML'];

    private const RANGES = [
        'last_month' => ['last month', 'previous month', 'الشهر الماضي', 'الشهر السابق'], 'this_month' => ['this month', 'هذا الشهر', 'الشهر الحالي'],
        'last_quarter' => ['last quarter', 'الربع الماضي', 'الربع السابق'], 'this_quarter' => ['this quarter', 'هذا الربع', 'الربع الحالي'],
        'last_year' => ['last year', 'السنة الماضية', 'العام الماضي'], 'this_year' => ['this year', 'هذه السنة', 'هذا العام', 'السنة الحالية'],
        'last_week' => ['last week', 'الأسبوع الماضي'], 'this_week' => ['this week', 'هذا الأسبوع'], 'yesterday' => ['yesterday', 'أمس'],
        'last_7_days' => ['last 7 days', 'آخر 7 أيام'], 'last_30_days' => ['last 30 days', 'آخر 30 يوم'], 'last_90_days' => ['last 90 days', 'آخر 90 يوم'], 'last_365_days' => ['last 365 days', 'آخر 365 يوم'],
    ];

    private const URGENT = ['urgent', 'urgently', 'asap', 'right away', 'immediately', 'عاجل', 'فورا', 'مستعجل', 'ضروري'];

    /** @var array<string, list<string>>|null */
    private static ?array $places = null;

    public readonly string $language;

    private readonly Folded $folded;

    /** Folded, in small letters: what is searched. As long as the folded text, so that a place in one is a place in the other. */
    private readonly string $low;

    public function __construct(string $request)
    {
        $this->folded = Folded::of(trim(preg_replace('/\s+/u', ' ', $request) ?? $request));
        $low = mb_strtolower($this->folded->text);
        $this->low = strlen($low) === strlen($this->folded->text) ? $low : $this->folded->text;
        $this->language = preg_match_all('/\p{Arabic}/u', $this->low) >= preg_match_all('/\p{Latin}/u', $this->low) ? 'ar' : 'en';
    }

    /**
     * Where one of these stands, the first of them, or null. A word is the beginning of one: `launch` stands in `launching`.
     *
     * @return array{0: int, 1: int}|null the first byte and the byte behind the whole word
     */
    public function find(string $word, bool $whole = false): ?array
    {
        $word = preg_quote(mb_strtolower(Folded::text($word)), '/');

        return preg_match('/(?<![\p{L}\p{N}])(?:[وف]?(?:[بك]?ال|لل|[بلك])?)?('.$word.($whole ? ')(?![\p{L}\p{N}])/u' : '[\p{L}\p{N}]*)/u'), $this->low, $at, PREG_OFFSET_CAPTURE) === 1
            ? [$at[0][1], $at[0][1] + strlen($at[0][0])] : null;
    }

    /** @param  list<string>  $words */
    public function weight(array $words): int
    {
        return array_sum(array_map(fn (string $one): int => $this->find($one) === null ? 0 : mb_strlen($one), $words));
    }

    /** @param  list<string>  $words */
    public function says(array $words): bool
    {
        return array_any($words, fn (string $one): bool => $this->find($one, true) !== null);
    }

    /** @return list<string> the countries that are named, by their two letters, in the order they are named in */
    public function countries(): array
    {
        $found = [];

        foreach (self::places() as $code => $names) {
            foreach ($names as $name) {
                if (($at = $this->find($name, true)) !== null) {
                    $found[$code] = $at[0];
                    break;
                }
            }
        }

        asort($found);

        return array_keys($found);
    }

    /** What is asked about: what stands behind the first of these words, up to where, when or by when. */
    public function behind(array $words): ?string
    {
        $at = array_filter(array_map(fn (string $one): ?array => $this->find($one), $words));

        if ($at === []) {
            return null;
        }

        usort($at, static fn (array $one, array $other): int => $one[0] <=> $other[0] ?: $other[1] <=> $one[1]);
        $from = $at[0][1];
        $until = strlen($this->low);

        foreach (self::places() as $names) {
            foreach ($names as $name) {
                $place = $this->find($name, true);
                $place !== null && $place[0] >= $from && $until = min($until, $place[0]);
            }
        }

        $part = substr($this->low, $from, $until - $from);
        // Where a sentence ends, a day is named or something else is asked for, the matter ends too.
        $part = preg_split('/[.,;:!؟?،؛\n]| (?:by|within|before|and then|please|last|this|next|خلال|قبل|ثم|من فضلك|الشهر|الربع|هذا|هذه) /u', $part)[0] ?? $part;
        $part = preg_replace('/ (?:in|into|to|at|for|في|الي|ل|داخل)(?: the| ال)?\s*$/u', '', rtrim($part)) ?? $part;
        $lead = preg_match('/^\s*(?:(?:a|an|the|of|our|for|with|about|من|عن)\s+)*/u', $part, $before) === 1 ? strlen($before[0]) : 0;
        $said = trim($this->folded->cut($from + $lead, max(0, strlen($part) - $lead)), " \t-\"'«»");

        // `a new brand` says that it is a launch, and not of what.
        $left = array_reduce($words, static fn (string $of, string $one): string => str_replace(mb_strtolower(Folded::text($one)), '', $of), mb_strtolower(Folded::text($said)));

        return mb_strlen(trim($left)) < 3 ? null : mb_substr($said, 0, 160);
    }

    /** @return array<string, string>|null `range`, or `from` and `to` */
    public function period(): ?array
    {
        if (preg_match('/(?:\bq([1-4])|الربع (الاول|الثاني|الثالث|الرابع))(?: (?:of|من|لعام|لسنه|عام|سنه))?\s*(20\d\d)/u', $this->low, $of) === 1) {
            $number = $of[1] !== '' ? (int) $of[1] : 1 + (int) array_search($of[2], ['الاول', 'الثاني', 'الثالث', 'الرابع'], true);
            $from = CarbonImmutable::create((int) $of[3], $number * 3 - 2, 1);

            return ['from' => $from->toDateString(), 'to' => $from->addMonths(3)->subDay()->toDateString()];
        }

        $range = array_find_key(self::RANGES, fn (array $words): bool => $this->says($words));

        return $range === null ? null : ['range' => $range];
    }

    public function isUrgent(): bool
    {
        return $this->says(self::URGENT);
    }

    /** The day it is wanted by, where one is named: a date, or so many days from today. */
    public function dueOn(CarbonImmutable $today): ?string
    {
        if (preg_match('/(?:by|before|until|قبل|حتي|بحلول) (20\d\d-\d\d-\d\d)/u', $this->low, $of) === 1) {
            return $of[1];
        }

        return preg_match('/(?:within|in|خلال) (\d{1,3}) (?:day|يوم|ايام)/u', $this->low, $of) === 1 ? $today->addDays((int) $of[1])->toDateString() : null;
    }

    public function document(): ?int
    {
        return preg_match('/(?:document|file|contract|no\.?|number|وثيقه|المستند|مستند|الوثيقه|رقم|العقد|عقد)\s*(?:no\.?|رقم)?\s*#?\s*(\d{1,12})(?!\d)/u', $this->low, $of) === 1 ? (int) $of[1] : null;
    }

    /** @return array<string, list<string>> */
    private static function places(): array
    {
        if (self::$places === null) {
            self::$places = [];

            foreach (range('A', 'Z') as $one) {
                foreach (range('A', 'Z') as $other) {
                    if (CountryCodes::known($one.$other)) {
                        $names = in_array($one.$other, self::NOT_BY_NAME, true) ? [CountryCodes::names($one.$other)['name']] : array_values(CountryCodes::names($one.$other));
                        self::$places[$one.$other] = [...$names, ...self::ALSO[$one.$other] ?? []];
                    }
                }
            }
        }

        return self::$places;
    }
}
