<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A ranking of two periods, asked with the tax switch on.
 *
 * The switch works by substitution: a request for `revenue` under "including tax" is answered
 * with `revenue_incl_tax`, a different recorded column with its own label. `QueryEngine` knows
 * that and resolves the sort key through `MetricRegistry::underTax()` before ranking, with a
 * comment saying why. `ComparisonEngine::sortPairs()` did not: it took the sort key as given,
 * looked for `metrics['revenue']` in rows that carry `metrics['revenue_incl_tax']`, found
 * nothing in any row, and fell through to its own tie-break — `strcasecmp` on the label.
 *
 * So the Top-N quietly became an alphabetical list. Not an error, not an empty answer, not a
 * refusal: a plausible table in the wrong order, which is the worst of the available failures,
 * because nothing on screen says the ranking is not a ranking. Switch the presentation back to
 * excluding tax and the same question answers correctly, which is how it survived.
 *
 * The fixture is built so the two orders cannot be confused. By June revenue the order is
 * Zahra, Marsa, Aseel; alphabetically it is Aseel, Marsa, Zahra. Exactly reversed.
 */
final class ComparisonTaxRankingTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private User $user;

    private ComparisonEngine $comparisons;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 8811,
            'company_id' => null,
            'name' => 'Examination gloves',
            'default_code' => 'SKU-8811',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '5.000',
            'standard_price' => '3.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        // Net, and five per cent of tax on each line, so the gross column is a different number
        // from the net one and a ranking read on the wrong column is visible in the figures too.
        $ledger = [
            ['2026-05-10', 301, 'Aseel Pharmacies', '10.000'],
            ['2026-05-12', 302, 'Marsa Hospital', '40.000'],
            ['2026-05-15', 303, 'Zahra Medical Group', '70.000'],
            ['2026-06-10', 301, 'Aseel Pharmacies', '20.000'],
            ['2026-06-12', 302, 'Marsa Hospital', '50.000'],
            ['2026-06-15', 303, 'Zahra Medical Group', '90.000'],
        ];

        $odooId = 8000;

        foreach ($ledger as [$date, $partner, $name, $net]) {
            $order = SalesOrder::query()->create([
                'odoo_connection_id' => $connection->id,
                'odoo_id' => ++$odooId,
                'company_id' => $this->companyId,
                'name' => 'SO/'.$odooId,
                'partner_odoo_id' => $partner,
                'commercial_partner_odoo_id' => $partner,
                'partner_name' => $name,
                'date_order' => $date.' 09:00:00',
                'state' => 'sale',
                'invoice_status' => 'invoiced',
                'delivery_status' => 'full',
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_untaxed' => '0',
                'amount_tax' => '0',
                'amount_total' => '0',
                'synced_at' => now(),
            ]);

            $tax = bcmul($net, '0.05', 3);

            SalesOrderItem::query()->create([
                'odoo_connection_id' => $connection->id,
                'odoo_id' => $odooId * 10,
                'sales_order_id' => $order->id,
                'order_odoo_id' => $order->odoo_id,
                'company_id' => $this->companyId,
                'product_id' => $product->id,
                'product_odoo_id' => $product->odoo_id,
                'name' => $product->name,
                'product_uom_qty' => '1',
                'qty_delivered' => '1',
                'qty_invoiced' => '1',
                'price_unit' => $net,
                'discount' => '0',
                'price_subtotal' => $net,
                'price_tax' => $tax,
                'price_total' => bcadd($net, $tax, 3),
                'purchase_price' => '1.000',
                'currency_code' => 'KWD',
                'sequence' => 10,
                'order_date' => $order->date_order,
                'synced_at' => now(),
            ]);
        }

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($this->user);
        $this->comparisons = app(ComparisonEngine::class);
    }

    #[Test]
    public function excluding_tax_the_ranking_is_a_ranking(): void
    {
        // The control. This has always worked, and it is why the defect below went unseen.
        $rows = $this->rank(TaxPresentation::EXCLUDING)['rows'];

        self::assertSame(
            ['Zahra Medical Group', 'Marsa Hospital', 'Aseel Pharmacies'],
            $this->names($rows),
        );
    }

    #[Test]
    public function including_tax_the_ranking_is_still_a_ranking(): void
    {
        $rows = $this->rank(TaxPresentation::INCLUDING)['rows'];

        // Before this change: Aseel, Marsa, Zahra — the alphabet, exactly reversed from the
        // answer, because no row carried a figure under the key being sorted on and every
        // comparison fell to the tie-break.
        self::assertSame(
            ['Zahra Medical Group', 'Marsa Hospital', 'Aseel Pharmacies'],
            $this->names($rows),
        );

        // And the figure on screen is the gross one, which is what was asked for: 90.000 and
        // five per cent of it.
        self::assertSame('94.500', $this->figure($rows[0], 'revenue_incl_tax', 'current'));
    }

    #[Test]
    public function a_page_of_the_ranking_is_the_top_of_it_under_either_presentation(): void
    {
        // The sharpest form of the defect. Asked for the top one under the switch, the engine
        // returned the alphabetically first customer — the *smallest* of the three — and nothing
        // in the answer said so.
        foreach ([TaxPresentation::EXCLUDING, TaxPresentation::INCLUDING] as $presentation) {
            $rows = $this->rank($presentation, limit: 1)['rows'];

            self::assertCount(1, $rows);
            self::assertSame(
                'Zahra Medical Group',
                $rows[0]['labels']['customer'],
                'The top of the ranking under '.$presentation.'.',
            );
        }
    }

    #[Test]
    public function ranking_by_movement_follows_the_switch_too(): void
    {
        // Aseel doubled (+10.000 net, +10.500 gross) and is the steepest rise in per cent;
        // Zahra rose by the most in absolute terms. Both answers are correct to their question
        // and neither is alphabetical.
        $byAmount = $this->rank(TaxPresentation::INCLUDING, sort: 'change:revenue')['rows'];
        $byPercent = $this->rank(TaxPresentation::INCLUDING, sort: 'change_percent:revenue')['rows'];

        self::assertSame('Zahra Medical Group', $byAmount[0]['labels']['customer'], '+21.000 gross');
        self::assertSame('Aseel Pharmacies', $byPercent[0]['labels']['customer'], 'doubled');

        self::assertSame('21.000', $this->figure($byAmount[0], 'revenue_incl_tax', 'absolute'));
        self::assertSame('100.00', $this->figure($byPercent[0], 'revenue_incl_tax', 'percent'));
    }

    /** @return array<string, mixed> */
    private function rank(string $presentation, string $sort = 'revenue', int $limit = 3): array
    {
        $query = AnalyticsQuery::fromArray([
            'metrics' => ['revenue'],
            'dimensions' => ['customer'],
            'tax' => $presentation,
            'sort' => $sort,
            'direction' => 'desc',
            'limit' => $limit,
            'totals' => true,
        ], $this->user, DateRange::of('2026-06-01', '2026-06-30'));

        return $this->comparisons->run(
            $query,
            MetricContext::from(
                app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
                DateRange::of('2026-06-01', '2026-06-30'),
                'KWD',
            ),
            ComparisonMode::PREVIOUS,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function names(array $rows): array
    {
        return array_map(static fn (array $row): string => (string) ($row['labels']['customer'] ?? '?'), $rows);
    }

    /** @param array<string, mixed> $row */
    private function figure(array $row, string $metric, string $side): ?string
    {
        $figure = $row['metrics'][$metric][$side] ?? null;

        if ($figure instanceof Metric) {
            return $figure->isAvailable() ? (string) $figure->decimal() : null;
        }

        return $figure === null ? null : (string) $figure;
    }
}
