<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\MetricRegistry;
use App\Models\InvoiceItem;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A metric's companions are read as part of the figure, so they carry the figure's own exclusions.
 *
 * `UnitBasis` does not decorate a quantity — in its third case
 * it *replaces* it. Several units of one category, every line placed, and the number published is
 * `uom_converted`: an aggregate computed beside the metric's own `SUM`, from the same rows, and
 * substituted for it. The fifth case keeps the sum but narrates it with `uom_rows` and
 * `uom_unknown_rows`, which is a second statement about how many lines were counted.
 *
 * So a row excluded from the `SUM` and not from the companions is excluded from the figure on the
 * companies that bill in one unit and counted on the companies that bill in several. That is the
 * worst shape a defect can have: correct on the fixture, wrong on the owner's data, and invisible
 * to every assertion about the sum, because the sum is right and then discarded.
 *
 * It happened. `invoiced_qty` and `returned_qty` were given
 * {@see InvoiceItem::physicalQuantityPredicate()} in their aggregates and not in their companions,
 * and the two tests over the raw sum stayed green. This is the guard that would have caught it,
 * and it is written structurally rather than as a third fixture because the next quantity measure
 * will be added by somebody who has not read this paragraph.
 */
final class PhysicalQuantityFilterTest extends TestCase
{
    /**
     * The column the predicate reads, matched as a word rather than as the whole predicate.
     *
     * Matching the predicate's exact text would pass the moment somebody writes it with different
     * spacing, and the thing being guarded is whether the exclusion is there at all.
     */
    private const COLUMN = 'is_downpayment';

    #[Test]
    public function the_predicate_this_guards_still_names_the_column_it_is_matched_by(): void
    {
        self::assertStringContainsString(
            self::COLUMN,
            InvoiceItem::physicalQuantityPredicate(),
            'This test recognises the exclusion by the column it reads. If the predicate stopped '
            .'naming it, every assertion below would pass by finding nothing.',
        );
    }

    /**
     * Every quantity figure in the application, and which table each one reads.
     *
     * `UnitBasis::columns()` is where a quantity becomes a figure — it is the only place that
     * decides what a sum of mixed units may be reported as — so its call sites are the complete
     * list of quantity figures, and listing them here is how a fifth one cannot appear without
     * somebody reading this file. The value is the same as `DataQualityCoverageTest`'s
     * `UNEXERCISED`: not that the list is right, but that changing it is a decision.
     *
     * Keyed by the file, valued by the table its quantity comes from.
     *
     * @var array<string, string>
     */
    private const QUANTITY_FIGURES = [
        'app/Domain/Analytics/Kpi/CustomerProducts.php' => 'invoice_items',
        'app/Domain/Analytics/Kpi/InventoryMetrics.php' => 'inventory_balances',
        'app/Domain/Analytics/Kpi/ProductMetrics.php' => 'sales_order_items',
        // The BI engine's own helper, which every metric's companions go through. Which table it
        // reads depends on the metric, so the test above checks those by their data instead.
        'app/Domain/Intelligence/MetricRegistry.php' => 'any',
    ];

    #[Test]
    public function the_quantity_figures_are_the_ones_this_file_knows_about(): void
    {
        $found = [];

        foreach ($this->phpFiles() as $relative => $source) {
            // Comments stripped here too, and for the same reason the assertion below strips them:
            // this guard is about code. `CommercialBasis`' docblock names `UnitBasis::columns()`
            // while explaining why it takes the same row predicate, and the first form of this scan
            // counted that prose as a quantity figure — trap 34, from the other side.
            if (str_contains($this->withoutComments($source), 'UnitBasis::columns(')) {
                $found[] = $relative;
            }
        }

        sort($found);

        self::assertSame(
            array_keys(self::QUANTITY_FIGURES),
            $found,
            "The set of quantity figures has moved.\n"
            ."Every one of them reads a table, and a figure over `invoice_items` has to leave down\n"
            ."payments out of the companions as well as out of the sum — which is a thing somebody\n"
            .'has to decide, not a thing to be found out from the owner.',
        );
    }

