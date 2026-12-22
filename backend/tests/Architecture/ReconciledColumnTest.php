<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Reconciliation\FinancialMeasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A measure reconciles the column the metric it names is made of.
 *
 * §31's financial half exists to tell the owner whether the figures they read agree with Odoo.
 * Each measure declares, in its `metrics` array, which of those figures a disagreement would move —
 * and that declaration is the only thing tying the Reconciliation Centre's "agrees" to anything on
 * a screen. If the measure sums one column and the metric aggregates another, the assurance is
 * about a quantity nobody is shown.
 *
 * The case that made this test necessary: `invoiced_revenue` and `taxes` reconciled Odoo's
 * *unsigned* `amount_untaxed` and `amount_tax` over a population that contains credit notes, while
 * every metric they declared — `invoiced_total`, `invoice_tax` — aggregates the *signed* column.
 * One posted invoice of 1,000 and one credit note of 400 reconciled 1,400 against 1,400 and read as
 * agreement, beside a finance screen showing 600. Worse, a mirror in which an invoice carried a
 * credit note's sign reconciled clean, because the magnitudes were untouched.
 *
 * The rule asserted here is the sign convention, not the column name: a metric may legitimately
 * read a different column of the same table (a count, a residual). What it may not do is read the
 * signed figure while the measure that vouches for it checks the magnitude.
 */
final class ReconciledColumnTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_measure_and_the_metrics_it_names_share_one_sign_convention(): void
    {
        $registry = MetricRegistry::all();
        $checked = 0;

        foreach (FinancialMeasure::all() as $key => $measure) {
            $measureIsSigned = self::isSigned($measure['local_column']);

            foreach ($measure['metrics'] as $metricId) {
                $metric = $registry[$metricId] ?? null;

                if ($metric === null || $metric->expression === '') {
                    continue;
                }

                $columns = self::columnsOf($metric->expression);

                // Only a metric read off the measure's own table can be compared with it. A
                // line-level metric (`invoiced_revenue` over `invoice_items`) aggregates a
                // different grain and is out of scope for this rule.
                if ($columns === [] || ! self::allOnTable($columns, $measure['local_table'])) {
                    continue;
                }

                $checked++;

                self::assertSame(
                    $measureIsSigned,
                    self::isSigned($metric->expression),
                    'the '.$key.' measure reconciles '.$measure['local_table'].'.'
                    .$measure['local_column'].' while the metric it declares, '.$metricId
                    .', aggregates '.$metric->expression.'. One of them reads Odoo\'s sign and the '
                    .'other reads a magnitude, so the reconciliation vouches for a figure nobody '
                    .'is shown.',
                );
            }
        }

        // A guard that compares nothing passes for the wrong reason.
        self::assertGreaterThanOrEqual(5, $checked,
            'no measure was matched to a metric on its own table; the rule is not being applied');
    }

    private static function isSigned(string $expression): bool
    {
        return str_contains($expression, '_signed') || (bool) preg_match('/\bf\.sign\b/', $expression);
    }

    /** @return list<string> */
    private static function columnsOf(string $expression): array
    {
        preg_match_all('/\bf\.([a-z_][a-z0-9_]*)\b/', $expression, $matches);

        return array_values(array_unique($matches[1]));
    }

    /** @param  list<string>  $columns */
    private static function allOnTable(array $columns, string $table): bool
    {
        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                return false;
            }
        }

        return true;
    }
}
