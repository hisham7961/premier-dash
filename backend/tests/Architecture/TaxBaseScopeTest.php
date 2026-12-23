<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\TaxBase;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A taxable base is the base of one side of the ledger, never of both at once, and of a tax once.
 *
 * Output tax is charged on customer documents and input tax on supplier documents, and every
 * return keeps the two in separate boxes, because adding them answers nothing: 1,400 of sales
 * base plus 500 of purchase base is 1,900 of no quantity, and the tax collected divided by
 * that 1,900 is not a rate anybody was ever charged. Six tax reports printed exactly that
 * figure, and `tax_summary`'s totals row added the two sides even though its own rows were
 * grouped by direction — with a committed test asserting the 1,900 and a comment calling it
 * correct.
 *
 * So `taxable_base` is now only for a report that has already fixed which side it is about,
 * and a report that can show both takes `taxable_base_collected` and `taxable_base_paid`.
 * This test is the part that lasts: the next tax report added will be held to the same rule
 * without anybody having to remember it.
 *
 * §11: *"Use actual Odoo-recorded tax information as the accounting source of truth."* The
 * figures were read from the posted lines correctly; what was wrong was adding two of them
 * together.
 */
final class TaxBaseScopeTest extends TestCase
{
    /** The metrics whose value only means something within one direction of the ledger. */
    private const DIRECTIONAL = ['taxable_base'];

    /** Whoever adds up a base as it is posted, on every part of a tax, and why that is right there. */
    private const AS_POSTED = [
        'Domain/Reporting/Statements/PeriodFigures.php' => 'What a period was signed on is held against the books as they were read then. Nobody is shown it.',
    ];

    /** How a report may fix its direction. */
    private function directionIsFixed(ReportDefinition $report): bool
    {
        return array_key_exists('tax_direction', $report->fixedFilters ?? []);
    }

    #[Test]
    public function no_report_shows_an_undirected_base_beside_both_sides_of_the_ledger(): void
    {
        $offenders = [];

        foreach (ReportCatalogue::all() as $report) {
            $undirected = array_intersect(self::DIRECTIONAL, $report->metrics ?? []);

            if ($undirected === [] || $this->directionIsFixed($report)) {
                continue;
            }

            $offenders[] = $report->id;
        }

        self::assertSame(
            [],
            $offenders,
            'These reports carry a base that is not scoped to one side of the ledger: '
            .implode(', ', $offenders)
            .'. Use taxable_base_collected and taxable_base_paid, or fix tax_direction.',
        );
    }

    #[Test]
    public function a_report_that_shows_tax_from_one_side_shows_the_base_of_that_side(): void
    {
        $missing = [];

        foreach (ReportCatalogue::all() as $report) {
            $metrics = $report->metrics ?? [];

            foreach (['tax_collected' => 'taxable_base_collected', 'tax_paid' => 'taxable_base_paid'] as $tax => $base) {
                // A base is not compulsory — "Tax over time" could legitimately plot the tax
                // alone — but if a report shows a base at all it must be the base of the tax
                // it is standing next to, not the other side's and not the mixture.
                if (! in_array($tax, $metrics, true)) {
                    continue;
                }

                $shows = array_intersect(['taxable_base', 'taxable_base_collected', 'taxable_base_paid'], $metrics);

                if ($shows !== [] && ! in_array($base, $metrics, true) && ! $this->directionIsFixed($report)) {
                    $missing[] = $report->id.' shows '.$tax.' and a base, but not '.$base;
                }
            }
        }

        self::assertSame([], $missing, implode('; ', $missing));
    }

    /** Odoo writes the whole base on every part of a tax, so adding it up is not a sum of the lines. */
    #[Test]
    public function a_base_is_added_up_by_the_one_class_that_counts_it_once(): void
    {
        $addedUp = [];

        foreach (File::allFiles(app_path()) as $file) {
            if (preg_match('/sum\((?:\w+\.)?base_amount_company/i', $file->getContents()) === 1) {
                $addedUp[] = $file->getRelativePathname();
            }
        }

        self::assertSame(array_keys(self::AS_POSTED), $addedUp, 'Ask TaxBase for what a tax was charged on.');

        foreach (['taxable_base', 'taxable_base_collected', 'taxable_base_paid'] as $metric) {
            self::assertStringContainsString(TaxBase::once(), (string) MetricRegistry::get($metric)?->expression, $metric);
        }
    }

    #[Test]
    public function the_two_directional_bases_filter_the_same_documents_as_their_own_tax(): void
    {
        $registry = MetricRegistry::all();

        foreach ([
            'taxable_base_collected' => 'tax_collected',
            'taxable_base_paid' => 'tax_paid',
        ] as $base => $tax) {
            self::assertArrayHasKey($base, $registry);

            // The pair has to select the same rows or the rate between them is a fiction. The
            // move types are compared literally: an expression that filtered a different set
            // would still sum and still look plausible on screen.
            $types = static fn (string $id): string => (string) preg_replace(
                '/^.*WHEN f\.move_type IN \(([^)]*)\).*$/s',
                '$1',
                (string) $registry[$id]->expression,
            );

            self::assertSame(
                $types($tax),
                $types($base),
                $base.' does not read the same documents as '.$tax,
            );
        }
    }
}
