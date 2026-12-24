<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Registers;

use App\Domain\Research\Way\Address;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Parties\WhatIsOurs;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The public addresses of one company, and the names and words it is found by.
 *
 * An address is brought into one spelling and its form is looked at. Whose it is, a person says; what else
 * shows it is kept beside that. Nothing here asks for a password, a key or the right to post.
 */
final readonly class AssetBook
{
    /** The kind of each place many share, by the name of its site. */
    private const KIND_OF_HOST = [
        'instagram' => 'instagram', 'facebook' => 'facebook', 'fb' => 'facebook', 'tiktok' => 'tiktok', 'snapchat' => 'snapchat', 'youtube' => 'youtube', 'youtu' => 'youtube',
        'twitter' => 'x', 'x' => 'x', 'linkedin' => 'linkedin', 'amazon' => 'marketplace', 'noon' => 'marketplace', 'ebay' => 'marketplace', 'etsy' => 'marketplace',
        'alibaba' => 'marketplace', 'aliexpress' => 'marketplace', 'talabat' => 'marketplace', 'jumia' => 'marketplace', 'souq' => 'marketplace', 'walmart' => 'marketplace',
    ];

    /** The first part of a path that leads to a post, a button or a search, and to nobody's account. */
    private const NOBODYS = '/^(?:p|reel|reels|explore|share|sharer|sharer\.php|share\.php|intent|watch|hashtag|search|login|signup|tr|plugins|dialog|embed|shorts|status|home|policies|legal|about|help|privacy|terms|sharing|feed|shareArticle)$/i';

    public function __construct(private RegisterDesk $desk) {}

    /**
     * What an address is, or what is wrong with it.
     *
     * @return array{0: array{kind: string, address: string, host: string, digest: string}|null, 1: list<string>}
     */
    public static function read(string $written, ?string $kind = null): array
    {
        $written = trim($written);
        $address = Address::of(preg_match('#^https?://#i', $written) === 1 ? $written : 'https://'.$written);
        $place = PublicPlace::of($address?->url);

        if ($address === null || $place === null) {
            return [null, ['address_not_read']];
        }

        $known = self::kindOf($place);

        return match (true) {
            ! $place->saysWho() || ($known !== null && in_array($known, StrategyAsset::NETWORKS, true) && self::accountIn($place) === null) => [null, ['names_no_account']],
            // A page of a network is what it is, whatever it is entered as.
            $kind !== null && $known !== null && $kind !== $known && $kind !== 'product_page' => [null, ['address_is_of_another_kind']],
            $kind !== null && $known === null && in_array($kind, [...StrategyAsset::NETWORKS, 'app_store', 'google_play'], true) => [null, ['address_is_of_another_kind']],
            default => [['kind' => $kind ?? $known ?? 'other', 'address' => $address->url, 'host' => $place->host, 'digest' => hash('sha256', $place->whole)], []],
        };
    }

    /**
     * The same for a name or a word, which has no address.
     *
     * @param  array<string, mixed>  $said  `kind`, `name`, `name_ar`
     * @return array{0: array{kind: string, address: null, host: null, digest: string}|null, 1: list<string>}
     */
    public static function word(array $said): array
    {
        $names = WhatIsOurs::folded([$said['name'] ?? null, $said['name_ar'] ?? null]);

        return $names === [] ? [null, ['name_missing']] : [['kind' => $said['kind'], 'address' => null, 'host' => null, 'digest' => hash('sha256', $said['kind'].':'.implode('|', $names))], []];
    }

    /**
     * @param  array<string, mixed>  $said  `kind`, `address` or `name`, `name_ar`, and what else is known of it
     * @param  list<EvidenceDraft>  $evidence
     * @param  list<Said>  $why
     * @return array{0: StrategyAsset|null, 1: bool, 2: list<string>} the row, whether it is new, and what stands in the way
     */
    public function enter(LegalEntity $company, array $said, string $origin, ?User $by, array $evidence = [], array $why = [], bool $isPublic = false): array
    {
        if (in_array($said['kind'] ?? null, StrategyAsset::WORDS, true)) {
            [$place, $problems] = self::word($said);
        } else {
            [$place, $problems] = self::read((string) ($said['address'] ?? ''), $said['kind'] ?? null);
        }

        if ($place === null || $problems !== []) {
            return [null, false, $problems];
        }

        return DB::transaction(function () use ($company, $said, $place, $origin, $by, $evidence, $why, $isPublic): array {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            $known = StrategyAsset::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('digest', $place['digest'])->first();

            if ($known !== null) {
                $this->desk->rests($company, $known, $evidence);

                return [$known, false, []];
            }

            $row = new StrategyAsset([
                ...array_intersect_key($said, array_flip(['name', 'name_ar', 'strategy_brand_id', 'strategy_offer_id', 'activity', 'role', 'country', 'language', 'audience', 'looked_every', 'note', 'found_from_id'])),
                ...$place, 'origin' => $origin, 'why' => Said::allToKept($why), 'needs' => [], 'supported_by' => [],
            ]);
            $row->role ??= StrategyAsset::OFFICIAL;
            $row->looked_every ??= 'never';

            return [$this->desk->enter($company, $row, $by, $evidence, $isPublic), true, []];
        });
    }

    /**
     * Something besides the word of a person shows that it is theirs. The same is written down once, with the
     * address of ours it was read at and the day it was last read there.
     */
    public function support(StrategyAsset $asset, Said $by, StrategyAsset $from, string $on): void
    {
        $shown = [...$by->toKept(), 'from' => (int) $from->id];
        $others = array_values(array_filter($asset->supported_by ?? [], static fn (array $one): bool => array_diff_key($one, ['on' => null]) != $shown));
        $isNew = count($others) === count($asset->supported_by ?? []);
        $asset->update(['supported_by' => [...$others, [...$shown, 'on' => $on]]]);

        if ($isNew) {
            $this->desk->note($asset, 'supported', null, ['supported_by' => ['from' => null, 'to' => $by->toKept()]]);
        }
    }

    public static function kindOf(PublicPlace $place): ?string
    {
        if (! $place->isShared) {
            return null;
        }

        return match (true) {
            str_starts_with($place->host, 'apps.apple.') || str_starts_with($place->host, 'itunes.apple.') => 'app_store',
            str_starts_with($place->host, 'play.google.') => 'google_play',
            default => self::KIND_OF_HOST[self::site($place->host)] ?? 'other',
        };
    }

    /** The account an address of a network names, or null for a post, a button or the front page. */
    public static function accountIn(PublicPlace $place): ?string
    {
        $parts = array_values(array_filter(explode('/', substr($place->whole, strlen($place->host))), static fn (string $one): bool => $one !== ''));
        $first = $parts[0] ?? '';

        return match (true) {
            $first === '' || str_starts_with($first, '?') || preg_match(self::NOBODYS, $first) === 1 => null,
            in_array($first, ['company', 'channel', 'c', 'user', 'add', 'pages'], true) => $parts[1] ?? null,
            default => $first,
        };
    }

    /** `amazon` of `amazon.com.sa`. */
    private static function site(string $host): string
    {
        $parts = explode('.', $host);

        foreach (array_keys(self::KIND_OF_HOST) as $name) {
            if (in_array($name, $parts, true)) {
                return $name;
            }
        }

        return $parts[0];
    }
}
