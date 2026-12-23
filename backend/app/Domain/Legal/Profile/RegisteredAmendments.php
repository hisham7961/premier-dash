<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Puts a change to a company's own particulars on its record, on the day an authority registered it.
 *
 * A decision to rename a company renames nothing. Until the registrar has done it the old name is
 * its name, here as everywhere, and an amendment waiting for its proof changes no row. The proof is
 * what applies it, dated by the registrar and naming the decision.
 *
 * All of it or none: a company with its new name and its old form is a company nobody registered.
 */
final class RegisteredAmendments
{
    public function __construct(
        private readonly IdentityRegister $identity,
        private readonly FactRegister $facts,
    ) {}

    /**
     * What this proof changes on the record: field => what it becomes. Empty where it changes nothing.
     *
     * @return array<string, string>
     */
    public static function changesIn(LegalGovernanceAct $act): array
    {
        $said = is_array($act->particulars) ? $act->particulars : [];

        return match ((string) $act->kind) {
            GovernanceActKind::NAME_CHANGE => array_filter([
                'name' => trim((string) ($said['new_name'] ?? '')),
                'name_ar' => trim((string) ($said['new_name_ar'] ?? '')),
            ], static fn (string $given): bool => $given !== ''),
            GovernanceActKind::CONSTITUTIONAL_AMENDMENT => is_array($said['changes'] ?? null)
                ? array_column($said['changes'], 'to', 'field')
                : [],
            default => [],
        };
    }

    /**
     * @return array{0: array<string, array{from: ?string, to: string}>, 1: list<string>} what each
     *                                                                                    field said and says now, and why none of them moved
     */
    public function apply(LegalGovernanceAct $act, LegalGovernanceActRegistration $proof, User $by): array
    {
        $changes = self::changesIn($act);

        if ($changes === [] || $proof->outcome !== LegalGovernanceActRegistration::REGISTERED || $proof->registered_on === null) {
            return [[], []];
        }

        DB::beginTransaction();

        try {
            [$moved, $problems] = $this->write($act, $proof, $changes, $by);

            $problems === [] ? DB::commit() : DB::rollBack();
        } catch (Throwable $failure) {
            DB::rollBack();

            throw $failure;
        }

        return $problems === [] ? [$moved, []] : [[], $problems];
    }

    /**
     * @param  array<string, string>  $changes
     * @return array{0: array<string, array{from: ?string, to: string}>, 1: list<string>}
     */
    private function write(LegalGovernanceAct $act, LegalGovernanceActRegistration $proof, array $changes, User $by): array
    {
        $said = static fn (string $dateField): Statement => new Statement(
            $proof->registered_on->toDateString(),
            evidenceDocumentId: $proof->evidence_document_id === null ? null : (int) $proof->evidence_document_id,
            causedByActId: (int) $act->id,
            dateField: $dateField,
            paperIsOnRecord: true,
        );
        $entityId = (int) $act->legal_entity_id;
        $address = $changes[LegalFactKey::REGISTERED_ADDRESS] ?? null;
        $identity = array_diff_key($changes, [LegalFactKey::REGISTERED_ADDRESS => true]);

        [$entity, $problems, $moved] = $identity === []
            ? [LegalEntity::query()->whereKey($entityId)->first(), [], []]
            : $this->identity->change($entityId, $identity, $said('effective_on'), $by);

        if ($entity === null || $problems !== []) {
            return [[], $problems === [] ? ['unknown:legal_entity'] : $problems];
        }

        $was = self::addressOn($entityId, $proof->registered_on->toDateString());

        // A second authority registering the same amendment moves nothing the first did not.
        if ($address !== null && $address !== $was) {
            [$fact, $problems] = $this->facts->record($entityId, LegalFactKey::REGISTERED_ADDRESS, ['address' => $address], $said('effective_from'), $by);

            if ($fact === null) {
                return [[], $problems];
            }

            $moved[LegalFactKey::REGISTERED_ADDRESS] = ['from' => $was, 'to' => $address];
        }

        return [$moved, []];
    }

    private static function addressOn(int $entityId, string $date): ?string
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)->ofKind(LegalFactKey::REGISTERED_ADDRESS)
            ->authoritative()->effectiveOn($date)
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->first()?->value['address'] ?? null;
    }
}
