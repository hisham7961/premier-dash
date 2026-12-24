<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Reporting\ReportRunner;
use App\Http\Support\Consolidation\GroupAccess;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Two ways a download was refused to the reader who had just made it.
 *
 * **The combined file.** `noLongerPermitted()` compared the companies recorded on the row with
 * `CompanyContext::ids()` — the resolved scope of the request that happens to be asking. No
 * download URL carries a `companies` parameter: the token is the authorisation, and neither
 * client sends one. Since V3 §7 a silent request is answered for ONE company, so as soon as
 * anything moved the remembered selection off the combination the file covered, every combined
 * export answered 403 `company_revoked` — "This file covers a company you no longer have access
 * to" — with nothing revoked. `ExportRevocationTest` could not see it, because it names the
 * companies on the POST, which remembers them, and then downloads before anything else happens.
 *
 * The question a file asks is an entitlement question, so it is asked of the grant.
 *
 * **The ad-hoc file.** `stillReadsItsOwnFigures()` read the recorded query and failed closed
 * where there was none. Three of the four surfaces that file under `analytics.view` —
 * what-if, budget variance, reorder — record what they are and not a query, because what they
 * publish is not a registry metric. Each therefore produced a file, handed back a download URL
 * and refused it for the whole life of the row, to the reader who made it holding everything.
 */
final class CombinedExportDownloadScopeTest extends TestCase
{
    use RefreshDatabase;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seedPermissions();

        [$connection, $first, $second] = $this->seedCompanies();
        $this->first = $first->id;
        $this->second = $second->id;

