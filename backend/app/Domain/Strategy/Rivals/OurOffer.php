<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Intelligence\Comparable\Measure;
use App\Domain\Intelligence\Comparable\StatedPrice;
use App\Domain\Money\Money;
use App\Domain\Strategy\Profile\Statement;
use App\Models\StrategyRivalItem;

/**
 * One thing we offer, as the approved profile says it.
 *
 * `price` is what we publish. What customers really paid is a figure of the books and never stands here.
 */
final readonly class OurOffer
{
    /** The public numbers of an article. A stock number is a seller's own and says nothing about anybody else's. */
    public const PUBLIC_NUMBERS = ['gtin', 'mpn'];

    /** What people write for how long something is paid for. */
    private const PERIODS = [
        'once' => ['once', 'one time', 'مرة واحدة'], 'day' => ['day', 'daily', 'يوم'], 'week' => ['week', 'weekly', 'أسبوع', 'اسبوع'], 'month' => ['month', 'monthly', 'شهر'],
        'quarter' => ['quarter', 'quarterly', 'ربع سنة'], 'year' => ['year', 'yearly', 'annual', 'سنة', 'عام'],
    ];

    /** Words for one whole of what is sold. */
    private const ONE_OF_IT = ['piece', 'pc', 'item', 'unit', 'each', 'pack', 'box', 'bottle', 'قطعة', 'حبة', 'وحدة', 'عبوة', 'علبة', 'زجاجة'];

    /**
     * @param  array<string, string>  $identifiers  `gtin, mpn, sku`
     * @param  list<string>  $features
     * @param  array<string, string>  $limits
     * @param  list<int>  $productIds  its rows in the mirror, for figures
     * @param  list<string>  $needs
     */
    private function __construct(
        public string $key,
        public string $name,
        public ?string $nameAr,
        public string $kind,
        public ?string $brand,
        public ?string $category,
        public array $identifiers,
        public ?Measure $measure,
        public ?string $period,
        public array $features,
        public array $limits,
        public ?StatedPrice $price,
        public array $productIds,
        public array $needs,
    ) {}

    /**
     * An offer out of the profile, or null where the statement is a family, a word or nothing that can be laid beside another.
     *
     * @param  array<int, string>  $brands  the names of the brands of the company, by their numbers
     * @param  list<string>  $places  the countries it sells in: where a price is asked in several, the one of the first of these is told
     */
    public static function of(Statement $said, array $brands = [], array $places = []): ?self
    {
        $is = is_array($said->value) ? $said->value : ['name' => $said->value];
        $kind = (string) ($is['kind'] ?? StrategyRivalItem::PRODUCT);
        $name = self::word($is['name'] ?? null) ?? self::word($is['name_ar'] ?? null);

        if ($name === null || ! $said->saysSomething() || ! in_array($kind, StrategyRivalItem::KINDS, true)) {
            return null;
        }

        $measure = self::measure($is, $name, self::word($is['name_ar'] ?? null));
        $numbers = is_array($is['identifiers'] ?? null) ? $is['identifiers'] : $is;
        $published = self::published($is, $places);
        $period = self::period($is['period'] ?? null) ?? self::period($published['per'] ?? null);

        return new self(
            $said->key, $name, self::word($is['name_ar'] ?? null), $kind, self::word($is['brand'] ?? null) ?? $brands[(int) ($is['brand_id'] ?? 0)] ?? null, self::word($is['category'] ?? null),
            array_filter([
                'gtin' => self::word($numbers['gtin'] ?? $numbers['barcode'] ?? null), 'mpn' => self::word($numbers['mpn'] ?? null), 'sku' => self::word($numbers['sku'] ?? null),
            ]),
            $measure, $period,
            array_values(array_filter(array_map(self::word(...), is_array($is['features'] ?? null) ? $is['features'] : []))),
            array_filter(array_map(self::word(...), is_array($is['limits'] ?? null) ? $is['limits'] : [])),
            self::price($published, $said, $measure, $period),
            array_values(array_map(intval(...), array_filter((array) ($is['product_ids'] ?? $is['product_id'] ?? []), is_numeric(...)))),
            $said->needs,
        );
    }

    public function nameIn(string $language): string
    {
        return $language === 'ar' ? $this->nameAr ?? $this->name : $this->name;
    }

    /** @param  array<string, mixed>  $is */
    private static function measure(array $is, string $name, ?string $nameAr): ?Measure
    {
        $size = $is['size'] ?? null;

        if (is_array($size)) {
            $size = trim(($size['amount'] ?? '').' '.($size['unit'] ?? ''));
        }

        $size = is_scalar($size) ? (string) $size : (is_string($is['pack'] ?? null) && ! is_numeric($is['pack']) ? $is['pack'] : null);
        $read = Measure::in($size) ?? Measure::in($name);

        // Who says how many are in a pack has settled what the names leave open.
        return is_numeric($is['pack'] ?? null) && $read !== null
            ? Measure::of($read->kind, $read->amount, $read->pack > 1 ? $read->pack : max(1, (int) $is['pack']))
            : Measure::ofAnArticle($size, $name, $nameAr);
    }

    /**
     * What is asked for it: in the first country it is sold in, then wherever no country is named, then in any.
     *
     * A price that is in dispute is none. One for a part of it that cannot be measured is none of the whole.
     *
     * @param  array<string, mixed>  $is
     * @param  list<string>  $places
     * @return array<string, mixed>
     */
    private static function published(array $is, array $places): array
    {
        if (is_array($is['price'] ?? null)) {
            return $is['price'];
        }

        $rank = static fn (?string $country): int => $country === null ? count($places) : (($at = array_search($country, $places, true)) === false ? count($places) + 1 : $at);
        $all = array_values(array_filter(is_array($is['published'] ?? null) ? $is['published'] : [], static fn (mixed $one): bool => is_array($one) && ($one['price'] ?? null) !== null));
        usort($all, static fn (array $one, array $other): int => $rank($one['country'] ?? null) <=> $rank($other['country'] ?? null));
        $first = $all[0] ?? null;

        return $first === null ? [] : [
            ...array_diff_key($first, ['price' => 1, 'country' => 1]), 'amount' => $first['price'], 'place' => $first['country'] ?? null,
        ];
    }

    /** One word for how long it is paid for, or null where nobody said or there is none. */
    private static function period(mixed $said): ?string
    {
        if (is_array($said)) {
            [$every, $unit] = [(int) ($said['every'] ?? 1), $said['unit'] ?? null];

            return match (true) {
                $every === 1 => self::word($unit),
                $unit === 'month' && $every === 3 => 'quarter',
                $unit === 'month' && $every === 12 => 'year',
                default => null,
            };
        }

        return array_find_key(self::PERIODS, static fn (array $words): bool => in_array(mb_strtolower(trim((string) self::word($said))), $words, true));
    }

    /** @param  array<string, mixed>  $price  what is asked, in one place */
    private static function price(array $price, Statement $said, ?Measure $measure, ?string $period): ?StatedPrice
    {
        $per = self::word($price['per'] ?? null);

        if ($per !== null && self::period($per) === null && ! in_array(mb_strtolower($per), self::ONE_OF_IT, true)) {
            $measure = Measure::in('per '.$per) ?? Measure::in('1 '.$per) ?? Measure::in($per);

            if ($measure === null) {
                return null;
            }
        }

        [$amount, $currency, $on] = [$price['amount'] ?? null, $price['currency'] ?? null, $price['on'] ?? $said->on];

        // An amount without its money or its day is a number and no price.
        if (! is_scalar($amount) || preg_match('/^\d{1,14}(?:\.\d{1,6})?$/D', (string) $amount) !== 1 || ! is_string($currency) || preg_match('/^[A-Z]{3}$/D', $currency) !== 1
            || ! is_string($on) || preg_match('/^\d{4}-\d{2}-\d{2}/', $on) !== 1) {
            return null;
        }

        return new StatedPrice(
            Money::of((string) $amount, $currency), substr($on, 0, 10), $measure, $period ?? self::period($price['period'] ?? null),
            self::word($price['place'] ?? $said->market),
            in_array($price['tax'] ?? null, ['included', 'excluded'], true) ? $price['tax'] : 'unknown',
            in_array($price['shipping'] ?? null, ['included', 'extra'], true) ? $price['shipping'] : 'unknown',
        );
    }

    private static function word(mixed $said): ?string
    {
        return is_scalar($said) && trim((string) $said) !== '' ? trim((string) $said) : null;
    }
}
