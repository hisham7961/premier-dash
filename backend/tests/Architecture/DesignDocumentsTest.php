<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The design documents of V4 name every table and every port between two modules, and none that is not there. */
final class DesignDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const DOCUMENT = '../docs/v4/DATA_MODEL_AND_MIGRATION.md';

    private const PORTS = '../docs/v4/JOINING_SURFACE.md';

    /** An interface with its one implementation in its own module, so nothing is joined through it. */
    private const JOINS_NOTHING = ['Answers'];

    #[Test]
    public function the_map_of_the_tables_is_the_schema(): void
    {
        $named = $this->tablesNamed();
        $there = Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false);

        self::assertSame([], array_values(array_diff($there, $named)), 'These tables are in no row of sections 3 and 4.');
        self::assertSame([], array_values(array_diff($named, $there)), 'Sections 3 and 4 name these, and there is no such table.');
        self::assertSame([], array_keys(array_filter(array_count_values($named), static fn (int $times): bool => $times > 1)), 'These tables are named twice.');
    }

    #[Test]
    public function the_ports_between_modules_are_the_ones_the_providers_answer(): void
    {
        preg_match_all('/^\\|[^|]*\\| `(\\w+)` \\| `(\\w+)` \\|/m', (string) file_get_contents(base_path(self::PORTS)), $rows);
        $named = array_combine($rows[1], $rows[2]);
        $there = [];

        foreach (glob(app_path('Providers/*.php')) ?: [] as $provider) {
            $source = (string) file_get_contents($provider);
            preg_match_all('/^use (App\\\\Domain\\\\[\\w\\\\]+);/m', $source, $imports);
            // `bindIf` is what stands in where nobody answers, and is not the answer.
            preg_match_all('/->(?:bind|scoped|singleton)\\((\\w+)::class, (\\w+)::class\\)/', $source, $bound, PREG_SET_ORDER);

            foreach ($bound as [, $port, $answer]) {
                foreach ($imports[1] as $import) {
                    if (class_basename($import) === $port && interface_exists($import) && ! in_array($port, self::JOINS_NOTHING, true)) {
                        $there[$port] = $answer;
                    }
                }
            }
        }

        self::assertNotSame([], $there);
        ksort($named);
        ksort($there);
        self::assertSame($there, $named, 'Section 3 of docs/v4/JOINING_SURFACE.md says something else than the service providers.');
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
