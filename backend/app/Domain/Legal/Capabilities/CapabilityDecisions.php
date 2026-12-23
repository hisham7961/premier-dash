<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

use App\Domain\Analytics\Support\BusinessTime;
use App\Models\LegalEntityModuleDecision;
use App\Models\LegalModuleDecision;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Why a part of the centre is on or off for an entity: the decision that holds for it, and those before.
 *
 * Which decision holds is worked out where everything else asks it. This reads what was written with it.
 */
final readonly class CapabilityDecisions
{
    public const OF_THE_ENTITY = 'entity';

    public const OF_ITS_PLACE = 'place';

    public const OF_THE_INSTALLATION = 'installation';

    public function __construct(private CapabilityStates $states) {}

    public function keep(string $key, ?bool $on, User $by, ?int $legalEntityId, ?int $jurisdictionId, ?string $reason, bool $stopsEstimates): void
    {
        $said = [
            'module' => $key, 'is_on' => $on, 'reason' => $reason, 'stops_estimates' => $on === false && $stopsEstimates,
            'decided_by' => $by->id, 'decided_at' => now(),
        ];

        if ($legalEntityId !== null) {
            LegalEntityModuleDecision::query()->create(['legal_entity_id' => $legalEntityId, ...$said]);
        } else {
            LegalModuleDecision::query()->create(['jurisdiction_id' => $jurisdictionId, ...$said]);
        }
    }

    /**
     * The decision a part is off by for one entity, or null where it is on.
     *
     * A part that was turned off before reasons were asked for has a decision without one.
     *
     * @param  ?string  $asOf  on an earlier day, from what had been decided by then
     * @return array{level: string, decision: LegalModuleDecision|LegalEntityModuleDecision|null}|null
     */
    public function behindOff(string $key, int $entityId, ?string $asOf = null): ?array
    {
        if ($asOf !== null) {
            return $this->behindOffOn($key, $entityId, $asOf);
        }

        $by = $this->states->offBy($key, $entityId);

        if ($by === null) {
            return null;
        }

        return ['level' => $by['level'], 'decision' => match ($by['level']) {
            self::OF_THE_ENTITY => self::last(LegalEntityModuleDecision::query()->where('legal_entity_id', $entityId), $key),
            self::OF_ITS_PLACE => self::last(LegalModuleDecision::query()->where('jurisdiction_id', $by['place']), $key),
            default => self::last(LegalModuleDecision::query()->whereNull('jurisdiction_id'), $key),
        }];
    }

    /**
     * Every decision about a part that reached one entity, the latest first: its own, those for the
     * places it is in, and those for the installation.
     *
     * @return list<array{level: string, decision: LegalModuleDecision|LegalEntityModuleDecision}>
     */
    public function historyFor(string $key, int $entityId): array
    {
        $places = array_values(array_unique(array_merge([], ...$this->states->lineagesOf($entityId))));
        $found = [
            ...LegalEntityModuleDecision::query()->with('decider')->where('legal_entity_id', $entityId)->where('module', $key)->get()->all(),
            ...LegalModuleDecision::query()->with(['decider', 'jurisdiction'])->where('module', $key)
                ->where(static fn (Builder $q) => $q->whereNull('jurisdiction_id')->orWhereIn('jurisdiction_id', $places))->get()->all(),
        ];

        usort($found, static fn ($one, $other): int => [$other->decided_at->getTimestamp(), $other->id] <=> [$one->decided_at->getTimestamp(), $one->id]);

        return array_map(static fn (LegalModuleDecision|LegalEntityModuleDecision $row): array => ['level' => match (true) {
            $row instanceof LegalEntityModuleDecision => self::OF_THE_ENTITY,
            $row->jurisdiction_id !== null => self::OF_ITS_PLACE,
            default => self::OF_THE_INSTALLATION,
        }, 'decision' => $row], $found);
    }

    /**
     * The same rule as {@see CapabilityStates}, on what had been decided by the end of an earlier day.
     *
     * @return array{level: string, decision: LegalModuleDecision|LegalEntityModuleDecision}|null
     */
    private function behindOffOn(string $key, int $entityId, string $day): ?array
    {
        $held = [];

        foreach ($this->historyFor($key, $entityId) as $one) {
            $decision = $one['decision'];

            if (BusinessTime::dayOf($decision->decided_at) <= $day) {
                // The latest first, so the first of each level and place is what held.
                $held[$one['level']][$decision instanceof LegalModuleDecision ? (int) $decision->jurisdiction_id : 0] ??= $decision;
            }
        }

        $own = $held[self::OF_THE_ENTITY][0] ?? null;

        if ($own?->is_on !== null) {
            return $own->is_on ? null : ['level' => self::OF_THE_ENTITY, 'decision' => $own];
        }

        $off = null;

        foreach ($this->states->lineagesOf($entityId) as $lineage) {
            foreach ($lineage as $place) {
                $there = $held[self::OF_ITS_PLACE][$place] ?? null;

                if ($there?->is_on === true) {
                    return null;
                }
                if ($there?->is_on === false) {
                    $off ??= $there;

                    break;
                }
            }
        }

        if ($off !== null) {
            return ['level' => self::OF_ITS_PLACE, 'decision' => $off];
        }

        $everywhere = $held[self::OF_THE_INSTALLATION][0] ?? null;

        return $everywhere?->is_on === false ? ['level' => self::OF_THE_INSTALLATION, 'decision' => $everywhere] : null;
    }

    /**
     * @template T of LegalModuleDecision|LegalEntityModuleDecision
     *
     * @param  Builder<T>  $query
     * @return T|null
     */
    private static function last(Builder $query, string $key): LegalModuleDecision|LegalEntityModuleDecision|null
    {
        return $query->with('decider')->where('module', $key)->orderByDesc('id')->first();
    }
}
