<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Profile\IdentityRegister;
use App\Domain\Legal\Profile\Statement;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\User;

/**
 * A planned company becoming a registered one, from the day its registrar entered it.
 *
 * Two things have to be on file. A decision to form it that a second person approved, and the
 * registrar's own paper. Without either, the company stays planned and carries no number, whatever
 * anybody typed: this platform forms nobody.
 */
final class Promotion
{
    /** What may be filled in on the way, since the registrar's paper is what says it. */
    private const ALSO = ['tax_identification_number', 'entity_form', 'jurisdiction_id'];

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly GovernanceRegistry $governance,
        private readonly IdentityRegister $identity,
    ) {}

    /**
     * @param  array<string, mixed>  $input  registration_number, formation_date, source_note
     * @return array{0: ?LegalEntity, 1: list<string>, 2: array<string, array{from: mixed, to: mixed}>}
     */
    public function promote(int $entityId, array $input, User $by): array
    {
        $entity = $this->entities->allows($entityId) ? LegalEntity::query()->whereKey($entityId)->first() : null;

        if (! $entity instanceof LegalEntity) {
            return [null, ['unknown:legal_entity'], []];
        }

        if (! $entity->isPlanned()) {
            return [null, ['this_company_is_already_formed:kind'], []];
        }

        $ready = self::readiness($entity, $this->governance);
        $number = is_string($input['registration_number'] ?? null) ? trim($input['registration_number']) : '';
        $problems = [
            ...array_map(static fn (string $why): string => $why.':kind', $ready['problems']),
            ...($number === '' ? ['missing:registration_number'] : []),
        ];

        if ($problems !== [] || $ready['proof'] === null) {
            return [null, $problems, []];
        }

        $registeredOn = $ready['proof']->registered_on->toDateString();
        $said = new Statement(
            // It exists from the day the registrar entered it, not from the day somebody typed it in.
            effectiveOn: $registeredOn,
            sourceNote: is_string($input['source_note'] ?? null) && trim($input['source_note']) !== '' ? trim($input['source_note']) : null,
            evidenceDocumentId: $ready['proof']->evidence_document_id,
            causedByActId: $ready['act']?->id,
            dateField: 'effective_on',
            paperIsOnRecord: true,
        );

        return $this->identity->change($entityId, [
            ...array_filter(array_intersect_key($input, array_flip(self::ALSO)), static fn (mixed $given): bool => $given !== null && $given !== ''),
            'kind' => LegalEntity::KIND_REGISTERED,
            'registration_number' => $number,
            'formation_date' => $input['formation_date'] ?? $registeredOn,
        ], $said, $by);
    }

    /**
     * What a planned company still lacks to be called a registered one, and what it has.
     *
     * @return array{ready: bool, act: ?LegalGovernanceAct, proof: ?LegalGovernanceActRegistration, problems: list<string>}
     */
    public static function readiness(LegalEntity $entity, GovernanceRegistry $governance): array
    {
        $known = $governance->existenceReadiness($entity);
        $act = $known['act_id'] === null ? null
            : LegalGovernanceAct::query()->where('legal_entity_id', $entity->id)->whereKey($known['act_id'])->first();
        $proof = $act === null ? null : self::provenBy($act);
        $problems = $known['problems'];

        if ($act?->record_state === LegalGovernanceAct::DRAFTED) {
            // A draft is on nobody's authority but its writer's.
            $problems[] = 'nobody_has_approved_it';
        }

        if ($known['ready'] && $proof?->evidence_document_id === null) {
            $problems[] = 'the_proof_has_no_paper';
        }

        return ['ready' => $problems === [], 'act' => $act, 'proof' => $proof, 'problems' => $problems];
    }

    /** The registrar's word on a decision that still stands, one with a paper first, and a later one before the one it replaced. */
    public static function provenBy(LegalGovernanceAct $act): ?LegalGovernanceActRegistration
    {
        return $act->registrations()->standing()->withExists('replacement')
            ->orderByRaw('evidence_document_id IS NULL')->orderBy('replacement_exists')->orderBy('id')->first();
    }
}
