<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Two figures on one card, read on two different tax bases.
 *
 * The customer card shows what a customer ordered in the period beside what they were invoiced
 * in it. The ordered figure has always followed the global tax switch — `amount_untaxed` when
 * the reader asks to exclude tax, `amount_total` when they ask to include it. The invoiced
 * figure did not: it read `amount_total_signed`, which is tax-inclusive, always.
 *
 * So with the switch on its default setting a reader saw 100.000 ordered against 105.000
 * invoiced and had every reason to conclude the customer had been billed more than they
 * ordered. Nothing on the card said one figure carried tax and the other did not. The supplier
 * card did the same thing with committed against billed.
 *
 * Odoo stores both bases on the invoice, signed into the company's books:
 * `amount_untaxed_signed` and `amount_total_signed`. There was never anything to compute — only
 * a column to choose, and the switch to read before choosing it.
 *
 * Cash is deliberately left out of the switch. A payment of 105.000 is 105.000 whatever basis
 * the reader is asking about, and so is a residual: the customer owes the tax too. §11 forbids
 * applying the switch where it does not belong, and a cash movement is where it does not.
 */
final class InvoicedTaxBasisTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->company = $first->id;

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 4100,
            'company_id' => $this->company,
            'name' => 'Rumaithiya Pharmacy',
            'display_name' => 'Rumaithiya Pharmacy',
            'is_company' => true,
            'commercial_partner_odoo_id' => null,
            'is_customer' => true,
            'is_supplier' => true,
            'active' => true,
        ]);

        // Ordered 100.000 net, 5.000 tax, 105.000 gross.
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9400,
            'company_id' => $this->company,
            'name' => 'SO-TAX',
            'partner_odoo_id' => 4100,
            'commercial_partner_odoo_id' => 4100,
            'partner_name' => 'Rumaithiya Pharmacy',
            'date_order' => '2026-06-05 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '100.000',
            'amount_tax' => '5.000',
            'amount_total' => '105.000',
            'synced_at' => now(),
        ]);

        // Invoiced for exactly the same trade, so any difference between the two figures on the
        // card is a difference of basis and nothing else.
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9410,
            'company_id' => $this->company,
            'name' => 'INV-TAX',
            'partner_odoo_id' => 4100,
            'commercial_partner_odoo_id' => 4100,
            'partner_name' => 'Rumaithiya Pharmacy',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-05',
            'invoice_date_due' => '2026-07-05',
            'date' => '2026-06-05',
            'amount_untaxed' => '100.000',
            'amount_tax' => '5.000',
            'amount_total' => '105.000',
            'amount_residual' => '105.000',
            'amount_untaxed_signed' => '100.000',
            'amount_total_signed' => '105.000',
            'amount_residual_signed' => '105.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'synced_at' => now(),
        ]);

        PurchaseOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9420,
            'company_id' => $this->company,
            'name' => 'PO-TAX',
            'partner_odoo_id' => 4100,
            'partner_name' => 'Rumaithiya Pharmacy',
            'date_order' => '2026-06-05 09:00:00',
            'date_planned' => '2026-06-19 09:00:00',
            'state' => 'purchase',
            'receipt_status' => 'pending',
            'invoice_status' => 'to invoice',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '200.000',
            'amount_tax' => '10.000',
            'amount_total' => '210.000',
            'synced_at' => now(),
        ]);

        // A vendor bill is an invoice with the sign the other way round, which is why the
        // supplier directory negates it once at the aggregate.
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 9430,
            'company_id' => $this->company,
            'name' => 'BILL-TAX',
            'partner_odoo_id' => 4100,
            'commercial_partner_odoo_id' => 4100,
            'partner_name' => 'Rumaithiya Pharmacy',
            'move_type' => 'in_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-05',
            'invoice_date_due' => '2026-07-05',
            'date' => '2026-06-05',
            'amount_untaxed' => '200.000',
            'amount_tax' => '10.000',
            'amount_total' => '210.000',
            'amount_residual' => '210.000',
            'amount_untaxed_signed' => '-200.000',
            'amount_total_signed' => '-210.000',
            'amount_residual_signed' => '-210.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'synced_at' => now(),
        ]);
    }

    #[Test]
    public function excluding_tax_the_customer_card_shows_both_figures_without_tax(): void
    {
        $body = $this->read('/api/v1/customers/'.$this->identity(4100), tax: 'excluding_tax');

        self::assertSame('100.000', $body['data']['window']['revenue']['value']);

        // Before this change: 105.000, because the invoiced figure read the gross column
        // whatever the reader asked for. A card that shows 100 ordered and 105 invoiced for one
        // trade reads as an overbilling, and it was a difference of tax basis.
        self::assertSame('100.000', $body['data']['window']['invoiced']['value']);
    }

    #[Test]
    public function including_tax_the_customer_card_shows_both_figures_with_tax(): void
    {
        $body = $this->read('/api/v1/customers/'.$this->identity(4100), tax: 'including_tax');

        self::assertSame('105.000', $body['data']['window']['revenue']['value']);
        self::assertSame('105.000', $body['data']['window']['invoiced']['value']);
    }

    #[Test]
    public function the_supplier_card_reads_its_two_figures_on_one_basis_too(): void
    {
        $net = $this->read('/api/v1/suppliers/'.$this->identity(4100), tax: 'excluding_tax');

        self::assertSame('200.000', $net['data']['window']['committed']['value']);
        self::assertSame('200.000', $net['data']['window']['billed']['value']);

        $gross = $this->read('/api/v1/suppliers/'.$this->identity(4100), tax: 'including_tax');

        self::assertSame('210.000', $gross['data']['window']['committed']['value']);
        self::assertSame('210.000', $gross['data']['window']['billed']['value']);
    }

    #[Test]
    public function the_finance_revenue_card_reads_one_tax_basis(): void
    {
        // The revenue card publishes net invoiced sales beside credit notes issued
        // (KpiService::finance(), 'revenue'). Seeded so the period's invoicing is a round
        // 10,000.000 net / 10,500.000 gross and the credits against it 1,000.000 / 1,050.000:
        // the existing INV-TAX of 100.000 net plus this 9,900.000 one.
        $this->invoice(9440, 'INV-TAX-2', 'out_invoice', '9900.000', '495.000', '10395.000', '9900.000', '10395.000');
        $this->invoice(9450, 'CN-TAX', 'out_refund', '1000.000', '50.000', '1050.000', '-1000.000', '-1050.000');

        $excl = $this->finance('excluding_tax');

        self::assertSame('9000.000', $excl['net_invoiced_sales']);
        self::assertSame('1000.000', $excl['credit_notes']);

        // Before this change the credit-note tile read ABS(amount_untaxed_signed) whatever the
        // reader asked for, so including tax the card showed 9,450.000 beside 1,000.000 and the
        // owner's gross-up came to 10,450.000 — fifty dinars short of any real quantity.
        $incl = $this->finance('including_tax');

        self::assertSame('9450.000', $incl['net_invoiced_sales']);
        self::assertSame('1050.000', $incl['credit_notes']);

        // The property that makes the card readable: on whichever basis is selected, the two
        // tiles add back to the period's gross invoicing before credits.
        self::assertSame(
            '10000.000',
            bcadd($excl['net_invoiced_sales'], $excl['credit_notes'], 3),
            'Excluding tax, net invoiced sales plus credit notes is not the period\'s invoicing.',
        );
        self::assertSame(
            '10500.000',
            bcadd($incl['net_invoiced_sales'], $incl['credit_notes'], 3),
            'Including tax, net invoiced sales plus credit notes is not the period\'s invoicing.',
        );
    }

    #[Test]
    public function cash_and_what_is_still_owed_do_not_move_with_the_switch(): void
    {
        // The whole invoice is unpaid, so the open balance is the gross 105.000 on either
        // setting: a customer owes the tax as much as the goods. Netting it down to 100.000
        // would understate the receivable by the tax, which is §11's "do not apply the switch
        // inappropriately" in its most expensive form — a figure someone chases money against.
        foreach (['excluding_tax', 'including_tax'] as $basis) {
            $body = $this->read('/api/v1/customers/'.$this->identity(4100), tax: $basis);

            self::assertSame(
                '105.000',
                $body['data']['open_balance']['value'],
                'The open balance moved with the tax switch on '.$basis.'.',
            );
        }
    }

    /** @return array<string, mixed> */
    /**
     * A counterparty identity as the API spells it: `<connectionId>:<odooId>`.
     *
     * The id was the bare Odoo commercial-partner id until the identity became a pair, and an
     * assertion on that bare id could not fail on a cross-account merge, because the merged row
     * carried the same id as the correct one. Naming the account is what makes it able to.
     */
    /**
     * The finance revenue card's two money tiles, as the endpoint serves them.
     *
     * @return array<string, string>
     */
    private function finance(string $tax): array
    {
        $user = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
        ], [$this->company]);

        $response = $this->actingAs($user)->getJson(
            '/api/v1/finance?range=custom&start=2026-06-01&end=2026-06-30&tax_basis='.$tax
        );

        $response->assertOk();

        $revenue = $response->json('data.revenue');

        return [
            'net_invoiced_sales' => $revenue['net_invoiced_sales']['value'],
            'credit_notes' => $revenue['credit_notes']['value'],
        ];
    }

    /** One posted customer document in the seeded company, in KWD at parity. */
    private function invoice(
        int $odooId,
        string $name,
        string $moveType,
        string $untaxed,
        string $tax,
        string $total,
        string $untaxedSigned,
        string $totalSigned,
    ): void {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->company,
            'name' => $name,
            'partner_odoo_id' => 4100,
            'commercial_partner_odoo_id' => 4100,
            'partner_name' => 'Rumaithiya Pharmacy',
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-05',
            'invoice_date_due' => '2026-07-05',
            'date' => '2026-06-05',
            'amount_untaxed' => $untaxed,
            'amount_tax' => $tax,
            'amount_total' => $total,
            'amount_residual' => $total,
            'amount_untaxed_signed' => $untaxedSigned,
            'amount_total_signed' => $totalSigned,
            'amount_residual_signed' => $totalSigned,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'synced_at' => now(),
        ]);
    }

    private function identity(int $odooId): string
    {
        return $this->connectionId.':'.$odooId;
    }

    private function read(string $path, string $tax): array
    {
        $user = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS,
            Permissions::PURCHASES_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES,
        ], [$this->company]);

        $response = $this->actingAs($user)->getJson(
            $path.'?range=custom&start=2026-06-01&end=2026-06-30&tax_basis='.$tax
        );

        $response->assertOk();

        return $response->json();
    }
}
