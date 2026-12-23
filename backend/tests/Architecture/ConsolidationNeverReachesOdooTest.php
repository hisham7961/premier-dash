<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsTheLegalCode;

/**
 * A consolidation adds what the mirror already holds. Neither working one out nor deciding about one
 * can reach an Odoo account, so nothing a group enters or takes out ever becomes a record there.
 */
final class ConsolidationNeverReachesOdooTest extends TestCase
{
    use ReadsTheLegalCode;

    private const PLACES = [
        'Domain/Consolidation', 'Domain/Reporting/Statements', 'Providers/Consolidation', 'Http/Controllers/Api/V1/Consolidation', 'Http/Support/Consolidation',
    ];

    private const FILES = ['Jobs/RunConsolidation.php', 'Providers/ConsolidationServiceProvider.php'];

    #[Test]
    public function nothing_that_adds_a_group_up_names_what_speaks_to_odoo(): void
    {
        $app = dirname(__DIR__, 2).'/app/';
        $files = array_map(static fn (string $file): string => $app.$file, self::FILES);

        foreach (self::PLACES as $place) {
            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app.$place, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $files[] = $file->getPathname();
            }
        }

        self::assertGreaterThan(60, count($files), 'the module was not found, so this is reading nothing');

        $found = [];

        foreach ($files as $path) {
            foreach (self::waysOut(self::withoutItsComments((string) file_get_contents($path))) as $way) {
                $found[] = substr($path, strlen($app)).' '.$way;
            }
        }

        self::assertSame([], $found, "A consolidation reads the mirror and nothing else:\n".implode("\n", $found));
    }
}
