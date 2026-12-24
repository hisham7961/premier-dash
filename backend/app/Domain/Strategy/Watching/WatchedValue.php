<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Research\Observation;
use App\Domain\Strategy\Discovery\ReadWords;
use App\Domain\Strategy\Discovery\SiteSeen;
use App\Domain\Strategy\Ports\LegalReference;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Models\StrategyWatchItem;

/**
 * What a followed subject is at one moment, in the form it is kept and compared in.
 *
 * @phpstan-type Fact array{thing: string, what: string, about: string, value: string, unit: string|null, currency: string|null, place: string|null, until: string|null, published: string|null, observation: int, doubts: list<string>}
 */
final class WatchedValue
{
    /** What of a page is followed. The rest is how it is written. */
    private const FOLLOWED = [
        'price', 'low_price', 'high_price', 'list_price', 'availability', 'rating', 'reviews', 'name', 'title', 'legal_name', 'country', 'views', 'amount', 'version', 'published',
    ];

    private const MOST = 300;

    /** What a price is followed by. The price before an offer is none that anybody pays. */
    private const PRICES = ['price', 'low_price', 'high_price', 'amount'];

    /**
     * @param  string|null  $only  the name of the one thing that is followed on the page
     * @return array{title: string|null, wording: string, version: int, facts: array<string, Fact>, unclear: int}
     */
    public static function ofPage(SiteSeen $page, ?string $only = null): array
    {
        $only = $only === null ? null : ReadWords::of($only)->text;
        [$facts, $twice] = [[], []];

        foreach ($page->facts as $one) {
            if ($one->value === null || ! in_array($one->kind, self::FOLLOWED, true) || ($only !== null && ! ReadWords::of($one->about)->holds($only))) {
                continue;
            }

            $key = self::keyOf($one);

            // A page that says two prices of the same thing says none that can be followed.
            if (isset($facts[$key]) && $facts[$key]['value'] !== $one->value) {
                $twice[$key] = true;
            }

            $facts[$key] ??= [
                'thing' => $one->thing, 'what' => $one->kind, 'about' => mb_substr($one->about, 0, 300), 'value' => mb_substr($one->value, 0, 500), 'unit' => $one->unit, 'currency' => $one->currency, 'place' => $one->place,
                'until' => $one->validUntil, 'published' => $one->publishedOn, 'observation' => $one->id, 'doubts' => $one->doubts,
            ];
        }

        return [
            'title' => $page->versions[0]->title, 'wording' => $page->versions[0]->wording_digest, 'version' => (int) $page->versions[0]->id,
            'facts' => array_slice(array_diff_key($facts, $twice), 0, self::MOST), 'unclear' => count($twice),
        ];
    }

    /**
     * Why what is followed on a page cannot be told from it, or null where it can.
     *
     * @param  array<string, mixed>  $value  as {@see self::ofPage()} gives it
     */
    public static function whyNotSeen(StrategyWatchItem $item, array $value): ?string
    {
        $has = static fn (string $field, array $any): bool => array_any($value['facts'], static fn (array $one): bool => in_array($one[$field], $any, true));

        return match (true) {
            $item->kind === 'price' && ! $has('what', self::PRICES) => $value['unclear'] > 0 ? 'price_is_unclear' : 'price_not_on_the_page',
            $item->kind === 'product' && ! $has('thing', ['product', 'app']), $item->only !== null && $value['facts'] === [] => 'not_on_the_page',
            default => null,
        };
    }

    /** @return array{state: string, references: list<string>, as_of: string|null} the state on record and the versions it rests on, and none of its words */
    public static function ofLaw(LegalStanding $law): array
    {
        $rests = array_map(static fn (LegalReference $one): string => $one->type.':'.$one->id.':'.$one->version, $law->references);
        sort($rests);

        return ['state' => $law->state, 'references' => $rests, 'as_of' => $law->asOf];
    }

    private static function keyOf(Observation $one): string
    {
        return substr(hash('sha256', json_encode([$one->thing, $one->kind, ReadWords::of($one->about)->text, $one->unit, $one->currency, $one->place], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), 0, 24);
    }
}
