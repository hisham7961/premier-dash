<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Files\FileShapeMismatch;
use App\Domain\Reporting\Files\JsonShape;
use App\Domain\Reporting\Files\ReportShape;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Support\ArtifactClass;
use App\Models\Company;
use App\Models\InvoiceTax;
use App\Models\LegalFormLayout;
use App\Models\ReportExport;
use App\Models\User;
use App\Providers\Legal\FilingDocuments;
use Carbon\CarbonImmutable;
use DOMDocument;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * XML and JSON files, which a program reads and nobody looks at first.
 *
 * So the shape is declared before the file is written, the file is read back against it, and one
 * that departs from it is never handed over.
 */
final class DataFormatsTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [(int) $this->company->id], true);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->journalEntry($this->company, '2026-11-02', [['1010', '9000.500', '0'], ['3000', '0', '9000.500']], 'bank');
        $this->document($this->company, '2026-11-05', '1000.000', '50.000');
    }

    #[Test]
    public function an_xml_file_is_what_the_published_schema_says_it_is(): void
    {
        [$export, $contents] = $this->export('trial_balance', 'xml');

        $document = new DOMDocument;
        $document->loadXML($contents);
        $schema = (string) $this->actingAs($this->owner)->get('/api/v1/reports/trial_balance/schema/xml')->assertOk()->getContent();

        self::assertTrue($document->schemaValidateSource($schema));
        self::assertSame(ArtifactClass::ACCOUNTING_STATEMENT, $document->documentElement?->getAttribute('class'));
        // The digits that were calculated, last nought included.
        self::assertStringContainsString('<closing>9000.500</closing>', $contents);
        self::assertStringContainsString('not audited', $contents);

        self::assertSame('matches', $export->validation['result']);
        self::assertSame('urn:premier:report:trial_balance:1', $export->validation['against']);
        self::assertStringStartsWith('libxml', $export->validation['checked_by']);
    }

    #[Test]
    public function a_json_file_is_what_the_published_schema_says_it_is(): void
    {
        [$export, $contents] = $this->export('trial_balance', 'json');

        $schema = $this->actingAs($this->owner)->getJson('/api/v1/reports/trial_balance/schema/json')->assertOk()->json();
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([], JsonShape::problems($schema, $decoded));
        self::assertSame(count($decoded['rows']), $decoded['row_count']);
        self::assertContains('9000.500', array_column($decoded['rows'], 'closing'), 'a figure is text, so 9000.500 is not read as 9000.5');
        self::assertSame('matches', $export->validation['result']);
    }

    /** A machine has no eye to notice with. The file is thrown away and the export says it failed. */
    #[Test]
    #[DataProvider('dataFormats')]
    public function a_file_that_departs_from_its_shape_is_not_kept(string $format): void
    {
        $build = static fn (): array => [
            'title' => 'Fixture', 'columns' => ['who', 'amount'], 'types' => ['text', 'money'], 'headers' => ['Who', 'Amount'], 'notes' => [],
            'shape' => ReportShape::declared('fixture', ['who' => 'text', 'amount' => 'money']),
            'rows' => (static function (): \Generator {
                yield ['A Private Name', '10.000'];
                yield ['A Private Name', 'about ten'];
            })(),
        ];

        try {
            app(ReportRunner::class)->runView($this->owner, $format, ['companies' => [$this->company->id]], [], $build);
            self::fail('A file with a word where an amount belongs was accepted.');
        } catch (FileShapeMismatch $e) {
            self::assertNotSame([], $e->problems);
        }

        $export = ReportExport::query()->sole();
        self::assertSame(ReportExport::FAILED, $export->status);
        self::assertNull($export->file_path);
        self::assertSame([], Storage::disk('local')->files('exports'));
        // The error is stored and shown, so it says where and never what.
        self::assertStringNotContainsString('about ten', (string) $export->error);
        self::assertStringNotContainsString('Private', (string) $export->error);
    }

    /** @return iterable<string, array{string}> */
    public static function dataFormats(): iterable
    {
        yield 'xml' => ['xml'];
        yield 'json' => ['json'];
    }

    #[Test]
    public function a_report_with_no_declared_shape_does_not_offer_one(): void
    {
        $this->actingAs($this->owner)
            ->postJson('/api/v1/exports', ['report' => 'sales_by_customer', 'format' => 'json', 'from' => '2026-11-01', 'to' => '2026-11-30'])
            ->assertStatus(422)->assertJsonPath('error', 'format_not_offered')->assertJsonPath('formats', ['csv', 'xlsx', 'pdf']);

        $this->actingAs($this->owner)->getJson('/api/v1/reports/sales_by_customer/schema/json')->assertNotFound();
    }

    /** Nothing to draw it from is said in words beside an empty table, not in a different table. */
    #[Test]
    public function a_report_that_cannot_be_drawn_says_why_in_the_same_shape(): void
    {
        [, $contents] = $this->export('tax_working_paper', 'json', '2026-11-01', '2026-11-30', emptyTheBooks: true);
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([], $decoded['rows']);
        self::assertNotSame([], $decoded['about']);
        self::assertStringContainsString('tax', mb_strtolower(implode(' ', $decoded['about'])));
    }

    #[Test]
    public function every_file_says_what_it_is_and_the_row_carries_the_same(): void
    {
        [$statement, $contents] = $this->export('balance_sheet', 'csv');
        self::assertSame(ArtifactClass::ACCOUNTING_STATEMENT, $statement->artifact_class);
        self::assertStringContainsString((string) ArtifactClass::describe(ArtifactClass::ACCOUNTING_STATEMENT)['en'], $contents);
        self::assertSame(hash('sha256', $contents), $statement->content_sha256);

        [$management, $contents] = $this->export('invoices', 'csv');
        self::assertSame(ArtifactClass::MANAGEMENT_REPORT, $management->artifact_class);
        self::assertStringContainsString('not a statement to any authority', $contents);
    }

    /** Everything else goes after two days. What a filing or a signed close rests on does not. */
    #[Test]
    public function a_held_file_outlives_the_retention_window_and_an_ordinary_one_does_not(): void
    {
        [$held] = $this->export('balance_sheet', 'csv');
        [$ordinary] = $this->export('trial_balance', 'csv');
        app(ReportRunner::class)->hold($held, ReportExport::HELD_FOR_FILING);
        $before = $held->file()?->contents();

        $this->travel(90)->days();
        $this->artisan('premier:prune-exports')->assertSuccessful();

        self::assertSame(ReportExport::COMPLETED, $held->fresh()->status);
        self::assertSame($before, $held->fresh()->file()?->contents());
        self::assertSame(ReportExport::EXPIRED, $ordinary->fresh()->status);

        $this->actingAs($this->owner)->get('/api/v1/exports/download/'.$held->download_token)->assertOk();
    }

    /** Skipping what it does not understand would read as having checked it. */
    #[Test]
    public function the_checker_refuses_a_schema_it_cannot_check(): void
    {
        $this->expectException(LogicException::class);

        JsonShape::problems(['type' => 'string', 'maxLength' => 3], 'long');
    }

    /** A reader who may not see what stock is worth gets a file without it, and it is still valid. */
    #[Test]
    public function a_column_with_a_permission_of_its_own_is_optional_in_the_shape(): void
    {
        $row = ReportShape::of(ReportCatalogue::get('inventory_balances'))->jsonSchema()['properties']['rows']['items'];

        self::assertArrayHasKey('value', $row['properties']);
        self::assertNotContains('value', $row['required']);
        self::assertContains('product', $row['required']);
    }

    #[Test]
    public function a_shape_is_not_published_to_somebody_who_may_not_run_the_report(): void
    {
        $reader = $this->userWith([Permissions::REPORTS_VIEW, Permissions::INVENTORY_VIEW], [(int) $this->company->id]);

        $this->actingAs($reader)->getJson('/api/v1/reports/trial_balance/schema/json')->assertNotFound();
    }

    /**
     * The row is what a file is downloaded by. A format added to the code and forgotten in the database
     * stops the first file that is made in it, so the two lists are one.
     */
    #[Test]
    public function the_database_keeps_a_file_under_the_formats_there_are_and_under_no_other(): void
    {
        // The last is what an authority's own layout of fixed width is written as.
        foreach ([
            'report_exports' => [...ReportDefinition::FORMATS, LegalFormLayout::TEXT],
            'legal_filing_artifacts' => [...FilingDocuments::formats(), LegalFormLayout::TEXT],
            'report_schedules' => ReportDefinition::TABLE_FORMATS,
        ] as $table => $formats) {
            $known = (string) DB::table('pg_constraint')->where('conname', $table.'_format_known')
                ->selectRaw('pg_get_constraintdef(oid) as said')->value('said');
            preg_match_all("/'([a-z]+)'/", $known, $words);

            self::assertEqualsCanonicalizing($formats, $words[1], $table);
        }

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('report_exports_format_known');
        ReportExport::query()->create([
            'user_id' => $this->owner->id, 'report_key' => 'trial_balance', 'format' => 'docx', 'filters' => [],
            'status' => ReportExport::QUEUED, 'download_token' => str_repeat('a', 64),
        ]);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** @return array{0: ReportExport, 1: string} */
    private function export(string $report, string $format, string $from = '2026-11-01', string $to = '2026-11-30', bool $emptyTheBooks = false): array
    {
        if ($emptyTheBooks) {
            InvoiceTax::query()->withoutGlobalScopes()->delete();
        }

        $id = $this->actingAs($this->owner)
            ->postJson('/api/v1/exports', compact('report', 'format', 'from', 'to'))
            ->assertCreated()->json('data.id');
        $export = ReportExport::query()->findOrFail($id);

        return [$export, (string) $export->file()?->contents()];
    }
}
