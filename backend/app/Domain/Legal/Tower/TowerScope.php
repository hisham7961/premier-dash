<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Legal\EntityClock;
use App\Domain\Legal\EntityJurisdictions;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whose figures these are, on which day, and what their reader may see.
 *
 * Read once, so that every figure on the page is about the same companies and the same places. A
 * company that is only planned is not among them: the law asks nothing of it yet.
 */
final class TowerScope
{
    /** @var array<int, list<Jurisdiction>> */
    private array $places = [];

    /** @param Collection<int, LegalEntity> $entities by id */
    private function __construct(
        public readonly Collection $entities,
        public readonly CarbonImmutable $now,
        public readonly ?User $reader,
        public readonly bool $seesExposure,
        private readonly EntityClock $clock = new EntityClock,
    ) {}

    public static function read(CarbonImmutable $now, ?User $reader, bool $seesExposure): self
    {
        return new self(
            LegalEntity::query()->registered()->live()->with('jurisdiction')->orderBy('id')->get()->keyBy('id'),
            $now,
            $reader,
            $seesExposure,
        );
    }

    /** @return list<int> */
    public function ids(): array
    {
        return $this->entities->keys()->map(static fn ($id): int => (int) $id)->values()->all();
    }

    /** Nobody asking is nobody permitted. */
    public function may(string $permission): bool
    {
        return $this->reader?->hasPermission($permission) === true;
    }

    /** The day it is where this company is. */
    public function dayOf(LegalEntity $entity): string
    {
        return $this->now->setTimezone($this->clock->zoneOf($entity)['zone'])->toDateString();
    }

    /** @return list<Jurisdiction> where one company is present, nearest first */
    public function placesOf(LegalEntity $entity): array
    {
        return $this->places[(int) $entity->id] ??= EntityJurisdictions::on($entity, $this->dayOf($entity));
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
