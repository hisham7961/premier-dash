<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * "When the data behind this was last pulled from Odoo" is answered in one place.
 *
 * The rule has two halves and both are easy to write and easy to get wrong: scope the question to
 * the account the figures came out of, and take the OLDEST successful step rather than the newest.
 * `Freshness` has implemented both from the beginning and states them in its own docblock. Seven
 * hand-maintained copies then grew in the controllers, the export meta and the scheduled-report
 * command — `SyncCheckpoint::query()->max('last_success_at')`, unscoped — and every one of them
 * got both halves wrong, so a delivered file claimed to be minutes old while its data was thirty
 * days old and named an account holding none of its rows.
 *
 * Nothing in such a line looks wrong when you read it, which is why this is a test and not a
 * convention: an eighth copy is caught here rather than in the next review.
 *
 * Two homes are allowed. `Freshness` computes the reading, and `ProvenanceLine` folds it over the
 * accounts in scope — a caller asks one of those two and never the checkpoints directly.
 */
final class ProvenanceSourceTest extends TestCase
{
    private const APP = __DIR__.'/../../app';

    /** The files entitled to read a checkpoint's success time straight off the table. */
    private const ALLOWED = [
        'app/Domain/Analytics/Support/Freshness.php',
        'app/Domain/Analytics/Support/ProvenanceLine.php',
    ];

    #[Test]
    public function no_file_outside_freshness_takes_the_newest_sync_off_the_checkpoints(): void
    {
        $offenders = [];

        foreach ($this->phpFiles() as $relative => $contents) {
            if (in_array($relative, self::ALLOWED, true)) {
                continue;
            }

            foreach (explode("\n", $contents) as $number => $line) {
                // The unscoped form: the query builder on the model itself, aggregated. A `max()`
                // over a collection already narrowed to one connection is a different thing and
                // is not matched.
                if (preg_match('/SyncCheckpoint::query\(\)[^;]*->max\(\s*[\'"]last_success_at/', $line) === 1) {
                    $offenders[] = $relative.':'.($number + 1);
                }
            }
        }

        self::assertSame(
            [],
            $offenders,
            'The provenance rule is scope the account and take the OLDEST step, and it is implemented in '
                ."Freshness. These read the newest step of every account instead — ask ProvenanceLine:\n  "
                .implode("\n  ", $offenders),
        );
    }

    /** @return iterable<string, string> relative path to contents */
    private function phpFiles(): iterable
    {
        $root = dirname((string) realpath(self::APP));

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::APP)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $path = (string) $file->getRealPath();

                yield str_replace($root.'/', '', $path) => (string) file_get_contents($path);
            }
        }
    }
}
