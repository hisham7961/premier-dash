<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\MetricRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The catalogue must name the columns the run endpoint will actually return.
 *
 * `ReportController::index()` spread `ReportDefinition::jsonSerialize()` into its response,
 * and that method publishes the raw `columns` and `metrics` arrays — every other consumer
 * (`ReportExecutor`, `ReportFile`, the sort-key list) asks `columnsFor($user)`. So a reader
 * without `inventory.view_valuation` was told, in a listing they reach on the default path,
 * that `inventory_balances` carries a column called "Value", and then ran the report and
 * found it absent.
 *
 * No amount was disclosed. The existence and the name of the figure were, which is exactly
 * what `ReportColumn`'s docblock says must not happen: "a column the reader may not see is
 * dropped from the header as well as from the rows: left in place and blank it would still
 * disclose that the figure exists."
 *
 * The second half is `value_currency`, which the finding did not name and the refuter's run
 * surfaced: it carried no permission of its own, so the run endpoint — the side treated as
 * correct — still named "Value currency" in the header and emitted its values in the rows.
 * A currency column for an amount nobody may see is the amount announcing itself.
 */
final class CatalogueWithholdsColumnsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The columns the catalogue names for one report.
     *
     * @return array<string, string>
     */
    private function catalogueColumns(string $report): array
    {
        $response = $this->getJson('/api/v1/reports')->assertOk();

        foreach ((array) $response->json('data') as $category) {
            foreach ($category['reports'] as $declared) {
                if ($declared['id'] === $report) {
                    return array_column($declared['columns'], 'label', 'id');
                }
            }
        }

        self::fail($report.' is not in the catalogue for this reader');
    }

    /**
     * The columns the run endpoint returns for the same report.
     *
     * @return array<string, string>
     */
    private function runColumns(string $report): array
    {
        $response = $this->getJson('/api/v1/reports/'.$report)->assertOk();

        return array_column((array) $response->json('data.columns'), 'label', 'id');
    }

    #[Test]
    public function a_reader_without_stock_valuation_is_not_told_a_valuation_column_exists(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $reader = $this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::INVENTORY_VIEW],
            [$first->id],
        );

        self::assertFalse(
            $reader->hasPermission(Permissions::INVENTORY_VIEW_VALUATION),
            'the reader must NOT hold inventory.view_valuation for this case to mean anything',
        );

        Sanctum::actingAs($reader);

        $catalogue = $this->catalogueColumns('inventory_balances');

        self::assertArrayNotHasKey('value', $catalogue, 'the catalogue names the valuation column');
        self::assertArrayNotHasKey('value_currency', $catalogue, 'the catalogue names its currency');

        $run = $this->runColumns('inventory_balances');

        self::assertArrayNotHasKey('value', $run);
        self::assertArrayNotHasKey('value_currency', $run);

        // The real acceptance criterion: the two agree. A reader should not be able to tell
        // which of the two endpoints they are reading from the column list.
        self::assertSame(
            $run,
            $catalogue,
            'the catalogue and the run endpoint disagree about which columns this reader gets',
        );
    }

    #[Test]
    public function a_reader_who_holds_it_is_offered_both_columns_on_both_endpoints(): void
    {
        // The control. `value` must be withheld because the permission is missing, not
        // because the column was quietly dropped for everybody.
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $reader = $this->userWith(
            [
                Permissions::REPORTS_VIEW,
                Permissions::INVENTORY_VIEW,
                Permissions::INVENTORY_VIEW_VALUATION,
            ],
            [$first->id],
        );

        Sanctum::actingAs($reader);

        $catalogue = $this->catalogueColumns('inventory_balances');
        $run = $this->runColumns('inventory_balances');

        self::assertArrayHasKey('value', $catalogue);
        self::assertArrayHasKey('value_currency', $catalogue);
        self::assertArrayHasKey('value', $run);
        self::assertArrayHasKey('value_currency', $run);
        self::assertSame($run, $catalogue);
    }

    #[Test]
    public function the_catalogue_withholds_a_figure_the_reader_may_not_see_as_well_as_a_column(): void
    {
        // `metrics` was published raw beside `columns`, and an analysis report's figures are
        // gated the same way. A reader is not told the name of a figure they cannot have.
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $reader = $this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::SALES_VIEW],
            [$first->id],
        );

        Sanctum::actingAs($reader);

        $response = $this->getJson('/api/v1/reports')->assertOk();

        foreach ((array) $response->json('data') as $category) {
            foreach ($category['reports'] as $declared) {
                foreach ((array) $declared['metrics'] as $metric) {
                    self::assertTrue(
                        MetricRegistry::readableBy($reader, [$metric]) !== [],
                        $declared['id'].' offers the figure '.$metric.' to a reader who may not read it',
                    );
                }
            }
        }
    }
}
