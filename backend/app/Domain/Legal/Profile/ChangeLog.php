<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Jobs\ReevaluateAfterChange;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Writes down that something about an entity changed, and asks for its duties to be worked out again.
 *
 * One row for one thing that happened. A transfer moves two holdings and is one row, so it asks once.
 */
final class ChangeLog
{
    /**
     * @param  array<string, mixed>  $before  the fields that changed, as they were; never a fact's own words
     * @param  array<string, mixed>  $after  the same fields, as they are now
     */
    public function write(
        LegalEntity $entity,
        string $subject,
        ?int $subjectId,
        ?string $subjectKey,
        string $action,
        Statement $said,
        ?User $by,
        bool $material,
        array $before = [],
        array $after = [],
    ): LegalEntityChange {
        /** @var LegalEntityChange $change */
        $change = LegalEntityChange::query()->create([
            'legal_entity_id' => $entity->id,
            'subject' => $subject,
            'subject_id' => $subjectId,
            'subject_key' => $subjectKey,
            'action' => $action,
            'before' => $before === [] ? null : $before,
            'after' => $after === [] ? null : $after,
            'effective_on' => $said->effectiveOn,
            'provenance' => $said->provenance,
            // A reason is the note on a correction: it says why the earlier entry was wrong.
            'source_note' => $said->sourceNote ?? $said->reason,
            'evidence_document_id' => $said->evidenceDocumentId,
            'caused_by_act_id' => $said->causedByActId,
            'recorded_by' => $by?->id,
            'recorded_at' => CarbonImmutable::now(),
            // A company nobody has formed owes nothing, so there is nothing to work out again.
            'material' => $material && ! $entity->isPlanned(),
        ]);

        if ($change->material) {
            ReevaluateAfterChange::dispatch((int) $entity->id, (int) $change->id)->afterCommit();
        }

        return $change;
    }
}
