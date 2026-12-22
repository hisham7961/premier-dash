<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * What a company's own papers say, and what the public law says, are kept apart.
 *
 * There is no embedding or vector store here. The one thing that finds a document by its words is a
 * trigram index over the readings, so that is the evidence index these rules are about.
 */
final class DocumentEvidenceIndexTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;

    /** Where the public law is written down, and nothing else may be. */
    private const PUBLIC_LAW = [
        'legal_sources', 'legal_source_versions', 'legal_rules', 'legal_rule_versions',
        'country_packs', 'country_pack_versions',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
    }

    #[Test]
    public function every_row_of_company_evidence_names_the_legal_person_it_belongs_to(): void
    {
        foreach (['legal_document_extractions', 'legal_document_findings', 'legal_documents', 'legal_entity_facts'] as $table) {
            self::assertSame('NO', DB::scalar(
                'select is_nullable from information_schema.columns where table_schema = current_schema() and table_name = ? and column_name = ?',
                [$table, 'legal_entity_id'],
            ), $table.' can hold a row that belongs to nobody');
        }
    }

    /**
     * Neither a column nor a foreign key joins the law to a company's papers, in either direction
     * that could carry one into the other.
     */
    #[Test]
    public function nothing_that_holds_the_law_can_point_at_a_companys_paper(): void
    {
        foreach (self::PUBLIC_LAW as $table) {
            $columns = DB::table('information_schema.columns')->whereRaw('table_schema = current_schema()')->where('table_name', $table)->pluck('column_name')->all();

            self::assertNotSame([], $columns, $table.' is not there, so this measures nothing');
            self::assertSame([], array_values(array_intersect($columns, [
                'company_id', 'company_ids', 'legal_entity_id', 'odoo_connection_id', 'legal_document_id', 'ai_attachment_id', 'evidence_document_id',
            ])), $table.' can name a company or one of its papers');
        }

        $joins = DB::select(
            'select conrelid::regclass::text as holder, confrelid::regclass::text as held from pg_constraint where contype = ? and conrelid::regclass::text = any(?::text[])',
            ['f', '{'.implode(',', self::PUBLIC_LAW).'}'],
        );
        $private = array_filter($joins, static fn (object $join): bool => preg_match('/^(legal_document|legal_entit|legal_correspondence|ai_attachment|companies|odoo_)/', $join->held) === 1);

        self::assertSame([], array_map(static fn (object $join): string => $join->holder.' -> '.$join->held, array_values($private)));
    }

    /** Filing a paper that quotes a law adds nothing to what this platform holds as law. */
    #[Test]
    public function a_paper_that_reads_like_a_law_does_not_become_one(): void
    {
        $before = $this->lawAsHeld();

        $this->file($this->pdf(["DECREE No. 5 of 2026\nArticle 1\nEvery trader shall file a return within 30 days.\nEffective from 01/01/2027"]), 'decree.pdf', [
            'classification' => DocumentCategory::GOVERNMENT_CORRESPONDENCE,
        ]);

        self::assertSame($before, $this->lawAsHeld());
    }

    /** The scope is asked when somebody searches, not only when the row was written. */
    #[Test]
    public function a_search_answers_from_the_scope_the_reader_holds_now(): void
    {
        $this->file($this->pdf(["TAX CERTIFICATE\nParticular phrase: saffron ledger"]), 'one.pdf', ['classification' => DocumentCategory::TAX_CERTIFICATE]);
        $harbour = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], $this->harbour, $this->harbourBooks);

        $this->actingAs($this->clerk())->getJson('/api/v1/legal/documents?q=saffron')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($harbour)->getJson('/api/v1/legal/documents?q=saffron')->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('meta.withheld_count', 0)->assertJsonPath('meta.not_searched_count', 0);

        // The row has not changed; what the reader holds has. Both ways in are closed: the grant of
        // the legal person, and the company whose books it keeps.
        $this->clerk()->companies()->sync([$this->harbourBooks->id]);
        DB::table('user_legal_entity_access')->where('user_id', $this->clerk()->id)->delete();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->clerk()->fresh())->getJson('/api/v1/legal/documents?q=saffron')->assertOk()->assertJsonCount(0, 'data');
    }

    /** @return array<string, int> */
    private function lawAsHeld(): array
    {
        return array_combine(self::PUBLIC_LAW, array_map(static fn (string $table): int => DB::table($table)->count(), self::PUBLIC_LAW));
    }
}
