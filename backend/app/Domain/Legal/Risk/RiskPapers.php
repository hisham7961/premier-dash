<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Legal\Documents\DocumentLinks;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Models\LegalDocument;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\LegalRiskFine;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The papers a risk rests on, where they are papers of the archive.
 *
 * The hash is read from the file as it is on the server now, and never taken from whoever attaches it.
 * A file that no longer matches the one that arrived is evidence of nothing, and is refused.
 */
final readonly class RiskPapers
{
    /** The tie of a paper to a risk, by its word in the register of papers. */
    public const TIE = 'risk';

    public function __construct(
        private RiskRegister $register,
        private DocumentRegister $documents,
        private DocumentLinks $links,
    ) {}

    /**
     * Take a paper on file as evidence of a risk.
     *
     * The paper is tied to the risk as well, so that its own page says what it is used for.
     *
     * @param  array{kind: string, provenance: string, description?: ?string, affects?: list<string>}  $said
     * @return array{0: LegalRiskEvidence|null, 1: list<string>}
     */
    public function attach(LegalRisk $risk, int $documentId, array $said, User $by): array
    {
        $document = LegalDocument::query()->with('attachment')->whereKey($documentId)->where('legal_entity_id', $risk->legal_entity_id)->first();

        if ($document === null) {
            return [null, ['unknown:legal_document_id']];
        }

        [$intact, $problems] = $this->documents->verifyBytes($document);

        if (! $intact) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($risk, $document, $said, $by): array {
            LegalRisk::query()->whereKey($risk->id)->lockForUpdate()->first(['id']);

            if ($this->isEvidence($risk, (int) $document->id)) {
                return [null, ['the_paper_is_evidence_already']];
            }

            [$evidence, $problems] = $this->register->attachEvidence($risk, [
                ...$said,
                'legal_document_id' => (int) $document->id,
                'reference' => self::numbered($document),
                'content_digest' => $document->attachment?->sha256,
            ], $by);

            if ($evidence !== null) {
                // One that was tied to it before stays tied, and that is no reason to refuse.
                $this->links->link($document, self::TIE, (int) $risk->id, null, false, $by);
            }

            return [$evidence, $problems];
        });
    }

    /**
     * The papers somebody tied to a risk from the paper's own page and nobody has taken as evidence of it.
     *
     * @return list<LegalDocument>
     */
    public function besides(LegalRisk $risk): array
    {
        $taken = $risk->evidence()->whereNotNull('legal_document_id')->pluck('legal_document_id')->map(intval(...))->all();

        return array_values(array_filter(
            $this->links->documentsFor(self::TIE, (int) $risk->id),
            static fn (LegalDocument $document): bool => ! in_array((int) $document->id, $taken, true),
        ));
    }

    /** The paper of an authority's decision is evidence of the risk it decided, and it bears on the penalty. */
    public function decides(LegalRisk $risk, LegalRiskFine $fine, User $by): void
    {
        $said = ['provenance' => 'observed', 'affects' => [AffectedFigure::PENALTY]];

        if ($fine->document_id !== null) {
            if (! $this->isEvidence($risk, (int) $fine->document_id)) {
                $this->attach($risk, (int) $fine->document_id, [...$said, 'kind' => LegalRiskEvidence::DOCUMENT], $by);
            }

            return;
        }

        $kind = $fine->correspondence_id === null ? LegalRiskEvidence::EXTERNAL_REFERENCE : LegalRiskEvidence::CORRESPONDENCE;
        $named = $this->called($fine);

        if (! $risk->evidence()->where('kind', $kind)->where('reference', $named)->exists()) {
            $this->register->attachEvidence($risk, [...$said, 'kind' => $kind, 'reference' => $named], $by);
        }
    }

    /** What the paper of a decision is called where only words are kept. */
    public function called(LegalRiskFine $fine): string
    {
        $document = $fine->document;
        $letter = $fine->correspondence;

        return mb_substr(match (true) {
            $document !== null => self::numbered($document),
            $letter !== null => filled($letter->authority_reference)
                ? (string) $letter->authority_reference
                : sprintf('Letter %1$d / المراسلة %1$d', $letter->id),
            default => (string) $fine->paper,
        }, 0, 255);
    }

    /** A paper by its number. Its title may name somebody. */
    private static function numbered(LegalDocument $document): string
    {
        return sprintf('Document %1$d, version %2$d / المستند %1$d، الإصدار %2$d', $document->id, $document->version);
    }

    private function isEvidence(LegalRisk $risk, int $documentId): bool
    {
        return $risk->evidence()->where('legal_document_id', $documentId)->exists();
    }
}
