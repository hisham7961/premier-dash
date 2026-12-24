<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Whose figures these are, for which place, on which day, and what their reader may see.
 *
 * Read once, so that every figure on the page is about the same companies and the same places. A
 * company that is only planned is not among them: the law asks nothing of it yet.
 *
 * A place narrows a record that names one to that place and everything inside it. What a company has
 * only as a whole, its books and its own record, is read for the companies present there.
 */
final class TowerScope
{
    /** @var array<int, list<Jurisdiction>> */
    private array $places = [];

    /** @var Collection<int, LegalEntity> the companies present in the place, or all of them, by id */
    public readonly Collection $entities;

    /** @var list<int>|null the place and what is inside it, or null for every place */
    public readonly ?array $within;

    /** @param Collection<int, LegalEntity> $everyone by id, whichever place was chosen */
    private function __construct(
        public readonly Collection $everyone,
        public readonly CarbonImmutable $now,
        public readonly ?User $reader,
        public readonly bool $seesExposure,
        public readonly ?int $placeId,
        private readonly EntityClock $clock = new EntityClock,
    ) {
        $this->within = $placeId === null ? null : Jurisdiction::idsWithin($placeId);
        $this->entities = $placeId === null
            ? $everyone
            : $everyone->filter(fn (LegalEntity $entity): bool => $this->placesOf($entity) !== []);
    }

    public static function read(CarbonImmutable $now, ?User $reader, bool $seesExposure, ?int $placeId = null): self
    {
        return new self(
            LegalEntity::query()->registered()->live()->with('jurisdiction')->orderBy('id')->get()->keyBy('id'),
            $now,
            $reader,
            $seesExposure,
            $placeId,
        );
    }

    /**
     * The same question without some of the companies.
     *
     * @param  list<int>  $ids
     */
    public function without(array $ids): self
    {
        return $ids === [] ? $this : new self(
            $this->everyone->reject(static fn (LegalEntity $entity): bool => in_array((int) $entity->id, $ids, true)),
            $this->now, $this->reader, $this->seesExposure, $this->placeId, $this->clock,
        );
    }

    /** @return list<int> the companies present in the place */
    public function ids(): array
    {
        return self::numbers($this->entities);
    }

    /** @return list<int> */
    public function everybodysIds(): array
    {
        return self::numbers($this->everyone);
    }

    /**
     * Only what is recorded for the place that was chosen, or everything where none was.
     *
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function narrow(Builder $query, string $column = 'jurisdiction_id'): Builder
    {
        return $this->within === null ? $query : $query->whereIn($column, $this->within);
    }

    public function covers(?int $placeId): bool
    {
        return $this->within === null || ($placeId !== null && in_array($placeId, $this->within, true));
    }

    /**
     * @param  Collection<int, LegalEntity>  $entities
     * @return list<int>
     */
    private static function numbers(Collection $entities): array
    {
        return $entities->keys()->map(static fn ($id): int => (int) $id)->values()->all();
    }

    /** Nobody asking is nobody permitted. */
    public function may(string $permission): bool
    {
        return $this->reader?->hasPermission($permission) === true;
    }

    /** Which halves of a tax may be shown. Where nobody in particular asks, only what whoever calls let through. */
    public function tax(): TaxDisclosure
    {
        $may = $this->reader === null
            ? new TaxDisclosure(recorded: false, modelled: true)
            : TaxDisclosure::visibleTo($this->reader);

        return $this->seesExposure ? $may : $may->withoutTheEstimate();
    }

    /** The day it is where this company is. */
    public function dayOf(LegalEntity $entity): string
    {
        return $this->now->setTimezone($this->clock->zoneOf($entity)['zone'])->toDateString();
    }

    /** @return list<Jurisdiction> where one company is present, nearest first, within the place chosen */
    public function placesOf(LegalEntity $entity): array
    {
        return $this->places[(int) $entity->id] ??= array_values(array_filter(
            EntityJurisdictions::on($entity, $this->dayOf($entity)),
            fn (Jurisdiction $place): bool => $this->covers((int) $place->id),
        ));
    }

    /** @return array<int, Jurisdiction> every place any of them is present in, by id and in order of code */
    public function places(): array
    {
        $places = [];

        foreach ($this->entities as $entity) {
            foreach ($this->placesOf($entity) as $place) {
                $places[(int) $place->id] ??= $place;
            }
        }

        uasort($places, static fn (Jurisdiction $one, Jurisdiction $other): int => (string) $one->code <=> (string) $other->code);

        return $places;
    }

    /** @return list<array{id: int, name: string, name_ar: string}> the companies present in one place */
    public function entitiesIn(int $placeId): array
    {
        return array_values(array_map(
            self::named(...),
            $this->entities->filter(fn (LegalEntity $entity): bool => in_array(
                $placeId,
                array_map(static fn (Jurisdiction $place): int => (int) $place->id, $this->placesOf($entity)),
                true,
            ))->all(),
        ));
    }

    /** @return array{id: int, name: string, name_ar: string} */
    public static function named(LegalEntity $entity): array
    {
        return ['id' => (int) $entity->id, 'name' => $entity->displayName('en'), 'name_ar' => $entity->displayName('ar')];
    }

    /** @return array{id: int, code: string, name: string, name_ar: string}|null */
    public static function placed(?Jurisdiction $place): ?array
    {
        return $place === null ? null : [
            'id' => (int) $place->id,
            'code' => (string) $place->code,
            'name' => $place->displayName('en'),
            'name_ar' => $place->displayName('ar'),
        ];
    }
}
