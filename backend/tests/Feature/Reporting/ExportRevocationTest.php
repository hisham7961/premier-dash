<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Models\OdooConnection;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A generated file outlives the access that produced it.
 *
 * Exports are kept for a retention window — 48 hours by default — so the reader can come back
 * for one. The row records which companies the file covered and which report it came from, and
 * for that whole window neither was re-checked: ownership of the token, the status, the expiry
 * and the file's presence were all the download asked about. A company grant withdrawn inside
 * the window left the file payable on demand, which is the thing §31 names:
 *
 * > *"If company access is revoked, prevent the user from recovering restricted data through
 * > old conversations, summaries, attachments, embeddings, cached responses, or reports."*
 *
 * The conversation path has always re-authorised on every read, under a comment quoting that
 * sentence. This is the same rule applied to the other place data is kept.
 */
final class ExportRevocationTest extends TestCase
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
    /**
     * A reader who may export, and — where they are granted several companies — combine them.
     *
     * The combined permission is added only when it is needed, because the subject of these
     * tests is what happens to a file when a company is withdrawn, and a file that covered
     * two companies is the only one that can demonstrate it. Since V3 §8 a request has to ask
     * for several companies, and be allowed to, before a file covers them.
     */
    private function reader(array $companies, array $permissions = [
        Permissions::REPORTS_EXPORT,
        Permissions::PRODUCTS_VIEW,
    ]): User
    {
        if (count($companies) > 1) {
            $permissions[] = Permissions::REPORTS_VIEW_COMBINED;
        }

        return $this->userWith($permissions, $companies);
    }

    /**
     * Replace this reader's permissions, as an administrator changing their role would.
     *
     * @param  list<string>  $permissions
     */
    private function onlyAllow(User $user, array $permissions): User
    {
        $user->permissionOverrides()->sync(
            Permission::query()->whereIn('key', $permissions)->pluck('id')->all(),
        );

        // A fresh instance, not a reloaded relation: `User::permissionKeys()` memoises with
        // `once()`, which is keyed on the object, and `actingAs` authenticates the object it
        // is handed. Reloading the relation on the old one would leave the memo in place and
        // the test would be asserting against yesterday's role.
        return $user->fresh(['companies', 'permissionOverrides']);
    }

    private function exportFor(User $user): ReportExport
    {
        // The companies the reader holds right now, named rather than left to the default.
        // Since V3 §7 a silent request covers ONE company, and a file that covers one company
        // cannot demonstrate what happens when one of two is withdrawn.
        $companies = $user->companies()->pluck('companies.id')->implode(',');

        $created = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
            'companies' => $companies,
        ]);

        $created->assertCreated();

        return ReportExport::query()->findOrFail($created->json('data.id'));
    }

    #[Test]
    public function a_file_covering_a_company_the_reader_has_lost_is_no_longer_downloadable(): void
    {
        $user = $this->reader([$this->first, $this->second]);
        $export = $this->exportFor($user);

        // It worked while the access did.
        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertOk();

        $this->assertSame(
            [$this->first, $this->second],
            array_map(intval(...), $export->fresh()->filters['companies']),
            'the row did not record the companies the file covered',
        );

        // One company withdrawn. The file, the token, the owner and the expiry are untouched.
        $user->companies()->sync([$this->first]);

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertForbidden()
            ->assertJson(['error' => 'company_revoked']);
    }

    #[Test]
    public function losing_every_company_the_file_covered_is_refused_the_same_way(): void
    {
        $user = $this->reader([$this->first]);
        $export = $this->exportFor($user);

        $user->companies()->sync([$this->second]);

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertForbidden()
            ->assertJson(['error' => 'company_revoked']);
    }

    #[Test]
    public function a_role_that_no_longer_includes_the_subject_matter_cannot_fetch_the_old_file(): void
    {
        $user = $this->reader([$this->first]);
        $export = $this->exportFor($user);

        // The companies are intact; what has gone is permission to see products at all.
        $user = $this->onlyAllow($user, [Permissions::REPORTS_EXPORT]);

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertForbidden()
            ->assertJson(['error' => 'not_permitted']);
    }

    #[Test]
    public function the_list_stops_offering_a_link_it_would_refuse(): void
    {
        $user = $this->reader([$this->first, $this->second]);
        $export = $this->exportFor($user);

        $offered = $this->actingAs($user)->getJson('/api/v1/exports');
        $offered->assertOk();
        $this->assertNotNull($offered->json('data.recent.0.download_url'));
        $this->assertNull($offered->json('data.recent.0.revoked'));

        $user->companies()->sync([$this->first]);

        $withdrawn = $this->actingAs($user)->getJson('/api/v1/exports');
        $withdrawn->assertOk();
        // The record of the export stays — the owner ran it, and that is history. What goes is
        // the link, so the client does not draw a button that answers 403.
        $this->assertSame($export->id, $withdrawn->json('data.recent.0.id'));
        $this->assertNull($withdrawn->json('data.recent.0.download_url'));
        $this->assertSame('company_revoked', $withdrawn->json('data.recent.0.revoked'));
    }

    /**
     * A ranking the reader assembled themselves, filed through the same token.
     *
     * @param  list<string>  $metrics
     */
    private function adHocFor(User $user, array $metrics = ['revenue'], ?string $sort = null): ReportExport
    {
        $created = $this->actingAs($user)->postJson('/api/v1/analytics/query/export', array_filter([
            'metrics' => $metrics,
            'dimensions' => ['product'],
            'from' => '2026-01-01',
            'to' => '2026-01-31',
            'format' => 'csv',
            'sort' => $sort,
            // Only a comparison can answer "what moved the most", so a `change:` order is
            // refused without one.
            'compare' => $sort !== null && str_starts_with($sort, 'change') ? 'previous_period' : null,
        ], static fn (mixed $v): bool => $v !== null));

        $created->assertCreated();

        return ReportExport::query()->latest('id')->firstOrFail();
    }

    #[Test]
    public function a_self_assembled_view_is_judged_on_the_figures_it_actually_asked_for(): void
    {
        $user = $this->reader([$this->first], [
            Permissions::DASHBOARD_VIEW,
            Permissions::REPORTS_EXPORT,
            Permissions::SALES_VIEW,
            Permissions::PRODUCTS_VIEW,
        ]);

        $export = $this->adHocFor($user);

        self::assertSame('analytics.view', $export->report_key, 'the row is not an ad-hoc view');

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertOk();

        // A view is not in the catalogue, so there is no report definition to ask. What it
        // asked for is on its own row, and revenue needs `sales.view`.
        $user = $this->onlyAllow($user, [
            Permissions::DASHBOARD_VIEW,
            Permissions::REPORTS_EXPORT,
            Permissions::PRODUCTS_VIEW,
        ]);

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertForbidden()
            ->assertJson(['error' => 'not_permitted']);
    }

    #[Test]
    public function a_view_ordered_by_a_movement_is_still_downloadable(): void
    {
        $user = $this->reader([$this->first], [
            Permissions::DASHBOARD_VIEW,
            Permissions::REPORTS_EXPORT,
            Permissions::SALES_VIEW,
            Permissions::PRODUCTS_VIEW,
        ]);

        // `change:revenue` is a legitimate order and not a metric id. Re-checking it as one
        // would refuse every ranking sorted by a rise or a fall — which is what the first
        // version of this gate did, and why the check reads only the metrics.
        $export = $this->adHocFor($user, sort: 'change:revenue');

        self::assertSame('change:revenue', $export->filters['query']['sort']);

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertOk();
    }

    #[Test]
    public function access_that_did_not_change_still_downloads(): void
    {
        $user = $this->reader([$this->first, $this->second]);
        $export = $this->exportFor($user);

        // The control. Re-syncing the same grants must not look like a revocation, or the gate
        // would be refusing everything and the tests above would pass for the wrong reason.
        $user->companies()->sync([$this->first, $this->second]);

        $this->actingAs($user)
            ->get("/api/v1/exports/download/{$export->download_token}")
            ->assertOk();
    }
}
