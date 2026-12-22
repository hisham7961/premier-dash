<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\RecordPage;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An address the server gives a legal record is a page the web has.
 *
 * A notice, a search hit and an entry of the calendar all lead there. One that named a page nobody
 * drew would be found out by the person who followed it.
 */
final class RecordPagesTest extends TestCase
{
    #[Test]
    public function every_address_in_the_book_is_a_page_of_the_web(): void
    {
        $pages = self::pages();
        self::assertGreaterThan(40, count($pages), 'the routes of the web could not be read');

        foreach (RecordPage::PAGES as $class => $address) {
            self::assertTrue(is_subclass_of($class, Model::class), $class);
            $record = new $class;
            $record->setAttribute($record->getKeyName(), 41);
            $path = RecordPage::about($record);

            self::assertSame($address.'41', $path);
            self::assertNotEmpty(
                array_filter($pages, static fn (string $page): bool => preg_match($page, $path) === 1),
                "{$path} leads nowhere: resources/js/router.js has no such page",
            );
        }
    }

    #[Test]
    public function nobody_writes_the_address_of_a_record_by_hand(): void
    {
        $written = [];

        foreach (self::phpFiles() as $file => $code) {
            foreach (RecordPage::PAGES as $address) {
                if (str_contains($code, "'{$address}'.") || str_contains($code, "\"{$address}{")) {
                    $written[$file] = $address;
                }
            }
        }

        self::assertSame([], $written, 'use RecordPage::about()');
    }

    /** @return list<string> the web's paths, each as a pattern */
    private static function pages(): array
    {
        preg_match_all("~path: '(/legal/[^']+)'~", (string) file_get_contents(resource_path('js/router.js')), $found);

        return array_map(static function (string $path): string {
            // `/legal/entities/:entity(\\\\d+)/:part?`, as the file writes it.
            $path = str_replace('\\\\', '\\', $path);
            $path = preg_replace('~/:\\w+\\?~', '(?:/[^/]+)?', $path);

            return '~^'.preg_replace(['~:\\w+\\(([^)]*)\\)~', '~:\\w+~'], ['(?:$1)', '[^/]+'], (string) $path).'$~';
        }, $found[1]);
    }

    /** @return iterable<string, string> */
    private static function phpFiles(): iterable
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                yield substr($file->getPathname(), strlen(app_path()) + 1) => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
