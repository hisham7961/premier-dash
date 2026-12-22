<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Access\LegalEntityContext;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceOutcome;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a decision to expand led to: one new company, one place, or one registration.
 *
 * The link is all that is written. The company that decided is not changed by having decided, and
 * neither is what came of it.
 */
final class ExpansionOutcomes
{
    /** What the decision said it would be, and the column that names it. */
    private const COLUMNS = [
        'planned_entity' => 'planned_entity_id',
        'establishment' => 'legal_entity_establishment_id',
        'registration' => 'legal_entity_registration_id',
    ];

    public function __construct(private readonly LegalEntityContext $entities) {}

    /**
     * @return array{0: ?LegalGovernanceOutcome, 1: list<string>}
     */
    public function link(int $entityId, int $actId, string $vehicle, int $id, User $by): array
    {
        if (! $this->entities->allows($entityId)) {
            return [null, ['unknown:legal_entity']];
        }

        return DB::transaction(function () use ($entityId, $actId, $vehicle, $id, $by): array {
            $act = LegalGovernanceAct::query()->where('legal_entity_id', $entityId)->whereKey($actId)->lockForUpdate()->first();
            $problems = match (true) {
                $act === null => ['unknown:record'],
                $act->kind !== GovernanceActKind::EXPANSION_DECISION => ['that_decision_cannot_cause_this:vehicle'],
                $act->record_state !== LegalGovernanceAct::RECORDED || $act->superseded_by_act_id !== null => ['act_is_not_recorded:vehicle'],
                ! isset(self::COLUMNS[$vehicle]) => ['unknown:vehicle'],
                ($act->particulars['vehicle'] ?? $vehicle) !== $vehicle => ['not_what_was_decided:vehicle'],
                LegalGovernanceOutcome::query()->where('legal_governance_act_id', $act->id)->exists() => ['this_decision_already_led_to_something:vehicle'],
                default => $this->problemsWith($act, $vehicle, $id),
            };

            if ($problems !== []) {
                return [null, $problems];
            }

            /** @var LegalGovernanceOutcome $outcome */
            $outcome = LegalGovernanceOutcome::query()->create([
                'legal_entity_id' => $entityId,
                'legal_governance_act_id' => $actId,
                self::COLUMNS[$vehicle] => $id,
                'recorded_by' => $by->id,
                'recorded_at' => now(),
            ]);

            return [$outcome->refresh(), []];
        });
    }

    /**
     * @return list<string>
     */
    private function problemsWith(LegalGovernanceAct $act, string $vehicle, int $id): array
    {
        $chosen = Jurisdiction::query()->where('code', (string) ($act->particulars['target_jurisdiction'] ?? ''))->first();

        [$found, $country] = match ($vehicle) {
            // Under the writer's own scope: somebody who does not hold the new company cannot say
            // that it came of this.
            'planned_entity' => self::with(LegalEntity::query()->whereKey($id)->whereKeyNot($act->legal_entity_id)->first(), static fn (LegalEntity $row): ?string => $row->country_code),
            'establishment' => self::with(LegalEntityEstablishment::query()->with('jurisdiction')->where('legal_entity_id', $act->legal_entity_id)->whereKey($id)->first(), static fn (LegalEntityEstablishment $row): ?string => $row->country_code ?? $row->jurisdiction?->country_code),
            default => self::with(LegalEntityRegistration::query()->with('jurisdiction')->where('legal_entity_id', $act->legal_entity_id)->whereKey($id)->first(), static fn (LegalEntityRegistration $row): ?string => $row->jurisdiction?->country_code),
        };

        return match (true) {
            $found === null => ['unknown:id'],
            // Only a company that this decision could have started. One that was already registered
            // when somebody decided to expand did not come of the decision.
            $found instanceof LegalEntity && $found->formation_date !== null && $act->decided_on !== null && $found->formation_date->lt($act->decided_on) => ['it_was_there_before_the_decision:id'],
            $country !== null && $chosen?->country_code !== null && strtoupper($country) !== strtoupper((string) $chosen->country_code) => ['not_in_that_country:id'],
            default => [],
        };
    }

    /**
     * @template T of object
     *
     * @param  ?T  $row
     * @param  \Closure(T): ?string  $country
     * @return array{0: ?T, 1: ?string}
     */
    private static function with(?object $row, \Closure $country): array
    {
        return [$row, $row === null ? null : $country($row)];
    }
}
