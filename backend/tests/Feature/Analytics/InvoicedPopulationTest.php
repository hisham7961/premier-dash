<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Models\Invoice;
use App\Models\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One word, one population.
 *
 * "Invoiced sales" is published twice: on the finance card as the dashboard's own figure, and on
 * every customer profile as what that customer was invoiced in the period. They were computed over
 * different sets of Odoo document types — `['out_invoice','out_refund']` on the dashboard, all
 * three of `Invoice::CUSTOMER_TYPES` in the customer directory — so on an estate that issues sales
 * receipts the sum of the customer figures exceeded the dashboard's by the receipts, with nothing
 * on either screen saying why. No single figure was wrong against its own definition; there were
 * two definitions under one word, and an accountant spends an afternoon on that.
 *
 * `Invoice::INVOICED_SALES_TYPES` now names the set once. `CUSTOMER_TYPES` keeps its own job —
 * deciding whether a document is a customer document at all, which a receipt is, and which is why
 * receipts are in the tax reports, the reconciliation and the Reports Centre's `invoiced_total`.
 */
final class InvoicedPopulationTest extends TestCase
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
            'odoo_id' => 4200,
            'company_id' => $this->company,
            'name' => 'Salmiya Counter',
            'display_name' => 'Salmiya Counter',
            'is_company' => true,
            'commercial_partner_odoo_id' => null,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
        ]);
    }

    #[Test]
    public function one_word_one_population(): void
    {
        // One invoice, one credit note against it, and one sales receipt, all for one customer
        // in one period. Before this change the dashboard read 800.000 and the customer profile
        // 1,200.000 — the receipt's 400.000 of difference.
        $this->invoice(9500, 'INV-P1', 'out_invoice', '1000.000');
        $this->invoice(9501, 'CN-P1', 'out_refund', '-200.000');
        $this->invoice(9502, 'RCPT-P1', 'out_receipt', '400.000');

        $dashboard = $this->read('/api/v1/finance')['data']['revenue']['net_invoiced_sales']['value'];
        $profile = $this->read('/api/v1/customers/'.$this->connectionId.':4200')['data']['window']['invoiced']['value'];

        self::assertSame('800.000', $dashboard);
        self::assertSame($dashboard, $profile,
            'the customer profile and the dashboard counted different document types under one word');
    }

    /**
     * And the receipt is still a customer document, because it is one.
     *
     * The fix is a second name for a second question, not a narrowing of the first: a tax report
     * or a reconciliation that stopped reading receipts would be the defect this one sits beside.
     */
    #[Test]
    public function a_receipt_is_still_a_customer_document(): void
    {
        self::assertContains('out_receipt', Invoice::CUSTOMER_TYPES);
        self::assertNotContains('out_receipt', Invoice::INVOICED_SALES_TYPES);
        self::assertSame(
            [],
            array_diff(Invoice::INVOICED_SALES_TYPES, Invoice::CUSTOMER_TYPES),
            'invoiced sales must be a subset of the customer documents',
        );
    }

    /** @return array<string, mixed> */
    private function read(string $path): array
    {
        $user = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_RECEIVABLES,
        ], [$this->company]);

        return $this->actingAs($user)
            ->getJson($path.'?range=custom&start=2026-06-01&end=2026-06-30')
            ->assertOk()
            ->json();
    }

    private function invoice(int $odooId, string $name, string $moveType, string $untaxedSigned): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->company,
            'name' => $name,
            'partner_odoo_id' => 4200,
            'commercial_partner_odoo_id' => 4200,
            'partner_name' => 'Salmiya Counter',
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-12',
            'invoice_date_due' => '2026-07-12',
            'date' => '2026-06-12',
            'amount_untaxed' => ltrim($untaxedSigned, '-'),
            'amount_tax' => '0.000',
            'amount_total' => ltrim($untaxedSigned, '-'),
            'amount_residual' => ltrim($untaxedSigned, '-'),
            'amount_untaxed_signed' => $untaxedSigned,
            'amount_total_signed' => $untaxedSigned,
            'amount_residual_signed' => $untaxedSigned,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'synced_at' => now(),
        ]);
    }
}
