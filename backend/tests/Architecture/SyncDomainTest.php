<?php

declare(strict_types=1);

namespace Tests\Architecture;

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
