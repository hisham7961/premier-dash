<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/**
 * The first part of the inventory says what is shared, how it is called and who calls it. Whoever
 * trusts it writes nothing a second time, so it is read here against the code of today.
 *
 * The second part is the inventory made before the centre was built, and nothing in it is changed.
 */
final class ReuseInventoryTest extends TestCase
{
    use TestsNamedInDocuments;

    private const PAGE = 'docs/v4/ARCHITECTURE_AND_REUSE.md';

    private const START = '# The inventory of the start';

    #[Test]
    public function what_is_listed_is_there_has_its_calls_and_is_used_where_it_says(): void
    {
        $rows = self::rowsIn($this->part('What there is'), 4);
        self::assertNotEmpty($rows);

        foreach ($rows as [$what, $where, $calls, $users]) {
            $file = trim($where, '`');
            $name = pathinfo($file, PATHINFO_FILENAME);
            $isPhp = str_ends_with($file, '.php');
            $code = $this->document($file);

            foreach (self::inBackticks($calls) as $call) {
                $declared = $isPhp
                    ? "/public (?:static )?function {$call}\\(/"
                    : "/(?:function|const|class|mixin|enum|get)\\s+{$call}\\b|^\\s+{$call}\\s*[:(]/m";
                self::assertMatchesRegularExpression($declared, $code, "{$file} has no {$call}");
            }

            foreach (self::inBackticks($users) as $user) {
                $uses = $isPhp ? "/\\b{$name}\\b/" : '/\/'.preg_quote(basename($file), '/').'/';
                self::assertMatchesRegularExpression($uses, $this->document($user), "{$user} does not use {$name}: {$what}");
            }
        }
    }

    #[Test]
    public function every_part_of_the_platform_the_owner_names_has_a_line(): void
    {
        preg_match('/^## 31\. Integration with Premier Dash$(.*?)^## 32\. /ms', $this->document('docs/specifications/MASTER_V4.md'), $asked);
        preg_match_all('/^- (.+)\.$/m', $asked[1] ?? '', $parts);
        self::assertNotEmpty($parts[1]);

        preg_match_all('/^\| \*\*(.+?)\.\*\* /m', $this->part('What there is'), $listed);
        self::assertSame([], array_values(array_diff($parts[1], $listed[1])));
    }

    #[Test]
    public function everything_that_was_missing_at_the_start_is_answered(): void
    {
        preg_match_all('/^### Gaps in this area$(.*?)(?=^## |\z)/ms', $this->start(), $areas);
        $missing = array_map(static fn (string $area): int => (int) preg_match_all('/^\*\*/m', $area), $areas[1]);
        self::assertNotEmpty($missing);
        self::assertSame(count($missing), preg_match_all('/^### What a careless implementer would duplicate here$/m', $this->start()));

        $answers = array_slice(explode("\n### ", $this->part('What was missing at the start')), 1);
        self::assertSame($missing, array_map(static fn (string $area): int => count(self::rowsIn($area, 3)), $answers));
    }

    #[Test]
    public function every_file_it_names_is_there_and_a_line_of_the_start_is_found_where_it_says(): void
    {
        $this->assertEveryFileIsThere(self::PAGE, $this->front());

        $before = substr_count($this->front(), "\n");
        self::assertStringContainsString("Add {$before} to such a number", $this->front());
    }

    /** What stands under this heading of the first part. */
    private function part(string $heading): string
    {
        self::assertSame(1, preg_match('/^## '.preg_quote($heading, '/').'$(.*?)(?=^## |\z)/ms', $this->front(), $found), "there is no part called {$heading}");

        return $found[1];
    }

    private function front(): string
    {
        return $this->halves()[0];
    }

    private function start(): string
    {
        return $this->halves()[1];
    }

    /** @return array{string, string} */
    private function halves(): array
    {
        $halves = explode("\n".self::START."\n", $this->document(self::PAGE));
        self::assertCount(2, $halves);

        return [$halves[0]."\n", $halves[1]];
    }

    /**
     * The lines of the tables in it, without their heads.
     *
     * @return list<list<string>>
     */
    private static function rowsIn(string $text, int $columns): array
    {
        preg_match_all('/^\| (.+) \|$/m', $text, $lines);
        $rows = array_map(static fn (string $line): array => explode(' | ', $line), $lines[1]);
        self::assertSame([], array_values(array_filter($rows, static fn (array $row): bool => count($row) !== $columns)));

        // The head of a table is the line before the one that is all dashes.
        $heads = preg_match_all('/^(\|-+)+\|$/m', $text);
        $first = $rows[0] ?? [];
        $kept = array_values(array_filter($rows, static fn (array $row): bool => $row !== $first));
        self::assertSame($heads, count($rows) - count($kept));

        return $kept;
    }

    /** @return list<string> */
    private static function inBackticks(string $cell): array
    {
        preg_match_all('/`([^`]+)`/', $cell, $found);

        return $found[1];
    }
}
