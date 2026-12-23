<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** docs/v4/DATA_MODEL_AND_MIGRATION.md names every table of the database once, and no table that is not there. */
final class DesignDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const DOCUMENT = '../docs/v4/DATA_MODEL_AND_MIGRATION.md';

    #[Test]
    public function the_map_of_the_tables_is_the_schema(): void
    {
        $named = $this->tablesNamed();
        $there = Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false);

        self::assertSame([], array_values(array_diff($there, $named)), 'These tables are in no row of sections 3 and 4.');
        self::assertSame([], array_values(array_diff($named, $there)), 'Sections 3 and 4 name these, and there is no such table.');
        self::assertSame([], array_keys(array_filter(array_count_values($named), static fn (int $times): bool => $times > 1)), 'These tables are named twice.');
    }

    /** @return non-empty-list<string> what stands in the second column of every table headed "What | Tables" */
    private function tablesNamed(): array
    {
        $text = (string) file_get_contents(base_path(self::DOCUMENT));
        $named = [];

        foreach (array_slice(explode("| What | Tables |\n|---|---|\n", $text), 1) as $after) {
            foreach (explode("\n", $after) as $line) {
                if (! str_starts_with($line, '|')) {
                    break;
                }

                preg_match_all('/`([a-z0-9_]+)`/', explode('|', $line)[2], $found);
                array_push($named, ...$found[1]);
            }
        }

        self::assertNotSame([], $named, 'The document has no table headed "What | Tables".');

        return $named;
    }
}
