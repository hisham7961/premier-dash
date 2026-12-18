<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\Providers\MockOdooProvider;
use App\Domain\Sync\MapperRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * TAX-12 — a mapper that declares which records it can use, and a step that asks for others.
 *
 * `account.move.line` is read three times, in three disjoint slices: the ledger, the product
 * lines of mirrored documents, and the tax lines of mirrored documents. Two of those mappers
 * carry a `domain()` naming exactly their slice — a product line *of a mirrored document*, a tax
 * line *of a mirrored document* — and the registry restated the first half of each and dropped
 * the second. So `grep '::domain('` returned no call sites, both methods were dead, and a full
 * sync asked Odoo for every product line and every tax line in the ledger.
 *
 * Nothing wrong was stored: each mapper skips a line whose move is not mirrored. What it cost
 * was the read, on the largest table in the database, twice over, in an installation where
 * journal entries outnumber invoices — and §45's "safe incremental backfills" is exactly about
 * not doing that to the owner's Odoo instance.
 *
 * The rule, rather than the two instances: a mapper that declares a domain has it used. The
 * registry is the one place that decides what is asked for, so the check is there.
 */
final class SyncDomainTest extends TestCase
{
    #[Test]
    public function every_dotted_domain_path_is_one_the_mock_can_resolve(): void
    {
        /*
         * Odoo resolves `location_id.usage` against the related table on its own server. The mock
         * holds a many2one as `[id, label]` and nothing more, so a dotted path it has no mapping
         * for silently matches no record — and a filter that matches nothing is not a filter that
         * returned nothing, it is a lie about the source. That is how demo mode came to report
         * that Odoo holds no stock at all while the mirror held a hundred and twenty records.
         *
         * So every dotted path the application's own code puts in a domain must be in
         * `MockOdooProvider::RELATIONS`, and a new one fails here rather than on a screen.
         */
        $paths = [];

        // Only where domains are written. Elsewhere `'company_id.in'` is a validation message
        // key, and scanning the whole tree turned those into phantom relations.
        $roots = ['Domain/Odoo', 'Domain/Sync', 'Domain/Reconciliation', 'Domain/Quality'];

        foreach ($roots as $root) {
            foreach (self::filesUnder(dirname(__DIR__, 2).'/app/'.$root) as $file) {
                $source = (string) file_get_contents($file);

                preg_match_all("/'([a-z_]+_id\\.[a-z_]+)'/", $source, $found);

                foreach ($found[1] ?? [] as $path) {
                    $paths[$path] = true;
                }
            }
        }

        $missing = array_values(array_diff(array_keys($paths), array_keys(MockOdooProvider::RELATIONS)));

        self::assertSame([], $missing);
    }

    /** @return list<string> */
    private static function filesUnder(string $directory): array
    {
        $files = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    #[Test]
    public function a_mapper_that_declares_a_domain_is_asked_with_it(): void
    {
        $wrong = [];

        foreach (MapperRegistry::steps() as $step) {
            /** @var class-string $mapper */
            $mapper = $step['mapper'];

            if (! method_exists($mapper, 'domain')) {
                continue;
            }

            $declared = $mapper::domain();
            $asked = $step['domain'];

            if ($declared !== $asked) {
                $wrong[] = $step['key'].': asks '.json_encode($asked).', mapper declares '.json_encode($declared);
            }
        }

        self::assertSame([], $wrong);
    }

    #[Test]
    public function both_slices_of_the_ledger_are_narrowed_to_mirrored_documents(): void
    {
        // The control for the rule above, which would also pass if every `domain()` were
        // deleted. These two clauses are the narrowing itself, and they are what went missing.
        foreach (['invoice_items', 'invoice_taxes'] as $key) {
            $domain = MapperRegistry::step($key)['domain'];
            $fields = array_map(static fn (array $clause): string => (string) $clause[0], $domain);

            self::assertContains('move_id.move_type', $fields, $key.' reads the whole ledger');
        }

        self::assertContains('product_id', array_map(
            static fn (array $clause): string => (string) $clause[0],
            MapperRegistry::step('invoice_items')['domain'],
        ));

        self::assertContains('tax_line_id', array_map(
            static fn (array $clause): string => (string) $clause[0],
            MapperRegistry::step('invoice_taxes')['domain'],
        ));
    }
}
