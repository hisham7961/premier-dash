<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Support\KeyedDigest;
use App\Models\Approval;
use App\Models\ComplianceRecord;
use Carbon\CarbonInterface;

/**
 * What a person decided about a record, read from the one approval that decided it.
 *
 * Nothing is copied. The approval says who, when and why, and it is bound to the exact content it
 * was asked about, so a contract whose value was changed after it was approved stops being an
 * approved contract the moment it changes.
 */
final readonly class RecordDecision
{
    private function __construct(
        public string $state,
        /** What it was asked about is not what the record says now. */
        public bool $changedSince = false,
        public ?Approval $approval = null,
    ) {}

    public static function of(ComplianceRecord $record): self
    {
        $approval = $record->approval;

        if (! $approval instanceof Approval) {
            return new self(RecordVocabulary::DECISION_NONE);
        }

        $changed = ! self::stillDescribes($approval, $record);

        return new self(match (true) {
            $approval->status === Approval::REJECTED && ! $changed => RecordVocabulary::DECISION_REFUSED,
            $approval->isApproved() && ! $changed => RecordVocabulary::DECISION_APPROVED,
            $approval->isPending() && ! $changed => RecordVocabulary::DECISION_PENDING,
            default => RecordVocabulary::DECISION_NONE,
        }, $changed, $approval);
    }

    public function isApproved(): bool
    {
        return $this->state === RecordVocabulary::DECISION_APPROVED;
    }

    public function decidedAt(): ?CarbonInterface
    {
        return in_array($this->state, [RecordVocabulary::DECISION_APPROVED, RecordVocabulary::DECISION_REFUSED], true)
            ? $this->approval?->decided_at
            : null;
    }

    /**
     * What a decision on this record is bound to.
     *
     * Digests and no content, because an approval's payload is read by people who may not see a
     * party's name. The personal half is keyed, so the digest of a name cannot be found by guessing
     * names, and it stands apart so that erasing it when its retention ends does not undo a decision.
     *
     * @param  array<array-key, mixed>  $asked  What an approval was asked about, to compare this with
     * @return array<string, mixed>
     */
    public static function payloadFor(ComplianceRecord $record, array $asked = []): array
    {
        $record->loadMissing(['amounts', 'links']);

        $content = [
            'label' => $record->label,
            'label_ar' => $record->label_ar,
            'reference' => $record->reference,
            'jurisdiction_id' => $record->jurisdiction_id,
            'legal_document_id' => $record->legal_document_id,
            'dates' => array_map(
                static fn (string $column): ?string => $record->{$column}?->toDateString(),
                ['starts_on', 'ends_on', 'due_on'],
            ),
            'data' => self::sorted((array) $record->data),
            'amounts' => $record->amounts->sortBy('field_key')
                ->map(static fn ($row): array => [$row->field_key, $row->amount, $row->currency])->values()->all(),
            'links' => $record->links->sortBy(['relation', 'linked_record_id'])
                ->map(static fn ($row): array => [$row->relation, (int) $row->linked_record_id])->values()->all(),
        ];

        return [
            'record_id' => (int) $record->id,
            'kind' => (string) $record->kind,
            'version' => (int) $record->version,
            'content' => hash('sha256', json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
            'people' => $record->personal_data === null ? null : KeyedDigest::again(
                json_encode(self::sorted($record->personal_data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                $asked['people'] ?? null,
            ),
        ];
    }

    private static function stillDescribes(Approval $approval, ComplianceRecord $record): bool
    {
        $asked = is_array($approval->payload) ? $approval->payload : [];
        $now = self::payloadFor($record, $asked);

        if ($record->personal_data_erased_at !== null) {
            unset($asked['people'], $now['people']);
        }

        ksort($asked);
        ksort($now);

        return $asked === $now;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }
}
