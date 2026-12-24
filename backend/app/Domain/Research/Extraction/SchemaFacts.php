<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Observation;
use App\Domain\Research\Reading\PlainWords;
use App\Domain\Research\Way\Address;

/**
 * What a tree of schema.org says about products, applications, businesses, articles and films.
 *
 * Persons are left out: who wrote a review or an article, and how to reach somebody, is nobody's market.
 */
final class SchemaFacts
{
    private const PRODUCT = ['Product', 'ProductModel', 'IndividualProduct', 'ProductGroup', 'Vehicle', 'Book'];

    private const APPLICATION = ['SoftwareApplication', 'MobileApplication', 'WebApplication', 'VideoGame'];

    private const ARTICLE = ['Article', 'NewsArticle', 'BlogPosting', 'Report', 'TechArticle', 'AnalysisNewsArticle', 'PressRelease'];

    private const ORGANISATION = '/^(?:Organization|Corporation|LocalBusiness|OnlineBusiness|OnlineStore|Brand|.*(?:Store|Shop|Restaurant|Agency|Clinic|Hospital|Hotel|Dealer|Service))$/';

    private const AVAILABLE = [
        'InStock' => 'in_stock', 'OnlineOnly' => 'in_stock', 'InStoreOnly' => 'in_store_only', 'LimitedAvailability' => 'limited', 'OutOfStock' => 'out_of_stock',
        'SoldOut' => 'out_of_stock', 'Discontinued' => 'discontinued', 'PreOrder' => 'pre_order', 'PreSale' => 'pre_order', 'BackOrder' => 'back_order',
        'MadeToOrder' => 'made_to_order', 'Reserved' => 'reserved',
    ];

    private const CONDITION = ['NewCondition' => 'new', 'UsedCondition' => 'used', 'RefurbishedCondition' => 'refurbished', 'DamagedCondition' => 'damaged'];

    private const MOST_OFFERS = 100;

    /** What makes a price one of a member, of a month or of a part. */
    private const PART_OF_A_PRICE = ['validForMemberTier', 'priceComponentType', 'billingDuration', 'billingIncrement', 'billingStart', 'leaseLength'];

    /** One piece, by the codes for units and in words. */
    private const PIECE = '/^(?:C62|H87|EA|PCE|NAR|one|each|items?|pieces?|pcs?|units?|قطعة|حبة|وحدة)$/iu';

    public bool $isFree = true;

    public ?string $publishedOn = null;

    public ?string $modifiedOn = null;

    public function __construct(private readonly Facts $facts, private readonly Address $address, private readonly string $method) {}

    /** @param  list<array<string, mixed>>  $things */
    public function read(array $things): void
    {
        foreach ($things as $thing) {
            $types = $thing['@type'];

            if (in_array($thing['isAccessibleForFree'] ?? null, [false, 'false', 'False', 'http://schema.org/False', 'https://schema.org/False'], true)) {
                $this->isFree = false;
            }

            match (true) {
                array_intersect($types, self::APPLICATION) !== [] => $this->sold('app', $thing),
                array_intersect($types, self::PRODUCT) !== [] => $this->sold('product', $thing),
                array_intersect($types, self::ARTICLE) !== [] => $this->article($thing),
                in_array('VideoObject', $types, true) => $this->film($thing),
                in_array('BreadcrumbList', $types, true) => $this->path($thing),
                array_any($types, static fn (string $type): bool => preg_match(self::ORGANISATION, $type) === 1) => $this->organisation($thing),
                default => null,
            };
        }
    }

