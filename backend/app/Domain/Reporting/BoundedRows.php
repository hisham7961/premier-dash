<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Support\RefusedInBoth;
use App\Models\ReportExport;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * Everything that happens *between* two rows of a report.
 *
 * The report itself is a generator: the query streams, the writer consumes, and no part of a
 * 100,000-row file is ever in memory at once. That is the right shape, and it is also a shape
 * in which nothing can be observed or stopped — which is why a long export used to be a row
 * that said `running` with no way to know whether it was progressing, and no way to end it.
 *
 * This wraps the stream and, every `CHUNK` rows, does the three things that need a boundary:
 *
 *   - publishes how far it has got, so the screen can show a number rather than a spinner;
 *   - asks whether the reader has cancelled, and stops if so;
 *   - checks the clock, and stops if the work has outlived its budget.
 *
 * Checking every row would turn a stream of cheap rows into a stream of database round trips;
 * checking per chunk costs one small UPDATE and one small SELECT per chunk, which against the
 * measured 2,800 ms of a 135,000-row export is noise. The row ceiling is enforced here too,
 * at the moment it is crossed, so a report that is going to be refused for its size stops
 * writing then rather than finishing the file first and throwing it away.
 */
final class BoundedRows
{
    /** Rows between two checks. Small enough to feel responsive, large enough to be free. */
    private const CHUNK = 500;

    /**
     * A package hands over tables. What is counted there is the rows inside them, because it is those
     * that take the time and the space.
     *
     * @param  Generator<int, array<int, mixed>|BundledTable>  $rows
     * @return Generator<int, array<int, mixed>|BundledTable>
     */
    public static function wrap(Generator $rows, ReportExport $export, int $maxRows, int $budgetSeconds): Generator
    {
        $started = CarbonImmutable::now();
        $written = 0;

        $count = static function (bool $ofAPackage) use ($export, $maxRows, $budgetSeconds, $started, &$written): void {
            $written++;

            if ($written % self::CHUNK === 0) {
                self::publish($export, $written);

                if (self::cancelled($export)) {
                    throw new ReportCancelled("Cancelled after {$written} rows.");
                }

                $elapsed = CarbonImmutable::now()->diffInSeconds($started, absolute: true);

                if ($budgetSeconds > 0 && $elapsed >= $budgetSeconds) {
                    // A real limit, reported as one. The alternative — letting the worker run
                    // until its own timeout kills it — ends with a row stuck at `running` and
                    // a reader with nothing to read.
                    throw $ofAPackage ? new RefusedInBoth(
                        "The package was still being written after {$elapsed}s, above the {$budgetSeconds}s limit, with {$written} rows written. Whoever runs the platform can raise the limit.",
                        "استغرق إعداد الحزمة وقتاً أطول من المسموح، وهو {$budgetSeconds} ثانية. ويمكن لمن يدير المنصة رفع الحد.",
                    ) : new RefusedInBoth(
                        "The report was still running after {$elapsed}s, above the {$budgetSeconds}s limit, with {$written} rows written. Narrow the date range.",
                        "استغرق إعداد التقرير وقتاً أطول من المسموح، وهو {$budgetSeconds} ثانية. اختر فترة أقصر.",
                    );
                }
            }

            if ($written > $maxRows) {
                // The same sentence the runner used to produce after writing the whole file
                // and throwing it away, now produced at the row that crosses the line.
                throw $ofAPackage ? new RefusedInBoth(
                    "The package has more than {$maxRows} rows, which is the most one may hold. Whoever runs the platform can raise the limit.",
                    "يزيد عدد صفوف الحزمة على الحد المسموح للحزمة الواحدة، وهو {$maxRows}. ويمكن لمن يدير المنصة رفع الحد.",
                ) : new RefusedInBoth(
                    "The report has more than {$maxRows} rows, above the {$maxRows} row limit. Narrow the date range.",
                    "يزيد عدد صفوف التقرير على الحد المسموح، وهو {$maxRows}. اختر فترة أقصر.",
                );
            }
        };

        // Taken from where it stands, and not from its beginning: its first row has been read already, for
        // what the head of the file has to say. A stream with nothing in it has ended by then, and could
        // not be begun again.
        for (; $rows->valid(); $rows->next()) {
            $row = $rows->current();

            if ($row instanceof BundledTable) {
                yield $row->counting(static fn () => $count(true));

                continue;
            }

            $count(false);

            yield $row;
        }

        self::publish($export, $written);
    }

    /**
     * How far it has got.
     *
     * A bare UPDATE, not a model save: the worker must not overwrite a cancellation that the
     * web request wrote to the same row a moment ago, and a loaded model would do exactly
     * that. Nothing else about the row is this job's to change while it runs.
     */
    private static function publish(ReportExport $export, int $written): void
    {
        DB::table('report_exports')->where('id', $export->id)->update(['progress_rows' => $written]);
    }

    /** Whether the reader has asked for this to stop, read fresh rather than from the model. */
    private static function cancelled(ReportExport $export): bool
    {
        return DB::table('report_exports')
            ->where('id', $export->id)
            ->whereNotNull('cancel_requested_at')
            ->exists();
    }
}
