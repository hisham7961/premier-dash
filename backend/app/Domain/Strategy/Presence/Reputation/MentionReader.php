<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Reputation;

use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\Observation;
use App\Domain\Research\Observations;
use App\Domain\Research\SourceKind;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Presence\OurSide;
use App\Domain\Strategy\Presence\PublicWords;
use App\Domain\Strategy\Presence\Written;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Models\ResearchPageVersion;
use App\Models\StrategyMention;
use Brick\Math\BigDecimal;

/**
 * What a public page of somebody else says about us, and what of it a person should look at.
 *
 * It lists what was seen and how much speaks for it. That a site imitates us or an article is no original is
 * never said here: those are questions, and a person answers them.
 */
final readonly class MentionReader
{
    /** Asked for less than this much of a hundred of our lowest price. */
    private const FAR_BELOW = '60';

    private const LOW_RATING = '2.5';

    private const ENOUGH_RATINGS = 10;

    public function __construct(private Observations $facts) {}

    /** @return array<string, mixed>|null the parts of a mention, or null where the page is ours or does not name us */
    public function read(Knowledge $who, ResearchPageVersion $version): ?array
    {
        $ours = OurSide::of($who);
        $page = $version->page()->with('host')->firstOrFail();
        $address = $page->canonical_address ?? $page->address;

        if ($ours->isOurs($address) || $ours->isOurs($page->address)) {
            return null;
        }

        $facts = $this->facts->of($version);
        $wording = $version->title."\n".$version->wording;
        $goods = self::goods($facts, $ours);
        $named = array_values(array_unique([...$ours->namedIn($wording), ...$ours->offersIn($wording), ...array_filter(array_column($goods, 'offer')), ...$ours->namedIn(implode("\n", array_filter(array_column($goods, 'brand'))))]));

        if ($named === []) {
            return null;
        }

        $listed = array_values(array_filter($goods, static fn (array $one): bool => $one['offer'] !== null || $one['is_our_brand']));
        $kind = self::kindOf($facts, $listed, $page->host?->kind);
        $mine = array_find($listed, static fn (array $one): bool => $one['price'] !== null) ?? $listed[0] ?? null;
        $rated = array_find($listed, static fn (array $one): bool => $one['rating'] !== null);
        $concerns = $kind === 'shop' ? [] : self::concerns($wording, $ours);
        [$issue, $strength, $signs, $needs] = $this->whatToAsk($who, $ours, $address, $version, $facts, $listed, $rated, $concerns);

        return [
            'address' => $address, 'address_digest' => hash('sha256', $address), 'host' => (string) PublicPlace::of($address)?->host,
            'research_page_id' => $page->id, 'research_version_id' => $version->id, 'title' => $version->title, 'kind' => $kind,
            'nature' => $issue === null ? StrategyMention::FACT : ($issue === 'unknown_seller' ? StrategyMention::QUESTION : StrategyMention::POSSIBLE_ISSUE),
            'issue' => $issue, 'strength' => $strength, 'signs' => Said::allToKept($signs), 'named' => $named, 'concerns' => $concerns,
            'rating' => $rated['rating'] ?? null, 'rating_of' => $rated['rating_of'] ?? null, 'rating_count' => $rated['count'] ?? null,
            'price' => $mine['price'] ?? null, 'price_currency' => isset($mine['price']) ? $mine['currency'] : null,
            'country' => $page->market, 'language' => $version->language, 'published_on' => $version->published_on?->toDateString(),
            'gist' => $issue === null ? null : hash('sha256', implode("\n", [$issue, ...$issue === 'price_far_below' ? [$signs[0]->toKept()['with']['theirs'] ?? ''] : [], ...$issue === 'concern' ? [$rated['rating'] ?? '', ...$concerns] : []])),
            'needs' => $needs,
            'observations' => array_values(array_unique(array_filter([...$mine['seen'] ?? [], ...$rated['seen'] ?? []]))),
        ];
    }

    /**
     * @param  list<Observation>  $facts
     * @param  list<array<string, mixed>>  $listed
     * @param  array<string, mixed>|null  $rated
     * @param  list<string>  $concerns
     * @return array{0: string|null, 1: string, 2: list<Said>, 3: list<string>} what is asked, how much speaks for it, its signs, and what a reader has to hold because of what of ours stands in them
     */
    private function whatToAsk(Knowledge $who, OurSide $ours, string $address, ResearchPageVersion $version, array $facts, array $listed, ?array $rated, array $concerns): array
    {
        $there = PublicPlace::of($address);
        $signs = [];
        $like = $there?->ownDomain() === null ? null : self::looksLike($there->host, $ours);
        $calls = self::callsItself($facts, $ours);
        $like !== null && $signs[] = Said::of('strategy_presence.signs.address_is_close', ['theirs' => $there->host, 'ours' => $like]);
        $calls !== null && $signs[] = Said::of('strategy_presence.signs.calls_itself_by_our_name', ['name' => $calls]);
        in_array(Extracted::NOT_WHO_IT_SAYS, (array) $version->signs, true) && $signs[] = Said::of('strategy_presence.signs.says_it_is_another_site');

        if ($like !== null) {
            return ['looks_like_our_site', match (count($signs)) {
                1 => 'weak', 2 => 'moderate', default => 'strong'
            }, $signs, []];
        }

        if ($calls !== null) {
            return ['uses_our_name', count($signs) > 1 ? 'moderate' : 'weak', $signs, []];
        }

        foreach ($listed as $one) {
            $lowest = $one['offer'] === null || $one['price'] === null ? null : self::lowest($ours->offers[$one['offer']]['prices'], $one['currency']);

            if ($lowest !== null && BigDecimal::of($one['price'])->multipliedBy(100)->isLessThan(BigDecimal::of($lowest)->multipliedBy(self::FAR_BELOW))) {
                return ['price_far_below', $one['by_number'] && ! $one['is_without_tax'] ? 'moderate' : 'weak', [
                    Said::of('strategy_presence.signs.price_far_below', ['theirs' => Written::money($one['price'], $one['currency']), 'ours' => Written::money($lowest, $one['currency'])]),
                    Said::of('strategy_presence.signs.'.($one['by_number'] ? 'same_number' : 'same_name_only')),
                    ...$one['is_without_tax'] ? [Said::of('strategy_presence.signs.without_tax')] : [],
                ], $ours->offers[$one['offer']]['needs']];
            }
        }

        if ($rated !== null && $rated['rating_of'] !== null && $rated['count'] >= self::ENOUGH_RATINGS
            && BigDecimal::of($rated['rating'])->multipliedBy(5)->isLessThanOrEqualTo(BigDecimal::of(self::LOW_RATING)->multipliedBy($rated['rating_of']))) {
            return ['concern', 'moderate', [Said::of('strategy_presence.signs.rated_low', ['rating' => $rated['rating'], 'of' => $rated['rating_of'], 'count' => $rated['count']])], []];
        }

        if ($concerns !== []) {
            return ['concern', 'weak', array_map(static fn (string $one): Said => Said::of('strategy_presence.signs.written_beside_our_name', ['theme' => Said::of('strategy_presence.themes.'.$one)]), $concerns), []];
        }

        $alone = self::broughtByUsAlone($who, array_filter(array_column($listed, 'brand_key')));

        if ($alone !== null) {
            return ['unknown_seller', 'weak', [Said::of('strategy_presence.signs.sells_what_we_alone_bring')], $alone->needs];
        }

        return [null, $listed !== [] || $version->wording !== null ? 'strong' : 'moderate', [], []];
    }

    /**
     * @param  list<Observation>  $facts
     * @return list<array<string, mixed>>
     */
    private static function goods(array $facts, OurSide $ours): array
    {
        $all = [];

        foreach ($facts as $one) {
            if ($one->thing !== 'product') {
                continue;
            }

            $all[$one->item] ??= ['name' => $one->about, 'brand' => null, 'gtin' => null, 'sku' => null, 'price' => null, 'currency' => null, 'is_without_tax' => false, 'rating' => null, 'rating_of' => null, 'count' => 0, 'seen' => []];
            $row = &$all[$one->item];

            match ($one->kind) {
                'brand', 'gtin' => $row[$one->kind] ??= $one->value,
                'price', 'low_price' => $row['price'] === null && $one->value !== null && array_diff($one->doubts, [Observation::WITHOUT_TAX]) === []
                    ? [$row['price'], $row['currency'], $row['is_without_tax'], $row['seen'][]] = [$one->value, $one->currency, ! $one->isSure(), $one->id] : null,
                'rating' => $row['rating'] === null && $one->value !== null ? [$row['rating'], $row['rating_of'], $row['seen'][]] = [$one->value, preg_match('/([\d.]+)$/', (string) $one->unit, $of) === 1 ? $of[1] : null, $one->id] : null,
                'ratings', 'reviews' => $row['count'] = max($row['count'], (int) $one->value),
                default => null,
            };
            unset($row);
        }

        return array_values(array_map(static function (array $one) use ($ours): array {
            // The number a shop gives an article is its own, so only the one of the trade counts here.
            $offer = $ours->offerOf(['name' => $one['name'], 'gtin' => $one['gtin']]);
            $brand = $ours->namedIn((string) $one['brand'])[0] ?? ($offer === null ? null : $ours->offers[$offer]['brand']);

            return [...$one, 'offer' => $offer, 'by_number' => $offer !== null && $one['gtin'] !== null && $ours->offerOf(['gtin' => $one['gtin']]) === $offer, 'is_our_brand' => $brand !== null, 'brand_key' => $brand];
        }, $all));
    }

    /**
     * @param  list<Observation>  $facts
     * @param  list<array<string, mixed>>  $listed
     */
    private static function kindOf(array $facts, array $listed, ?string $publisher): string
    {
        $has = static fn (string $thing): bool => array_any($facts, static fn (Observation $one): bool => $one->thing === $thing);

        return match (true) {
            array_any($listed, static fn (array $one): bool => $one['price'] !== null) => 'shop',
            array_any($listed, static fn (array $one): bool => $one['rating'] !== null) => 'review',
            $has('video') => 'video',
            $has('article') || $publisher === SourceKind::NEWS => 'article',
            $listed !== [] => 'shop',
            $has('organisation') && $has('row') => 'directory',
            default => 'other',
        };
    }

    /** The address of ours a host is written like, without being it. */
    private static function looksLike(string $host, OurSide $ours): ?string
    {
        [$label, $domain] = self::label($host);

        foreach ($ours->places as $one) {
            [$own, $ownDomain] = $one->ownDomain() === null ? ['', ''] : self::label($one->host);

            // Another name under the same domain belongs to whoever has that domain.
            if ($domain === $ownDomain) {
                continue;
            }

            // Short names are close to anything.
            if (strlen($own) >= 5 && strlen($own) < 60 && strlen($label) < 60 && ($label === $own || str_contains($label, $own) || (strlen($own) >= 7 && levenshtein($label, $own) <= 1))) {
                return $one->host;
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string} the word somebody chose, and the domain it stands in */
    private static function label(string $host): array
    {
        $parts = explode('.', $host);
        // `co.uk` and its like are no name.
        $ending = count($parts) > 2 && preg_match('/^(?:com?|net|org|gov|edu)$/', $parts[count($parts) - 2]) === 1 ? 2 : 1;

        return [str_replace('-', '', $parts[count($parts) - $ending - 1] ?? ''), implode('.', array_slice($parts, -$ending - 1))];
    }

    /** @param  list<Observation>  $facts */
    private static function callsItself(array $facts, OurSide $ours): ?string
    {
        foreach ($facts as $one) {
            if ((($one->thing === 'organisation' && $one->kind === 'name') || $one->kind === 'site_name') && $one->said !== null
                && array_any($ours->names, static fn (array $names): bool => in_array(OurSide::text($one->said), $names, true))) {
                return $one->said;
            }
        }

        return null;
    }

    /** What people are worried about in the sentences that name us. @return list<string> */
    private static function concerns(string $wording, OurSide $ours): array
    {
        $all = [];

        foreach (array_slice(preg_split('/[\n.!?؟]+/u', $wording) ?: [], 0, 3_000) as $sentence) {
            if (PublicWords::tone($sentence) === PublicWords::BAD && ($ours->namedIn($sentence) !== [] || $ours->offersIn($sentence) !== [])) {
                $all = [...$all, ...PublicWords::themes($sentence)];
            }
        }

        return array_values(array_unique($all));
    }

    /** @param  list<array{amount: string, currency: string}>  $prices */
    private static function lowest(array $prices, ?string $currency): ?string
    {
        $all = array_column(array_filter($prices, static fn (array $one): bool => $one['currency'] === $currency), 'amount');

        return $all === [] ? null : array_reduce($all, static fn (string $low, string $one): string => bccomp($one, $low, 6) < 0 ? $one : $low, $all[array_key_first($all)]);
    }

    /** @param  array<string>  $brands */
    private static function broughtByUsAlone(Knowledge $who, array $brands): ?Statement
    {
        return array_find($who->brands(), static fn (Statement $one): bool => in_array($one->key, $brands, true) && is_array($one->value)
            && array_intersect(['exclusive_distributor', 'own_label'], [$one->value['role'] ?? null, ...array_column((array) ($one->value['roles'] ?? []), 'role')]) !== []);
    }
}
