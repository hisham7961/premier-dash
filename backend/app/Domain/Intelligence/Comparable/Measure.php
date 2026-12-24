<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Comparable;

use App\Domain\Support\Reading\Folded;
use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * How much of something is sold: 500 ml, 1 kg, 3 pieces of 50 g.
 *
 * It is read out of the words of a size or a name only where they say one thing. Two sizes of one kind that
 * are not the same quantity are a set or a mistake, and then the size is not known. The same holds where the
 * words promise more than one of it and do not say how many.
 */
final readonly class Measure implements JsonSerializable
{
    public const VOLUME = 'volume';

    public const MASS = 'mass';

    public const LENGTH = 'length';

    public const COUNT = 'count';

    public const DATA = 'data';

    public const SEATS = 'seats';

    /** Each way to write a unit, in letters as {@see Folded} leaves them: the kind, how many of the small unit it is, and whether it is only a second way to say it. */
    private const UNITS = [
        'ml|millilit(?:er|re)s?|مل|مليلتر|ملليلتر' => [self::VOLUME, '1', false],
        'cl|centilit(?:er|re)s?|سنتيلتر' => [self::VOLUME, '10', false],
        'l|lit(?:er|re)s?|ltr|لتر|ليتر' => [self::VOLUME, '1000', false],
        'fl\.? ?oz' => [self::VOLUME, '29.5735', true],
        'mg|مغ|ملغ|ملغم' => [self::MASS, '0.001', false],
        'g|gm|gms|gr|grams?|غ|غم|جم|جرام|غرام|جراما|غراما' => [self::MASS, '1', false],
        'kg|kgs|kilos?|kilograms?|كغ|كغم|كجم|كيلو|كيلوغرام|كيلوجرام' => [self::MASS, '1000', false],
        'lbs?|pounds?' => [self::MASS, '453.592', true],
        'cm|سم' => [self::LENGTH, '0.01', false],
        'm|met(?:er|re)s?|متر' => [self::LENGTH, '1', false],
        'mb|ميجابايت|ميغابايت' => [self::DATA, '0.001', false],
        'gb|جيجابايت|غيغابايت|جيجا|غيغا' => [self::DATA, '1', false],
        'tb|تيرابايت' => [self::DATA, '1000', false],
        'users?|seats?|مستخدم|مستخدمين|مستخدما|مقاعد|مقعد' => [self::SEATS, '1', false],
        'pcs?|pieces?|tablets?|capsules?|sheets?|sachets?|wipes?|bags?|قطع[ةه]|قطع|حب[ةه]|حبات|كبسول[ةه]|كبسولات|قرص|اقراص|كيس|اكياس|منديل' => [self::COUNT, '1', false],
    ];

    private const NUMBER = '(\d{1,6}(?:[.,]\d{1,3})?)';

    /** The price is for one of those who use it, however many a plan allows. */
    private const FOR_ONE = '#(?:(?<!\p{L})(?:per|each|a) |/ ?)(?:user|seat|member|person|agent|employee|licen[cs]e)(?!\p{L})|(?<!\p{L})(?:user|seat) ?/|(?:(?<!\p{L})(?:لكل|كل) |/ ?)(?:مستخدم|مقعد|عضو|موظف|شخص)(?!\p{L})|(?<!\p{L})(?:للمستخدم|للمقعد|للعضو|للموظف|للشخص)(?!\p{L})#u';

    /** How small numbers are written out. */
    private const WRITTEN = [
        'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'six' => 6, 'second' => 1, '2nd' => 1, 'third' => 1, '3rd' => 1,
        'واحد' => 1, 'واحده' => 1, 'واحدة' => 1, 'اثنين' => 2, 'اثنتين' => 2, 'ثلاثه' => 3, 'ثلاثة' => 3, 'الثاني' => 1, 'الثانيه' => 1, 'الثانية' => 1,
    ];

    /** Words that say a number of them and hold no number. */
    private const SAID_IN_A_WORD = [
        '(?:twin|duo|double|dual)[ -]?(?:pack|set)|(?:pack|set) duo|bogo|عبوتين|عبوتان|حبتين|حبتان|قطعتين|قطعتان|علبتين|علبتان|زجاجتين|زجاجتان|كرتونين|كيسين' => 2,
        '(?:triple|trio)[ -]?(?:pack|set)|(?:pack|set) trio' => 3,
    ];

    /** Words that promise more than one of it. Where nothing else says how many, nobody can count them. */
    private const MORE_THAN_ONE = '/(?<!\p{L})(?:buy (?:.* )?get|duo|اشتر(?:ي|وا)? (?:.* )?واحصل(?:ي|وا)?)(?!\p{L})/u';

    private function __construct(public string $kind, public string $amount, public int $pack) {}

    public static function of(string $kind, string $amount, int $pack = 1): ?self
    {
        return BigDecimal::of($amount)->isPositive() && $pack > 0 && in_array($kind, self::kinds(), true)
            ? new self($kind, (string) BigDecimal::of($amount)->strippedOfTrailingZeros(), $pack)
            : null;
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return [self::VOLUME, self::MASS, self::LENGTH, self::COUNT, self::DATA, self::SEATS];
    }

    /** What a size or a name says, or null where it says none or two. */
    public static function in(?string $words): ?self
    {
        $words = self::plain($words);
        $found = [];

        foreach (self::UNITS as $written => [$kind, $holds, $isSecond]) {
            preg_match_all('/(?<![\p{L}\d.,])'.self::NUMBER.' ?(?:'.$written.')(?![\p{L}\d])/u', $words, $all);

            foreach ($all[1] as $number) {
                $found[$isSecond ? 1 : 0][$kind][(string) BigDecimal::of(strtr($number, ',', '.'))->multipliedBy($holds)->strippedOfTrailingZeros()] = true;
            }
        }

        // An amount in millilitres is what is meant where ounces stand beside it.
        $kinds = $found[0] ?? $found[1] ?? [];
        $isForOne = self::isForOne($words);

        // A plan is priced by those who use it, and what each of them may store is what the plan includes.
        if ($isForOne || isset($kinds[self::SEATS])) {
            unset($kinds[self::DATA]);
        }

        if ($isForOne && array_diff_key($kinds, [self::SEATS => true]) === []) {
            return self::of(self::SEATS, '1');
        }

        $pack = self::packIn($words);

        if ($pack === 0) {
            return null;
        }

        $pieces = count($kinds[self::COUNT] ?? []) === 1 ? (int) (string) array_key_first($kinds[self::COUNT]) : null;

        // 12 pieces of 50 ml each are a pack. 12 pieces and nothing else are the amount itself.
        if (count($kinds) === 2 && $pieces !== null) {
            $pack = $pack === null || $pack === $pieces ? $pieces : $pack * $pieces;
            unset($kinds[self::COUNT]);
        } elseif ($pack === $pieces) {
            $pack = null;
        }

        if (count($kinds) !== 1 || count(reset($kinds)) !== 1) {
            return $kinds === [] && $pack !== null ? self::of(self::COUNT, (string) $pack) : null;
        }

        return self::of((string) array_key_first($kinds), (string) array_key_first(reset($kinds)), $pack ?? 1);
    }

    /** Whether the words of a price say that it is for one of those who use it. */
    public static function isForOne(string $words): bool
    {
        return preg_match(self::FOR_ONE, self::plain($words)) === 1;
    }

    /**
     * What the stated size and the names of one article say together. A size that is stated apart is often that
     * of one of them, where the name sells two.
     */
    public static function ofAnArticle(?string $size, ?string ...$names): ?self
    {
        $names = array_values(array_filter($names));
        $read = array_values(array_filter(array_map(self::in(...), $names)));
        $packs = array_filter(array_map(static fn (string $one): ?int => self::packIn(self::plain($one)), $names), static fn (?int $one): bool => $one !== null && $one !== 1);
        $stated = self::in($size) ?? $read[0] ?? null;

        if ($stated === null || $packs === [] || $stated->pack > 1) {
            return $stated;
        }

        $named = in_array(0, $packs, true) ? [] : array_filter($read, static fn (self $one): bool => $one->kind === $stated->kind);

        // Whether the size is that of one or of all of them may be said nowhere.
        return array_find($named, static fn (self $one): bool => $one->pack > 1 && BigDecimal::of($one->amount)->isEqualTo($stated->amount))
            ?? (array_any($named, static fn (self $one): bool => $one->whole()->isEqualTo($stated->whole())) ? $stated : null);
    }

    /** A name without what it says about its size, for comparing names. */
    public static function without(string $words): string
    {
        $units = implode('|', array_keys(self::UNITS));

        return trim((string) preg_replace(['/(?<![\p{L}\d.,])(?:\d{1,3} ?[x×*] ?)?'.self::NUMBER.' ?(?:'.$units.')(?![\p{L}\d])(?: ?[x×*] ?\d{1,3}(?!\d))?/u', '/ {2,}/'], [' ', ' '], self::plain($words)));
    }

    public function whole(): BigDecimal
    {
        return BigDecimal::of($this->amount)->multipliedBy($this->pack);
    }

    /** The same quantity, where one side was turned out of ounces and is a little off. */
    public function isAsMuchAs(self $other): bool
    {
        $apart = $this->whole()->minus($other->whole())->abs()->multipliedBy(50);

        return $this->kind === $other->kind && $apart->isLessThanOrEqualTo($this->whole());
    }

    /**
     * For how much a price is given beside another: the words of a shelf.
     *
     * @return array{string, string} the code of the basis and how many of the small unit it is
     */
    public function basis(): array
    {
        return match ($this->kind) {
            self::VOLUME => ['per_100_ml', '100'],
            self::MASS => ['per_100_g', '100'],
            self::LENGTH => ['per_m', '1'],
            self::DATA => ['per_gb', '1'],
            self::SEATS => ['per_seat', '1'],
            default => ['per_piece', '1'],
        };
    }

    /** @return array{kind: string, amount: string, pack: int} */
    public function jsonSerialize(): array
    {
        return ['kind' => $this->kind, 'amount' => $this->amount, 'pack' => $this->pack];
    }

    /** How many of them the words sell: null where they say nothing of it, and nought where they say it and cannot be counted. */
    private static function packIn(string $words): ?int
    {
        $number = '(\d{1,3}|'.implode('|', array_keys(self::WRITTEN)).')';
        $ways = [
            '/(?<![\p{L}\d.,])(\d{1,3}) ?[x×*] ?(?=\d)/u', '/(?<![\p{L}\d])(?<!\d )[x×*] ?(\d{1,3})(?![\p{L}\d.,])/u', '/(?:pack|set|box|bundle) of '.$number.'(?![\p{L}\d])/u',
            '/(?<![\p{L}\d.,])'.$number.'[ -]?(?:pack|pk)(?!\p{L})/u', '/(?:عبو[ةه]|طقم|علب[ةه]) (?:من )?(\d{1,3})(?!\d)/u',
            // Three for the price of two are three.
            '/(?<![\p{L}\d.,])([2-9]) (?:for|بسعر)(?: the price of)? [1-9](?![\d.,])/u',
        ];
        $said = [];

        foreach ($ways as $way) {
            if (preg_match($way, $words, $match) === 1) {
                $said[] = self::written($match[1]);
            }
        }

        foreach (self::SAID_IN_A_WORD as $way => $count) {
            preg_match('/(?<!\p{L})(?:'.$way.')(?!\p{L})/u', $words) !== 1 || $said[] = $count;
        }

        // 1+1 and 2 + 1, and not 3+6 of a formula or 50+ of a sunscreen.
        if (preg_match('/(?<![\p{L}\d.,+])([1-9]|1\d)( ?)\+\2([1-9])(?![\p{L}\d.,]| ?\+)/u', $words, $match) === 1 && $match[3] <= $match[1]) {
            $said[] = (int) $match[1] + (int) $match[3];
        }

        // What the second costs half of is no price of two.
        if (preg_match('/(?:(?<!\p{L})buy|اشتر(?:ي|وا)?) '.$number.'\D{0,30}? (?:get|واحصل(?:ي|وا)? عل[يى])(?: the)? '.$number.'(?![\p{L}\d%])(.*)$/u', $words, $match) === 1 && preg_match('/%|half|(?<!\p{L})off|discount|نصف|خصم/u', $match[3]) !== 1) {
            $said[] = self::written($match[1]) + self::written($match[2]);
        } elseif ($said === [] && preg_match(self::MORE_THAN_ONE, $words) === 1) {
            return 0;
        }

        $said = array_values(array_unique(array_filter($said)));
        $many = array_values(array_filter($said, static fn (int $one): bool => $one > 1));

        return match (count($many)) {
            0 => $said[0] ?? null, 1 => $many[0], default => 0,
        };
    }

    private static function written(string $number): int
    {
        return self::WRITTEN[$number] ?? (int) $number;
    }

    private static function plain(?string $words): string
    {
        // A capital G alone is a generation of telephones and no gram.
        $words = (string) preg_replace('/(?<=\d)G(?![\p{L}])/u', '-generation', (string) $words);

        $words = trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(Folded::text($words))));

        // 250+50 ml are 300 ml. The 50 of a sunscreen is no amount.
        return (string) preg_replace_callback(
            '/(?<![\p{L}\d.,+])(?<!spf )(\d{1,4})( ?)\+\2(\d{1,4})(?= ?(?:'.implode('|', array_keys(self::UNITS)).')(?![\p{L}\d]))/u',
            static fn (array $of): string => (string) ((int) $of[1] + (int) $of[3]), $words,
        );
    }
}
