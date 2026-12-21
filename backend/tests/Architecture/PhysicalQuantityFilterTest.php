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
            ['invoiced_qty', 'returned_qty'],
            $guarded,
            'These are the measures that count physical units off invoice lines. A new one belongs '
            .'in this list, and one leaving it means a quantity measure stopped making the '
            .'exclusion — which is the defect this file is named for.',
        );
    }
}
