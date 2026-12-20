<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboards;

use App\Domain\Dashboards\DashboardLayout;
use App\Domain\Dashboards\InvalidWidget;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A widget the owner can save is a widget the engine will draw.
 *
 * The builder checked every part of a widget on its own and never whether the parts go
 * together, so two shapes the query engine refuses at run time were accepted at save time. The
 * owner is not shown a wrong figure either way — the engine refuses and says why — but the
 * dashboard then holds a tile that can only ever print its own refusal, and the owner finds
 * that out after saving rather than while choosing.
 *
 * Both are checked here against the registry rather than against a list of metric names, so a
 * metric added later cannot quietly reopen either hole.
 */
final class WidgetDrawabilityTest extends TestCase
{
    // -------------------------------------------------- a balance on a time axis

    #[Test]
    public function a_balance_cannot_be_saved_onto_a_time_axis(): void
    {
        // The four the engine refuses today: a stock valuation, the two rates standing on one,
        // and a subscriber count. Each was accepted by the builder with grain `month`.
        foreach (['stock_cover_days', 'inventory_turnover', 'inventory_value', 'subscribed_customers'] as $metric) {
            if (! MetricRegistry::has($metric)) {
                continue;
            }

            try {
                DashboardLayout::validate([[
                    'kind' => WidgetKind::LINE_CHART,
                    'metrics' => [$metric],
                    'grain' => 'month',
                ]]);

                self::fail("A line chart of '{$metric}' by month was accepted and the engine refuses to run it.");
            } catch (InvalidWidget $refused) {
                self::assertSame('widgets.0.grain', $refused->field);
                self::assertStringContainsString('balance', $refused->getMessage());
            }
        }
    }

    #[Test]
    public function every_metric_the_engine_refuses_over_time_is_refused_at_save_time(): void
    {
        // The guard and the engine have to agree about the whole registry, not about four names.
        $refusedByEngine = [];
        $refusedBySave = [];

        foreach (MetricRegistry::all() as $id => $definition) {
            if (AnalyticsQuery::refusesTimeGrain($id, 'month') !== null) {
                $refusedByEngine[] = $id;
            }

            try {
                DashboardLayout::validate([[
                    'kind' => WidgetKind::LINE_CHART,
                    'metrics' => [$id],
                    'grain' => 'month',
                ]]);
            } catch (InvalidWidget) {
                $refusedBySave[] = $id;
            }
        }

        self::assertNotSame([], $refusedByEngine, 'No metric is refused over time, so this test proves nothing.');
        self::assertSame($refusedByEngine, $refusedBySave);
    }

    #[Test]
    public function a_flow_is_still_saved_onto_a_time_axis(): void
    {
        // The guard has to be narrow: revenue by month is the ordinary chart on this dashboard.
        $clean = DashboardLayout::validate([[
            'kind' => WidgetKind::LINE_CHART,
            'metrics' => ['revenue'],
            'grain' => 'month',
        ]]);

        self::assertSame(['revenue'], $clean[0]['metrics']);
        self::assertSame('month', $clean[0]['grain']);
    }

    #[Test]
    public function a_balance_is_still_saved_where_there_is_no_time_axis(): void
    {
        // Stock value per warehouse is the figure's own natural tile, and nothing about it is
        // wrong. Only the time axis was.
        $clean = DashboardLayout::validate([[
            'kind' => WidgetKind::RANKING,
            'metrics' => ['inventory_value'],
            'dimensions' => ['warehouse'],
        ]]);

        self::assertSame(['inventory_value'], $clean[0]['metrics']);
    }

    // ---------------------------------------------- shares of a total that is not one

    #[Test]
    public function a_donut_refuses_a_figure_whose_parts_do_not_add_up(): void
    {
        foreach (['margin_percent', 'customer_count', 'inventory_value', 'average_order_value'] as $metric) {
            if (! MetricRegistry::has($metric)) {
                continue;
            }

            if (Aggregation::totalsBySum(MetricRegistry::get($metric)->aggregation)) {
                self::fail("'{$metric}' is summed after all; this case is testing the wrong metric.");
            }

            try {
                DashboardLayout::validate([[
                    'kind' => WidgetKind::DONUT_CHART,
                    'metrics' => [$metric],
                    'dimensions' => ['customer'],
                ]]);

                self::fail("A donut of '{$metric}' was accepted; its slices do not add up to its own total.");
            } catch (InvalidWidget $refused) {
                self::assertSame('widgets.0.metrics', $refused->field);
                // Named in both languages, because the owner reads one of them.
                self::assertStringContainsString(MetricRegistry::get($metric)->label, $refused->getMessage());
                self::assertStringContainsString(MetricRegistry::get($metric)->labelAr, $refused->getMessage());
            }
        }
    }

    #[Test]
    public function a_donut_still_takes_a_figure_that_is_summed(): void
    {
        $clean = DashboardLayout::validate([[
            'kind' => WidgetKind::DONUT_CHART,
            'metrics' => ['revenue'],
            'dimensions' => ['customer'],
        ]]);

        self::assertSame(['revenue'], $clean[0]['metrics']);
    }

    #[Test]
    public function the_donut_guard_and_the_picker_agree_about_the_whole_registry(): void
    {
        $additive = [];
        $accepted = [];

        foreach (MetricRegistry::all() as $id => $definition) {
            if (Aggregation::totalsBySum($definition->aggregation)) {
                $additive[] = $id;
            }

            try {
                DashboardLayout::validate([[
                    'kind' => WidgetKind::DONUT_CHART,
                    'metrics' => [$id],
                    'dimensions' => ['customer'],
                ]]);

                $accepted[] = $id;
            } catch (InvalidWidget) {
                // Refused: either not additive, or a balance, which a donut of a snapshot is
                // entitled to be — a donut carries no grain, so only the additive rule applies.
            }
        }

        self::assertNotSame([], $additive);
        self::assertSame($additive, $accepted);
    }

    /** Kept so an unused import cannot hide a registry that stopped naming its source. */
    #[Test]
    public function the_registry_still_marks_a_snapshot_as_one(): void
    {
        self::assertTrue(FactSource::isSnapshot(MetricRegistry::get('inventory_value')->source));
    }
}