    /**
     * A quantity figure over invoice lines passes the exclusion as its row filter.
     *
     * `UnitBasis::columns($quantity, $rows)` takes the caller's own row predicate precisely so
     * that a figure reading a subset of the table measures its units over that same subset. A
     * figure over `invoice_items` that leaves it out counts a deposit as a unit shipped in its
     * converted total, which is the published figure wherever a company bills in more than one
     * unit. `CustomerProducts` did exactly that until this work.
     *
     * A figure over order lines makes the same exclusion since Odoo is asked about those lines too.
     * The cost of a sale is not posted on an order, so only the unit reading is demanded there.
     */
    #[Test]
    public function a_quantity_figure_over_invoice_lines_passes_the_exclusion_to_its_companions(): void
    {
        $checked = [];
        $readings = [
            'invoice_items' => ['UnitBasis', 'CommercialBasis'],
            'sales_order_items' => ['UnitBasis'],
        ];

        foreach (self::QUANTITY_FIGURES as $relative => $table) {
            if (! isset($readings[$table])) {
                continue;
            }

            // Comments stripped, which is not fussiness. The first form of this test passed a
            // `CustomerProducts` whose call had been replaced by the predicate's text written out
            // by hand — because a docblock in the same file still said the word. A guard a comment
            // can satisfy is a guard that stops working the moment somebody documents the thing
            // they just stopped doing.
            $source = $this->withoutComments((string) file_get_contents(base_path($relative)));

            self::assertStringContainsString(
                'physicalQuantityPredicate(',
                $source,
                $relative." takes its quantity from `{$table}` and never names the one predicate "
                .'that tells a deposit from a carton.',
            );

            /*
             * Both companion readings, not just the unit one.
             *
             * `CommercialBasis::columns()` has the same contract and was added without it:
             * `CustomerProducts` counted a deposit's rows as unclassified while its own sum left
             * them out, so a deposit product's known nought came back as a refusal naming lines
             * no figure stood on. One guard, both classes, because the next companion reading
             * will be written by copying one of these two call sites.
             */
            foreach ($readings[$table] as $class) {
                $calls = $this->companionCalls($source, $class);

                self::assertNotSame([], $calls,
                    $relative.' calls '.$class.'::columns() and this test could not read the '
                    .'arguments, so the assertion below would have passed over nothing. Its regex '
                    .'reads one line.');

                foreach ($calls as $call) {
                    self::assertStringContainsString(
                        ',',
                        $call,
                        $relative.' calls '.$class.'::columns() with no row filter, so its reading '
                        .'covers rows its own sum leaves out: '.$call,
                    );
                }
            }

            $checked[$table] = true;
        }

        self::assertSame(array_keys($readings), array_keys($checked), 'a table with quantities of goods was not checked at all');
    }

    #[Test]
    public function a_measure_that_excludes_a_row_from_its_sum_excludes_it_from_its_companions(): void
    {
        $guarded = [];

        foreach (MetricRegistry::all() as $id => $metric) {
            if ($metric->expression === '' || $metric->companions === []) {
                continue;
            }

            $inSum = str_contains($metric->expression, self::COLUMN);

            foreach ($metric->companions as $name => $expression) {
                // Only a companion that filters rows at all can carry a row predicate. One that
                // aggregates every row — none today, but the shape is allowed — is not a second
                // reading of the same subset and has nothing to agree with.
                if (! str_contains($expression, 'FILTER (WHERE')) {
                    continue;
                }

                self::assertSame(
                    $inSum,
                    str_contains($expression, self::COLUMN),
                    $inSum
                        ? "{$id} leaves down payments out of its own aggregate and its companion "
                            ."`{$name}` counts them. In UnitBasis' third case that companion "
                            .'becomes the published figure, so the exclusion is undone on exactly '
                            .'the companies that bill in more than one unit.'
                        : "{$id} counts down payments in its own aggregate and its companion "
                            ."`{$name}` leaves them out. The two disagree, and which one an owner "
                            .'is shown depends on how many units the company bills in.',
                );
            }

            if ($inSum) {
                $guarded[] = $id;
            }
        }

        // Without this the assertions above are satisfied by a registry that excludes nothing.
        self::assertSame(
            ['qty_ordered', 'qty_delivered', 'qty_invoiced', 'qty_undelivered', 'line_count', 'invoiced_qty', 'returned_qty'],
            $guarded,
            'These are the measures that count goods off order lines and invoice lines. A new one '
            .'belongs in this list, and one leaving it means a quantity measure stopped making the '
            .'exclusion — which is the defect this file is named for.',
        );
    }

    /**
     * Every PHP file under `app/`, keyed by its path from the project root.
     *
     * @return array<string, string>
     */
    private function phpFiles(): array
    {
        $files = [];
        /** @var iterable<\SplFileInfo> $walker */
        $walker = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));

        foreach ($walker as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $path = (string) $file->getPathname();
            $files[ltrim(str_replace(base_path(), '', $path), '/')] = (string) file_get_contents($path);
        }

        return $files;
    }

    /**
     * The file's code with every comment taken out, so a docblock cannot satisfy an assertion.
     *
     * Tokenised rather than regexed: `//` inside a string literal and `*` inside a regex pattern
     * both defeat the textual forms of this, and a guard that can be defeated by a string literal
     * is one somebody will defeat by accident.
     */
    private function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }

    /**
     * The text inside each `<class>::columns(...)` call, one per occurrence.
     *
     * The arguments are on one line at every call site today and the regex says so rather than
     * pretending to parse PHP: a call written across several lines returns no match here, which
     * would show as a figure checked without its filter being looked at. That is why the test
     * above also asserts which files call it at all.
     *
     * @return list<string>
     */
    private function companionCalls(string $source, string $class): array
    {
        // To the bracket that closes the call, whatever follows it: a loop, another call or a list.
        preg_match_all('/'.preg_quote($class, '/').'::columns\(((?:[^()\n]|(\((?:[^()\n]|(?2))*\)))*)\)/', $source, $matches);

        return $matches[1];
    }
}
