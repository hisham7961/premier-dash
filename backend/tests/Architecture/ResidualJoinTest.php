<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The residual of a ledger line must be read from the pre-aggregated join, never per row.
 *
 * `AccountingEntryLine::residualAsOfSql()` has two forms. Given an alias it reads a column from
 * a sub-join that aggregates `accounting_reconciliations` once. Given none it interpolates a
 * correlated subquery that runs once per ledger line — 790,848 index lookups on the §48
 * benchmark, which is how `business_insights` came to take 15,577 ms before the join existed and
 * 1.3 ms after it (`docs/v3/PERFORMANCE_RESULTS.md` §9).
 *
 * Both forms return the same figure, so a caller that forgets the alias is not wrong, only
 * slow — and slow in a way that no test of the answer can see and that does not show on a
 * development database, where the correlated form is free. Every caller passes the alias today.
 * This test is what keeps that true, because nothing else would notice if one stopped.
 */
final class ResidualJoinTest extends TestCase
{
    #[Test]
    public function every_caller_reads_the_residual_from_the_join_and_not_per_row(): void
    {
        $offenders = [];

        foreach ($this->sources() as $path => $source) {
            // The call spans lines, so the argument list is read from the text after the call
            // rather than from one line of it.
            foreach ($this->callsTo($source, 'residualAsOfSql') as $line => $arguments) {
                if (! str_contains($arguments, 'RECONCILED_ALIAS')) {
                    $offenders[] = $path.':'.$line;
                }
            }
        }

        self::assertSame([], $offenders, implode("\n", [
            'These read the residual with a correlated subquery, one execution per ledger line:',
            ...$offenders,
            'Pass AccountingEntryLine::RECONCILED_ALIAS as the second argument and join with',
            'AccountingEntryLine::joinReconciledUpTo() on the same query.',
        ]));
    }

    #[Test]
    public function a_file_that_reads_the_residual_also_attaches_the_join(): void
    {
        $missing = [];

        foreach ($this->sources() as $path => $source) {
            if ($this->callsTo($source, 'residualAsOfSql') === []) {
                continue;
            }

            if (! str_contains($source, 'joinReconciledUpTo')) {
                $missing[] = $path;
            }
        }

        // Reading the aliased column without attaching the sub-join does not fail loudly: the
        // query refers to an alias PostgreSQL has never heard of, which is an error at execution
        // and not at compile time, so only a test that exercises that exact path would catch it.
        self::assertSame([], $missing, 'These read an alias they never join: '.implode(', ', $missing));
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

            $source = (string) file_get_contents($file->getPathname());

            // The declaring model holds both forms by design and documents why.
            if (str_contains($source, 'function residualAsOfSql')) {
                continue;
            }

            $found['app'.substr($file->getPathname(), strlen($root))] = $source;
        }

        return $found;
    }

    /** @return array<int, string> line number => the text of the call's arguments */
    private function callsTo(string $source, string $method): array
    {
        $calls = [];
        $offset = 0;

        while (($at = strpos($source, $method.'(', $offset)) !== false) {
            $offset = $at + 1;

            if ($at > 0 && preg_match('/[A-Za-z0-9_]/', $source[$at - 1]) === 1) {
                continue; // part of a longer name
            }

            $depth = 0;
            $end = $at + strlen($method);

            for ($i = $end; $i < strlen($source); $i++) {
                $depth += ($source[$i] === '(' ? 1 : ($source[$i] === ')' ? -1 : 0));

                if ($depth === 0 && $source[$i] === ')') {
                    $end = $i;
                    break;
                }
            }

            $calls[substr_count(substr($source, 0, $at), "\n") + 1] = substr($source, $at, $end - $at);
        }

        return $calls;
    }
}
