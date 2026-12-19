<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Models\Invoice;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A tax record report reads every document type the mirror holds.
 *
 * Odoo has six move types on `account.move` — invoice, credit note and receipt, customer and
 * supplier. The sync mirrors all six (MapperRegistry), the tax mappers cover all six, and
 * `tax_collected` and `tax_paid` count all six. Two tax record reports were written against a
 * hand-typed subset of four and two respectively, so a business that sells over a counter on
 * `out_receipt` read:
 *
 * - "Sales with no tax recorded" as evidence that its untaxed supplies were accounted for, when
 *   its whole counter trade was never examined; and
 * - an empty document-tax reconciliation as "the headers and the lines agree everywhere", before
 *   filing a return computed from figures that include those receipts.
 *
 * Neither displayed a wrong figure. Both cost the assurance the report exists to give, which is
 * why a convention would not have been enough and this is a test.
 *
 * It is deliberately scoped to the *tax* record reports. A narrowed population elsewhere may be a
 * considered choice about what a report is for; in the tax section, where the point is to account
 * for every document before a return is prepared, it is not.
 */
final class TaxDocumentTypeCoverageTest extends TestCase
{
    private const SOURCE = __DIR__.'/../../app/Domain/Reporting/Definition/RecordSource.php';

    #[Test]
    public function every_tax_record_report_reads_every_mirrored_document_type(): void
    {
        $source = file_get_contents(self::SOURCE);
        self::assertIsString($source);

        $mirrored = [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES];
        $methods = self::taxRecordMethods($source);

        self::assertNotSame([], $methods,
            'no tax record report could be matched to its RecordSource method; the scan is broken');

        foreach ($methods as $report => $method) {
            $body = self::bodyOf($source, $method);

            self::assertIsString($body, "RecordSource::{$method}() was not found");

            foreach (self::moveTypeLiterals($body) as $literal) {
                $omitted = array_values(array_diff($mirrored, $literal));

                self::fail(
                    "The '{$report}' report filters move_type on the hand-typed list ["
                    .implode(', ', $literal).']'
                    .($omitted === [] ? '' : ', leaving out ['.implode(', ', $omitted).']')
                    .". Every one of Odoo's six move types is mirrored, posted and counted in "
                    .'the tax metrics, so a tax report written against a subset of them reports '
                    .'an absence of findings as a clean result. Name the population instead — '
                    .'Invoice::CUSTOMER_TYPES for a customer-side report, Invoice::SUPPLIER_TYPES '
                    .'for a supplier-side one, both for a report that covers the ledger — so that '
                    .'it cannot drift from the set the sync reads.',
                );
            }
        }
    }

    /**
     * The tax reports that list records, each with the RecordSource method that answers it.
     *
     * Read out of the catalogue and the `for()` match rather than listed here, so a tax record
     * report added tomorrow is covered without anybody remembering to add it.
     *
     * @return array<string, string>
     */
    private static function taxRecordMethods(string $source): array
    {
        $tax = array_map(
            static fn (ReportDefinition $report): string => $report->id,
            array_filter(
                ReportCatalogue::all(),
                static fn (ReportDefinition $report): bool => $report->category === 'tax'
                    && $report->kind === ReportDefinition::KIND_RECORDS,
            ),
        );

        preg_match_all("/'([a-z_]+)' => \\\$this->([A-Za-z]+)\\(\\\$filters\\)/", $source, $matches, PREG_SET_ORDER);

        $methods = [];

        foreach ($matches as [, $report, $method]) {
            if (in_array($report, $tax, true)) {
                $methods[$report] = $method;
            }
        }

        return $methods;
    }

    /** The text of one private method, from its signature to the next one. */
    private static function bodyOf(string $source, string $method): ?string
    {
        $start = strpos($source, 'private function '.$method.'(');

        if ($start === false) {
            return null;
        }

        $next = strpos($source, "\n    private ", $start + 1);

        return substr($source, $start, $next === false ? null : $next - $start);
    }

    /**
     * Every hand-typed move_type list the method filters on.
     *
     * A `whereIn` naming a constant — `Invoice::CUSTOMER_TYPES` — is not matched, because a
     * constant is the fix: it cannot drift from the set the sync mirrors.
     *
     * @return list<list<string>>
     */
    private static function moveTypeLiterals(string $body): array
    {
        preg_match_all(
            "/whereIn\\(\\s*'(?:[a-z_]+\\.)?move_type',\\s*\\[([^\\]]*)\\]\\s*\\)/",
            $body,
            $matches,
        );

        $literals = [];

        foreach ($matches[1] as $list) {
            preg_match_all("/'([a-z_]+)'/", $list, $types);

            if ($types[1] !== []) {
                $literals[] = $types[1];
            }
        }

        return $literals;
    }
}
