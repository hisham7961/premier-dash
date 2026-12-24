<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\ResearchPageVersion;
use App\Models\StrategyParty;
use App\Models\StrategyPresencePlace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which sites and channels are looked at: those the profile calls ours, and those of the few competitors
 * somebody confirmed. Nobody types an address here, because the profile is where a company says what is its own.
 */
final class PresencePlaces
{
    /** More peers than this make a comparison nobody reads, and visits nobody asked for. */
    public const MOST_PEERS = 5;

    private const MOST_CHANNELS_OF_A_PEER = 3;

    private const KINDS = ['website' => StrategyPresencePlace::SITE, 'store' => StrategyPresencePlace::SITE, 'product_page' => StrategyPresencePlace::SITE];

    /** Bring the list in line with the profile and the book of parties. What was seen at an address that left stays. */
    public function follow(Knowledge $who): void
    {
        $kept = [];

        foreach ($who->assets() as $one) {
            $value = is_array($one->value) ? $one->value : [];
            $address = $value['address'] ?? null;

            if (! $one->saysSomething() || ! is_string($address) || in_array($value['kind'] ?? null, ['alias', 'keyword'], true)) {
                continue;
            }

            $kept[] = $this->keep($who, $address, self::kindOf($address, $value['kind'] ?? null), [
                'name' => $one->name('en') ?? $one->name('ar') ?? PublicPlace::of($address)?->whole, 'name_ar' => $one->name('ar'), 'said_in' => $one->key,
                'brand_key' => $this->brandKey($who, $value['brand_id'] ?? null), 'country' => $value['country'] ?? $one->market, 'language' => $value['language'] ?? $one->language, 'needs' => $one->needs,
            ]);
        }

        foreach ($this->peers($who) as $peer) {
            $kept[] = $this->keep($who, (string) $peer->address, PublicPlace::of($peer->address)?->isShared === true ? self::kindOf((string) $peer->address) : StrategyPresencePlace::SITE, ['name' => $peer->name, 'name_ar' => $peer->name_ar, 'strategy_party_id' => $peer->id, 'needs' => $peer->needs]);
        }

        $kept = array_filter($kept);
        $peers = $this->peers($who)->pluck('id');

        // A feed or a channel was found on a site and stays for as long as the site does.
        self::all()->whateverItNeeds()->whereNotIn('id', $kept)
            ->where(static fn (Builder $any): Builder => $any->whereNotNull('said_in')->orWhere(static fn (Builder $of): Builder => $of->whereNotNull('strategy_party_id')->whereNotIn('strategy_party_id', $peers)))
            ->update(['is_followed' => false]);
    }

    /** What a site leads to that is read without an account: its feed, and at a competitor its channels. */
    public function foundOn(Knowledge $who, StrategyPresencePlace $site, ResearchPageVersion $home): void
    {
        $channels = 0;

        foreach (array_slice((array) $home->links, 0, 400) as $link) {
            $to = PublicPlace::of($link['to'] ?? null);
            $kind = $to === null ? null : (($link['rel'] ?? null) === 'feed' && $to->host === $site->host ? StrategyPresencePlace::FEED : self::kindOf((string) $link['to']));

            if ($kind === StrategyPresencePlace::FEED) {
                $this->keep($who, $link['to'], $kind, ['name' => $site->name, 'name_ar' => $site->name_ar, 'strategy_party_id' => $site->strategy_party_id, 'brand_key' => $site->brand_key, 'country' => $site->country, 'needs' => $site->needs], false);
            } elseif (! $site->isOurs() && in_array($kind, StrategyPresencePlace::NETWORKS, true) && $to->saysWho() && $channels < self::MOST_CHANNELS_OF_A_PEER) {
                $channels++;
                $this->keep($who, $link['to'], $kind, ['name' => $site->name, 'name_ar' => $site->name_ar, 'strategy_party_id' => $site->strategy_party_id, 'needs' => $site->needs], false);
            }
        }
    }

    /** @return Builder<StrategyPresencePlace> */
    public static function all(): Builder
    {
        return StrategyPresencePlace::query();
    }