    /** @param  array<string, mixed>  $thing */
    private function sold(string $about, array $thing): void
    {
        $name = self::text($thing['name'] ?? null);

        if ($name === null) {
            return;
        }

        $item = $this->facts->newItem();
        $say = fn (string $attribute, mixed $said, array $more = []) => $this->facts->say($item, $about, $name, $attribute, $said, $this->method, $more);
        $say('name', $name);

        foreach (['brand' => 'brand', 'sku' => 'sku', 'mpn' => 'mpn', 'model' => 'model', 'category' => 'category', 'color' => 'colour', 'size' => 'size', 'material' => 'material',
            'applicationCategory' => 'category', 'operatingSystem' => 'runs_on', 'softwareVersion' => 'version'] as $property => $attribute) {
            $say($attribute, self::text($thing[$property] ?? null));
        }

        foreach (['gtin', 'gtin13', 'gtin12', 'gtin14', 'gtin8'] as $property) {
            $say('gtin', self::gtin($thing[$property] ?? null));
        }

        $this->rating($item, $about, $name, self::first($thing['aggregateRating'] ?? null));

        foreach (array_slice(self::listed($thing['offers'] ?? null), 0, self::MOST_OFFERS) as $offer) {
            $this->offer($item, $about, $name, $offer);
        }

        // The sizes and colours of one product, each with its own price.
        foreach ($about === 'product' ? array_slice(self::listed($thing['hasVariant'] ?? null), 0, self::MOST_OFFERS) : [] as $variant) {
            $this->sold('product', $variant + ['name' => $name]);
        }
    }

    /** @param  array<string, mixed>  $offer */
    private function offer(int $item, string $about, string $name, array $offer): void
    {
        $own = self::text($offer['sku'] ?? null) ?? self::text($offer['name'] ?? null);

        // An offer with a number or a name of its own is a thing of its own.
        if ($own !== null && isset($offer['name']) && self::text($offer['name']) !== $name) {
            $item = $this->facts->newItem();
            $name = $name.' / '.self::text($offer['name']);
        }

        $currency = $offer['priceCurrency'] ?? null;
        $more = ['happenedOn' => Facts::day($offer['validFrom'] ?? null), 'validUntil' => Facts::day($offer['priceValidUntil'] ?? $offer['validThrough'] ?? null), 'place' => self::place($offer['eligibleRegion'] ?? $offer['areaServed'] ?? null)];
        // A price for a member, for ten, by the kilo, by the month or in parts is not the price of one.
        $prices = ! self::isForOne($offer) ? [] : ['price' => $offer['price'] ?? null, 'low_price' => $offer['lowPrice'] ?? null, 'high_price' => $offer['highPrice'] ?? null];
        $isFreeAtTimes = $about === 'app';
        // Without the tax it is not what somebody pays, and not to be laid beside an amount that holds it.
        $doubts = static fn (array $said): array => in_array($said['valueAddedTaxIncluded'] ?? null, [false, 'false', 'False', 0, '0'], true) ? ['doubts' => [Observation::WITHOUT_TAX]] : [];

        $written = self::listed($offer['priceSpecification'] ?? null);

        foreach ($prices as $attribute => $price) {
            // What the offer leaves open is said where the same amount is written out beside it.
            $also = array_find($written, static fn (array $one): bool => is_scalar($price) && (string) $price === (string) (is_scalar($one['price'] ?? null) ? $one['price'] : ''));
            $this->price($item, $about, $name, $attribute, $price, $currency, $isFreeAtTimes, [...$more, ...$doubts($offer + ($also ?? []))]);
        }

        foreach (array_slice(self::isForOne($offer) ? $written : [], 0, 10) as $one) {
            $isBefore = preg_match('/(?:ListPrice|StrikethroughPrice|SRP|MSRP)$/i', (string) (is_string($one['priceType'] ?? null) ? $one['priceType'] : '')) === 1;

            if (self::isForOne($one)) {
                $this->price($item, $about, $name, $isBefore ? 'list_price' : 'price', $one['price'] ?? null, $one['priceCurrency'] ?? $currency, $isFreeAtTimes, [...$more, ...$doubts($one + ['valueAddedTaxIncluded' => $offer['valueAddedTaxIncluded'] ?? null])]);
            }
        }

        $this->facts->say($item, $about, $name, 'offers', null, $this->method, ['number' => Facts::count($offer['offerCount'] ?? null)]);
        $this->facts->say($item, $about, $name, 'availability', self::word($offer['availability'] ?? null, self::AVAILABLE), $this->method, ['place' => $more['place']]);
        $this->facts->say($item, $about, $name, 'condition', self::word($offer['itemCondition'] ?? null, self::CONDITION), $this->method);
        $this->facts->say($item, $about, $name, 'seller', self::text($offer['seller'] ?? null), $this->method);
    }

