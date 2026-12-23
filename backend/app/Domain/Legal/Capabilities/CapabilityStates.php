<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Whether a part of the centre is on: for everybody, for one legal entity, for several.
 *
 * The nearest decision holds. An entity's own comes first, then the ones for the places it is in,
 * where the emirate is nearer than the country and one place that has it on is enough, then the one
 * for the installation. With none of them the part is on, which is how all of them are shipped.
 *
 * The decisions are few and read on every request to the centre, so they are kept together for a few
 * minutes, like the other settings, and forgotten the moment one of them is changed.
 */
final class CapabilityStates
{
    private const CACHE_KEY = 'legal.module_switches';

    private const CACHE_SECONDS = 600;

    /** @var array{everywhere: array<string, bool>, places: array<string, array<int, bool>>, entities: array<string, array<int, bool>>}|null */
    private ?array $decided = null;

    /** @var array<int, list<list<int>>> by entity: each place it is in, and what that place is part of */
    private array $placesOf = [];

    public function forget(): void
    {
        $this->decided = null;
        $this->placesOf = [];
        Cache::forget(self::CACHE_KEY);
    }

    /** Whether it is on where nothing nearer was decided. */
    public function isOnEverywhere(string $key): bool
    {
        return ! $this->mayRest($key) || ($this->decided()['everywhere'][$key] ?? true);
    }

    public function isOn(string $key, int $entityId): bool
    {
        return $this->awake($key, [$entityId]) !== [];
    }

    /**
     * Those of the entities it is on for, in the order they were given.
     *
     * @param  list<int>  $entityIds
     * @return list<int>
     */
    public function awake(string $key, array $entityIds): array
    {
        if ($entityIds === [] || ! $this->isDecidedAnywhere($key)) {
            return $entityIds;
        }

        $decided = $this->decided();

        return $this->awakeUnder($decided['entities'][$key] ?? [], $decided['places'][$key] ?? [], $decided['everywhere'][$key] ?? true, $entityIds);
    }

    /**
     * Those of the entities a part is on for now and would be off for, were it turned off for one of
     * them, for a place, or for everybody. Where something nearer was decided, that goes on holding.
     *
     * @param  list<int>  $entityIds
     * @return list<int>
     */
    public function wouldBeOffFor(string $key, array $entityIds, ?int $entityId, ?int $place): array
    {
        $decided = $this->decided();
        [$own, $places, $otherwise] = [$decided['entities'][$key] ?? [], $decided['places'][$key] ?? [], $decided['everywhere'][$key] ?? true];

        if ($entityId !== null) {
            $own[$entityId] = false;
        } elseif ($place !== null) {
            $places[$place] = false;
        } else {
            $otherwise = false;
        }

        $on = $this->awake($key, $entityIds);

        return array_values(array_diff($on, $this->awakeUnder($own, $places, $otherwise, $on)));
    }

    /**
     * Those of the entities whose records of a part are read: where it is on, and everywhere for a
     * register whose records stay open while it is off.
     *
     * @param  list<int>  $entityIds
     * @return list<int>
     */
    public function readable(string $key, array $entityIds): array
    {
        return $this->staysOpen($key) ? $entityIds : $this->awake($key, $entityIds);
    }

    /**
     * Which decision a part is off by for one entity: its own, the one for a place it is in, or the one
     * for the installation. Null where the part is on for it.
     *
     * @return array{level: string, place: ?int}|null
     */
    public function offBy(string $key, int $entityId): ?array
    {
        if ($this->isOn($key, $entityId)) {
            return null;
        }

        $decided = $this->decided();

        if (isset($decided['entities'][$key][$entityId])) {
            return ['level' => CapabilityDecisions::OF_THE_ENTITY, 'place' => null];
        }

        foreach ($this->lineagesOf($entityId) as $lineage) {
            foreach ($lineage as $place) {
                if (($decided['places'][$key][$place] ?? null) === false) {
                    return ['level' => CapabilityDecisions::OF_ITS_PLACE, 'place' => $place];
                }
            }
        }

        return ['level' => CapabilityDecisions::OF_THE_INSTALLATION, 'place' => null];
    }

    /** @return list<list<int>> each place an entity is in, with what it is part of, the nearest first */
    public function lineagesOf(int $entityId): array
    {
        $this->learnPlacesOf([$entityId]);

        return $this->placesOf[$entityId] ?? [];
    }

    /**
     * The same for companies, each by the entity that answers for it. A company nobody has linked to
     * one is held to what was decided for the installation.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    public function awakeCompanies(string $key, array $companyIds): array
    {
        if ($companyIds === [] || ! $this->isDecidedAnywhere($key)) {
            return $companyIds;
        }

        $entityOf = DB::table('legal_entity_companies')->whereIn('company_id', $companyIds)->where('link_state', 'verified')
            ->pluck('legal_entity_id', 'company_id')->map(intval(...))->all();
        $awake = $this->awake($key, array_values(array_unique($entityOf)));

        return array_values(array_filter($companyIds, fn (int $id): bool => isset($entityOf[$id])
            ? in_array($entityOf[$id], $awake, true)
            : $this->isOnEverywhere($key)));
    }

    /**
     * What is closed for each of the entities, by entity. A register that is off and stays open to be
     * read is not among them: it is resting, which is asked for by itself.
     *
     * @param  list<int>  $entityIds
     * @return array<int, list<string>>
     */
    public function offForEach(array $entityIds, bool $resting = false): array
    {
        $off = array_fill_keys($entityIds, []);

        foreach (CapabilityRegister::thatMayRest() as $key) {
            if ($this->staysOpen($key) !== $resting) {
                continue;
            }

            foreach (array_diff($entityIds, $this->awake($key, $entityIds)) as $id) {
                $off[$id][] = $key;
            }
        }

        return $off;
    }

