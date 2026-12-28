<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\EnterpriseTerm;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalEntity;
use App\Models\User;

/** Terms that hold, put down without the way through a page, for tests that are about something else. */
final class InventedAgreements
{
    /** @param  array<string, mixed>  $as  @param  array<string, mixed>  $body */
    public static function inForce(LegalEntity $company, User $writer, User $second, string $kind, string $words, array $body, array $as = []): EnterpriseTerm
    {
        $digest = hash('sha256', $words);
        $paper = LegalDocument::query()->withoutGlobalScopes()->create(['legal_entity_id' => $company->id, 'classification' => 'contract', 'title' => 'Invented supply agreement', 'title_ar' => 'اتفاق توريد مختلق'])->refresh();
        $reading = LegalDocumentExtraction::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $company->id, 'legal_document_id' => $paper->id, 'version' => 1, 'state' => 'extracted', 'reader' => 'fixture', 'reader_version' => '1', 'pages' => 1, 'paged' => false, 'characters' => mb_strlen($words),
            'text' => $words, 'text_sha256' => $digest, 'source_sha256' => $digest, 'flags' => [], 'read_at' => now(),
        ]);

        return EnterpriseTerm::query()->withoutGlobalScopes()->create($as + [
            'legal_entity_id' => $company->id, 'legal_document_id' => $paper->id, 'legal_document_extraction_id' => $reading->id, 'passage_at' => 0, 'passage_long' => mb_strlen($words), 'passage_sha256' => $digest, 'clause_key' => $digest, 'cited_line' => 1,
            'kind' => $kind, 'owes' => 'they', 'partner' => 'Invented mill', 'body' => $body, 'holds_from' => now()->subYear()->startOfYear()->toDateString(), 'state' => EnterpriseTerm::VERIFIED, 'read_how' => 'person',
            'read_by' => $writer->id, 'writers' => [$writer->id], 'verified_by' => $second->id, 'verified_at' => now(),
        ])->refresh();
    }
}
