<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Ports\KnowsTheRegister;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\OfferBook;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyBrandRole;
use App\Models\StrategyEvidenceLink;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a version of a profile would say if it were made now: everything a person confirmed, put together
 * from the facts and the registers. What only waits is not in it. What waits and disagrees with something
 * that holds makes that a conflict.
 */
final readonly class WorkingProfile
{
    public function __construct(private EntityClock $clock, private KnowsTheRegister $register) {}

    /** @return array<string, list<Statement>> by section, whatever its reader holds */
    public function of(LegalEntity $company): array
    {
        $facts = StrategyProfileFact::query()->whateverItNeeds()->where('legal_entity_id', $company->id)
            ->whereIn('state', [StrategyProfileFact::CONFIRMED, StrategyProfileFact::PROPOSED])->orderBy('key')->orderBy('market')->orderBy('id')->get();
        $conflicts = FactBook::conflicts($facts);
        $rests = $this->evidenceOf($company);
        $prices = [];
        $sections = [];

        foreach ($facts->where('state', StrategyProfileFact::CONFIRMED) as $fact) {
            $isDisputed = isset($conflicts[$fact->place()]);

            if ($fact->section === Section::OFFERS) {
                $prices[(int) substr($fact->key, strlen('price:'))][] = [
                    ...$fact->value, 'price' => $isDisputed ? null : $fact->value['price'], 'country' => $fact->market, 'on' => $fact->said_on->toDateString(),
                    'standing' => $isDisputed ? Standing::CONFLICTING : $fact->standing,
                ];

                continue;
            }

            $sections[$fact->section][] = new Statement(
                key: $fact->key, value: $fact->value, standing: $isDisputed ? Standing::CONFLICTING : $fact->standing,
                evidenceIds: array_merge(...array_map(static fn (int $id): array => $rests[$fact->getTable()][$id] ?? [], $conflicts[$fact->place()] ?? [(int) $fact->id])),
                language: $fact->language, market: $fact->market, on: $fact->said_on->toDateString(), needs: $fact->needs, isPublic: $fact->is_public && ! $isDisputed,
            );
        }

        $sections[Section::BRANDS] = $this->brands($company, $rests);
        $sections[Section::OFFERS] = $this->offers($company, $rests, $prices);
        [$sections[Section::ASSETS], $sections[Section::ALIASES]] = $this->assets($company, $rests);

        // In the order of the sections, whichever was filled first.
        return array_filter(array_merge(array_fill_keys(Section::ALL, []), $sections));
    }

    /**
     * What each brand is to the company, by the number of the brand. A role is proven as long as its paper holds.
     *
     * @return array<int, array{role: string|null, roles: list<array<string, mixed>>}>
     */
    public function rolesOf(LegalEntity $company): array
    {
        $today = $this->clock->today($company)->toDateString();
        $held = StrategyBrandRole::query()->where('legal_entity_id', $company->id)->holdingOn($today)->orderBy('id')->get();
        $proofs = $this->proofsOf($company, $held);
        $roles = [];

        foreach ($held as $one) {
            $roles[(int) $one->strategy_brand_id][] = [
                'role' => $one->role, 'country' => $one->country, 'from' => $one->valid_from?->toDateString(), 'to' => $one->valid_to?->toDateString(), ...$proofs[(int) $one->id],
            ];
        }

        return array_map(AsOfToday::roles(...), $roles);
    }

    /**
     * Whether a paper shows each of these roles today, until which day, or that the one that was named no longer does.
     *
     * @param  Collection<int, StrategyBrandRole>  $roles
     * @return array<int, array{is_proven: bool, proven_until: string|null, has_lapsed: bool}> by the number of the role
     */
    public function proofsOf(LegalEntity $company, Collection $roles): array
    {
        $holding = $this->register->holding($company, $roles->map(static fn (StrategyBrandRole $one): ?array => $one->proof())->filter()->values()->all(), $this->clock->today($company)->toDateString());
        $proofs = [];

        foreach ($roles as $one) {
            $named = $one->proof() === null ? null : implode('/', $one->proof());
            $isProven = $named !== null && array_key_exists($named, $holding);
            $proofs[(int) $one->id] = ['is_proven' => $isProven, 'proven_until' => $isProven ? $holding[$named] : null, 'has_lapsed' => $named !== null && ! $isProven];
        }

        return $proofs;
    }

    /**
     * @param  array<string, array<int, list<int>>>  $rests
     * @return list<Statement>
     */
    private function brands(LegalEntity $company, array $rests): array
    {
        $roles = $this->rolesOf($company);

        return $this->confirmed(StrategyBrand::class, $company)->map(static function (StrategyBrand $one) use ($roles, $rests): Statement {
            $held = $roles[(int) $one->id] ?? ['role' => null, 'roles' => []];
            $isProven = array_filter($held['roles'], static fn (array $role): bool => ! $role['is_proven']) === [];

            return self::statement($one, 'brand:'.$one->id, [
                'id' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar, ...$held, 'product_brand_id' => $one->product_brand_id === null ? null : (int) $one->product_brand_id,
                // The books prove that it is sold, and nothing about the right to it.
            ], $isProven ? Origin::standing($one->origin) : Standing::OWNER_STATED, $rests);
        })->all();
    }

    /**
     * @param  array<string, array<int, list<int>>>  $rests
     * @param  array<int, list<array<string, mixed>>>  $prices
     * @return list<Statement>
     */
    private function offers(LegalEntity $company, array $rests, array $prices): array
    {
        return $this->confirmed(StrategyOffer::class, $company)->map(static fn (StrategyOffer $one): Statement => self::statement($one, 'offer:'.$one->id, [
            'id' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar, 'kind' => $one->kind, 'brand_id' => $one->strategy_brand_id === null ? null : (int) $one->strategy_brand_id,
            ...array_filter([
                'category' => $one->category, 'family' => $one->family, 'sku' => $one->sku, 'gtin' => $one->gtin, 'unit' => $one->unit, 'pack' => $one->pack,
                'period' => $one->period_unit === null ? null : ['every' => $one->period_every, 'unit' => $one->period_unit],
                'features' => $one->features ?: null, 'limits' => $one->limits ?: null, 'published' => $prices[(int) $one->id] ?? null,
            ], static fn (mixed $value): bool => $value !== null),
        ], Origin::standing($one->origin), $rests))->all();
    }

    /**
     * @param  array<string, array<int, list<int>>>  $rests
     * @return array{0: list<Statement>, 1: list<Statement>} the addresses, and the names and words
     */
    private function assets(LegalEntity $company, array $rests): array
    {
        $rows = $this->confirmed(StrategyAsset::class, $company);

        return [
            // The page of somebody who sells it on is followed and is not ours.
            $rows->filter(static fn (StrategyAsset $one): bool => ! $one->isAWord() && $one->role === StrategyAsset::OFFICIAL)
                ->map(static fn (StrategyAsset $one): Statement => self::statement($one, 'asset:'.$one->id, [
                    'id' => (int) $one->id, 'kind' => $one->kind, 'address' => $one->address, 'name' => $one->name, 'name_ar' => $one->name_ar, 'role' => $one->role,
                    'brand_id' => $one->strategy_brand_id === null ? null : (int) $one->strategy_brand_id, 'country' => $one->country, 'language' => $one->language, 'is_supported' => $one->supported_by !== [],
                ], Standing::OWNER_STATED, $rests, $one->country))->values()->all(),
            $rows->filter(static fn (StrategyAsset $one): bool => $one->isAWord())
                ->map(static fn (StrategyAsset $one): Statement => self::statement($one, 'alias:'.$one->id, [
                    'name' => $one->name, 'name_ar' => $one->name_ar, 'kind' => $one->kind,
                    'of' => $one->kind === 'keyword' ? null : ($one->strategy_brand_id === null ? 'legal_name' : 'brand:'.$one->strategy_brand_id),
                ], Standing::OWNER_STATED, $rests, $one->country))->values()->all(),
        ];
    }

    /**
     * @template M of StrategyBrand|StrategyOffer|StrategyAsset
     *
     * @param  class-string<M>  $of
     * @return Collection<int, M>
     */
    private function confirmed(string $of, LegalEntity $company): Collection
    {
        return $of::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('state', StrategyBrand::CONFIRMED)->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  array<string, array<int, list<int>>>  $rests
     */
    private static function statement(StrategyBrand|StrategyOffer|StrategyAsset $of, string $key, array $value, string $standing, array $rests, ?string $market = null): Statement
    {
        return new Statement(
            key: $key, value: $value, standing: $standing, evidenceIds: $rests[$of->getTable()][(int) $of->id] ?? [], market: $market,
            on: $of->decided_at?->toDateString(), needs: $of->needs, isPublic: $of->is_public,
        );
    }

    /** @return array<string, array<int, list<int>>> the numbers of the evidence, by table and row */
    private function evidenceOf(LegalEntity $company): array
    {
        $rests = [];
        $tables = array_map(static fn (string $model): string => (new $model)->getTable(), [StrategyProfileFact::class, StrategyBrand::class, StrategyOffer::class, StrategyAsset::class]);

        foreach (StrategyEvidenceLink::query()->where('legal_entity_id', $company->id)->whereIn('record_type', $tables)->where('role', EvidenceKind::SUPPORTS)
            ->orderBy('strategy_evidence_id')->get(['record_type', 'record_id', 'strategy_evidence_id']) as $link) {
            $rests[$link->record_type][(int) $link->record_id][] = (int) $link->strategy_evidence_id;
        }

        return $rests;
    }

    /**
     * Rows of the register of offers whose numbers cannot both be right.
     *
     * @return list<array{by: string, number: string, ids: list<int>}>
     */
    public function doubles(LegalEntity $company): array
    {
        return OfferBook::doubles($this->confirmed(StrategyOffer::class, $company));
    }
}