    /**
     * What none of these entities has on, which is what a menu leaves out. With no entity on record
     * yet, it is what is off for the installation.
     *
     * @param  list<int>  $entityIds
     * @return list<string>
     */
    public function offForAll(array $entityIds, bool $resting = false): array
    {
        return array_values(array_filter(
            CapabilityRegister::thatMayRest(),
            fn (string $key): bool => $this->staysOpen($key) === $resting
                && ($entityIds === [] ? ! $this->isOnEverywhere($key) : $this->awake($key, $entityIds) === []),
        ));
    }

    /**
     * The same for everything one person may open, for the answer both clients start from.
     *
     * @return list<string>
     */
    public function offForReader(User $reader, bool $resting = false): array
    {
        return $this->anythingDecided() && $reader->hasPermission('legal.view')
            ? $this->offForAll(LegalEntityContext::grantedTo($reader), $resting)
            : [];
    }

    /** Whether any decision about it was taken at all. Mostly not, and then there is nothing to look up. */
    public function isDecidedAnywhere(string $key): bool
    {
        $decided = $this->decided();

        return $this->mayRest($key)
            && (isset($decided['everywhere'][$key]) || isset($decided['places'][$key]) || isset($decided['entities'][$key]));
    }

    private function anythingDecided(): bool
    {
        return array_filter($this->decided()) !== [];
    }

    private function mayRest(string $key): bool
    {
        return CapabilityRegister::find($key)?->mayRest === true;
    }

    /** Whether what is on record in it is still read while it is off. */
    public function staysOpen(string $key): bool
    {
        return CapabilityRegister::find($key)?->keepsRecords === true;
    }

    /**
     * @param  array<int, bool>  $own
     * @param  array<int, bool>  $places
     * @param  list<int>  $entityIds
     * @return list<int>
     */
    private function awakeUnder(array $own, array $places, bool $otherwise, array $entityIds): array
    {
        if ($places !== []) {
            $this->learnPlacesOf(array_values(array_filter($entityIds, static fn (int $id): bool => ! isset($own[$id]))));
        }

        return array_values(array_filter($entityIds, fn (int $id): bool => $own[$id]
            ?? ($places === [] ? null : self::inItsPlaces($this->placesOf[$id] ?? [], $places))
            ?? $otherwise));
    }

    /**
     * @param  list<list<int>>  $places
     * @param  array<int, bool>  $decided
     */
    private static function inItsPlaces(array $places, array $decided): ?bool
    {
        $said = [];

        foreach ($places as $lineage) {
            foreach ($lineage as $place) {
                if (isset($decided[$place])) {
                    $said[] = $decided[$place];

                    break;
                }
            }
        }

        return $said === [] ? null : in_array(true, $said, true);
    }

    /** @return array{everywhere: array<string, bool>, places: array<string, array<int, bool>>, entities: array<string, array<int, bool>>} */
    private function decided(): array
    {
        return $this->decided ??= Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, static function (): array {
            $found = ['everywhere' => [], 'places' => [], 'entities' => []];

            foreach (DB::table('legal_module_switches')->orderBy('id')->get(['module', 'jurisdiction_id', 'is_on']) as $row) {
                if ($row->jurisdiction_id === null) {
                    $found['everywhere'][(string) $row->module] = (bool) $row->is_on;
                } else {
                    $found['places'][(string) $row->module][(int) $row->jurisdiction_id] = (bool) $row->is_on;
                }
            }

            // Every entity's decision, by its id and with nothing else about it. Nobody is shown
            // this: it is only ever asked about an entity the caller already holds.
            foreach (DB::table('legal_entity_module_switches')->orderBy('legal_entity_id')->get(['legal_entity_id', 'module', 'is_on']) as $row) {
                $found['entities'][(string) $row->module][(int) $row->legal_entity_id] = (bool) $row->is_on;
            }

            return $found;
        });
    }

    /**
     * Where each entity is: its own place, its open establishments and the registrations in force,
     * each with what it is part of, the nearest first.
     *
     * @param  list<int>  $entityIds
     */
    private function learnPlacesOf(array $entityIds): void
    {
        $ask = array_values(array_diff($entityIds, array_keys($this->placesOf)));

        if ($ask === []) {
            return;
        }

        $today = BusinessTime::today()->toDateString();
        $direct = DB::table('legal_entities')->whereIn('id', $ask)->whereNotNull('jurisdiction_id')
            ->select(['id as entity', 'jurisdiction_id as place'])
            ->union(DB::table('legal_entity_establishments')->whereIn('legal_entity_id', $ask)->whereNotNull('jurisdiction_id')
                ->where(static fn ($open) => $open->whereNull('closed_on')->orWhere('closed_on', '>=', $today))
                ->select(['legal_entity_id as entity', 'jurisdiction_id as place']))
            ->union(DB::table('legal_entity_registrations')->whereIn('legal_entity_id', $ask)->whereNotNull('jurisdiction_id')
                ->where('status', 'active')
                ->where(static fn ($held) => $held->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
                ->select(['legal_entity_id as entity', 'jurisdiction_id as place']))
            ->get();

        $above = DB::table('jurisdictions')->pluck('parent_id', 'id')->all();
        $this->placesOf += array_fill_keys($ask, []);

        foreach ($direct as $row) {
            $lineage = [];

            for ($place = (int) $row->place; $place > 0 && ! in_array($place, $lineage, true); $place = (int) ($above[$place] ?? 0)) {
                $lineage[] = $place;
            }

            $this->placesOf[(int) $row->entity][] = $lineage;
        }
    }
}
