<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Terms\Drafts;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\EnterpriseTerm;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** Contracts of the companies of {@see EnterpriseWorld}, read and verified. Every name, number and clause in them is invented. */
trait AgreementsOfTheWorld
{
    use GoodsOfTheWorld;

    private const string REBATE = '1. The Supplier grants the Buyer an annual rebate of 5% on the total invoiced purchases, net of returns, once annual purchases exceed KWD 100,000 excluding VAT. Any claim is made within 60 days.';

    /** @var array<string, ConnectSource> */
    private array $of;

    /** @param  list<string>  $more */
    private function openTheAgreements(array $more = []): void
    {
        $this->openTheEnterprise([
            P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_KEEP_TERMS, P::INVENTORY_VIEW, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING, P::FINANCE_VIEW_PAYABLES, P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::LEGAL_MANAGE_DOCUMENTS, ...$more,
        ]);
        $this->of = $this->sources($this->ours);
    }

    private function contract(string $words, ?LegalEntity $of = null, array $as = []): LegalDocument
    {
        $paper = LegalDocument::query()->withoutGlobalScopes()->create($as + ['legal_entity_id' => ($of ?? $this->ours)->id, 'classification' => 'contract', 'title' => 'Invented supply agreement', 'title_ar' => 'اتفاق توريد مختلق'])->refresh();
        $this->wasRead($paper, $words);

        return $paper;
    }

    private function wasRead(LegalDocument $paper, string $words, int $version = 1): void
    {
        LegalDocumentExtraction::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $paper->legal_entity_id, 'legal_document_id' => $paper->id, 'version' => $version, 'state' => 'extracted', 'reader' => 'fixture', 'reader_version' => (string) $version, 'pages' => 1, 'paged' => false, 'characters' => mb_strlen($words), 'text' => $words,
            'text_sha256' => hash('sha256', $words), 'source_sha256' => hash('sha256', 'file of '.$words), 'flags' => [], 'read_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $body */
    private function on(string $method, string $what, array $body = [], ?User $by = null, ?LegalEntity $of = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($by ?? $this->insider)->json($method, '/api/v1/enterprise/companies/'.($of ?? $this->ours)->id.'/'.$what, $body);
    }

    /** The drafts of a contract, read as from the page. @return list<array<string, mixed>> */
    private function drafts(LegalDocument $paper): array
    {
        $this->on('POST', "terms/papers/{$paper->id}/read")->assertOk();

        return $this->on('GET', "terms?paper={$paper->id}")->assertOk()->json('data');
    }

    /** The supplier `s-1` of the orders, once the night linked it. */
    private function supplier(string $name = 'Invented mill'): int
    {
        return (int) DB::table('fabric_entities')->where('legal_entity_id', $this->ours->id)->where('kind', 'supplier')->whereNull('joined_into_id')->where('name', $name)->value('id');
    }

    /** What a person says of a draft. @param  array<string, mixed>  $as */
    private function saysOf(int $term, array $as, ?User $by = null): TestResponse
    {
        $one = EnterpriseTerm::query()->withoutGlobalScopes()->findOrFail($term);

        return $this->on('PUT', "terms/{$term}", $as + ['version' => $one->lock_version, 'body' => (array) $one->body, 'owes' => $one->owes, 'from' => $one->holds_from?->toDateString(), 'to' => $one->holds_to?->toDateString(), 'notice_days' => $one->notice_days, 'claim_days' => $one->claim_days], $by);
    }

    private function asksFor(int $term, ?User $by = null): TestResponse
    {
        return $this->on('POST', "terms/{$term}/ask", ['version' => EnterpriseTerm::query()->withoutGlobalScopes()->findOrFail($term)->lock_version], $by);
    }

    private function answers(User $by, string $how = 'approval'): TestResponse
    {
        $waiting = DB::table('approvals')->where('status', Approval::PENDING)->orderByDesc('id')->first(['id', 'payload_digest']);
        $this->app->forgetScopedInstances();

        return $this->actingAs($by)->postJson("/api/v1/legal/approvals/{$waiting->id}/{$how}", ['note' => 'Read beside its passage.', 'seen_digest' => $waiting->payload_digest]);
    }

    /** A term that somebody wrote and somebody else verified. @param  array<string, mixed>  $as */
    private function agreed(string $words, string $kind, array $as, ?LegalDocument $paper = null): EnterpriseTerm
    {
        $paper ??= $this->contract($words);
        $at = $this->on('GET', "terms/papers/{$paper->id}")->assertOk()->json('data.sentences.0.at');
        $id = $this->on('POST', "terms/papers/{$paper->id}/write", ['at' => $at, 'kind' => $kind])->assertCreated()->json('data.id');
        $this->saysOf($id, $as + ['owes' => 'they', 'from' => '2026-01-01'])->assertOk();
        $this->asksFor($id)->assertOk();
        $this->answers($this->owner)->assertOk();

        return EnterpriseTerm::query()->withoutGlobalScopes()->findOrFail($id);
    }
}