    /**
     * Whether a price buys one whole thing, for anybody and at once.
     *
     * @param  array<string, mixed>  $said  an offer, or one of its prices
     */
    private static function isForOne(array $said): bool
    {
        return ! array_any(self::PART_OF_A_PRICE, static fn (string $one): bool => isset($said[$one]))
            && preg_match('/(?:LeaseOut|Rent\w*)$/i', is_string($said['businessFunction'] ?? null) ? $said['businessFunction'] : '') !== 1
            && self::isOnePiece($said) && self::isOneOfThem($said['referenceQuantity'] ?? null) && self::isOneOfThem($said['eligibleQuantity'] ?? null);
    }

    /** @param  array<string, mixed>  $said */
    private static function isOnePiece(array $said): bool
    {
        return array_all(['unitCode', 'unitText'], static fn (string $one): bool => ! isset($said[$one]) || $said[$one] === ''
            || (is_string($said[$one]) && preg_match(self::PIECE, trim($said[$one])) === 1));
    }

    /** From one piece on is a price of one; from ten on is none. */
    private static function isOneOfThem(mixed $quantity): bool
    {
        $said = self::first($quantity) ?? (is_scalar($quantity) ? ['value' => $quantity] : []);
        $many = $said['value'] ?? $said['minValue'] ?? null;

        return $quantity === null || (is_numeric($many) && (float) $many === 1.0 && self::isOnePiece($said));
    }

    /** @param  array<string, mixed>  $more */
    private function price(int $item, string $about, string $name, string $attribute, mixed $price, mixed $currency, bool $mayBeFree, array $more): void
    {
        $read = Prices::of($price, $currency, $mayBeFree);

        if ($read !== null) {
            $said = (is_scalar($price) ? (string) $price : '').' '.$currency;
            $this->facts->say($item, $about, $name, $attribute, $said, $this->method, [...$more, ...$read, 'excerpt' => $name.': '.$said]);
        }
    }

    /** @param  array<string, mixed>|null  $rating */
    private function rating(int $item, string $about, string $name, ?array $rating): void
    {
        if ($rating === null) {
            return;
        }

        $number = static fn (mixed $said): ?string => is_scalar($said) && preg_match('/^\d{1,4}(?:[.,]\d{1,6})?$/', trim((string) $said)) === 1 ? strtr(trim((string) $said), ',', '.') : null;
        [$value, $best, $worst] = [$number($rating['ratingValue'] ?? null), $number($rating['bestRating'] ?? 5), $number($rating['worstRating'] ?? 1)];
        $counted = array_filter(['ratings' => Facts::count($rating['ratingCount'] ?? null), 'reviews' => Facts::count($rating['reviewCount'] ?? null)]);

        // Nought of nobody is no opinion.
        if ($value !== null && $best !== null && $worst !== null && $counted !== [] && max($counted) > 0
            && bccomp($value, $best, 6) <= 0 && bccomp($value, bccomp($worst, '1', 6) > 0 ? $worst : '0.000001', 6) >= 0) {
            $this->facts->say($item, $about, $name, 'rating', $value.' / '.$best, $this->method, ['number' => $value, 'unit' => 'of '.$best, 'nature' => Observation::OPINION]);
        }

        foreach ($counted as $attribute => $many) {
            $this->facts->say($item, $about, $name, $attribute, $many, $this->method, ['number' => $many, 'nature' => Observation::MEASUREMENT]);
        }
    }

    /** @param  array<string, mixed>  $thing */
    private function article(array $thing): void
    {
        $name = self::text($thing['headline'] ?? $thing['name'] ?? null);
        $published = Facts::day($thing['datePublished'] ?? null);
        $modified = Facts::day($thing['dateModified'] ?? null);
        $this->publishedOn ??= $published;
        $this->modifiedOn ??= $modified;
        $item = $this->facts->newItem();

        foreach (['title' => $name, 'published' => $published, 'modified' => $modified, 'publisher' => self::text($thing['publisher'] ?? null)] as $attribute => $said) {
            $this->facts->say($item, 'article', $name, $attribute, $said, $this->method, ['publishedOn' => $published]);
        }
    }

    /** @param  array<string, mixed>  $thing */
    private function film(array $thing): void
    {
        $name = self::text($thing['name'] ?? null);
        $day = Facts::day($thing['uploadDate'] ?? $thing['datePublished'] ?? null);
        $item = $this->facts->newItem();
        $this->facts->say($item, 'video', $name, 'title', $name, $this->method, ['publishedOn' => $day]);
        $this->facts->say($item, 'video', $name, 'published', $day, $this->method, ['publishedOn' => $day]);
    }

