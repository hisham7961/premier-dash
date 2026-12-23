<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * docs/v4/FILING_VALIDATION_MATRIX.md keeps apart what was tried on something invented and what was
 * held against an authority's own form or taxonomy.
 *
 * One column for both would let a check of the software be read as a check of the filing.
 */
final class FilingMatrixTest extends TestCase
{
    private const DOCUMENT = '../docs/v4/FILING_VALIDATION_MATRIX.md';

    #[Test]
    public function every_place_says_apart_what_was_invented_and_what_is_the_authoritys_own(): void
    {
        $rows = $this->rowsUnder('Jurisdiction', 'Invented form or taxonomy', "The authority's own");

        foreach ($rows as [$place, $invented, $own]) {
            self::assertNotSame('', $invented, $place.' says nothing about what was invented');
            self::assertMatchesRegularExpression('/\*\*(Not verified|Verified)\*\*/', $own, $place.' does not say whether it is verified');
            // Something invented is no reason to call a place verified, and neither is nothing at all.
            self::assertFalse(str_starts_with($own, 'None') && str_contains($own, '**Verified**'), $place.' is called verified by nothing of its authority\'s own');
        }
    }

    #[Test]
    public function every_format_says_apart_what_was_invented_and_what_is_the_authoritys_own(): void
    {
        foreach ($this->rowsUnder('Format', 'Checked against an invented definition', "Checked against an authority's own") as [$format, $invented, $own]) {
            self::assertNotSame('', $invented, $format);
            self::assertNotSame('', $own, $format);
        }
    }

    /** @return non-empty-list<array{0: string, 1: string, 2: string}> the rows of the table with these three columns */
    private function rowsUnder(string ...$columns): array
    {
        $text = (string) file_get_contents(base_path(self::DOCUMENT));
        $head = '| '.implode(' | ', $columns).' |';
        self::assertStringContainsString($head."\n|---|---|---|\n", $text, 'there is no table with the columns '.$head);

        $rows = [];

        foreach (explode("\n", explode($head."\n|---|---|---|\n", $text)[1]) as $line) {
            if (! str_starts_with($line, '|')) {
                break;
            }

            $cells = array_map(trim(...), explode('|', trim($line, '|')));
            self::assertCount(3, $cells, $line);
            $rows[] = [$cells[0], $cells[1], $cells[2]];
        }

        self::assertNotEmpty($rows, $head);

        return $rows;
    }
}
