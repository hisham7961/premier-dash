<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Registers;

use App\Domain\Access\EntityClock;
use App\Domain\Research\Allowance;
use App\Domain\Research\LinkRule;
use App\Domain\Research\Observation;
use App\Domain\Research\Observations;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\SiteReader;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Parties\WhatIsOurs;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntityRegistration;
use App\Models\ResearchPageVersion;
use App\Models\StrategyAsset;
use App\Models\StrategyOffer;

/**
 * Reads an address a person confirmed as ours, to find what else of ours it leads to, what shows that it is
 * ours, and what it asks for the product it is the page of.
 *
 * What it finds waits for a person. That a site of ours leads to an account is a reason to ask, and only
 * where that account is on record already does it stand beside the word of whoever confirmed it.
 */
final readonly class AssetScout
{
    public const PURPOSE = 'presence';

    /** The pages of a site that name its accounts and its number. */
    private const WHERE_IT_SAYS_SO = ['/(?:contact|about|stores?|branches|apps?|legal|imprint)[^/]*/?$'];

    private const MOST_PAGES = 4;

    private const MOST_CANDIDATES = 40;

    /** Fewer digits than that stand on many pages by chance. */
    private const SHORTEST_NUMBER = 6;

    public function __construct(
        private PageReader $pages,
        private SiteReader $sites,
        private Observations $observations,
        private AssetBook $assets,
        private RegisterDesk $desk,
        private FactBook $facts,
        private EntityClock $clock,
    ) {}

    /** @return array{state: string, reason: string|null, found: int, supported: int, prices: int} */
    public function look(Knowledge $who, StrategyAsset $asset, Allowance $allowance): array
    {
        $read = $this->pages->read(new PageRequest((string) $asset->address, self::PURPOSE, mayRender: true), $allowance);
        $asset->update(['looked_at' => now(), 'look_state' => $read->state, 'look_reason' => $read->reason === null ? null : mb_substr($read->reason, 0, 64)]);
        $told = ['state' => $read->state, 'reason' => $read->reason, 'found' => 0, 'supported' => 0, 'prices' => 0];

        if ($read->version === null || $asset->state !== StrategyAsset::CONFIRMED) {
            return $told;
        }

        $versions = [$read->version];

        if (in_array($asset->kind, StrategyAsset::SITES, true)) {
            $others = $this->sites->follow($read->version, new LinkRule(self::WHERE_IT_SAYS_SO, self::PURPOSE, most: self::MOST_PAGES), $allowance);
            $versions = [...$versions, ...array_filter(array_map(static fn (PageRead $one): ?ResearchPageVersion => $one->version, $others))];
            $told = $this->followLinks($who, $asset, $versions, $told);
        }

        if ($asset->role === StrategyAsset::OFFICIAL && $this->namesUs($who, $versions)) {
            $this->assets->support($asset, Said::of('strategy_know.supported.number_on_page'), $asset, $this->today($who));
            $told['supported']++;
        }

        $told['prices'] = $this->comparePrices($who, $asset, $read->version);

        return $told;
    }

    /**
     * @param  list<ResearchPageVersion>  $versions
     * @param  array{state: string, reason: string|null, found: int, supported: int, prices: int}  $told
     * @return array{state: string, reason: string|null, found: int, supported: int, prices: int}
     */
    private function followLinks(Knowledge $who, StrategyAsset $site, array $versions, array $told): array
    {
        $seen = [];

        foreach ($versions as $version) {
            foreach ($version->links ?? [] as $link) {
                $place = PublicPlace::of($link['to'] ?? null);

                if ($place === null || ! $place->isShared || isset($seen[$place->whole]) || AssetBook::accountIn($place) === null || AssetBook::kindOf($place) === 'other' || count($seen) >= self::MOST_CANDIDATES) {
                    continue;
                }

                $seen[$place->whole] = true;
                $why = Said::of('strategy_know.supported.linked_from', ['site' => (string) $site->host]);
                [$row, $isNew] = $this->assets->enter($who->company, [
                    'address' => (string) $link['to'], 'strategy_brand_id' => $site->strategy_brand_id, 'country' => $site->country, 'found_from_id' => (int) $site->id,
                ], Origin::PUBLIC, null, why: [$why]);

                if ($row === null) {
                    continue;
                }

                $told['found'] += $isNew ? 1 : 0;

                // The site of a reseller leads to the accounts of the reseller.
                if ($row->id !== $site->id && $site->role === StrategyAsset::OFFICIAL && $row->role === StrategyAsset::OFFICIAL) {
                    $this->assets->support($row, $why, $site, $this->today($who));
                    $told['supported']++;
                }
            }
        }

        return $told;
    }

    private function today(Knowledge $who): string
    {
        return $this->clock->today($who->company)->toDateString();
    }

    /**
     * Whether a number of ours that is on record stands on the page.
     *
     * @param  list<ResearchPageVersion>  $versions
     */
    private function namesUs(Knowledge $who, array $versions): bool
    {
        $numbers = LegalEntityRegistration::query()->where('legal_entity_id', $who->company->id)->whereNotNull('number')->pluck('number')
            ->push($who->company->registration_number, $who->company->tax_identification_number)->filter()
            ->map(static fn (mixed $one): string => WhatIsOurs::number((string) $one))->filter(static fn (string $one): bool => mb_strlen($one) >= self::SHORTEST_NUMBER);

        foreach ($versions as $version) {
            $words = WhatIsOurs::number((string) $version->wording);

            foreach ($numbers as $number) {
                if (preg_match('/(?<!\d)'.preg_quote($number, '/').'(?!\d)/u', $words) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /** What the page asks for the product it is the page of, beside what the company said it asks. */
    private function comparePrices(Knowledge $who, StrategyAsset $asset, ResearchPageVersion $version): int
    {
        $offer = $asset->strategy_offer_id === null || $asset->role !== StrategyAsset::OFFICIAL ? null : StrategyOffer::query()->find($asset->strategy_offer_id);

        if ($offer === null) {
            return 0;
        }

        $prices = array_values(array_filter($this->observations->of($version), static fn (Observation $one): bool => $one->kind === 'price' && $one->isSure() && $one->value !== null && $one->currency !== null));

        // Several prices are several things, and which of them is ours is a question for a person.
        if (count(array_unique(array_map(static fn (Observation $one): string => $one->value.' '.$one->currency, $prices))) !== 1) {
            return 0;
        }

        $this->facts->propose($who->company, OfferBook::price(
            $offer, ['price' => (string) $prices[0]->value, 'currency' => (string) $prices[0]->currency, 'address' => (string) $asset->address], Origin::PUBLIC, 'page:'.$asset->digest,
            substr($prices[0]->observedOn, 0, 10), [EvidenceDraft::ofObservation($prices[0], Said::of('strategy_know.rests_on.price_on_page'))], $asset->country, Said::of('strategy_know.found.price_on_page', ['site' => (string) $asset->host]),
        ));

        return 1;
    }
}
