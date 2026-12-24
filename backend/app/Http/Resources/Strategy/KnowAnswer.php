<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Strategy\Said;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyEvidenceImport;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use App\Models\StrategyProfileVersion;
use App\Models\StrategyRegisterChange;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** How the facts, the registers and the versions of a company are told. Shapes only: nothing is asked for here. */
final class KnowAnswer
{
    /** @return array{total: int, page: int, pages: int, last_page: int, per_page: int} */
    public static function pages(LengthAwarePaginator $page): array
    {
        return ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage()];
    }

    /** @return array<string, mixed> */
    public static function fact(StrategyProfileFact $one): array
    {
        return [
            'id' => (int) $one->id, 'section' => $one->section, 'key' => $one->key, 'market' => $one->market, 'value' => $one->value, 'language' => $one->language,
            'standing' => $one->standing, 'origin' => $one->origin, 'found_as' => $one->found_as === null ? null : Said::fromKept($one->found_as),
            'said_on' => $one->said_on->toDateString(), 'last_found_on' => $one->last_found_on->toDateString(), 'state' => $one->state, 'is_public' => $one->is_public,
            'stated_by' => self::person($one->statedBy), 'decided_by' => self::person($one->decidedBy), 'decided_at' => $one->decided_at?->toIso8601String(),
            'because' => $one->decided_because, 'superseded_by_id' => $one->superseded_by_id === null ? null : (int) $one->superseded_by_id,
        ];
    }

    /** @return array<string, mixed> */
    public static function brand(StrategyBrand $one, array $roles = []): array
    {
        return ['id' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar, 'is_in_the_books' => $one->product_brand_id !== null, 'note' => $one->note, 'role' => $roles['role'] ?? null, 'roles' => $roles['roles'] ?? [], ...self::decided($one)];
    }

    /** @return array<string, mixed> */
    public static function offer(StrategyOffer $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'name' => $one->name, 'name_ar' => $one->name_ar, 'brand_id' => $one->strategy_brand_id === null ? null : (int) $one->strategy_brand_id, 'brand' => self::named($one->brand),
            'family' => $one->family, 'category' => $one->category, 'sku' => $one->sku, 'gtin' => $one->gtin, 'unit' => $one->unit, 'pack' => $one->pack,
            'period' => $one->period_unit === null ? null : ['every' => (int) $one->period_every, 'unit' => $one->period_unit],
            'features' => $one->features, 'limits' => $one->limits, 'is_in_the_books' => $one->links !== [], 'note' => $one->note, ...self::decided($one),
        ];
    }

    /** @return array<string, mixed> */
    public static function asset(StrategyAsset $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'address' => $one->address, 'host' => $one->host, 'name' => $one->name, 'name_ar' => $one->name_ar,
            'brand_id' => $one->strategy_brand_id === null ? null : (int) $one->strategy_brand_id, 'brand' => self::named($one->brand), 'offer_id' => $one->strategy_offer_id === null ? null : (int) $one->strategy_offer_id,
            'activity' => $one->activity, 'role' => $one->role, 'country' => $one->country, 'language' => $one->language, 'audience' => $one->audience,
            // The word of whoever entered it, and what else shows it.
            'is_supported' => $one->supported_by !== [], 'supported_by' => array_map(static fn (array $by): array => [...Said::fromKept($by)->jsonSerialize(), 'on' => $by['on'] ?? null], $one->supported_by),
            'looked_every' => $one->looked_every, 'looked_at' => $one->looked_at?->toIso8601String(), 'look_state' => $one->look_state, 'look_reason' => $one->look_reason,
            'found_from_id' => $one->found_from_id === null ? null : (int) $one->found_from_id, 'note' => $one->note, ...self::decided($one),
        ];
    }

    /** @return array<string, mixed> */
    public static function change(StrategyRegisterChange $one): array
    {
        return ['what' => $one->what, 'changes' => (object) ($one->changes ?? []), 'because' => $one->because, 'by' => self::person($one->changedBy), 'at' => $one->created_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    public static function import(StrategyEvidenceImport $one): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'file_name' => $one->file_name, 'state' => $one->state, 'counts' => (object) $one->counts,
            'brought_by' => self::person($one->broughtBy), 'brought_at' => $one->created_at?->toIso8601String(), 'taken_by' => self::person($one->takenBy), 'taken_at' => $one->taken_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function version(StrategyProfileVersion $one): array
    {
        return ['version' => (int) $one->version, 'made_at' => $one->approved_at->toIso8601String(), 'made_by' => self::person($one->approvedBy), 'note' => $one->note];
    }

    /** @return array{id: int, name: string, name_ar: string|null}|null */
    private static function named(?StrategyBrand $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar];
    }

    /** @return array{id: int, name: string}|null */
    public static function person(?User $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'name' => (string) $one->name];
    }

    /** @return array<string, mixed> */
    private static function decided(StrategyBrand|StrategyOffer|StrategyAsset $one): array
    {
        return [
            'state' => $one->state, 'origin' => $one->origin, 'why' => Said::allFromKept($one->why), 'is_public' => $one->is_public, 'stated_by' => self::person($one->statedBy),
            'decided_by' => self::person($one->decidedBy), 'decided_at' => $one->decided_at?->toIso8601String(), 'because' => $one->decided_because,
        ];
    }
}
