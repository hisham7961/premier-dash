<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityModuleDecision;
use App\Models\LegalEntityModuleSwitch;
use App\Models\LegalModuleDecision;
use App\Models\LegalModuleSwitch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Turns a part of the centre on or off: for the installation, for a place, or for one legal entity.
 *
 * Nothing that was recorded is touched. A part that is off keeps its records and shows them again
 * the day it is on. Taking a decision back leaves the entity or the place to what holds above it.
 *
 * A register of what is owed, filed or registered shows them while it is off as well, so turning it off
 * asks why. The reason is read by whoever opens the register afterwards.
 */
final readonly class CapabilitySwitches
{
    public const UNKNOWN = 'unknown_part';

    public const ALWAYS_ON = 'always_on';

    public const UNKNOWN_PLACE = 'unknown_place';

    public const ONE_AT_A_TIME = 'an_entity_or_a_place';

    public const NO_REASON = 'no_reason';

    /** Whoever turns a tax register off is shown what stays owed first, so they have to be able to see it. */
    public const MAY_NOT_SEE_WHAT_STAYS = 'may_not_see_what_stays';

    /** Shorter than this and it is a word and not a reason. */
    public const REASON_IS_AT_LEAST = 12;

    public function __construct(
        private CapabilityStates $states,
        private CapabilityDecisions $decisions,
        private LegalEntityContext $entities,
        private AuditLogger $audit,
    ) {}

    /**
     * What was decided, for whoever may decide: for the installation, for places, and for the
     * entities this person can open. With the reason, where one was given.
     *
     * @return array<string, array{everywhere: ?bool, everywhere_because: array<string, mixed>|null, places: list<array<string, mixed>>, entities: list<array<string, mixed>>}>
     */
    public function decisions(): array
    {
        $found = array_fill_keys(CapabilityRegister::thatMayRest(), ['everywhere' => null, 'everywhere_because' => null, 'places' => [], 'entities' => []]);
        // The last decision about each is the one that holds, and the ones before it are its history.
        $said = LegalModuleDecision::query()->with('decider')->orderBy('id')->get()->keyBy(static fn (LegalModuleDecision $one): string => $one->module.'|'.$one->jurisdiction_id);
        $saidOfOne = LegalEntityModuleDecision::query()->orderBy('id')->get()->keyBy(static fn (LegalEntityModuleDecision $one): string => $one->module.'|'.$one->legal_entity_id);
        $because = static fn (LegalModuleDecision|LegalEntityModuleDecision|null $one): array => ['reason' => $one?->reason, 'stops_estimates' => $one?->stops_estimates === true];

        foreach (LegalModuleSwitch::query()->with(['jurisdiction:id,name,name_ar', 'decider:id,name'])->orderBy('id')->get() as $row) {
            if (! isset($found[$row->module])) {
                continue;
            }

            if ($row->jurisdiction_id === null) {
                $found[$row->module]['everywhere'] = $row->is_on;
                $found[$row->module]['everywhere_because'] = [
                    ...$because($said[$row->module.'|'] ?? null), 'by' => $row->decider?->name, 'at' => $row->updated_at?->toIso8601String(),
                ];
            } else {
                $found[$row->module]['places'][] = [
                    'id' => (int) $row->jurisdiction_id, 'name' => $row->jurisdiction?->name, 'name_ar' => $row->jurisdiction?->name_ar,
                    'on' => $row->is_on, 'by' => $row->decider?->name, 'at' => $row->updated_at?->toIso8601String(),
                    ...$because($said[$row->module.'|'.$row->jurisdiction_id] ?? null),
                ];
            }
        }

        foreach (LegalEntityModuleSwitch::query()->with(['legalEntity:id,name,name_ar', 'decider:id,name'])->orderBy('id')->get() as $row) {
            if (isset($found[$row->module])) {
                $found[$row->module]['entities'][] = [
                    'id' => (int) $row->legal_entity_id, 'name' => $row->legalEntity?->name, 'name_ar' => $row->legalEntity?->name_ar,
                    'on' => $row->is_on, 'by' => $row->decider?->name, 'at' => $row->updated_at?->toIso8601String(),
                    ...$because($saidOfOne[$row->module.'|'.$row->legal_entity_id] ?? null),
                ];
            }
        }

        return $found;
    }

    /**
     * @param  bool|null  $on  null takes back what was decided at this place
     * @param  string|null  $reason  asked for where a register whose records stay open is turned off
     * @param  bool  $stopsEstimates  for the tax ledger: no more estimates for a tax whose registration is on record as ended before the period
     * @param  User|null  $agreedBy  whoever said yes to it, where it was asked for by `$by` and waited for somebody else
     * @return list<string> why nothing was changed, or none. `unknown:legal_entity` for one the
     *                      person cannot open, which is what a number nobody has gets.
     */
    public function decide(
        string $key, ?bool $on, User $by, ?int $legalEntityId = null, ?int $jurisdictionId = null, ?string $reason = null, bool $stopsEstimates = false,
        ?User $agreedBy = null,
    ): array {
        $reason = trim((string) $reason);
        $problems = $this->problemsWith($key, $on, $agreedBy ?? $by, $legalEntityId, $jurisdictionId, $reason);

        if ($problems !== []) {
            return $problems;
        }

        DB::transaction(function () use ($key, $on, $by, $legalEntityId, $jurisdictionId, $reason, $stopsEstimates, $agreedBy): void {
            DB::statement("select pg_advisory_xact_lock(hashtext('legal.module_switches'))");
            $row = self::switchOf($key, $legalEntityId, $jurisdictionId)->lockForUpdate()->first();
            $was = $row?->is_on;

            if ($was === $on) {
                return;
            }

            if ($on === null) {
                $row->delete();
            } elseif ($row !== null) {
                $row->update(['is_on' => $on, 'decided_by' => $by->id]);
            } elseif ($legalEntityId === null) {
                LegalModuleSwitch::query()->create(['module' => $key, 'jurisdiction_id' => $jurisdictionId, 'is_on' => $on, 'decided_by' => $by->id]);
            } else {
                LegalEntityModuleSwitch::query()->create(['module' => $key, 'legal_entity_id' => $legalEntityId, 'is_on' => $on, 'decided_by' => $by->id]);
            }

            $this->decisions->keep($key, $on, $by, $legalEntityId, $jurisdictionId, $reason === '' ? null : $reason, $stopsEstimates && $key === CapabilityRegister::TAX_LEDGER);
            $this->audit->log(
                match ($on) {
                    true => 'legal.module.turned_on',
                    false => 'legal.module.turned_off',
                    null => 'legal.module.left_to_the_rest',
                },
                $legalEntityId === null ? null : LegalEntity::query()->find($legalEntityId),
                ['is_on' => ['from' => $was, 'to' => $on]],
                array_filter([
                    'module' => $key, 'legal_entity_id' => $legalEntityId, 'jurisdiction_id' => $jurisdictionId,
                    'asked_by' => $agreedBy === null ? null : (int) $by->id,
                ], static fn (mixed $one): bool => $one !== null),
                $agreedBy ?? $by,
            );
        });

        // After the change is there to be read, or the next request would keep the old answer.
        DB::afterCommit(fn () => $this->states->forget());

        return [];
    }

    /** What was decided at this one place itself, or null where nothing was. */
    public static function decidedAt(string $key, ?int $legalEntityId, ?int $jurisdictionId): ?bool
    {
        return self::switchOf($key, $legalEntityId, $jurisdictionId)->first()?->is_on;
    }

    /** @return Builder<LegalModuleSwitch>|Builder<LegalEntityModuleSwitch> */
    private static function switchOf(string $key, ?int $legalEntityId, ?int $jurisdictionId): Builder
    {
        return $legalEntityId === null
            ? LegalModuleSwitch::query()->where('module', $key)->where('jurisdiction_id', $jurisdictionId)
            : LegalEntityModuleSwitch::query()->where('module', $key)->where('legal_entity_id', $legalEntityId);
    }

    /**
     * Why it could not be decided this way, or none.
     *
     * @param  User  $by  whoever takes the decision, who has to be able to see what stays owed
     * @return list<string>
     */
    public function problemsWith(string $key, ?bool $on, User $by, ?int $legalEntityId, ?int $jurisdictionId, ?string $reason): array
    {
        $keepsRecords = CapabilityRegister::find($key)?->keepsRecords === true;

        if ($legalEntityId !== null && ! $this->entities->allows($legalEntityId)) {
            return ['unknown:legal_entity'];
        }

        return array_values(array_filter([
            match (CapabilityRegister::find($key)?->mayRest) {
                null => self::UNKNOWN,
                false => self::ALWAYS_ON,
                true => null,
            },
            $legalEntityId !== null && $jurisdictionId !== null ? self::ONE_AT_A_TIME : null,
            $jurisdictionId !== null && ! Jurisdiction::query()->whereKey($jurisdictionId)->exists() ? self::UNKNOWN_PLACE : null,
            $on === false && $keepsRecords && mb_strlen(trim((string) $reason)) < self::REASON_IS_AT_LEAST ? self::NO_REASON : null,
            $on === false && $keepsRecords && ! TaxDisclosure::opens($by, TaxDisclosure::MODELLED) ? self::MAY_NOT_SEE_WHAT_STAYS : null,
        ]));
    }
}
