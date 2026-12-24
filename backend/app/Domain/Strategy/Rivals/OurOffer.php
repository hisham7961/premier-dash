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

    /** An offer out of the profile, or null where the statement is a family, a word or nothing that can be laid beside another. */
    public static function of(Statement $said): ?self
    {
        $is = is_array($said->value) ? $said->value : ['name' => $said->value];
        $kind = (string) ($is['kind'] ?? StrategyRivalItem::PRODUCT);
        $name = self::word($is['name'] ?? null) ?? self::word($is['name_ar'] ?? null);

        if ($name === null || ! $said->saysSomething() || ! in_array($kind, StrategyRivalItem::KINDS, true)) {
            return null;
        }

        $measure = self::measure($is, $name, self::word($is['name_ar'] ?? null));
        $numbers = is_array($is['identifiers'] ?? null) ? $is['identifiers'] : $is;
        $period = self::word($is['period'] ?? null);

        return new self(
            $said->key, $name, self::word($is['name_ar'] ?? null), $kind, self::word($is['brand'] ?? null), self::word($is['category'] ?? null),
            array_filter([
                'gtin' => self::word($numbers['gtin'] ?? $numbers['barcode'] ?? null), 'mpn' => self::word($numbers['mpn'] ?? null), 'sku' => self::word($numbers['sku'] ?? null),
            ]),
            $measure, $period,
            array_values(array_filter(array_map(self::word(...), is_array($is['features'] ?? null) ? $is['features'] : []))),
            array_filter(array_map(self::word(...), is_array($is['limits'] ?? null) ? $is['limits'] : [])),
            self::price($is, $said, $measure, $period),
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

        $size = is_scalar($size) ? (string) $size : null;
        $read = Measure::in($size) ?? Measure::in($name);

        // Who says how many are in a pack has settled what the names leave open.
        return is_numeric($is['pack'] ?? null) && $read !== null
            ? Measure::of($read->kind, $read->amount, $read->pack > 1 ? $read->pack : max(1, (int) $is['pack']))
            : Measure::ofAnArticle($size, $name, $nameAr);
    }

    /** @param  array<string, mixed>  $is */
    private static function price(array $is, Statement $said, ?Measure $measure, ?string $period): ?StatedPrice
    {
        $price = is_array($is['price'] ?? null) ? $is['price'] : [];
        [$amount, $currency, $on] = [$price['amount'] ?? null, $price['currency'] ?? null, $price['on'] ?? $said->on];

        // An amount without its money or its day is a number and no price.
        if (! is_scalar($amount) || preg_match('/^\d{1,14}(?:\.\d{1,6})?$/D', (string) $amount) !== 1 || ! is_string($currency) || preg_match('/^[A-Z]{3}$/D', $currency) !== 1
            || ! is_string($on) || preg_match('/^\d{4}-\d{2}-\d{2}/', $on) !== 1) {
            return null;
        }

        return new StatedPrice(
            Money::of((string) $amount, $currency), substr($on, 0, 10), $measure, $period ?? self::word($price['period'] ?? null),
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
