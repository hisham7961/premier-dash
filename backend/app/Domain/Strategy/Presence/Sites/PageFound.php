<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Sites;

use App\Domain\Research\Observation;
use App\Domain\Research\Observations;
use App\Domain\Strategy\Presence\OurSide;
use App\Models\ResearchPageVersion;

/**
 * What one page of a site shows, put together from what was read of it: its products with their prices, how it
 * is made, the promises it leads to, and the words that ask for a look. Nothing is fetched here.
 */
final readonly class PageFound
{
    /** A page with more products is a list, and each of them has a page of its own. */
    private const MOST_PRODUCTS = 30;

    public function __construct(private Observations $facts) {}

    /** @return array<string, mixed> as kept in `strategy_site_checks.found` */
    public function on(ResearchPageVersion $version, OurSide $ours): array
    {
        $page = $version->page()->firstOrFail();
        $facts = $this->facts->of($version);
        $wording = (string) $version->wording;
        $build = (array) $page->build;
        $links = array_values(array_filter((array) $version->links, static fn (mixed $one): bool => is_array($one) && is_string($one['to'] ?? null)));
        $products = $this->products($facts);
        $isCheckout = array_any($links, static fn (array $one): bool => PageKinds::leadsToTheCheckout($one['to']));

        return [
            'title' => $version->title,
            'language' => $version->language,
            'written_in' => SiteWords::languageOf($wording),
            'market' => $page->market,
            'build' => $build,
            'signs' => (array) $version->signs,
            'products' => $products,
            'features_seen' => $version->wording === null ? null : self::featuresIn($wording, $products, $ours),
            'has_a_path' => array_any($facts, static fn (Observation $one): bool => $one->kind === 'path'),
            'catalogue_links' => count(array_filter($links, static fn (array $one): bool => PageKinds::of($one['to']) === PageKinds::CATALOGUE)),
            'policies' => array_values(array_unique(array_merge([], ...array_map(static fn (array $one): array => PageKinds::policiesIn((string) parse_url($one['to'], PHP_URL_PATH), $one['text'] ?? null), $links)))),
            'has_wording' => $version->wording !== null,
            'has_a_way_to_buy' => $isCheckout || SiteWords::offersToBuy($wording),
            'hindrances' => SiteWords::hindrances($wording),
            'claims' => SiteWords::claims($wording),
            'roles' => SiteWords::roles($wording),
        ];
    }

    /**
     * Which of the features the profile names are said on the page. Null where it is the page of none of our offers.
     *
     * @param  list<array<string, mixed>>  $products
     * @return list<string>|null
     */
    private static function featuresIn(string $wording, array $products, OurSide $ours): ?array
    {
        $keys = array_values(array_unique(array_filter(array_map($ours->offerOf(...), $products))));
        $features = count($keys) === 1 ? $ours->offers[$keys[0]]['features'] : [];

        return $features === [] ? null : array_values(array_filter($features, static fn (string $one): bool => SiteWords::saysAnyOf($wording, [$one])));
    }

    /**
     * Each product once, with the number of the observation behind every figure.
     *
     * @param  list<Observation>  $facts
     * @return list<array<string, mixed>>
     */
    private function products(array $facts): array
    {
        $all = [];

        foreach ($facts as $one) {
            if ($one->thing !== 'product' || ($one->value === null && $one->said === null)) {
                continue;
            }

            $all[$one->item] ??= ['name' => $one->about === '' ? null : $one->about, 'seen' => []];

            // The first word on a thing stands. Where a page says two, that is a doubt and is told as one.
            if (in_array($one->kind, ['price', 'low_price', 'list_price'], true) && ! isset($all[$one->item][$one->kind])) {
                $all[$one->item][$one->kind] = ['amount' => $one->value, 'currency' => $one->currency, 'place' => $one->place, 'until' => $one->validUntil, 'doubts' => $one->doubts, 'per' => $one->unit];
                $all[$one->item]['seen'][$one->kind] = $one->id;
            } elseif (in_array($one->kind, ['gtin', 'sku', 'brand', 'availability', 'rating', 'ratings', 'reviews', 'size'], true) && ! isset($all[$one->item][$one->kind])) {
                $all[$one->item][$one->kind] = $one->value;
                $all[$one->item]['seen'][$one->kind] = $one->id;
                $one->kind === 'rating' && $all[$one->item]['rating_of'] = preg_match('/([\d.]+)$/', (string) $one->unit, $of) === 1 ? $of[1] : null;
            }
        }

        // The same article is often said twice on one page, for a search engine and for a network.
        $once = [];

        foreach ($all as $one) {
            $same = array_find_key($once, static fn (array $kept): bool => $kept['name'] !== null && $kept['name'] === $one['name'] && (! isset($kept['sku'], $one['sku']) || $kept['sku'] === $one['sku']));
            $same === null ? $once[] = $one : $once[$same] = [...$one, ...$once[$same], 'seen' => $once[$same]['seen'] + $one['seen']];
        }

        return array_slice($once, 0, self::MOST_PRODUCTS);
    }
}
