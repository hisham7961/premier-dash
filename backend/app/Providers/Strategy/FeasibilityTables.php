<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Reporting\Files\BundledTable;
use Closure;
use Generator;

/**
 * The same lines of a feasibility paper for whoever reads it on paper. The outcome stands first. A part shows the columns it
 * says something in, one that is sentences alone is text, and the figures of a way stand once with what is expected, the
 * better and the worse beside each other. Every line of the file for a program is here, and nothing is worked out.
 */
final readonly class FeasibilityTables
{
    private const COLUMNS = ['item' => 'text', 'detail' => 'text', 'amount' => 'money', 'currency' => 'text', 'basis' => 'text', 'source' => 'text'];

    private const CASES = ['base', 'best', 'worst'];

    /** @param  Closure(string): string  $line */
    public function __construct(private Closure $line) {}

    /**
     * @param  iterable<int, list<string|null>>  $rows  the part, and then a cell for each of the columns
     * @return Generator<int, BundledTable>
     */
    public function of(iterable $rows): Generator
    {
        $parts = [];

        foreach ($rows as $row) {
            $parts[(string) $row[0]][] = array_combine(array_keys(self::COLUMNS), array_slice($row, 1));
        }

        $outcome = ($this->line)('sections.verdict');
        $figures = ($this->line)('sections.cases');

        foreach ([$outcome => $parts[$outcome] ?? [], ...$parts] as $title => $lines) {
            if ($title === $figures) {
                yield from $this->besideEachOther($title, $lines);
            } elseif ($lines !== []) {
                yield $this->part((string) $title, $lines, isOutcome: $title === $outcome);
            }
        }
    }

    /** @param  list<array<string, string|null>>  $lines */
    private function part(string $title, array $lines, bool $isOutcome): BundledTable
    {
        // What came of it is the answer, and stands in the heading.
        if ($isOutcome) {
            $title .= ': '.array_shift($lines)['item'];
        }

        $said = array_filter(self::COLUMNS, static fn (string $type, string $key): bool => array_filter(array_column($lines, $key), static fn (?string $one): bool => ($one ?? '') !== '') !== [], ARRAY_FILTER_USE_BOTH);

        if (array_keys($said) === ['detail']) {
            return new BundledTable($title, $title, ['detail' => ['', 'text']], $lines);
        }

        return new BundledTable($title, $title, array_combine(array_keys($said), array_map(fn (string $key, string $type): array => [($this->line)('columns.'.$key), $type], array_keys($said), $said)), $lines);
    }

    /**
     * @param  list<array<string, string|null>>  $lines
     * @return Generator<int, BundledTable> one for each way
     */
    private function besideEachOther(string $title, array $lines): Generator
    {
        $ways = [];

        foreach ($lines as $one) {
            foreach (self::CASES as $case) {
                [$way, $figure] = [...explode(', '.($this->line)('cases.'.$case).': ', (string) $one['item'], 2), null];

                if ($figure !== null) {
                    $ways[$way][$figure] ??= ['item' => $figure];
                    $ways[$way][$figure][$case] = $one['amount'] === null ? $one['detail'] : trim($one['amount'].' '.$one['currency']);
                    $ways[$way][$figure]['basis'] = implode(' ', array_unique(array_filter([$ways[$way][$figure]['basis'] ?? null, $one['basis']])));
                }
            }
        }

        foreach ($ways as $way => $figures) {
            $has = array_filter(array_column($figures, 'basis')) !== [];

            yield new BundledTable($title, $title.': '.$way, [
                'item' => [($this->line)('columns.item'), 'text'],
                ...array_combine(self::CASES, array_map(fn (string $case): array => [($this->line)('cases.'.$case), 'money'], self::CASES)),
                ...($has ? ['basis' => [($this->line)('columns.basis'), 'text']] : []),
            ], array_values($figures));
        }
    }
}
