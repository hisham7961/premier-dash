<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Navigation\DrilldownRegistry;
use App\Domain\Navigation\DrilldownTarget;
use App\Domain\Reporting\Definition\ReportCatalogue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §20's shared drilldown registry, and the drift it was built to stop.
 *
 * Both `MetricDefinition` and `ReportDefinition` have carried a `drilldown` string since V2, both
 * serialise it into the API, and until this test nothing checked either one. They had drifted into
 * two vocabularies for one idea — metrics said `purchase-orders` and `invoices`, reports said
 * `purchase_order` and `invoice` — and nothing failed, because the front end never used either to
 * navigate. The first client to try would have found a third of its links dead.
 *
 * So these assertions are the registry's value, not a formality around it. A drilldown is a promise
 * made to a reader on a screen, and the three things that can break the promise are all checkable
 * here: the target can be misspelled, its route can be renamed or removed, and its permission can
 * drift from the one the router actually enforces. The last is the worst of the three, because it
 * fails at the moment the reader clicks rather than at the moment anyone tests.
 */
final class DrilldownRegistryTest extends TestCase
{
    #[Test]
    public function every_metric_that_offers_a_drilldown_names_a_registered_target(): void
    {
        $offered = 0;

        foreach (MetricRegistry::all() as $id => $metric) {
            if ($metric->drilldown === null) {
                continue;
            }

            $offered++;

            self::assertTrue(
                DrilldownRegistry::valid($metric->drilldown),
                "metric `{$id}` opens into `{$metric->drilldown}`, which is not a registered target",
            );
        }

        self::assertGreaterThan(50, $offered, 'if almost nothing offers a drilldown, this test has stopped testing anything');
    }

    #[Test]
    public function every_report_that_offers_a_drilldown_names_the_same_target_a_metric_would(): void
    {
        $offered = 0;

        foreach (ReportCatalogue::all() as $key => $report) {
            if ($report->drilldown === null) {
                continue;
            }

            $offered++;

            self::assertTrue(
                DrilldownRegistry::valid($report->drilldown),
                "report `{$key}` opens into `{$report->drilldown}`, which is not a registered target",
            );
        }

        self::assertGreaterThan(5, $offered);
    }

    /**
     * The two registries drifted into singular and plural spellings of the same targets. Asserting
     * that both resolve is not enough on its own — two registries could each be internally
     * consistent and still disagree — so this asserts the overlap is real: a target named by a
     * report is a target a metric could name, and the words are the same words.
     */
    #[Test]
    public function the_two_registries_draw_from_one_vocabulary(): void
    {
        $fromMetrics = [];
        $fromReports = [];

        foreach (MetricRegistry::all() as $metric) {
            if ($metric->drilldown !== null) {
                $fromMetrics[$metric->drilldown] = true;
            }
        }

        foreach (ReportCatalogue::all() as $report) {
            if ($report->drilldown !== null) {
                $fromReports[$report->drilldown] = true;
            }
        }

        $onlyReports = array_diff_key($fromReports, $fromMetrics);

        self::assertSame(
            [],
            array_keys($onlyReports),
            'reports open into targets no metric names, which is how the two spellings diverged before',
        );
    }

    #[Test]
    public function every_target_opens_a_route_that_exists(): void
    {
        foreach (DrilldownRegistry::all() as $id => $target) {
            self::assertTrue(Route::has($target->route), "target `{$id}` lists the route `{$target->route}`, which does not exist");

            if ($target->detailRoute !== null) {
                self::assertTrue(
                    Route::has($target->detailRoute),
                    "target `{$id}` lists the detail route `{$target->detailRoute}`, which does not exist",
                );
            }
        }
    }

    /**
     * The check the registry exists for.
     *
     * A target that names a permission its route does not enforce is a link that 403s on click.
     * The permission is read off the route's own middleware, so the registry cannot promise a
     * reader a destination the router will refuse them, and cannot quietly fall behind when a
     * route's middleware is tightened.
     */
    #[Test]
    public function every_target_names_the_permission_its_route_actually_enforces(): void
    {
        foreach (DrilldownRegistry::all() as $id => $target) {
            self::assertSame(
                $target->permission,
                $this->permissionOf($target->route),
                "target `{$id}` claims `{$target->permission}` and its route enforces something else",
            );

            if ($target->detailRoute !== null) {
                self::assertSame(
                    $target->permission,
                    $this->permissionOf($target->detailRoute),
                    "target `{$id}` opens a list and a record behind two different permissions",
                );
            }
        }
    }

    #[Test]
    public function every_target_names_a_permission_the_catalogue_declares(): void
    {
        $catalogue = Permissions::catalogue();

        foreach (DrilldownRegistry::all() as $id => $target) {
            self::assertArrayHasKey($target->permission, $catalogue, "target `{$id}`");
        }
    }

    /**
     * A filter map is a promise that a figure's own grouping carries into the list it opens. The
     * promise is only meaningful if the thing being carried is a dimension a figure can be grouped
     * by in the first place.
     */
    #[Test]
    public function every_filter_carries_a_dimension_that_exists(): void
    {
        $dimensions = DimensionRegistry::all();

        foreach (DrilldownRegistry::all() as $id => $target) {
            foreach ($target->filters as $dimension => $parameter) {
                self::assertArrayHasKey($dimension, $dimensions, "target `{$id}` carries `{$dimension}`, which is not a dimension");
                self::assertNotSame('', $parameter, "target `{$id}` maps `{$dimension}` to nothing");
            }
        }
    }

    /** Every target is reachable by at least one figure, or it is a page nothing opens. */
    #[Test]
    public function no_target_is_registered_that_nothing_opens(): void
    {
        $named = [];

        foreach (MetricRegistry::all() as $metric) {
            if ($metric->drilldown !== null) {
                $named[$metric->drilldown] = true;
            }
        }

        foreach (ReportCatalogue::all() as $report) {
            if ($report->drilldown !== null) {
                $named[$report->drilldown] = true;
            }
        }

        foreach (DrilldownRegistry::all() as $id => $target) {
            self::assertArrayHasKey($id, $named, "target `{$id}` is registered and no figure opens it");
            self::assertInstanceOf(DrilldownTarget::class, $target);
        }
    }

    /** The permission in a route's `permission:x` middleware, or a failure naming the route. */
    private function permissionOf(string $name): string
    {
        $route = Route::getRoutes()->getByName($name);

        self::assertNotNull($route, "route `{$name}` does not exist");

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')) {
                return mb_substr($middleware, mb_strlen('permission:'));
            }
        }

        self::fail("route `{$name}` enforces no permission at all, so no drilldown should name one for it");
    }
}
