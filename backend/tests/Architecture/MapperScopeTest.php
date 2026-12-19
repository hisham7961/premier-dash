<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A mirror row is identified by the PAIR `(odoo_connection_id, odoo_id)`, never by `odoo_id`.
 *
 * Every parent table a mapper looks a reference up in carries a UNIQUE index on that pair and
 * none on `odoo_id` alone, because two Odoo installations number their records from 1
 * independently: `account.move` 500 in the owner's first account and `account.move` 500 in the
 * second are different documents that happen to share an integer.
 *
 * So a lookup keyed on `odoo_id` alone does not fail, it answers — with whichever account's row
 * the database happens to return first. Syncing the second account then writes its invoice line
 * under the first account's `invoice_id`, `company_id`, currency and `move_type`, with the
 * credit-note sign inversion of whichever header it found, and the job reports success.
 * `inventory_balances.location_usage` comes from the same kind of lookup and is the single
 * column every stock figure filters on.
 *
 * `ReferenceResolver` is scoped and is the way to do this. This test is what stops an
 * unscoped lookup being added beside it, which no test of any figure would notice on a
 * single-connection fixture — and every fixture in the suite but a handful is single-connection.
 */
final class MapperScopeTest extends TestCase
{
    /** Trees where a `DB::table` lookup is reaching into the mirror during a sync. */
    private const TREES = ['app/Domain/Sync'];

    #[Test]
    public function every_mirror_lookup_in_the_sync_domain_constrains_the_connection(): void
    {
        $offenders = [];

        foreach ($this->statements() as [$path, $line, $statement]) {
            if (! self::filtersOnAnOdooId($statement)) {
                // Not a lookup by external identity — a primary-key read, an insert, a scratch
                // table, a column list that merely names `odoo_id`. Those carry no
                // cross-installation ambiguity.
                continue;
            }

            if (self::filtersOnTheConnection($statement)) {
                continue;
            }

            $offenders[] = $path.':'.$line;
        }

        self::assertSame([], $offenders, implode("\n", [
            'These read the mirror by Odoo id without saying which Odoo it came from, so they',
            'can return another installation\'s row:',
            ...$offenders,
            '',
            'Add ->where(\'odoo_connection_id\', $resolver->connectionId()) to the statement, or',
            'route the lookup through ReferenceResolver, which is scoped already.',
        ]));
    }

    #[Test]
    public function the_guard_can_see_an_unscoped_statement(): void
    {
        // Without this the test above would pass just as well against a scanner that found
        // nothing at all, which is the failure mode of every structural test that only ever
        // sees green. The fixture is parsed by the same splitter as the real sources.
        $source = <<<'PHP'
            <?php
            $a = DB::table('invoices')->whereIn('odoo_id', $ids)->get(['id', 'odoo_id']);
            $b = DB::table('invoices')->where('odoo_connection_id', 1)->whereIn('odoo_id', $ids)->get();
            PHP;

        $found = [];

        foreach ($this->statementsIn($source) as [$line, $statement]) {
            if (self::filtersOnAnOdooId($statement) && ! self::filtersOnTheConnection($statement)) {
                $found[] = $line;
            }
        }

        self::assertSame([2], $found);
    }

    #[Test]
    public function the_guard_does_not_flag_a_statement_that_only_names_the_column(): void
    {
        // The two statements the refuter cleared by hand, in miniature: a read by primary key
        // whose select list happens to contain `odoo_id`, and an upsert whose update list does.
        // Flagging either would make the guard noise, and noise gets suppressed.
        $source = <<<'PHP'
            <?php
            $a = DB::table('partners')->whereIn('id', $chunk)->whereNotNull('commercial_partner_odoo_id')->pluck('commercial_partner_odoo_id', 'odoo_id');
            $b = DB::table('subscription_observations')->upsert($chunk, ['sales_order_id', 'observed_on'], ['subscription_plan_odoo_id']);
            PHP;

        foreach ($this->statementsIn($source) as [$line, $statement]) {
            self::assertFalse(self::filtersOnAnOdooId($statement), 'line '.$line.' is not an identity lookup');
        }
    }

    /**
     * Whether the statement looks a row up BY an Odoo id, rather than merely naming the column.
     */
    private static function filtersOnAnOdooId(string $statement): bool
    {
        return preg_match(
            "/(?<![A-Za-z0-9_])(?:or)?[Ww]here(?:In)?\(\s*'[A-Za-z0-9_.]*odoo_id'/",
            $statement,
        ) === 1;
    }

    private static function filtersOnTheConnection(string $statement): bool
    {
        return preg_match(
            "/(?<![A-Za-z0-9_])(?:or)?[Ww]here(?:In)?\(\s*'[A-Za-z0-9_.]*odoo_connection_id'/",
            $statement,
        ) === 1;
    }

    /**
     * Every `DB::table(...)` statement in the scanned trees, with where it is.
     *
     * A statement is taken to the next `;` at paren depth zero, because the chain spans lines
     * and the `odoo_connection_id` constraint is routinely on a different line from the
     * `whereIn('odoo_id', …)` it qualifies.
     *
     * @return list<array{0:string, 1:int, 2:string}>
     */
    private function statements(): array
    {
        $base = dirname(__DIR__, 2);
        $found = [];

        foreach (self::TREES as $tree) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base.'/'.$tree, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }

                $relative = str_replace($base.'/', '', $file->getPathname());
                $source = (string) file_get_contents($file->getPathname());

                // ReferenceResolver is the scoped lookup every other site is told to use. It
                // reads `$table` from its caller, so the scanner cannot see the column names;
                // it constrains the connection on both of its statements, which the behavioural
                // test in tests/Feature/Sync/CrossConnectionPreloadTest.php holds.
                if (str_ends_with($relative, 'Support/ReferenceResolver.php')) {
                    continue;
                }

                foreach ($this->statementsIn($source) as [$line, $statement]) {
                    $found[] = [$relative, $line, $statement];
                }
            }
        }

        usort($found, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return $found;
    }

    /**
     * @return list<array{0:int, 1:string}> line number => the statement's text
     */
    private function statementsIn(string $source): array
    {
        $statements = [];
        $offset = 0;

        while (($at = strpos($source, 'DB::table(', $offset)) !== false) {
            $offset = $at + 1;
            $depth = 0;
            $end = strlen($source);

            for ($i = $at; $i < strlen($source); $i++) {
                $character = $source[$i];
                $depth += ($character === '(' ? 1 : ($character === ')' ? -1 : 0));

                if ($depth === 0 && ($character === ';' || $character === "\n" && $i > $at && $source[$i - 1] === ';')) {
                    $end = $i;
                    break;
                }
            }

            $statements[] = [substr_count(substr($source, 0, $at), "\n") + 1, substr($source, $at, $end - $at)];
        }

        return $statements;
    }
}
