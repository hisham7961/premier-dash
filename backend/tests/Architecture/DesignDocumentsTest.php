<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The documents of V4 name every table, every port between two modules and the tests of each milestone, and none that is not there. */
final class DesignDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const DOCUMENT = '../docs/v4/DATA_MODEL_AND_MIGRATION.md';

    private const PAGES = '../docs/v[567]/data/*.md';

    private const PORTS = '../docs/v4/JOINING_SURFACE.md';

    /** An interface with its one implementation in its own module, so nothing is joined through it. */
    private const JOINS_NOTHING = ['Answers'];

    #[Test]
    public function the_map_of_the_tables_is_the_schema(): void
    {
        $named = $this->tablesNamed();
        $there = Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false);

        self::assertSame([], array_values(array_diff($there, $named)), 'These tables are in no row of sections 3 and 4, and of no page in docs/v5/data, docs/v6/data or docs/v7/data.');
        self::assertSame([], array_values(array_diff($named, $there)), 'These are named, and there is no such table.');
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

    #[Test]
    public function every_milestone_is_closed_by_tests_that_are_there(): void
    {
        $tracker = (string) file_get_contents(base_path('../docs/IMPLEMENTATION_TRACKER.md'));
        $tracker = (string) strstr((string) strstr($tracker, '### 10.2'), '### 10.3', true);
        preg_match_all('/^\| (M\d+|Decisions) \|[^`\n]*`([^`]+)`/m', $tracker, $gates, PREG_SET_ORDER);
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('tests'))) as $file) {
            $files[$file->getFilename()] = ($files[$file->getFilename()] ?? 0) + 1;
        }

        self::assertSame(['M0', 'M1', 'M2', 'M3', 'M4', 'M5', 'M6', 'M7', 'M8', 'M9', 'Decisions', 'M10'], array_column($gates, 1));

        foreach ($gates as [, $milestone, $command]) {
            preg_match_all('/(?<=[A-Za-z]) ([A-Z]\w+)/', $command, $names);

            foreach ($names[1] as $name) {
                self::assertSame(1, $files[$name.'Test.php'] ?? 0, "The gate of {$milestone} names {$name}Test, which is not one file.");
            }
        }
    }

    /** @return non-empty-list<string> what stands in the second column of every table headed "What | Tables" */
    private function tablesNamed(): array
    {
        // The map of the release before, and one page of its own for each piece of the center.
        $pages = [base_path(self::DOCUMENT), ...(glob(base_path(self::PAGES)) ?: [])];
        $text = implode("\n", array_map(static fn (string $page): string => (string) file_get_contents($page), $pages));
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
