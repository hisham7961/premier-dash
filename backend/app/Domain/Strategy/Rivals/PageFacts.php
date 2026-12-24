<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Intelligence\Comparable\Measure;
use App\Domain\Money\Money;
use App\Domain\Research\Observation;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;

/**
 * What the facts of one page say about a competitor, in the terms of this piece.
 *
 * A price beside a struck out one is an offer, and the struck out one the list price. A used article is no
 * article of theirs in the sense of a comparison and is left out.
 */
final class PageFacts
{
    /** Why a price of a used or reopened article is not laid beside a new one. */
    private const NEW = ['new', null];

    /**
     * @param  list<Observation>  $facts
     * @return array{items: list<array{draft: ItemDraft, seen: Observation, prices: list<array{PriceDraft, Observation}>, sightings: list<array{SightingDraft, Observation}>}>, sightings: list<array{SightingDraft, Observation}>}
     */
    public static function of(array $facts, StrategyRivalPage $page, string $address): array
    {
        $groups = [];

        foreach ($facts as $fact) {
            $groups[$fact->thing.'#'.$fact->item][$fact->kind][] = $fact;
        }

        $sold = array_filter($groups, static fn (string $key): bool => preg_match('/^(?:product|app)#/', $key) === 1, ARRAY_FILTER_USE_KEY);
        $rows = array_filter($groups, static fn (string $key): bool => $page->kind === 'plans' && str_starts_with($key, 'row#'), ARRAY_FILTER_USE_KEY);
        $path = self::said($groups, 'path');
        $found = ['items' => [], 'sightings' => []];

        foreach ([...$sold, ...$rows] as $key => $of) {
            $item = self::item($of, str_starts_with($key, 'app#'), str_starts_with($key, 'row#'), $page, count($sold) === 1 ? $address : null, count($sold) === 1 ? $path : null);
            $item === null || $found['items'][] = $item;
        }

        foreach ($groups as $of) {
            $found['sightings'] = [...$found['sightings'], ...self::beside($of, $page)];
        }

        return $found;
    }

    /**
     * @param  array<string, list<Observation>>  $of
     * @return array{draft: ItemDraft, seen: Observation, prices: list<array{PriceDraft, Observation}>, sightings: list<array{SightingDraft, Observation}>}|null
     */
    private static function item(array $of, bool $isApp, bool $isRow, StrategyRivalPage $page, ?string $address, ?string $path): ?array
    {
        $first = array_first($of)[0];
        $name = trim($first->about);

        if ($name === '' || ($isRow && ! isset($of['price'])) || ! in_array(($of['condition'][0] ?? null)?->said, self::NEW, true)) {
            return null;
        }

        $word = static fn (string $kind): ?string => ($of[$kind][0] ?? null)?->said;
        $isPlan = $isRow || $page->kind === 'plans';
        // What stands beside a price says for whom it is, and a plan for fifty may be priced by the user.
        $isForOne = $isPlan && Measure::isForOne($first->excerpt.' '.($of['price'][0] ?? null)?->excerpt.' '.($of['price'][0] ?? null)?->unit);
        $steps = $path === null ? [] : explode(' / ', $path);
        $draft = new ItemDraft(
            match (true) {
                $isApp => StrategyRivalItem::APP, $isPlan => StrategyRivalItem::PLAN, default => StrategyRivalItem::PRODUCT
            },
            $name, null, $word('brand'),
            // The last step of a path is the page itself.
            $word('category') ?? (count($steps) > 2 ? $steps[count($steps) - 2] : null),
            array_filter(['gtin' => $word('gtin'), 'mpn' => $word('mpn'), 'sku' => $word('sku')]),
            $isForOne ? 'per user' : ($isApp ? null : $word('size')),
            $isPlan ? self::periodIn($name.' '.$first->excerpt) : null,
            address: $address,
        );
        $sightings = [];

        foreach (['availability' => 'availability', 'version' => 'version'] as $kind => $as) {
            isset($of[$kind]) && $sightings[] = [new SightingDraft($as, (string) $of[$kind][0]->said, place: $of[$kind][0]->place, doubts: $of[$kind][0]->doubts), $of[$kind][0]];
        }

        foreach ($of['runs_on'] ?? [] as $one) {
            $sightings[] = [new SightingDraft('platform', (string) $one->said), $one];
        }

        $rating = self::rating($of);
        $rating === null || $sightings[] = $rating;

        return ['draft' => $draft, 'seen' => $of['name'][0] ?? $first, 'prices' => self::prices($of), 'sightings' => $sightings];
    }

