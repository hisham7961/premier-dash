<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\LegalFactKey;
use App\Models\LegalDocument;
use App\Models\LegalGovernanceAct;
use Carbon\CarbonImmutable;

/**
 * What stands behind a change to an entity's record: since when, on whose word, on what paper.
 *
 * Carried by every write to an entity's facts, places, registrations and identity, so that none of
 * them can be the one that forgot to say.
 */
final readonly class Statement
{
    /** A person states or checks something. `observed` is the mirror's word and `ai_proposed` a model's. */
    public const BY_A_PERSON = [LegalFactKey::ASSERTED, LegalFactKey::VERIFIED];

    public function __construct(
        public string $effectiveOn,
        public string $provenance = LegalFactKey::ASSERTED,
        public ?string $sourceNote = null,
        public ?int $evidenceDocumentId = null,
        public ?int $causedByActId = null,
        /** The earlier value was never true, as opposed to true until now. */
        public bool $isCorrection = false,
        public ?string $reason = null,
        /** What the writer called the date, so a problem with it is shown beside the field they filled in. */
        public string $dateField = 'effective_from',
        /** The paper is the one a decision or a proof already on record names, and nobody names it now. */
        public bool $paperIsOnRecord = false,
    ) {}

    /**
     * @param  array<string, mixed>  $input  a request body, or a row of an import
     * @param  string  $dateField  a fact calls it `effective_from`. A registration has a date of that
     *                             name of its own, so a change to one is dated `effective_on`.
     */
    public static function read(array $input, string $today, string $dateField = 'effective_from'): self
    {
        $text = static fn (string $field): ?string => is_string($input[$field] ?? null) && trim($input[$field]) !== ''
            ? trim($input[$field])
            : null;
        $id = static fn (string $field): ?int => is_numeric($input[$field] ?? null) ? (int) $input[$field] : null;

        return new self(
            effectiveOn: $text($dateField) ?? $today,
            provenance: $text('provenance') ?? LegalFactKey::ASSERTED,
            sourceNote: $text('source_note'),
            evidenceDocumentId: $id('evidence_document_id'),
            causedByActId: $id('caused_by_act_id'),
            isCorrection: filter_var($input['correction'] ?? false, FILTER_VALIDATE_BOOL),
            reason: $text('reason'),
            dateField: $dateField,
        );
    }

    /**
     * What is wrong with it, for this entity, or an empty list.
     *
     * The paper and the act are looked up under the reader's own scope and the entity named, so one
     * belonging to another company reads as no such record. So does a paper they could not open.
     *
     * @param  list<string>  $actKinds  the kinds of decision that can lead to this change, or none
     * @return list<string>
     */
    public function problemsFor(int $entityId, array $actKinds = []): array
    {
        $problems = [];

        if (! self::isDate($this->effectiveOn)) {
            $problems[] = 'not_a_date:'.$this->dateField;
        }

        if ($this->isCorrection && $this->reason === null) {
            $problems[] = 'missing:reason';
        }

        if ($this->evidenceDocumentId !== null && ! LegalDocument::query()
            ->openToWhoeverAsks($this->paperIsOnRecord ? [$this->evidenceDocumentId] : [])
            ->where('legal_entity_id', $entityId)->whereKey($this->evidenceDocumentId)->exists()) {
            $problems[] = 'unknown:evidence_document_id';
        }

        if ($this->causedByActId !== null) {
            $act = LegalGovernanceAct::query()
                ->where('legal_entity_id', $entityId)->whereKey($this->causedByActId)->first();

            $problems = [...$problems, ...match (true) {
                ! $act instanceof LegalGovernanceAct => ['unknown:caused_by_act_id'],
                ! in_array((string) $act->kind, $actKinds, true) => ['that_decision_cannot_cause_this:caused_by_act_id'],
                // A draft decided nothing, and one taken back is as if nobody had.
                $act->record_state !== LegalGovernanceAct::RECORDED => ['act_is_not_recorded:caused_by_act_id'],
                default => [],
            }];
        }

        return $problems;
    }

    public static function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /** The last day before this took effect, which is the last day of what it replaces. */
    public function dayBefore(): string
    {
        return CarbonImmutable::parse($this->effectiveOn)->subDay()->toDateString();
    }

    public function isVerified(): bool
    {
        return $this->provenance === LegalFactKey::VERIFIED;
    }
}
