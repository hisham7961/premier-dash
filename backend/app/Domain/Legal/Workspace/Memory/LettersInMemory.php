<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Memory;

use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\RecordPage;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\User;

/** What was written to the entity and what it wrote back. */
final readonly class LettersInMemory implements MemoryStore
{
    public function __construct(private CorrespondenceThread $letters) {}

    public function kind(): string
    {
        return self::LETTER;
    }

    public function events(LegalEntity $entity, User $reader, string $zone): array
    {
        $dated = static fn (string $column) => LegalCorrespondence::query()
            ->where('legal_correspondence.legal_entity_id', $entity->id)
            ->selectRaw(
                'legal_correspondence.id as id, '
                ."coalesce(legal_correspondence.{$column}, (legal_correspondence.created_at at time zone 'UTC' at time zone ?)::date) as day, "
                ."(legal_correspondence.created_at at time zone 'UTC') as moment, legal_correspondence.{$column} is not null as stated",
                [$zone],
            );

        return [
            'letter_received' => $dated('received_on')->where('legal_correspondence.direction', CorrespondenceVocabulary::INCOMING),
            'letter_sent' => $dated('issued_on')->where('legal_correspondence.direction', CorrespondenceVocabulary::OUTGOING)
                ->whereNotIn('legal_correspondence.state', CorrespondenceVocabulary::NOT_SENT),
            'letter_drafted' => $dated('issued_on')->where('legal_correspondence.direction', CorrespondenceVocabulary::OUTGOING)
                ->whereIn('legal_correspondence.state', CorrespondenceVocabulary::NOT_SENT),
        ];
    }

    public function read(string $event, array $ids, LegalEntity $entity, User $reader): array
    {
        $words = DocumentDisclosure::visibleTo($reader)->parties;
        $kinds = CorrespondenceVocabulary::classificationLabels();
        $states = CorrespondenceVocabulary::stateLabels();
        $out = [];

        foreach (LegalCorrespondence::query()->with(['document.attachment', 'authority:id,name,name_ar', 'recordedBy:id,name', 'officerItem'])->whereKey($ids)->get() as $letter) {
            if (! $this->letters->reaches($letter)) {
                continue;
            }

            $kind = $kinds[$letter->classification] ?? ['en' => (string) $letter->classification, 'ar' => (string) $letter->classification];
            $authority = $letter->authority;
            $out[(int) $letter->id] = MemoryEntry::of(
                title: ['en' => $letter->subject, 'ar' => $letter->subject_ar],
                detail: $authority === null ? $kind : [
                    'en' => $kind['en'].', '.$authority->name,
                    'ar' => $kind['ar'].'، '.($authority->name_ar ?: $authority->name),
                ],
                state: MemoryEntry::state((string) $letter->state, $states[$letter->state] ?? null),
                by: $letter->isTheOfficers() ? null : $letter->recordedBy?->name,
                href: RecordPage::of(RecordPage::about($letter), (int) $entity->id),
                masked: ! $words,
            );
        }

        return $out;
    }
}