        $this->product($connection, 7001, 'Caliper set');
    }

    private function product(OdooConnection $connection, int $odooId, string $name): void
    {
        Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'name' => $name,
            'default_code' => 'TP-'.$odooId,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '12.500',
            'standard_price' => '7.250',
            'currency_code' => 'KWD',
            'active' => true,
        ]);
    }

    /** @param list<int> $companies */
    private function reader(array $companies, array $extra = []): User
    {
        return $this->userWith([
            Permissions::REPORTS_EXPORT,
            Permissions::PRODUCTS_VIEW,
            ...(count($companies) > 1 ? [Permissions::REPORTS_VIEW_COMBINED] : []),
            ...$extra,
        ], $companies);
    }

    private function combinedExportFor(User $user): ReportExport
    {
        $created = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
            'companies' => $this->first.','.$this->second,
        ])->assertCreated();

        return ReportExport::query()->findOrFail($created->json('data.id'));
    }

    /**
     * The headline case: no `companies` on the download, and nothing remembered to stand in
     * for it. This is every download link the owner has ever been sent.
     */
    #[Test]
    public function a_combined_export_downloads_with_no_companies_parameter(): void
    {
        $user = $this->reader([$this->first, $this->second]);
        $export = $this->combinedExportFor($user);

        // Whatever the POST remembered is not what makes a download work.
        app(ScopeSelection::class)->forget($user);

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertOk();
    }

    /** And after the reader has looked at one company in between, which is the ordinary day. */
    #[Test]
    public function a_combined_export_still_downloads_after_an_intervening_single_company_request(): void
    {
        $user = $this->reader([$this->first, $this->second]);
        $export = $this->combinedExportFor($user);

        $this->actingAs($user)
            ->getJson('/api/v1/exports?companies='.$this->first)
            ->assertOk();

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertOk();

        // And the list still offers the link, rather than drawing a button it would refuse.
        $listed = $this->actingAs($user)->getJson('/api/v1/exports')->assertOk();

        self::assertNull($listed->json('data.recent.0.revoked'));
        self::assertNotNull($listed->json('data.recent.0.download_url'));
    }

    /**
     * The paired negative, which is what proves the fix narrowed nothing. A company the file
     * covers really leaving the reader's grant is still a refusal, and still that one.
     */
    #[Test]
    public function a_company_actually_removed_from_the_grant_is_still_refused(): void
    {
        $user = $this->reader([$this->first, $this->second]);
        $export = $this->combinedExportFor($user);

        $user->companies()->sync([$this->first]);

        $this->actingAs($user->fresh())
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertForbidden()
            ->assertJson(['error' => 'company_revoked']);
    }

    /**
     * And losing the combined grant itself, which has its own reason: the companies are all
     * still theirs, and seeing them in one figure is not.
     */
    #[Test]
    public function losing_the_combined_permission_refuses_a_combined_file_in_its_own_words(): void
    {
        $user = $this->reader([$this->first, $this->second]);
        $export = $this->combinedExportFor($user);

        $narrowed = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW],
            [$this->first, $this->second],
        );
        ReportExport::query()->whereKey($export->id)->update(['user_id' => $narrowed->id]);

        $this->actingAs($narrowed)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertForbidden()
            ->assertJson(['error' => 'combined_not_permitted']);
    }

    /** A single-company file is untouched by any of it. */
    #[Test]
    public function a_single_company_export_is_unaffected(): void
    {
        $user = $this->reader([$this->first]);

        $created = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
        ])->assertCreated();

        $export = ReportExport::query()->findOrFail($created->json('data.id'));

        app(ScopeSelection::class)->forget($user);

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertOk();
    }

    // ------------------------------------------------- the three ad-hoc views

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function adHocViews(): array
    {
        return [
            'transfer pricing file' => ['transfer_pricing_workpaper', [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW]],
            'what-if comparison' => ['what_if_scenarios', [
                Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_SIMULATIONS,
            ]],
            'budget variance' => ['budget_variance', [Permissions::TARGETS_VIEW]],
            'reorder list' => ['reorder', [Permissions::INVENTORY_VIEW]],
            'compliance report' => ['compliance_report', [Permissions::LEGAL_VIEW]],
            'audit findings' => ['audit_findings', [Permissions::LEGAL_VIEW]],
            'combined view of a group' => ['combined_view', [Permissions::FINANCE_VIEW_CONSOLIDATION, Permissions::FINANCE_VIEW_TAX, Permissions::INVENTORY_VIEW_VALUATION, ...GroupAccess::figures(), Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS]],
            'formal consolidation of a group' => ['formal_consolidation', [Permissions::FINANCE_VIEW_CONSOLIDATION, Permissions::FINANCE_VIEW_TAX, Permissions::INVENTORY_VIEW_VALUATION, ...GroupAccess::figures(), Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS]],
        ];
    }

    /** @param list<string> $permissions */
    #[DataProvider('adHocViews')]
    #[Test]
    public function an_ad_hoc_view_downloads_for_the_reader_who_made_it(string $view, array $permissions): void
    {
        $user = $this->reader([$this->first], $permissions);
        $export = $this->adHocRow($user, $view);

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertOk();

        $listed = $this->actingAs($user)->getJson('/api/v1/exports')->assertOk();

        self::assertNull($listed->json('data.recent.0.revoked'), "the list refuses the {$view} file");
        self::assertNotNull($listed->json('data.recent.0.download_url'));
    }

    /** @param list<string> $permissions */
    #[DataProvider('adHocViews')]
    #[Test]
    public function an_ad_hoc_view_is_refused_once_its_own_permission_goes(string $view, array $permissions): void
    {
        $user = $this->reader([$this->first], $permissions);
        $export = $this->adHocRow($user, $view);

        // The same reader minus the one grant the surface checks at the door.
        $narrowed = $this->reader([$this->first], array_slice($permissions, 1));
        ReportExport::query()->whereKey($export->id)->update(['user_id' => $narrowed->id]);

        $this->actingAs($narrowed)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertForbidden()
            ->assertJson(['error' => 'not_permitted']);
    }

    /** A view nobody classified still fails closed. */
    #[Test]
    public function an_unknown_ad_hoc_view_is_refused(): void
    {
        $user = $this->userWithEverything([$this->first]);
        $export = $this->adHocRow($user, 'something_nobody_classified');

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertForbidden()
            ->assertJson(['error' => 'not_permitted']);
    }

    /**
     * Every `view` a controller actually records is one the table knows.
     *
     * The three above are written out, so this is the part that keeps them honest: a fourth
     * surface filed under `analytics.view` with a `view` nobody classified would produce a
     * file, offer its link and refuse it, which is precisely the defect. Read from the source
     * rather than from a list, so a surface added tomorrow is covered the same day.
     */
    #[Test]
    public function every_view_a_controller_records_is_classified(): void
    {
        $at = __DIR__.'/../../../app/Http/Controllers/Api/V1';
        $controllers = [...(glob($at.'/*.php') ?: []), ...(glob($at.'/*/*.php') ?: [])];

        self::assertNotSame([], $controllers);

        $recorded = [];

        foreach ($controllers as $path) {
            $source = (string) file_get_contents($path);

            if (! str_contains($source, 'runView(')) {
                continue;
            }

            $matches = [];
            preg_match_all("/'view'\s*=>\s*'([a-z_]+)'/", $source, $matches);

            foreach ($matches[1] as $view) {
                $recorded[$view] = basename($path);
            }
        }

        self::assertNotSame([], $recorded, 'no controller records a view, so this test is not reading anything');

        $classified = array_column(self::adHocViews(), 0);

        foreach ($recorded as $view => $file) {
            self::assertContains($view, $classified, implode("\n", [
                "{$file} records the ad-hoc view '{$view}' and nothing classifies it.",
                'Add it to ExportContents::AD_HOC_VIEW_PERMISSIONS with the permissions its',
                'export route checks, and to this test\'s adHocViews() provider — otherwise its',
                'files are produced, offered and then refused for the whole retention window.',
            ]));
        }
    }

    private function adHocRow(User $user, string $view): ReportExport
    {
        $path = 'exports/'.Str::random(12).'.csv';
        Storage::disk('local')->put($path, "a,b\n1,2\n");

        return ReportExport::query()->create([
            'user_id' => $user->id,
            'report_key' => ReportRunner::AD_HOC,
            'format' => 'csv',
            'filters' => ['view' => $view, 'companies' => [$this->first]],
            'status' => ReportExport::COMPLETED,
            'download_token' => Str::random(64),
            'file_path' => $path,
            'file_size' => 8,
            'row_count' => 1,
            'started_at' => CarbonImmutable::now(),
            'completed_at' => CarbonImmutable::now(),
            'expires_at' => CarbonImmutable::now()->addHours(48),
        ]);
    }
}
