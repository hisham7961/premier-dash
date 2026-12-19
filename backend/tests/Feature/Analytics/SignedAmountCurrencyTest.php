<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Models\CurrencyRate;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An invoice raised in one currency by a company whose books are in another.
 *
 * This is the ordinary case that no fixture in this project could express. Odoo stores two
 * totals on every invoice: `amount_total` in the currency the document was written in, and
 * `amount_total_signed` already converted into the company's own functional currency — which
 * `database/migrations/2026_01_01_000600_create_accounting_tables.php:78` says in as many
 * words: "*_signed are in company currency". The two are the same number only when the
 * document happens to be in the company's own currency, which every existing fixture arranged
 * by setting `currency_code` and `company_currency_code` to the same value.
 *
 * The customer and supplier lists summed the *signed* column and told the converter it was in
 * the *document's* currency. So a Dubai entity billing a Kuwaiti hospital in dinars had its
 * dirham total read as dinars and then converted from dinars again — every figure on the
 * screen out by the exchange rate, in the direction that flatters. `FinanceMetrics` has
 * always paired the same columns with `company_currency_code`, so the dashboard and the
 * customer list disagreed, and the customer list was the one that was wrong.
 *
 * June 2026, 12.25 dirhams to the dinar. The Gulf company keeps its books in dirhams and
 * bills Crescent Hospital in dinars:
 *
 *   INV-X   100.000 KWD invoiced, of which 40.000 KWD is still open
 *           = 1,225.000 AED and 490.000 AED as Odoo records them in the books
 *
 * Read in dinars, the answers are 100.000 and 40.000. Read the way the lists read them, they
 * were 1,225.000 and 490.000 — twelve times the money, under the customer's name.
 */
