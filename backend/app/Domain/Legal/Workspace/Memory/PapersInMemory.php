<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Memory;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\RecordPage;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * The papers on the entity's file.
 *
 * A privileged one is not in the line at all for somebody who may not read it, as it is nowhere else:
 * that it exists is already part of what it protects.
 */
final readonly class PapersInMemory implements MemoryStore
{
    public function __construct(private CompanyContext $companies) {}

    public function kind(): string
    {
        return self::PAPER;
    }

    public function events(LegalEntity $entity, User $reader, string $zone): array
    {
        return ['paper_filed' => LegalDocument::query()
            ->where('legal_documents.legal_entity_id', $entity->id)
            // Each version of a draft makes a paper, and none of them is something that happened.
            ->whereDoesntHave('draftedAs')
            ->selectRaw(
                'legal_documents.id as id, '
                ."coalesce(legal_documents.issued_on, (legal_documents.created_at at time zone 'UTC' at time zone ?)::date) as day, "
                ."(legal_documents.created_at at time zone 'UTC') as moment, legal_documents.issued_on is not null as stated",
                [$zone],
            )];
    }

    public function read(string $event, array $ids, LegalEntity $entity, User $reader): array
    {
        $shown = DocumentDisclosure::visibleTo($reader);
        $kinds = DocumentCategory::labels();
        $out = [];

        foreach (LegalDocument::query()->with(['attachment', 'recordedBy:id,name'])->whereKey($ids)->get() as $paper) {
            if ($paper->attachment !== null && ! $paper->attachment->stillReadableBy($this->companies->grantedIds())) {
                continue;
            }

            $out[(int) $paper->id] = MemoryEntry::of(
                title: ['en' => $paper->title, 'ar' => $paper->title_ar],
                detail: $kinds[$paper->classification] ?? null,
                state: $paper->state === LegalDocument::ACTIVE ? null : MemoryEntry::state((string) $paper->state, MemoryEntry::words('paper.'.$paper->state)),
                by: $paper->recordedBy?->name,
                href: RecordPage::of(RecordPage::about($paper), (int) $entity->id),
                masked: ! $shown->showsWordsOf($paper),
            );
        }

        return $out;
    }
}
