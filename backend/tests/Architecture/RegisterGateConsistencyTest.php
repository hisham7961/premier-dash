<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A total is never harder to obtain than the rows it is a total of.
 *
 * `collections_over_time` asked for `finance.view_receivables` while the `payments` report read
 * the same register at one row per payment — partner names, directions, dates and all — on
 * `finance.view`, and so did all three of the metrics that report aggregates. The stricter gate
 * on the aggregate therefore protected nothing: a reader refused the monthly total could pull
 * the rows and add them up. The same inversion sat on one customer's payment history in
 * `CustomerDirectory`, which asked for receivables while the global register did not.
 *
 * A permission that withholds a figure a reader can reconstruct is worse than no permission at
 * all: it reads as a control in the admin screens and in the audit documents, and is not one.
 *
 * The rule this holds is the general one, not the one instance: for every register the reports
 * centre exposes both as records and as analysis, a reader who may list the records may also
 * ask for the summary. It says nothing about whether a given register should be readable — only
 * that the two doors into it agree.
 *
 * "Agree" is implication, not equality. §27 added keys that narrow a parent — `finance.view_tax`
 * is only held by someone who also holds `finance.view`, which `User::hasPermission()` enforces
 * and `Permissions::refinements()` declares — so a records report behind the narrower key is
 * still reachable only by readers who can reach the summary behind the parent. That direction is
 * sound and the equality assertion this test used to make rejected it. The opposite direction,
 * the summary behind the narrower key and the rows behind the parent, is the inversion above and
 * still fails: `finance.view` does not refine `finance.view_receivables`, so the
 * `collections_over_time` case is caught exactly as before.
 *
 * The third method is the other half of the same rule, and the reason the metric gates moved with
 * the report gates rather than after them. A report is composed of metrics, and the metrics
 * endpoint and the dashboard panels serve those metrics directly. `tax_summary` is nothing but
 * six totals; while it sat behind `finance.view_tax` and all six totals sat behind `finance.view`,
 * the narrower key withheld a page and not one figure on it. A gate that is strictly harder to
 * satisfy than the gates on everything inside it is decoration.
 */
final class RegisterGateConsistencyTest extends TestCase
{
    #[Test]
    public function an_aggregate_is_never_gated_more_strictly_than_its_own_rows(): void
    {
        $catalogue = app(ReportCatalogue::class)->all();
        $checked = 0;

        foreach ($catalogue as $records) {
            if ($records->kind !== ReportDefinition::KIND_RECORDS) {
                continue;
            }

            foreach ($catalogue as $analysis) {
                if ($analysis->kind === ReportDefinition::KIND_RECORDS) {
                    continue;
                }

                if (self::sourceOf($analysis) !== self::sourceOf($records)) {
                    continue;
                }

                $checked++;

                self::assertTrue(
                    self::implies($records->permission, $analysis->permission),
                    "'{$analysis->id}' summarises the same register as '{$records->id}' but is gated on ".
                    "'{$analysis->permission}' where the records report asks only for '{$records->permission}', ".
                    'which does not imply it. A reader refused the summary can list the rows and add them up, '.
                    'so the stricter gate protects nothing. Decide one gate for this register and apply it to '.
                    'the report, the records report and every metric over the same source — or declare one key '.
                    'a refinement of the other in Permissions::refinements() if that is what it is.',
                );
            }
        }

        self::assertGreaterThan(0, $checked, 'No register is exposed both ways, so this test proved nothing.');
    }

    #[Test]
    public function every_metric_over_the_payment_register_shares_its_gate(): void
    {
        $reports = array_values(array_filter(
            app(ReportCatalogue::class)->all(),
            static fn (ReportDefinition $r): bool => self::sourceOf($r) === FactSource::PAYMENTS,
        ));

        self::assertNotEmpty($reports);

        $gates = [];

        foreach ($reports as $report) {
            $gates[$report->permission][] = $report->id;

            foreach ($report->metrics ?? [] as $metricId) {
                $gates[MetricRegistry::get($metricId)->permission][] = $metricId;
            }
        }

        self::assertCount(
            1,
            $gates,
            'The payment register is reached through more than one permission: '.
            json_encode(array_map(static fn (array $ids): array => array_values(array_unique($ids)), $gates)),
        );
        self::assertArrayHasKey(
            Permissions::FINANCE_VIEW,
            $gates,
            'The permission catalogue describes finance.view to the owner as "Invoiced sales, collections '.
            'and financial summaries", so that is the gate collections were promised behind.',
        );
    }

    #[Test]
    public function no_report_is_gated_more_strictly_than_the_metrics_it_is_made_of(): void
    {
        $checked = 0;

        foreach (app(ReportCatalogue::class)->all() as $report) {
            foreach ($report->metrics ?? [] as $metricId) {
                $metric = MetricRegistry::get($metricId)->permission;

                if ($metric === $report->permission) {
                    continue;
                }

                $checked++;

                // Only the refinement direction is a defect. A report on `sales.view` that carries
                // `gross_profit` on `finance.view_profit` is the intended design: the page opens and
                // the margin columns are withheld on their own key, which is neither stricter nor
                // looser than the page's — the two keys are unrelated and either can be held alone.
                // What is forbidden is the report's own key implying the metric's: then every figure
                // on the page is already reachable without the report's key, from the metrics
                // endpoint or a dashboard panel, and the report's key withholds only the layout.
                self::assertFalse(
                    self::implies($report->permission, $metric),
                    "'{$report->id}' is gated on '{$report->permission}', which is only held by a reader who ".
                    "also holds '{$metric}', the gate on its own metric '{$metricId}'. Every figure the report ".
                    'shows is therefore reachable without the key on the report, through the metrics endpoint '.
                    'or a dashboard panel, so that key withholds the page and not one number on it. Move the '.
                    'metric to the gate the report asks for, or put the report back on the metric\'s.',
                );
            }
        }

        self::assertGreaterThan(0, $checked, 'No report carries a metric gated differently, so this proved nothing.');
    }

    /** Whether holding `$held` guarantees holding `$needed`, through §27's refinement declarations. */
    private static function implies(string $held, string $needed): bool
    {
        return $held === $needed || Permissions::refines($held) === $needed;
    }

    private static function sourceOf(ReportDefinition $report): ?string
    {
        // `FactSource` holds string constants, so an analysis report's declared source and a
        // records report's string are already the same value. Normalised through one helper so a
        // future enum does not quietly make every comparison false and the test vacuous.
        return is_string($report->source) ? $report->source : null;
    }
}
