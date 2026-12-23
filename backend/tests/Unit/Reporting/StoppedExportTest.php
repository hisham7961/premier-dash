<?php

declare(strict_types=1);

namespace Tests\Unit\Reporting;

use App\Domain\Reporting\StoppedExport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Why a file was not made, as its reader is told: what they can do about it, in both languages. */
final class StoppedExportTest extends TestCase
{
    /**
     * A file that was ended on purpose has a reason somebody can act on. "Run it again" is untrue of
     * one that is too large: it would stop at the same row.
     *
     * @return iterable<string, array{string}> every way the rows of a file are ended, as it is recorded
     */
    public static function endings(): iterable
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3).'/app/Domain/Reporting/BoundedRows.php');
        preg_match_all('/new (?:RefusedInBoth|ReportCancelled)\(\s*"([^"]+)"/', $source, $found);

        foreach ($found[1] as $sentence) {
            yield $sentence => [(string) preg_replace('/\{\$\w+\}/', '7', $sentence)];
        }
    }

    #[Test]
    #[DataProvider('endings')]
    public function a_file_that_was_ended_on_purpose_is_told_by_its_reason(string $recorded): void
    {
        $said = StoppedExport::why($recorded);

        self::assertNotSame(StoppedExport::why('SQLSTATE[08006] could not connect'), $said, $recorded);
        self::assertNotSame($recorded, $said['en']);
        self::assertMatchesRegularExpression('/^[^a-zA-Z]*\p{Arabic}/u', (string) $said['ar']);
    }

    #[Test]
    public function the_ways_a_file_is_ended_were_found(): void
    {
        self::assertCount(5, [...self::endings()]);
    }

    /** A connection string or a path in a fault is for whoever runs the platform, not for this list. */
    #[Test]
    public function a_fault_says_nothing_of_itself(): void
    {
        foreach (['SQLSTATE[08006] host=10.0.0.4 password=x', '/var/www/storage/exports/9.csv: permission denied'] as $fault) {
            $said = StoppedExport::why($fault);

            self::assertSame('The report stopped before it finished. Run it again.', $said['en']);
            self::assertStringNotContainsString('storage', $said['en'].$said['ar']);
        }

        self::assertSame(['en' => null, 'ar' => null], StoppedExport::why(null));
    }
}