    /** @return Builder<StrategyPresencePlace> the ones of the company itself that are looked at */
    public static function ours(): Builder
    {
        return self::all()->whereNull('strategy_party_id')->where('is_followed', true);
    }

    /** @return Builder<StrategyPresencePlace> of those who are confirmed as competitors at this moment, and not when their list was last brought in line */
    public static function ofPeers(): Builder
    {
        return self::all()->where('is_followed', true)->whereHas('party', static fn (Builder $party): Builder => self::areCompetitors($party));
    }

    public static function digest(string $address): ?string
    {
        $place = PublicPlace::of($address);

        return $place === null ? null : hash('sha256', $place->whole);
    }

    /** @param  array<string, mixed>  $with */
    private function keep(Knowledge $who, string $address, string $kind, array $with, bool $renews = true): ?int
    {
        $there = PublicPlace::of($address);
        $address = (string) preg_replace('#^http://#i', 'https://', preg_match('#^https?://#i', $address) === 1 ? $address : 'https://'.$address);

        if ($there === null || ! $there->saysWho() || ! PublicPlace::isAPage($address)) {
            return null;
        }

        // Two addresses on one site of our own are one site, and it is gone through once.
        $known = self::all()->whateverItNeeds()->where($kind === StrategyPresencePlace::SITE
            ? ['kind' => $kind, 'host' => $there->host] : ['address_digest' => hash('sha256', $there->whole)])->first();
        $row = [...$with, 'kind' => $kind, 'host' => $there->host, 'is_followed' => true, 'name' => mb_substr((string) ($with['name'] ?? $there->whole), 0, 300)];
        $row['country'] = is_string($row['country'] ?? null) && preg_match('/^[A-Z]{2}$/', $row['country']) === 1 ? $row['country'] : null;

        if ($known !== null) {
            $renews && $known->update($known->strategy_party_id === null && isset($with['strategy_party_id']) ? ['is_followed' => true] : $row);

            return (int) $known->id;
        }

        return (int) StrategyPresencePlace::query()->createOrFirst(
            ['legal_entity_id' => $who->company->id, 'address_digest' => hash('sha256', $there->whole)], [...$row, 'address' => mb_substr($address, 0, 2_048)],
        )->id;
    }

    /** @return Collection<int, StrategyParty> */
    private function peers(Knowledge $who): Collection
    {
        return self::areCompetitors(StrategyParty::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id))->whereNotNull('address')
            ->orderBy('decided_at')->orderBy('id')->limit(self::MOST_PEERS)->get();
    }

    /** @param  Builder<StrategyParty>  $parties  @return Builder<StrategyParty> */
    private static function areCompetitors(Builder $parties): Builder
    {
        return $parties->where('state', StrategyParty::CONFIRMED)->whereHas('roles', static fn (Builder $role): Builder => $role->where('role', PartyRole::COMPETITOR));
    }

    private function brandKey(Knowledge $who, mixed $id): ?string
    {
        return $id === null ? null : (array_find($who->brands(), static fn ($one): bool => is_array($one->value) && (string) ($one->value['id'] ?? '') === (string) $id)?->key);
    }

    private static function kindOf(string $address, ?string $said = null): string
    {
        $host = (string) PublicPlace::of($address)?->host;
        $network = array_find(StrategyPresencePlace::NETWORKS, static fn (string $one): bool => preg_match('/(?:^|\.)'.$one.'\.com$/', $host) === 1)
            ?? match (true) {
                preg_match('/(?:^|\.)(?:fb|twitter)\.com$/', $host) === 1 => str_contains($host, 'twitter') ? 'x' : 'facebook',
                $host === 'youtu.be' => 'youtube',
                default => null,
            };

        return $network ?? match (true) {
            in_array($said, [...StrategyPresencePlace::NETWORKS, 'marketplace', 'app_store', 'google_play'], true) => $said,
            $said === null || isset(self::KINDS[$said]) => PublicPlace::of($address)?->ownDomain() === null ? 'other' : StrategyPresencePlace::SITE,
            default => 'other',
        };
    }
}
