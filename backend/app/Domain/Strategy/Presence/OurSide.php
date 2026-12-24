<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Support\Reading\Folded;

/**
 * What the profile says that a public page can be held against: names, offers with what is asked for them, and
 * the addresses that are ours. A name counts as a whole word and never as a part of one.
 */
final readonly class OurSide
{
    /** Shorter than this, a name is found in anybody's text. */
    private const SHORTEST_NAME = 4;

    /**
     * @param  array<string, list<string>>  $names  folded, by the key of the statement: brands, the company, their aliases
     * @param  array<string, array{key: string, name: string, name_ar: string|null, names: list<string>, gtin: string|null, sku: string|null, brand: string|null, kind: string|null, category: string|null, features: list<string>, prices: list<array{amount: string, currency: string, country: string|null, on: string|null}>, needs: list<string>}>  $offers
     * @param  list<PublicPlace>  $places
     * @param  list<string>  $markets  countries by two letters, where the company sells now
     */
    private function __construct(public array $names, public array $offers, public array $places, public array $markets) {}

    public static function of(Knowledge $who): self
    {
        $names = ['company' => self::folded([$who->company->name, $who->company->name_ar])];
        $brands = [];

        foreach ($who->identity() as $one) {
            if (in_array($one->key, ['name', 'identity:name'], true)) {
                $names['company'] = [...$names['company'], ...self::folded([$one->name('en'), $one->name('ar')])];
            }
        }

        foreach ($who->brands() as $one) {
            if ($one->saysSomething()) {
                $names[$one->key] = self::folded([$one->name('en'), $one->name('ar')]);
                isset($one->value['id']) && $brands[(int) $one->value['id']] = $one->key;
            }
        }

        $offers = [];

        foreach ($who->offers() as $one) {
            if ($one->saysSomething() && is_array($one->value) && ($one->name('en') ?? $one->name('ar')) !== null) {
                $offers[$one->key] = self::offer($one, $brands);
            }
        }

        foreach ($who->aliases() as $one) {
            $of = is_array($one->value) ? $one->value['of'] ?? null : null;

            if ($one->saysSomething() && is_string($of)) {
                $known = self::folded([$one->name('en'), $one->name('ar')]);
                isset($names[$of]) && $names[$of] = array_values(array_unique([...$names[$of], ...$known]));
                isset($offers[$of]) && $offers[$of]['names'] = array_values(array_unique([...$offers[$of]['names'], ...$known]));
            }
        }

        return new self(
            array_filter($names),
            $offers,
            array_values(array_filter(array_map(static fn (Statement $one): ?PublicPlace => is_array($one->value) && is_string($one->value['address'] ?? null) ? PublicPlace::of($one->value['address']) : null, $who->assets()))),
            array_values(array_unique(array_filter(array_map(
                static fn (Statement $one): ?string => is_array($one->value) && ($one->value['state'] ?? null) !== 'planned' ? $one->value['country'] ?? $one->market : null, $who->markets(),
            )))),
        );
    }

    /** Whether an address is one of ours: a page of our site, or our own page on a place many share. */
    public function isOurs(string $address): bool
    {
        $there = PublicPlace::of($address);

        return $there !== null && array_any($this->places, static fn (PublicPlace $one): bool => $one->isTheSameAs($there)
            || ($one->isShared && $one->saysWho() && str_starts_with($there->whole, $one->whole.'/')));
    }

    /**
     * Whom of ours a text names, as whole words.
     *
     * @return list<string> keys of the statements
     */
    public function namedIn(string $text): array
    {
        $text = self::text($text);

        return array_keys(array_filter($this->names, static fn (array $names): bool => array_any($names, static fn (string $name): bool => self::hasWord($text, $name))));
    }

    /** @return list<string> keys of the offers a text names */
    public function offersIn(string $text): array
    {
        $text = self::text($text);

        return array_keys(array_filter($this->offers, static fn (array $offer): bool => array_any($offer['names'], static fn (string $name): bool => self::hasWord($text, $name))));
    }

    /**
     * The offer a product on a page is: by its number, or by its whole name. A likeness is no match.
     *
     * @param  array{name?: string|null, gtin?: string|null, sku?: string|null}  $product
     */
    public function offerOf(array $product): ?string
    {
        foreach (['gtin', 'sku'] as $number) {
            $theirs = self::number($product[$number] ?? null);
            $found = $theirs === null ? [] : array_keys(array_filter($this->offers, static fn (array $one): bool => self::number($one[$number]) === $theirs));

            if (count($found) === 1) {
                return $found[0];
            }
        }

        $name = self::text((string) ($product['name'] ?? ''));
        $found = $name === '' ? [] : array_keys(array_filter($this->offers, static fn (array $one): bool => in_array($name, $one['names'], true)));

        // Two offers of one name are not told apart by it.
        return count($found) === 1 ? $found[0] : null;
    }

    public static function text(string $said): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(Folded::text($said))));
    }

    /** Both already folded. */
    public static function hasWord(string $text, string $word): bool
    {
        return $word !== '' && str_contains($text, $word) && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/u', $text) === 1;
    }

    /**
     * @param  array<int, string>  $brands
     * @return array<string, mixed>
     */
    private static function offer(Statement $one, array $brands): array
    {
        $value = $one->value;
        $numbers = is_array($value['identifiers'] ?? null) ? $value['identifiers'] : [];
        $prices = [];

        foreach ([...(is_array($value['published'] ?? null) ? $value['published'] : []), $value['price'] ?? null] as $price) {
            $amount = is_array($price) ? $price['price'] ?? $price['amount'] ?? null : null;

            // What is asked for each month is not held against what is asked once.
            if (is_scalar($amount) && preg_match('/^\d+(\.\d+)?$/', (string) $amount) === 1 && is_string($price['currency'] ?? null) && ($price['per'] ?? null) === null) {
                $prices[] = ['amount' => (string) $amount, 'currency' => strtoupper($price['currency']), 'country' => $price['country'] ?? $price['place'] ?? null, 'on' => $price['on'] ?? $one->on];
            }
        }

        return [
            'key' => $one->key, 'name' => $one->name('en') ?? (string) $one->name('ar'), 'name_ar' => $one->name('ar'),
            'names' => self::folded([$one->name('en'), $one->name('ar')]),
            'gtin' => self::word($value['gtin'] ?? $numbers['gtin'] ?? null), 'sku' => self::word($value['sku'] ?? $numbers['sku'] ?? null),
            'brand' => $brands[(int) ($value['brand_id'] ?? 0)] ?? null, 'kind' => self::word($value['kind'] ?? null), 'category' => self::word($value['category'] ?? null),
            'features' => array_values(array_filter((array) ($value['features'] ?? []), is_string(...))), 'prices' => $prices, 'needs' => $one->needs,
        ];
    }

    private static function word(mixed $said): ?string
    {
        return is_scalar($said) && trim((string) $said) !== '' ? trim((string) $said) : null;
    }

    private static function number(mixed $said): ?string
    {
        $plain = ltrim((string) preg_replace('/[\s-]/', '', mb_strtolower((string) self::word($said))), '0');

        return $plain === '' ? null : $plain;
    }

    /**
     * @param  list<string|null>  $names
     * @return list<string>
     */
    private static function folded(array $names): array
    {
        $names = array_map(static fn (?string $one): string => self::text((string) $one), $names);

        return array_values(array_unique(array_filter($names, static fn (string $one): bool => mb_strlen($one) >= self::SHORTEST_NAME)));
    }
}
