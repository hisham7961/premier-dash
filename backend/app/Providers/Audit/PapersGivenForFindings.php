<?php

declare(strict_types=1);

namespace App\Providers\Audit;

use App\Domain\Intelligence\Audit\ArchivedPapers;
use App\Domain\Intelligence\Audit\Checks\EvidenceCoverage;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalDocument;
use App\Models\Task;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * The papers people gave when they were asked for the one a document had none of.
 *
 * Here because it joins two modules that may not import each other. The audit found a document
 * without a paper, somebody asked for it, and the task was finished with a document from the archive:
 * that is the one place where a paper kept here is tied to a document in Odoo. It goes on counting
 * after the finding has gone, or the next run would find the document without a paper again.
 */
final class PapersGivenForFindings implements ArchivedPapers
{
    public function of(int $companyId): array
    {
        return DB::table('books_audit_findings as f')
            ->join('legal_audit_remediation_requests as r', 'r.books_audit_finding_id', '=', 'f.id')
            ->join('tasks as t', static fn (JoinClause $join) => $join
                ->on('t.subject_id', '=', 'r.id')
                ->where('t.subject_type', '=', (new LegalAuditRemediationRequest)->getMorphClass()))
            ->join('legal_documents as d', 'd.id', '=', 't.completion_document_id')
            ->where('f.company_id', $companyId)
            ->where('f.check_key', EvidenceCoverage::KEY)
            ->where('t.state', Task::DONE)
            // A record whose file was never kept or has been discarded is not a paper. One held back
            // for a case is not to be known of, so it is not counted either.
            ->whereNotNull('d.ai_attachment_id')
            ->whereNull('d.bytes_discarded_at')
            ->whereNull('d.privileged_at')
            // Nor is a draft, which says what somebody would like to agree.
            ->whereNotIn('d.state', [LegalDocument::RETIRED, LegalDocument::DRAFT])
            ->distinct()
            ->selectRaw("(f.evidence->>'odoo_id')::bigint as document")
            ->pluck('document')
            ->filter()
            ->map(static fn (mixed $document): int => (int) $document)
            ->values()
            ->all();
    }
}
