<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Evidence;

use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\ComplianceEvidence;
use App\Models\LegalDocument;
use App\Models\User;

/**
 * A document cited as proof, as one reader may see it.
 *
 * The words come from the document register's own rule, so a contract named in the evidence of a
 * requirement is no more readable than the same contract in the filing cabinet. That something rests on
 * a paper is said to everybody who may read of it, also where the paper belongs to a company they do
 * not reach: a conclusion that looked as if it rested on nothing would be a false one.
 */
final readonly class EvidenceDisclosure
{
    private function __construct(private DocumentDisclosure $documents) {}

    public static function visibleTo(User $user): self
    {
        return new self(DocumentDisclosure::visibleTo($user));
    }

    /** @return array<string, mixed>|null */
    public function document(?LegalDocument $document): ?array
    {
        if ($document === null) {
            return null;
        }

        $words = $this->documents->showsWordsOf($document);

        return [
            'id' => (int) $document->id,
            'title' => $words ? (string) $document->title : DocumentDisclosure::MASK,
            'title_ar' => $words ? (string) $document->title_ar : DocumentDisclosure::MASK,
            'withheld' => ! $words,
            'version' => (int) $document->version,
            'expires_on' => $this->documents->reaches($document) ? $document->expires_on?->toDateString() : null,
            'is_current' => $document->state === LegalDocument::ACTIVE,
            'bytes_available' => ! $document->bytesAreGone(),
        ];
    }

    /**
     * What was relied on, as it was then, and whether it has been replaced since.
     *
     * @return array<string, mixed>
     */
    public function line(ComplianceEvidence $row): array
    {
        return [
            'id' => (int) $row->id,
            'document' => $this->document($row->document),
            'version' => (int) $row->document_version,
            // Somebody with a file in hand could tell by it that this is the paper, so it is given with the paper only.
            'sha256' => $row->document !== null && $this->documents->reaches($row->document) ? $row->document_sha256 : null,
            'replaced_since' => $row->document !== null && $row->document->state !== LegalDocument::ACTIVE,
            'note' => $row->note,
            'linked_at' => $row->linked_at?->toIso8601String(),
        ];
    }
}