    /**
     * @param  array<string, list<Observation>>  $of
     * @return list<array{PriceDraft, Observation}>
     */
    private static function prices(array $of): array
    {
        $seller = ($of['seller'][0] ?? null)?->said;
        $prices = [];
        $struck = $of['list_price'][0] ?? null;

        foreach (['list_price' => StrategyRivalPrice::LIST, 'price' => StrategyRivalPrice::LIST, 'low_price' => StrategyRivalPrice::FROM, 'high_price' => StrategyRivalPrice::TO] as $kind => $as) {
            foreach ($of[$kind] ?? [] as $one) {
                if ($one->value === null || $one->currency === null || preg_match('/^\d{1,14}(?:\.\d{1,6})?$/D', $one->value) !== 1) {
                    continue;
                }

                if ($kind === 'price' && $struck?->value !== null && $struck->currency === $one->currency) {
                    // The same number struck out and asked is one price.
                    if (bccomp($one->value, $struck->value, 6) >= 0) {
                        continue;
                    }

                    $as = StrategyRivalPrice::OFFER;
                }

                $prices[] = [new PriceDraft($as, Money::of($one->value, $one->currency), $one->place, $seller, $one->happenedOn, $one->validUntil, doubts: $one->doubts), $one];
            }
        }

        return $prices;
    }

    /**
     * What stands on a page beside articles: who they are, where, and what they announce.
     *
     * @param  array<string, list<Observation>>  $of
     * @return list<array{SightingDraft, Observation}>
     */
    private static function beside(array $of, StrategyRivalPage $page): array
    {
        $first = array_first($of)[0];
        $found = [];

        if (in_array($first->thing, ['product', 'app', 'row'], true)) {
            return [];
        }

        foreach ($of['profile'] ?? [] as $one) {
            $found[] = [new SightingDraft('channel', (string) $one->said, nature: Observation::CLAIM), $one];
        }

        foreach ($of['country'] ?? [] as $one) {
            $found[] = [new SightingDraft('place', (string) $one->said, place: $one->place, nature: Observation::CLAIM), $one];
        }

        foreach ($of['also_in'] ?? [] as $one) {
            $one->place === null || $found[] = [new SightingDraft('place', $one->place, place: $one->place, nature: Observation::CLAIM), $one];
        }

        $title = $of['title'][0] ?? null;

        if ($title?->said !== null && $title->thing !== 'page') {
            $found[] = [new SightingDraft($page->kind === 'app' ? 'release_note' : ($title->thing === 'video' ? 'content' : 'announcement'), $title->said, nature: Observation::CLAIM, publishedOn: $title->publishedOn), $title];
        }

        $rating = self::rating($of);
        $rating === null || $found[] = $rating;

        return $found;
    }

    /**
     * @param  array<string, list<Observation>>  $of
     * @return array{SightingDraft, Observation}|null
     */
    private static function rating(array $of): ?array
    {
        $rating = $of['rating'][0] ?? null;
        $behind = ($of['ratings'][0] ?? $of['reviews'][0] ?? null)?->value;

        return $rating?->value === null ? null : [
            new SightingDraft('rating', $rating->value, number: $rating->value, unit: $rating->unit, sample: $behind === null ? null : (int) $behind, nature: Observation::OPINION), $rating,
        ];
    }

    /** @param  array<string, array<string, list<Observation>>>  $groups */
    private static function said(array $groups, string $kind): ?string
    {
        foreach ($groups as $of) {
            if (isset($of[$kind])) {
                return $of[$kind][0]->said;
            }
        }

        return null;
    }

    /** How often a plan is paid for, where its words say so once. */
    public static function periodIn(string $words): ?string
    {
        $words = mb_strtolower($words);
        $said = array_filter([
            'month' => preg_match('#/ ?mo(?:nth)?\b|\bmonthly\b|\b(?:per|a) month\b|شهري|في الشهر|/ ?شهر#u', $words) === 1,
            'year' => preg_match('#/ ?(?:yr|year)\b|\b(?:yearly|annual(?:ly)?)\b|\b(?:per|a) year\b|سنوي|في السنة|/ ?سنة#u', $words) === 1,
            'week' => preg_match('#/ ?(?:wk|week)\b|\bweekly\b|\bper week\b|اسبوعي|أسبوعي#u', $words) === 1,
        ]);

        return count($said) === 1 ? array_key_first($said) : null;
    }
}
