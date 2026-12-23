<?php

declare(strict_types=1);

namespace Tests\Feature\Tax;

use App\Domain\Odoo\Fixtures\DemoDatasetGenerator;
use App\Domain\Odoo\Support\FixtureStore;
use App\Domain\Sync\Mappers\InvoiceLineMapper;
use App\Domain\Sync\Mappers\InvoiceTaxMapper;
use App\Domain\Sync\Mappers\TaxMapper;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Domain\Tax\TaxClassification;
use App\Domain\Tax\TaxRate;
use App\Models\Company;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What Odoo recorded about tax, and what the mirror is allowed to say about it.
 *
 * The brief's rules for this area are mostly prohibitions — do not assume a rate, do not
 * read a zero as an exemption, do not recompute what Odoo already posted — so most of these
 * tests are about the figures the mirror must *not* invent.
 */
final class TaxMirrorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_rate_of_zero_is_not_recorded_as_an_exemption(): void
    {
        $zero = TaxClassification::forRecord(['amount_type' => 'percent', 'amount' => '0.0']);
        $rated = TaxClassification::forRecord(['amount_type' => 'percent', 'amount' => '5.0']);

        // Odoo does not distinguish zero-rated from exempt at the tax record, so neither
        // may we. What matters is that it is not silently called one of them.
        $this->assertSame(TaxClassification::ZERO_OR_EXEMPT, $zero);
        $this->assertNotSame('exempt', $zero);
        $this->assertSame(TaxClassification::RATED, $rated);
    }

    #[Test]
    public function a_fixed_amount_and_a_container_are_not_rates(): void
    {
        $this->assertSame(
            TaxClassification::FIXED,
            TaxClassification::forRecord(['amount_type' => 'fixed', 'amount' => '2.5']),
        );
        $this->assertSame(
            TaxClassification::GROUP,
            TaxClassification::forRecord(['amount_type' => 'group', 'amount' => '0']),
        );
    }

    #[Test]
    public function a_tax_an_instance_did_not_describe_is_unknown_rather_than_zero(): void
    {
        $this->assertSame(TaxClassification::UNKNOWN, TaxClassification::forRecord(['amount' => '5.0']));
        $this->assertSame(
            TaxClassification::UNKNOWN,
            TaxClassification::forRecord(['amount_type' => 'percent', 'amount' => false]),
        );
    }

    #[Test]
    public function a_tax_keeps_odoos_own_rate_and_says_when_inclusion_is_unknown(): void
    {
        [$connection, $company] = $this->connection();
        $resolver = new ReferenceResolver($connection->id);

        $row = (new TaxMapper)->map([
            'id' => 410,
            'name' => 'VAT 5%',
            'company_id' => [$company->odoo_id, 'C'],
            'type_tax_use' => 'sale',
            'amount_type' => 'percent',
            'amount' => 5.0,
            'write_date' => '2026-01-01 00:00:00',
        ], $connection, $resolver);

        $this->assertNotNull($row);
        $this->assertSame('5', (string) BigDecimal::of($row['amount']));
        $this->assertSame(TaxClassification::RATED, $row['classification']);
        // The instance served neither `price_include` nor an override, so the question is
        // open. Reading this as "excluded" would silently restate every figure.
        $this->assertNull($row['price_include']);
    }

    #[Test]
    public function a_rate_the_instance_never_served_is_stored_as_an_absence(): void
    {
        [$connection, $company] = $this->connection();
        $resolver = new ReferenceResolver($connection->id);

        $tax = static fn (array $extra): array => [
            'id' => 410 + count($extra),
            'name' => 'VAT',
            'company_id' => [$company->odoo_id, 'C'],
            'type_tax_use' => 'sale',
            'amount_type' => 'percent',
            'write_date' => '2026-01-01 00:00:00',
            ...$extra,
        ];

        // `account.tax.amount` is optional in `ModelRegistry`, and Odoo answers `false` for an
        // unset numeric field, so both of these are instances that did not say what the rate is.
        $silent = (new TaxMapper)->map($tax([]), $connection, $resolver);
        $refused = (new TaxMapper)->map($tax(['amount' => false]), $connection, $resolver);
        $zero = (new TaxMapper)->map($tax(['amount' => '0.0']), $connection, $resolver);

        $this->assertNotNull($silent);
        $this->assertNotNull($refused);
        $this->assertNotNull($zero);
        $this->assertNull($silent['amount']);
        $this->assertNull($refused['amount']);

        // And a rate Odoo did record as zero is still a rate. The two must not collapse: one is
        // a zero-rated or exempt supply, the other is ignorance.
        $this->assertSame(0, BigDecimal::of($zero['amount'])->compareTo(BigDecimal::zero()));

        // Which is the whole point of the column: the register prints the first two as no
        // recorded rate and the third as 0%.
        $this->assertSame(TaxRate::NOT_RECORDED, TaxRate::label('percent', $silent['amount']));
        $this->assertSame(TaxRate::NOT_RECORDED, TaxRate::label('percent', $refused['amount']));
        $this->assertSame('0%', TaxRate::label('percent', $zero['amount']));

        // The storage has to be able to hold it, which is what the migration is for.
        $this->assertTrue(DB::table('taxes')->insertOrIgnore([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 99410,
            'company_id' => $company->id,
            'name' => 'VAT',
            'type_tax_use' => 'sale',
            'amount_type' => 'percent',
            'amount' => null,
            'include_base_amount' => false,
            'active' => true,
            'classification' => TaxClassification::UNKNOWN,
            'created_at' => now(),
            'updated_at' => now(),
        ]) > 0);
        $this->assertNull(DB::table('taxes')->where('odoo_id', 99410)->value('amount'));
    }

    #[Test]
    public function a_line_with_no_tax_is_not_a_line_whose_taxes_are_unknown(): void
    {
        [$connection, $company] = $this->connection();
        $invoiceOdooId = $this->invoice($connection, $company);
        $resolver = new ReferenceResolver($connection->id);
        $mapper = new InvoiceLineMapper;
        $mapper->preload([], $resolver);

        $base = [
            'move_id' => [$invoiceOdooId, 'INV'],
            'product_id' => [1, 'P'],
            'quantity' => 1,
            'price_subtotal' => '10',
            'price_total' => '10',
            'write_date' => '2026-01-01 00:00:00',
        ];

        $mapper->preload([$base], $resolver);

        $untaxed = $mapper->map(['id' => 1, ...$base, 'tax_ids' => []], $connection, $resolver);
        $silent = $mapper->map(['id' => 2, ...$base], $connection, $resolver);
        $taxed = $mapper->map(['id' => 3, ...$base, 'tax_ids' => [411, 410, 410]], $connection, $resolver);

        $this->assertSame('[]', $untaxed['tax_odoo_ids'], 'Odoo applied no tax to this line.');
        $this->assertNull($silent['tax_odoo_ids'], 'The instance did not serve tax_ids at all.');
        $this->assertSame('[410,411]', $taxed['tax_odoo_ids'], 'Deduplicated and ordered, so two reads compare equal.');
    }

    #[Test]
    public function a_posted_tax_reads_positive_on_an_invoice_and_on_its_credit_note(): void
    {
        [$connection, $company] = $this->connection();
        $invoiceOdooId = $this->invoice($connection, $company, 'out_invoice');
        $refundOdooId = $this->invoice($connection, $company, 'out_refund');
        $resolver = new ReferenceResolver($connection->id);
        $mapper = new InvoiceTaxMapper;

        // Odoo posts a sale's tax as a credit and a credit note's as a debit, and reports
        // both as a positive figure on the document.
        $onInvoice = ['id' => 11, 'move_id' => [$invoiceOdooId, 'INV'], 'tax_line_id' => [410, 'VAT 5%'],
            'balance' => '-5.000000', 'amount_currency' => '-5.000000', 'tax_base_amount' => '-100.000000',
            'write_date' => '2026-01-01 00:00:00'];
        $onRefund = ['id' => 12, 'move_id' => [$refundOdooId, 'RINV'], 'tax_line_id' => [410, 'VAT 5%'],
            'balance' => '5.000000', 'amount_currency' => '5.000000', 'tax_base_amount' => '100.000000',
            'write_date' => '2026-01-01 00:00:00'];

        $mapper->preload([$onInvoice, $onRefund], $resolver);

        $a = $mapper->map($onInvoice, $connection, $resolver);
        $b = $mapper->map($onRefund, $connection, $resolver);

        $this->assertSame('5.000000', $a['tax_amount_company']);
        $this->assertSame('100.000000', $a['base_amount_company']);
        $this->assertSame(1, $a['sign']);

        $this->assertSame('5.000000', $b['tax_amount_company']);
        $this->assertSame('100.000000', $b['base_amount_company']);
        $this->assertSame(-1, $b['sign'], 'The direction is the sign column, not a negative amount.');
    }

    #[Test]
    public function a_negative_repartition_survives_rather_than_being_flattened(): void
    {
        [$connection, $company] = $this->connection();
        $invoiceOdooId = $this->invoice($connection, $company, 'out_invoice');
        $resolver = new ReferenceResolver($connection->id);
        $mapper = new InvoiceTaxMapper;

        // A reverse charge posts the tax and takes it away again. Reading the magnitude
        // instead of the amount would report twice the tax that was ever charged.
        $reversed = ['id' => 13, 'move_id' => [$invoiceOdooId, 'INV'], 'tax_line_id' => [413, 'Reverse charge'],
            'balance' => '5.000000', 'amount_currency' => '5.000000', 'tax_base_amount' => '100.000000',
            'write_date' => '2026-01-01 00:00:00'];

        $mapper->preload([$reversed], $resolver);
        $row = $mapper->map($reversed, $connection, $resolver);

        $this->assertSame('-5.000000', $row['tax_amount_company']);
    }

    #[Test]
    public function a_line_keeps_which_part_of_its_tax_it_is(): void
    {
        [$connection, $company] = $this->connection();
        $billOdooId = $this->invoice($connection, $company, 'in_invoice');
        $resolver = new ReferenceResolver($connection->id);
        $mapper = new InvoiceTaxMapper;

        // What a buyer owes and recovers is one tax on two lines, and the whole base stands on both.
        $recovered = ['id' => 14, 'move_id' => [$billOdooId, 'BILL'], 'tax_line_id' => [414, 'Reverse charge'],
            'tax_repartition_line_id' => [71, 'part'], 'balance' => '5.000000', 'amount_currency' => '5.000000',
            'tax_base_amount' => '100.000000', 'write_date' => '2026-01-01 00:00:00'];
        $owed = [...$recovered, 'id' => 15, 'tax_repartition_line_id' => [72, 'part'], 'balance' => '-5.000000', 'amount_currency' => '-5.000000'];
        $unsaid = [...$recovered, 'id' => 16, 'tax_repartition_line_id' => false];

        $mapper->preload([$recovered, $owed, $unsaid], $resolver);

        $this->assertSame(
            [[71, '100.000000', '5.000000'], [72, '100.000000', '-5.000000'], [null, '100.000000', '5.000000']],
            array_map(static function (array $record) use ($mapper, $connection, $resolver): array {
                $row = (array) $mapper->map($record, $connection, $resolver);

                return [$row['tax_part_odoo_id'], $row['base_amount_company'], $row['tax_amount_company']];
            }, [$recovered, $owed, $unsaid]),
        );
    }

    /** @return iterable<string, array{string, string}> a kind of document, and the sign its tax is posted with */
    public static function documents(): iterable
    {
        yield 'a sale' => ['out_invoice', '-'];
        yield 'a sale given back' => ['out_refund', ''];
        yield 'a receipt for a sale' => ['out_receipt', '-'];
        yield 'a purchase' => ['in_invoice', ''];
        yield 'a purchase given back' => ['in_refund', '-'];
        yield 'a receipt for a purchase' => ['in_receipt', ''];
    }

    #[Test]
    #[DataProvider('documents')]
    public function a_base_reads_the_same_whichever_way_the_release_writes_it(string $type, string $posted): void
    {
        [$connection, $company] = $this->connection();
        $odooId = $this->invoice($connection, $company, $type);
        $resolver = new ReferenceResolver($connection->id);
        $mapper = new InvoiceTaxMapper;

        $line = static fn (int $id, array $asTheReleaseHasIt): array => [
            'id' => $id, 'move_id' => [$odooId, 'DOC'], 'tax_line_id' => [410, 'VAT 5%'], 'balance' => $posted.'5.000000',
            'amount_currency' => $posted.'5.000000', 'write_date' => '2026-01-01 00:00:00', ...$asTheReleaseHasIt,
        ];
        $lines = [
            'from Odoo 19 on, signed as the line is' => $line(21, ['tax_base_amount' => $posted.'100.000000']),
            'Odoo 15 to 18, as the document reads' => $line(22, ['tax_base_amount' => '100.000000', 'tax_tag_invert' => $posted === '-']),
            'Odoo 14, the same' => $line(23, ['tax_base_amount' => '100.000000', 'exclude_from_invoice_tab' => true]),
        ];

        $mapper->preload(array_values($lines), $resolver);

        foreach ($lines as $release => $record) {
            $row = (array) $mapper->map($record, $connection, $resolver);

            $this->assertSame(['100.000000', '5.000000'], [$row['base_amount_company'], $row['tax_amount_company']], $release);
        }
    }

    /** What was copied before a line said which part it is cannot be told from here. Odoo is asked again. */
    #[Test]
    public function tax_lines_are_read_again_where_their_base_may_have_been_told_wrong_and_nowhere_else(): void
    {
        [$inParts, $company, , $older] = $this->seedTwoConnections();
        $neither = tap($older->replicate()->forceFill(['name' => 'Third account', 'base_url' => 'https://third-account.odoo.com']))->save();
        $documentId = DB::table('invoices')->where('odoo_id', $this->invoice($inParts, $company, 'in_invoice'))->value('id');

        foreach ([801 => '3.000', 802 => '2.000'] as $odooId => $amount) {
            DB::table('invoice_taxes')->insert([
                'odoo_connection_id' => $inParts->id, 'odoo_id' => $odooId, 'invoice_id' => $documentId, 'move_odoo_id' => 1, 'company_id' => $company->id,
                'tax_odoo_id' => 410, 'name' => 'VAT 5%', 'base_amount_company' => '100.000', 'tax_amount_company' => $amount, 'tax_amount' => $amount,
                'currency_code' => 'KWD', 'move_type' => 'in_invoice', 'move_state' => 'posted', 'invoice_date' => '2026-01-01', 'sign' => 1,
            ]);
        }

        foreach ([[$inParts, []], [$older, ['tax_tag_invert' => ['type' => 'boolean']]], [$neither, []]] as [$account, $fields]) {
            OdooCapability::query()->create([
                'odoo_connection_id' => $account->id, 'model' => 'account.move.line', 'available' => true, 'readable' => true,
                'fields' => ['id' => ['type' => 'integer'], ...$fields], 'probed_at' => now(),
            ]);

            foreach (['invoice_taxes', 'invoice_items'] as $step) {
                SyncCheckpoint::query()->create([
                    'odoo_connection_id' => $account->id, 'model' => 'account.move.line', 'step_key' => $step,
                    'cursor_write_date' => now(), 'backfill_complete' => true, 'full_import_completed_at' => now(),
                ]);
            }
        }

        $upgrade = require database_path('migrations/2027_04_08_092000_which_part_of_a_tax_a_line_is.php');
        $upgrade->down();
        $upgrade->up();

        $again = SyncCheckpoint::query()->where('backfill_complete', false)->whereNull('cursor_write_date')->whereNull('full_import_completed_at')->get();
        $this->assertSame(['invoice_taxes'], $again->pluck('step_key')->unique()->values()->all());
        $this->assertEqualsCanonicalizing([$inParts->id, $older->id], $again->pluck('odoo_connection_id')->all());
        $this->assertSame(4, SyncCheckpoint::query()->where('backfill_complete', true)->whereNotNull('cursor_write_date')->count());
    }

    #[Test]
    public function the_demo_dataset_taxes_two_countries_differently(): void
    {
        $path = storage_path('framework/testing/tax-'.uniqid());

        try {
            $store = new FixtureStore($path);
            (new DemoDatasetGenerator($store, months: 2))->generate();

            $taxes = iterator_to_array($store->records('account.tax'));
            $companies = array_unique(array_map(fn (array $t) => $t['company_id'][0], $taxes));

            // Kuwait has no value added tax, so the Kuwaiti company has no sales tax to
            // apply. A dataset where both companies charge the same rate could never show a
            // report that applied one country's rate to another country's sales.
            $this->assertSame([2], array_values($companies));

            $rates = array_map(fn (array $t) => $t['amount'], $taxes);
            $this->assertContains('5.0', $rates);
            $this->assertContains('0.0', $rates, 'A zero-rated export is a tax, applied, at zero.');
        } finally {
            File::deleteDirectory($path);
        }
    }

    #[Test]
    public function a_zero_rated_sale_names_its_tax_and_posts_no_tax_line(): void
    {
        $path = storage_path('framework/testing/tax-'.uniqid());

        try {
            $store = new FixtureStore($path);
            (new DemoDatasetGenerator($store, months: 2))->generate();

            $zeroRatedMoves = [];
            $taxLineMoves = [];

            foreach ($store->records('account.move.line') as $line) {
                $move = is_array($line['move_id']) ? $line['move_id'][0] : $line['move_id'];

                if (in_array(411, $line['tax_ids'] ?? [], true)) {
                    $zeroRatedMoves[$move] = true;
                }

                if (($line['tax_line_id'] ?? false) !== false) {
                    $taxLineMoves[$move] = true;
                }
            }

            $this->assertNotEmpty($zeroRatedMoves, 'The dataset must contain zero-rated sales.');
            $this->assertSame(
                [],
                array_values(array_intersect_key($taxLineMoves, $zeroRatedMoves)),
                'Odoo posts no tax line for a tax that came to nothing, so neither does the dataset.',
            );
        } finally {
            File::deleteDirectory($path);
        }
    }

    /** @return array{0: OdooConnection, 1: Company} */
    private function connection(): array
    {
        [$connection, $company] = $this->seedCompanies();

        return [$connection, $company];
    }

    /** The Odoo id of a mirrored document, which is all the mappers look it up by. */
    private function invoice(OdooConnection $connection, Company $company, string $type = 'out_invoice'): int
    {
        $odooId = DB::table('invoices')->max('odoo_id') + 30001;

        DB::table('invoices')->insert([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => 'INV/'.$odooId,
            'move_type' => $type,
            'state' => 'posted',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'invoice_date' => '2026-01-01',
            'date' => '2026-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $odooId;
    }
}
