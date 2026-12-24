<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * What the legal centre says the books come to is the registered figure, and never a sum of its own.
 *
 * A sum written in the module is a second definition of the same amount, without a name, a permission or
 * a version, and on the day the two part nobody can say which of them a return was filed on. So the module
 * says what it needs of the books, and what answers is bound in `app/Providers` to the engine's own record
 * sets and expressions.
 */
final class LegalFiguresComeFromTheRegistryTest extends TestCase
{
    /** Reading mirrored records that carry money: by table, by model, or through the query that joins two of them. */
    private const READS_THE_MIRROR = '/\b(?:table|from|join|leftJoin)\(\s*\'(?:invoices|invoice_items|invoice_taxes|payments|accounting_entries|accounting_entry_lines|accounting_reconciliations|sales_orders|sales_order_items|purchase_orders|purchase_order_items|inventory_balances)\b'
        .'|\b(?:Invoice|InvoiceItem|InvoiceTax|Payment|MirroredPayment|AccountingEntry|AccountingEntryLine|SalesOrder|SalesOrderItem|PurchaseOrder|PurchaseOrderItem|InventoryBalance)::(?:query|where\w*|without\w+)\('
        .'|\bRelatedDealings::rows\(/';

    /** An amount worked out in SQL. How many records there are and which came first is not one. */
    private const ADDS_IN_SQL = '/\b(?:sum|avg|max)\s*\(/i';

    private const ADDS_BY_THE_BUILDER = '/->(?:sum|avg|average|max)\(\s*[\'"]/';

    /** What the readers bound from outside answer with, and none of it added up by hand. */
    private const READERS = ['DocumentsOfSuppliers.php', 'LinesOfTrade.php', 'TaxLinesOfTheBooks.php'];

    /** The whole of what the centre keeps in a cache, and why no figure of the books is in it. */
    private const CACHED = [
        'Domain/Legal/Capabilities/CapabilityStates.php' => 'Which parts of the centre are switched on.',
        'Domain/Legal/DataRooms/RoomGuests.php' => 'That an unknown link was tried from an address within the hour.',
        'Domain/Legal/Tower/KeptParts.php' => 'The taxes and the readiness for an audit of each company. The version of the registry is in what its books rest on.',
    ];

    #[Test]
    public function the_centre_adds_up_nothing_of_the_mirror_by_itself(): void
    {
        $reading = 0;
        $adding = [];

        foreach ($this->sources('Domain/Legal') as $path => $source) {
            if (preg_match(self::READS_THE_MIRROR, $source) !== 1) {
                continue;
            }

            $reading++;

            if (preg_match(self::ADDS_IN_SQL, self::textIn($source)) === 1 || preg_match(self::ADDS_BY_THE_BUILDER, $source) === 1) {
                $adding[] = $path;
            }
        }

        self::assertGreaterThan(5, $reading, 'nothing in the module reads the mirror any more, so this looks at nothing');
        self::assertSame([], $adding, 'ask for it through an interface, and let the reader in app/Providers take the sum from the registry');
    }

    #[Test]
    public function what_answers_it_takes_every_sum_from_the_registry(): void
    {
        $sources = $this->sources('Providers/Legal');

        foreach (self::READERS as $file) {
            $source = $sources['Providers/Legal/'.$file] ?? '';

            self::assertStringContainsString('RecordSets::sum(', $source, $file.' takes no figure from the registry');
            self::assertDoesNotMatchRegularExpression(self::ADDS_IN_SQL, self::textIn($source), $file.' adds something up by itself');
        }
    }

    /**
     * A figure held in a cache has to carry the version of its definition, or a change to the definition
     * goes on being answered in the old meaning. The centre holds none.
     */
    #[Test]
    public function no_figure_of_the_books_waits_in_a_cache_of_the_centres(): void
    {
        $caching = [];

        foreach ([...$this->sources('Domain/Legal'), ...$this->sources('Providers/Legal')] as $path => $source) {
            if (preg_match('/\bCache::|\bcache\(/', $source) === 1) {
                $caching[] = $path;
            }
        }

        sort($caching);

        self::assertSame(array_keys(self::CACHED), $caching, 'say what is kept, and put MetricRegistry::version() in the key if it is a figure');
    }

    /** @return array<string, string> each file by its path under `app`, without its comments */
    private function sources(string $under): array
    {
        $root = dirname(__DIR__, 2).'/app/';
        $sources = [];

        foreach (Finder::create()->files()->name('*.php')->in($root.$under) as $file) {
            $sources[$under.'/'.$file->getRelativePathname()] = implode('', array_map(
                static fn (array|string $token): string => is_string($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]),
                token_get_all($file->getContents()),
            ));
        }

        return $sources;
    }

    /** What stands between quotes in it, where SQL is written, so that a call to PHP's own `max` is not taken for one. */
    private static function textIn(string $source): string
    {
        return implode("\n", array_map(
            static fn (array $token): string => $token[1],
            array_filter(token_get_all($source), static fn (array|string $token): bool => is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)),
        ));
    }
}
