<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Nothing unwraps an Eloquent builder with `getQuery()`.
 *
 * `getQuery()` returns the underlying `Query\Builder` *without* running `applyScopes()`, so every
 * global scope the model carries is silently dropped. `toBase()` runs them first and returns the
 * same object. The two differ by one word and by every security and correctness predicate the
 * model declares.
 *
 * `MoneyAggregator` used `getQuery()` at both of its entry points, which took `PresentInOdooScope`
 * off every money figure on the dashboard: a receivable Odoo no longer had still read as owed, and
 * an order removed from Odoo stayed in `confirmedOrderValue` while leaving `confirmedOrderCount`.
 * The caller's own `whereIn('company_id', …)` survived, which is why the figure looked scoped and
 * was not. Thirty-six of the forty call sites that reach the aggregator were affected.
 *
 * This fails for the whole of `app/` rather than only for the aggregator, because the next place
 * it happens will be somewhere else and the failure mode is identical: a query that returns more
 * rows than the model permits, with no error and no hint on the page.
 *
 * If a caller genuinely wants rows a scope would hide, it says so at the model —
 * `withoutGlobalScope(...)` or the `withRemoved()` scope `MirrorsOdoo` provides — so the intent is
 * written down where a reader of the query can see it.
 */
final class EloquentScopeUnwrapTest extends TestCase
{
    #[Test]
    public function no_file_unwraps_an_eloquent_builder_without_applying_its_scopes(): void
    {
        $offenders = [];

        foreach ($this->sources() as $path => $source) {
            foreach (explode("\n", $source) as $index => $line) {
                if (str_contains($line, '->getQuery()')) {
                    $offenders[] = $path.':'.($index + 1).'  '.trim($line);
                }
            }
        }

        self::assertSame([], $offenders, implode("\n", [
            'These unwrap a builder with getQuery(), which skips applyScopes() and drops every',
            'global scope the model carries:',
            ...$offenders,
            'Use toBase() instead. To read rows a scope hides, lift the scope at the model.',
        ]));
    }

    /** @return array<string, string> path => source */
    private function sources(): array
    {
        $found = [];
        $root = dirname(__DIR__, 2).'/app';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $found['app'.substr($file->getPathname(), strlen($root))] = (string) file_get_contents($file->getPathname());
        }

        return $found;
    }
}
