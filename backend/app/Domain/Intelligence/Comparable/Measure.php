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
 * are not the same quantity are a set or a mistake, and then the size is not known.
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
        $pack = self::packIn($words);

        // 12 pieces of 50 ml each are a pack. 12 pieces and nothing else are the amount itself.
        if (count($kinds) === 2 && isset($kinds[self::COUNT]) && count($kinds[self::COUNT]) === 1) {
            $pack ??= (int) (string) array_key_first($kinds[self::COUNT]);
            unset($kinds[self::COUNT]);
        }

        if (count($kinds) !== 1 || count(reset($kinds)) !== 1) {
            return $kinds === [] && $pack !== null ? self::of(self::COUNT, (string) $pack) : null;
        }

        return self::of((string) array_key_first($kinds), (string) array_key_first(reset($kinds)), $pack ?? 1);
    }

    /** A name without what it says about its size, for comparing names. */
    public static function without(string $words): string
    {
        $units = implode('|', array_keys(self::UNITS));

        return trim((string) preg_replace(['/(?<![\p{L}\d.,])'.self::NUMBER.' ?(?:'.$units.')(?![\p{L}\d])/u', '/ {2,}/'], [' ', ' '], self::plain($words)));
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

    private static function packIn(string $words): ?int
    {
        $ways = ['/(?<![\p{L}\d.,])(\d{1,3}) ?[x×*] ?(?=\d)/u', '/(?<![\p{L}\d])(?<!\d )[x×*] ?(\d{1,3})(?![\p{L}\d.,])/u', '/(?:pack|set|box|bundle) of (\d{1,3})(?!\d)/u', '/(?<![\p{L}\d.,])(\d{1,3})[ -]?(?:pack|pk)(?!\p{L})/u', '/(?:عبو[ةه]|طقم|علب[ةه]) (?:من )?(\d{1,3})(?!\d)/u'];
        $said = [];

        foreach ($ways as $way) {
            if (preg_match($way, $words, $match) === 1 && (int) $match[1] > 0) {
                $said[(int) $match[1]] = true;
            }
        }

        return count($said) === 1 ? array_key_first($said) : null;
    }

    private static function plain(?string $words): string
    {
        // A capital G alone is a generation of telephones and no gram.
        $words = (string) preg_replace('/(?<=\d)G(?![\p{L}])/u', '-generation', (string) $words);

        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(Folded::text($words))));
    }
}