final class SignedAmountCurrencyTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $kuwait;

    private int $gulf;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->kuwait = $first->id;
        $this->gulf = $second->id;

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 3000,
            'company_id' => $this->kuwait,
            'name' => 'Crescent Hospital',
            'display_name' => 'Crescent Hospital',
            'is_company' => true,
            'commercial_partner_odoo_id' => null,
            'is_customer' => true,
            'is_supplier' => true,
            'active' => true,
        ]);

        // An order, because the list ranks customers by what they ordered and a customer with
        // no order is not on it. Its own totals are in the document's currency and were always
        // paired correctly, so it is scenery here rather than the subject.
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9000,
            'company_id' => $this->gulf,
            'name' => 'SO-X',
            'partner_odoo_id' => 3000,
            'commercial_partner_odoo_id' => 3000,
            'partner_name' => 'Crescent Hospital',
            'date_order' => '2026-06-05 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'AED',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
            'amount_total' => '100.000',
            'synced_at' => now(),
        ]);

        // One dinar invoice, from the company whose books are in dirhams.
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9100,
            'company_id' => $this->gulf,
            'name' => 'INV-X',
            'partner_odoo_id' => 3000,
            'commercial_partner_odoo_id' => 3000,
            'partner_name' => 'Crescent Hospital',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'partial',
            'invoice_date' => '2026-06-05',
            'invoice_date_due' => '2026-07-05',
            'date' => '2026-06-05',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
            'amount_total' => '100.000',
            'amount_residual' => '40.000',
            // The same two amounts as the books hold them: dirhams, not dinars.
            'amount_untaxed_signed' => '1225.000',
            'amount_total_signed' => '1225.000',
            'amount_residual_signed' => '490.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'AED',
            'rate_to_company' => '12.25',
            'synced_at' => now(),
        ]);

        foreach ([['AED', 'KWD', '12.25'], ['KWD', 'AED', (string) BigDecimal::one()->dividedBy('12.25', 12, RoundingMode::HalfUp)]] as [$currency, $base, $value]) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'currency_code' => $currency,
                'base_currency_code' => $base,
                'rate_date' => '2026-06-05',
                'rate' => $value,
                'inverse_rate' => (string) BigDecimal::one()->dividedBy($value, 12, RoundingMode::HalfUp),
                'source' => 'test',
            ]);
        }
    }

    #[Test]
    public function a_dinar_invoice_from_a_dirham_company_is_one_hundred_dinars(): void
    {
        $row = $this->customer();

        self::assertSame(
            '100.000',
            $row['invoiced']['value'],
            'The books hold 1,225.000 dirhams for this invoice. In dinars that is 100.000.',
        );
        self::assertSame('40.000', $row['open_balance']['value'], '490.000 dirhams of it is still open.');

        // The list builds the same balance by a different route — a grouped fold in PHP rather
        // than one sum — and the two have to land on the same figure.
        self::assertSame('40.000', $this->listedBalance(), 'the list and the page read one balance');
    }

    #[Test]
    public function the_same_invoice_read_in_dirhams_is_the_figure_the_books_hold(): void
    {
        // The other direction, which is the one that proves the conversion is happening rather
        // than the column simply being read raw: asked in dirhams, the answer is the dirham
        // figure Odoo already computed, to the fils.
        $row = $this->customer('&currency=AED');

        self::assertSame('1225.00', $row['invoiced']['value'], 'the dirham takes two decimals, the dinar three');
        self::assertSame('490.00', $row['open_balance']['value']);
    }

    #[Test]
    public function the_customer_list_and_the_dashboard_agree_on_the_same_invoice(): void
    {
        // The reason this matters more than the arithmetic: `FinanceMetrics` reads the signed
        // column against `company_currency_code` and always has, so the dashboard was right
        // while the customer list was twelve times out. Two screens, one invoice, and an owner
        // with no way to know which to believe. They are compared here directly so that a
        // future change to either one cannot quietly part them again.
        $user = $this->userWith(
            [
                Permissions::SALES_VIEW_CUSTOMERS,
                Permissions::FINANCE_VIEW_RECEIVABLES,
                Permissions::FINANCE_VIEW,
                Permissions::REPORTS_VIEW_COMBINED,
            ],
            [$this->kuwait, $this->gulf],
        );

        $invoiced = $this->actingAs($user)
            ->getJson($this->acrossCompanies('/api/v1/finance?range=custom&start=2026-06-01&end=2026-06-30'))
            ->assertOk()
            ->json('data.revenue.net_invoiced_sales.value');

        self::assertSame('100.000', $invoiced, 'the finance screen has always read this column correctly');
        self::assertSame($invoiced, $this->customer()['invoiced']['value'], 'and the customer list now agrees');
    }

    #[Test]
    public function the_supplier_list_reads_the_same_column_the_same_way(): void
    {
        // The identical pairing existed twice more, in `SupplierDirectory`. A bill is the same
        // shape of record with the sign the other way round, so the same invoice above, read
        // as a purchase, has to come back as the same magnitude.
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9200,
            'company_id' => $this->gulf,
            'name' => 'BILL-X',
            'partner_odoo_id' => 3000,
            'commercial_partner_odoo_id' => 3000,
            'partner_name' => 'Crescent Hospital',
            'move_type' => 'in_invoice',
            'state' => 'posted',
            'payment_state' => 'partial',
            'invoice_date' => '2026-06-05',
            'invoice_date_due' => '2026-07-05',
            'date' => '2026-06-05',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
            'amount_total' => '100.000',
            'amount_residual' => '40.000',
            // A bill is signed negative in Odoo's convention, and the directory negates it back.
            'amount_untaxed_signed' => '-1225.000',
            'amount_total_signed' => '-1225.000',
            'amount_residual_signed' => '-490.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'AED',
            'rate_to_company' => '12.25',
            'synced_at' => now(),
        ]);

        PurchaseOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9300,
            'company_id' => $this->gulf,
            'name' => 'PO-X',
            'partner_odoo_id' => 3000,
            'partner_name' => 'Crescent Hospital',
            'state' => 'purchase',
            'date_order' => '2026-06-05 09:00:00',
            'date_planned' => '2026-06-19 09:00:00',
            'receipt_status' => 'pending',
            'invoice_status' => 'to invoice',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
            'amount_total' => '100.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'AED',
            'amount_untaxed_company' => '1225.000',
            'amount_total_company' => '1225.000',
            'rate_to_company' => '12.250000000000',
        ]);

        $user = $this->userWith(
            [Permissions::PURCHASES_VIEW, Permissions::FINANCE_VIEW_PAYABLES, Permissions::REPORTS_VIEW_COMBINED],
            [$this->kuwait, $this->gulf],
        );

        $rows = $this->actingAs($user)
            ->getJson($this->acrossCompanies('/api/v1/suppliers?range=custom&start=2026-06-01&end=2026-06-30'))
            ->assertOk()
            ->json('data');

        self::assertNotEmpty($rows, 'the supplier list returned nothing to check');
        self::assertSame('40.000', $rows[0]['open_payable']['value'], 'the list, through the grouped fold');

        $detail = $this->actingAs($user)
            ->getJson($this->acrossCompanies('/api/v1/suppliers/'.$this->identity(3000).'?range=custom&start=2026-06-01&end=2026-06-30'))
            ->assertOk()
            ->json('data');

        self::assertSame('100.000', $detail['window']['billed']['value'], 'the page, through one sum');
        self::assertSame('40.000', $detail['open_payable']['value']);
    }

    /**
     * The customer's own page: `invoiced` and `open_balance` are both signed-column figures.
     *
     * @return array<string, mixed>
     */
    /**
     * A counterparty identity as the API spells it: `<connectionId>:<odooId>`.
     *
     * The id was the bare Odoo commercial-partner id until the identity became a pair, and an
     * assertion on that bare id could not fail on a cross-account merge, because the merged row
     * carried the same id as the correct one. Naming the account is what makes it able to.
     */
    private function identity(int $odooId): string
    {
        return $this->connectionId.':'.$odooId;
    }

    private function customer(string $query = ''): array
    {
        $detail = $this->asReader()
            ->getJson($this->acrossCompanies('/api/v1/customers/'.$this->identity(3000).'?range=custom&start=2026-06-01&end=2026-06-30'.$query))
            ->assertOk()
            ->json('data');

        self::assertIsArray($detail, 'the customer page returned nothing to check');

        return ['invoiced' => $detail['window']['invoiced'], 'open_balance' => $detail['open_balance']];
    }

    /** The list, where `open_balance` comes down the other code path — the grouped fold. */
    private function listedBalance(string $query = ''): string
    {
        $rows = $this->asReader()
            ->getJson($this->acrossCompanies('/api/v1/customers?range=custom&start=2026-06-01&end=2026-06-30'.$query))
            ->assertOk()
            ->json('data');

        self::assertNotEmpty($rows, 'the customer list returned nothing to check');

        return (string) $rows[0]['open_balance']['value'];
    }

    private function asReader(): self
    {
        return $this->actingAs($this->userWith(
            [Permissions::SALES_VIEW_CUSTOMERS, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::REPORTS_VIEW_COMBINED],
            [$this->kuwait, $this->gulf],
        ));
    }
}
