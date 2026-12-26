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
    /**
     * The records of the Legal Center are this platform's own. No metric counts them, because the
     * metric registry is about the mirror, so only the legal reports can name them.
     */
    private const NAMED_BY_REPORTS_ALONE = [
        'legal-obligations', 'legal-documents', 'legal-rule-versions', 'legal-cases', 'legal-filings',
    ];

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

        $onlyReports = array_keys(array_diff_key($fromReports, $fromMetrics));

        self::assertEqualsCanonicalizing(
            self::NAMED_BY_REPORTS_ALONE,
            $onlyReports,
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

    /**
     * The count in the architecture document is the count in the registry.
     *
     * `DRILLDOWN_ARCHITECTURE.md` said "Nine targets" and listed them by name, which was the
     * count when §2 was written. Three were added and one renamed since, so the sentence an
     * engineer reads to learn what drilldowns exist was three short and named a `transfers`
     * target that is spelled `deliveries`. Held the way `premier:metrics-doc --check` holds the
     * metrics document: the integer, against the registry, so the sentence cannot drift again.
     *
     * The ids are asserted as well as the number. A document that said twelve and listed the
     * wrong twelve would be no more use than one that said nine.
     */
    #[Test]
    public function the_architecture_document_names_every_registered_target(): void
    {
        $document = (string) file_get_contents(base_path('../docs/v3/DRILLDOWN_ARCHITECTURE.md'));
        $registered = array_keys(DrilldownRegistry::all());

        self::assertNotEmpty($registered, 'the registry is empty — this guard would be vacuous');

        $words = [
            1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five', 6 => 'Six',
            7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve',
            13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen',
        ];

        self::assertArrayHasKey(
            count($registered),
            $words,
            'the registry has grown past this guard\'s number words; extend the list',
        );

        self::assertMatchesRegularExpression(
            '/^('.$words[count($registered)].'|'.count($registered).') targets:/m',
            $document,
            'docs/v3/DRILLDOWN_ARCHITECTURE.md does not say there are '.count($registered)
            .' drilldown targets, which is how many DrilldownRegistry::all() returns.',
        );

        foreach ($registered as $id) {
            self::assertStringContainsString(
                $id,
                $document,
                'docs/v3/DRILLDOWN_ARCHITECTURE.md never names the registered target `'.$id.'`.',
            );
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
