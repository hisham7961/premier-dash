<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\Permissions;
use App\Domain\Reporting\Definition\ReportCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the platform answered before the Legal & Compliance Center was built, it still answers, for
 * whoever could ask it then.
 *
 * Both lists are those of 6818316, the last commit before the center. They are written down because
 * what is lost from today's table is lost from whatever is read out of it. A gate that changes for a
 * reason of its own is changed here too, with that reason in the commit. The four addresses of tax are
 * such a case: the owner decided on separate permissions for tax, and whoever could open them then was
 * given the new ones by the migration, which `TaxPermissionMappingTest` holds. The list of journal lines
 * is the other: the owner decided that seeing the lines of an entry is a permission of its own, which
 * nobody is given by an upgrade ({@see Permissions::overJournals()}).
 */
final class BeforeTheCenterTest extends TestCase
{
    use RefreshDatabase;

    /** The tax shelf of the Reports Centre as it was: fourteen reports, all behind one permission. */
    private const TAX_REPORTS = [
        'tax_summary', 'tax_over_time', 'tax_by_rate', 'tax_by_group', 'tax_by_category', 'tax_as_recorded',
        'tax_by_customer', 'tax_by_supplier', 'tax_by_fiscal_position', 'zero_rated_sales', 'untaxed_sales',
        'tax_documents', 'tax_reconciliation', 'tax_settings_review',
    ];

    #[Test]
    public function every_address_asks_for_the_permissions_it_asked_for(): void
    {
        /** @var array<string, list<string>> $before */
        $before = json_decode((string) file_get_contents(base_path('tests/Fixtures/routes_before_the_center.json')), true, flags: JSON_THROW_ON_ERROR);
        $now = [];

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $gates = array_values(array_filter(
                $route->middleware(),
                static fn (mixed $one): bool => is_string($one) && preg_match('/^(permission:|auth:|reauth$)/', $one) === 1,
            ));
            sort($gates);

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $now[$verb.' '.preg_replace('#^api/#', '', $route->uri())] = $gates;
            }
        }

        self::assertCount(248, $before);
        self::assertSame([], array_keys(array_diff_key($before, $now)), 'These addresses are gone.');
        self::assertSame($before, array_intersect_key(array_replace($before, $now), $before));
    }

    /** @return array<string, array{string}> */
    public static function taxReports(): array
    {
        return array_combine(self::TAX_REPORTS, array_map(static fn (string $id): array => [$id], self::TAX_REPORTS));
    }

    #[Test]
    #[DataProvider('taxReports')]
    public function a_tax_report_opens_for_whoever_could_open_it(string $id): void
    {
        self::assertTrue(ReportCatalogue::has($id));
        self::assertSame(['tax', 'finance.view_tax'], [ReportCatalogue::get($id)->category, ReportCatalogue::get($id)->permission]);

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();

        // Nothing of the center, which came later and may not stand between a reader and this. The last
        // two are what the migration gave to everybody who held the tax key.
        Sanctum::actingAs($this->userWith(['reports.view', 'finance.view', 'finance.view_tax', 'tax.view_registrations', 'tax.view_exposure'], [$company->id]));
        $shelf = collect($this->getJson('/api/v1/reports')->assertOk()->json('data'))->firstWhere('id', 'tax');
        self::assertContains($id, array_column($shelf['reports'], 'id'));
        $this->getJson("/api/v1/reports/{$id}?range=custom&start=2026-06-01&end=2026-06-30")->assertOk();
    }
}
