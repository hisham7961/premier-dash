<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsTheLegalCode;

/**
 * A close is this platform's own record of who did the work and who put their name to it. No step of
 * one, from its opening to the approval taken back, can reach an Odoo account: nothing here locks a
 * period there, posts an entry or changes one.
 *
 * The decisions are taken through the one gate everything else is approved through, so the gate is
 * read with it.
 */
final class ClosingNeverReachesOdooTest extends TestCase
{
    use ReadsTheLegalCode;

    /** Where it lies: two folders of its own, and by its name among everybody else's. */
    private const IS_PART_OF_IT = '#^(?:Domain/(?:Approvals|Legal/Closing)/.+'
        .'|(?:Models|Providers/Legal|Http/Controllers/Api/V1/Legal|Jobs|Console/Commands)/\w*(?:Closing|ApprovedClose)\w*'
        .'|Providers/Legal/BooksSnapshot|Http/Support/CompanyGrantView|Http/Controllers/Api/V1/Admin/CompanyAuthorityController)\.php$#';

    #[Test]
    public function nothing_a_close_is_made_of_names_what_speaks_to_odoo(): void
    {
        $app = dirname(__DIR__, 2).'/app/';
        $read = 0;
        $found = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), strlen($app));

            if (preg_match(self::IS_PART_OF_IT, $path) !== 1) {
                continue;
            }

            $read++;

            foreach (self::waysOut(self::withoutItsComments((string) file_get_contents($file->getPathname()))) as $way) {
                $found[] = $path.' '.$way;
            }
        }

        self::assertGreaterThan(50, $read, 'the closing workflow was not found, so this is reading nothing');
        self::assertSame([], $found, "A close is recorded here and nowhere else:\n".implode("\n", $found));
    }
}
