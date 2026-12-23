<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\MissingPermission;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentLinks;
use App\Domain\Legal\Obligations\DutyTransactions;
use App\Models\Invoice;
use App\Models\LegalDocument;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\Payment;
use App\Models\User;

/**
 * What a piece of evidence about a duty leads to: the paper it is, or the entry of the books it names.
 *
 * Each keeps to the rule of its own page on who may open it, and what a reader may not open is said
 * to be withheld and never left to look as if it had not been given.
 */
final readonly class EvidenceTargets
{
    /** What is read beside {@see StatusView::EVIDENCE_LOADS}: whose companies the file came under, and not its text. */
    public const LOADS = ['evidence.document.attachment:id,company_ids,legal_entity_id'];

    public function __construct(private LegalDocumentView $papers, private DutyTransactions $books) {}

    /** @return array{document: array<string, mixed>|null, transaction: array<string, mixed>|null, reference_is_a_number: bool} */
    public function of(LegalObligationEvidence $evidence, LegalObligation $duty, User $reader): array
    {
        $paper = $evidence->document;
        $entry = $duty->legalEntity === null ? null : $this->books->of($evidence, $duty->legalEntity, $reader);

        return [
            'document' => match (true) {
                // Also where there is a paper this reader is not told of.
                $paper === null => null,
                ! $this->papers->reaches($paper) => $this->papers->withheld($paper),
                default => DocumentDisclosure::visibleTo($reader)->mention($paper) + ['withheld' => false],
            },
            'transaction' => $entry,
            // Nobody typed it, so a page that names the paper or the entry itself has said it already.
            'reference_is_a_number' => in_array($evidence->reference, array_filter([
                $paper === null ? null : DocumentLinks::numbered($paper), $entry['called'] ?? null,
            ]), true),
        ];
    }

    /** The paper somebody chose, or null where it is not on this entity's file or not for them to open. */
    public function paper(LegalObligation $duty, int $id): ?LegalDocument
    {
        $paper = LegalDocument::query()->with('attachment')->where('legal_entity_id', $duty->legal_entity_id)->find($id);

        return $paper !== null && $this->papers->reaches($paper) ? $paper : null;
    }

    /** @param  array{what: string, id: int}  $chosen */
    public function entry(LegalObligation $duty, array $chosen, User $reader): Payment|Invoice|null
    {
        return $duty->legalEntity === null ? null : $this->books->find($duty->legalEntity, $reader, $chosen['what'], (int) $chosen['id']);
    }

    /**
     * The entries somebody may choose from, and what they lack where some are left out.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{left_out: array{en: string, ar: string}|null}}
     */
    public function offered(LegalObligation $duty, User $reader, string $words): array
    {
        return [
            'data' => $duty->legalEntity === null ? [] : $this->books->offered($duty->legalEntity, $reader, $words),
            'meta' => ['left_out' => MissingPermission::field($reader->firstMissing(DutyTransactions::NEEDS), $reader)],
        ];
    }
}
