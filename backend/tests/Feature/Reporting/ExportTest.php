<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Models\Product;
use App\Models\ReportExport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Exports leave the building. What is in the file and who can fetch it both matter more here
 * than anywhere else, because a file outlives the session that made it.
 */
final class ExportTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 7001,
            'name' => 'Test Product',
            'default_code' => 'TP-001',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '12.500',
            'standard_price' => '7.250',
            'currency_code' => 'KWD',
            'active' => true,
        ]);
    }

    #[Test]
    public function a_cost_column_is_absent_from_the_file_when_the_caller_may_not_see_costs(): void
    {
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ]);

        $response->assertCreated();

        $contents = $this->contentsOf($response->json('data.id'));

        // Absent, not blank. A "Cost" header with empty cells still tells the reader that a
        // cost exists and that they were not allowed to have it.
        self::assertStringNotContainsString('Cost', $contents);
        self::assertStringNotContainsString('7.250', $contents);
        self::assertStringContainsString('TP-001', $contents);
    }

    #[Test]
    public function the_cost_column_appears_once_the_permission_is_held(): void
    {
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW, Permissions::PRODUCTS_VIEW_COST],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ]);

        $contents = $this->contentsOf($response->json('data.id'));

        self::assertStringContainsString('Cost', $contents);
        self::assertStringContainsString('7.250', $contents);
    }

    #[Test]
    public function exporting_a_report_whose_subject_you_cannot_see_is_refused(): void
    {
        // Permission to export is not permission to export everything.
        $user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW],
            [$this->companyId],
        );

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'receivables_ageing', 'format' => 'csv'])
            ->assertForbidden();
    }

    #[Test]
    public function another_persons_download_token_does_not_work(): void
    {
        $owner = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);
        $other = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $created = $this->actingAs($owner)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ]);

        $token = ReportExport::query()->findOrFail($created->json('data.id'))->download_token;

        // The token is unguessable, but it is not the only check: the file belongs to a person.
        $this->actingAs($other)
            ->get("/api/v1/exports/download/{$token}")
            ->assertNotFound();
    }

    #[Test]
    public function an_expired_download_is_refused_and_says_so(): void
    {
        $user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $created = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ]);

        $export = ReportExport::query()->findOrFail($created->json('data.id'));
        $export->forceFill(['expires_at' => CarbonImmutable::now()->subHour()])->save();

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertStatus(410)
            ->assertJson(['error' => 'expired']);
    }

    #[Test]
    public function every_export_is_recorded_in_the_audit_trail(): void
    {
        $user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ])->assertCreated();

        // "Who took a copy of this, and when" must be answerable after the file is gone.
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'export.created',
        ]);
    }

    #[Test]
    public function an_unknown_report_or_format_is_rejected(): void
    {
        $user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'everything', 'format' => 'csv'])
            ->assertStatus(422);

        $this->actingAs($user)
            ->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'docx'])
            ->assertStatus(422);
    }

    #[Test]
    public function the_catalogue_lists_only_reports_the_caller_can_run(): void
    {
        $user = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $response = $this->actingAs($user)->getJson('/api/v1/exports');

        $keys = array_column($response->json('data.reports'), 'key');

        self::assertContains('products', $keys);
        self::assertNotContains('receivables_ageing', $keys);
        self::assertFalse($response->json('data.reports.0.includes_sensitive_columns'));
    }

    private function contentsOf(int $exportId): string
    {
        $export = ReportExport::query()->findOrFail($exportId);

        self::assertSame('completed', $export->status, (string) $export->error);
        self::assertNotNull($export->file_path);

        return Storage::disk('local')->get($export->file_path);
    }
}