    /** @param  array<string, mixed>  $thing */
    private function organisation(array $thing): void
    {
        $name = self::text($thing['name'] ?? $thing['legalName'] ?? null);

        if ($name === null) {
            return;
        }

        $item = $this->facts->newItem();
        $say = fn (string $attribute, mixed $said, array $more = []) => $this->facts->say($item, 'organisation', $name, $attribute, $said, $this->method, $more);
        // Whoever writes a page can write any name on it. It is what the page says it is.
        $say('name', $name, ['nature' => Observation::CLAIM]);
        $say('legal_name', self::text($thing['legalName'] ?? null), ['nature' => Observation::CLAIM]);
        $say('founded', self::text($thing['foundingDate'] ?? null), ['nature' => Observation::CLAIM]);
        $place = self::place(self::first($thing['address'] ?? null)['addressCountry'] ?? null);
        $say('country', $place, ['nature' => Observation::CLAIM, 'place' => $place]);
        $say('address', self::text($thing['url'] ?? null) === null ? null : $this->address->to((string) self::text($thing['url']))?->url, ['nature' => Observation::CLAIM]);

        foreach (array_slice(is_array($thing['sameAs'] ?? null) ? $thing['sameAs'] : [$thing['sameAs'] ?? null], 0, 20) as $profile) {
            $say('profile', is_string($profile) ? $this->address->to($profile)?->url : null, ['nature' => Observation::CLAIM]);
        }

        $this->rating($item, 'organisation', $name, self::first($thing['aggregateRating'] ?? null));
    }

    /** @param  array<string, mixed>  $thing */
    private function path(array $thing): void
    {
        $steps = self::listed($thing['itemListElement'] ?? null);
        usort($steps, static fn (array $a, array $b): int => (int) (is_scalar($a['position'] ?? null) ? $a['position'] : 0) <=> (int) (is_scalar($b['position'] ?? null) ? $b['position'] : 0));
        $names = array_filter(array_map(static fn (array $one): ?string => self::text($one['name'] ?? $one['item'] ?? null), array_slice($steps, 0, 12)));

        $this->facts->say($this->facts->newItem(), 'page', null, 'path', $names === [] ? null : implode(' / ', $names), $this->method);
    }

    /** The words of a property, or the name of the thing that stands there. */
    private static function text(mixed $said): ?string
    {
        $said = is_array($said) && array_is_list($said) ? ($said[0] ?? null) : $said;

        return PlainWords::line(is_array($said) ? ($said['name'] ?? $said['@value'] ?? null) : $said, 300);
    }

    /** @return list<array<string, mixed>> */
    private static function listed(mixed $said): array
    {
        return array_values(array_filter(is_array($said) && array_is_list($said) ? $said : [$said], static fn (mixed $one): bool => is_array($one) && isset($one['@type'])));
    }

    /** @return array<string, mixed>|null */
    private static function first(mixed $said): ?array
    {
        return self::listed($said)[0] ?? null;
    }

    /** @param  array<string, string>  $words */
    private static function word(mixed $said, array $words): ?string
    {
        return $words[SchemaTree::types($said)[0] ?? ''] ?? null;
    }

    /** A country by its two letters. A name of a country is not turned into them here. */
    private static function place(mixed $said): ?string
    {
        $said = is_array($said) && ! array_is_list($said) ? ($said['addressCountry'] ?? $said['name'] ?? null) : $said;

        return is_string($said) && preg_match('/^[A-Z]{2}$/', trim($said)) === 1 ? trim($said) : null;
    }

    /** A number on a barcode, where its last digit fits the others. */
    private static function gtin(mixed $said): ?string
    {
        $said = is_scalar($said) ? (string) preg_replace('/[\s-]/', '', (string) $said) : '';

        if (preg_match('/^(?:\d{8}|\d{12,14})$/', $said) !== 1 || (int) $said === 0) {
            return null;
        }

        $sum = 0;

        foreach (str_split(strrev($said)) as $at => $digit) {
            $sum += (int) $digit * ($at % 2 === 0 ? 1 : 3);
        }

        return $sum % 10 === 0 ? $said : null;
    }
}
