<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A record row says how many places its currency is written in — AUD/money-rates.
 *
 * The KPI path has always served the precision beside the figure: `Metric::jsonSerialize()`
 * emits `decimals` from `CurrencyPrecision::for()`, which is why the dashboard, analytics and
 * outlook screens print a dirham to two places and a dinar to three. The record registers did
 * not, so both clients hard-coded the owner's home-currency scale — 45 occurrences of
 * `:decimals="3"` across the Vue client, 27 of `decimals: 3` across the Flutter one — and every
 * AED, SAR, USD and EUR document in the registers an accountant reconciles against Odoo printed
 * with a third decimal the currency does not have.
 *
 * Nothing is rounded away by that: the amounts are exact decimal at scale six all the way, and
 * the clients pad rather than round. What it costs is that the dashboard row and the Odoo screen
 * do not read identically, and the platform's own API disagrees with itself about the same
 * currency.
 *
 * The honest fallback the clients have cannot work on a record row: the amount is emitted as a
 * bare string at the storage scale, so `decimalsOf('1234.500000')` answers six. The precision
 * has to be served, and this asserts that it is.
 */
final class InvoiceRegisterPrecisionTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connection = $connection;
        $this->company = $first;   // books in KWD
    }

    #[Test]
    public function each_row_carries_its_own_currencys_precision(): void
    {
        $this->invoice(2001, 'INV/2001', 'AED');
        $this->invoice(2002, 'INV/2002', 'KWD');

        $rows = $this->actingAs($this->reader())
            ->getJson('/api/v1/invoices')
            ->assertOk()
            ->json('data');

        $byNumber = array_column($rows, null, 'number');

        self::assertSame(2, $byNumber['INV/2001']['currency_decimals'], 'a dirham has two places');
        self::assertSame(3, $byNumber['INV/2002']['currency_decimals'], 'a dinar has three');

        // In the same response, from the same presenter: a client cannot read the scale off the
        // amount, which is served at the storage scale of six whatever the currency.
        self::assertSame('1234.500000', $byNumber['INV/2001']['amount_total']);
        self::assertSame('1234.500000', $byNumber['INV/2002']['amount_total']);
    }

    #[Test]
    public function one_invoices_own_page_carries_it_too(): void
    {
        $invoice = $this->invoice(2003, 'INV/2003', 'AED');

        $row = $this->actingAs($this->reader())
            ->getJson('/api/v1/invoices/'.$invoice->id)
            ->assertOk()
            ->json('data');

        self::assertSame(2, $row['currency_decimals']);
    }

    private function invoice(int $odooId, string $name, string $currency): Invoice
    {
        return Invoice::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'name' => $name,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_odoo_id' => 3000,
            'commercial_partner_odoo_id' => 3000,
            'partner_name' => 'A Counterparty',
            'invoice_date' => '2026-06-15',
            'date' => '2026-06-15',
            'invoice_date_due' => '2026-07-10',
            'currency_code' => $currency,
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '1234.5',
            'amount_tax' => '0',
            'amount_total' => '1234.5',
            'amount_residual' => '1234.5',
            'amount_untaxed_signed' => '1234.5',
            'amount_total_signed' => '1234.5',
            'amount_residual_signed' => '1234.5',
            'synced_at' => now(),
        ]);
    }

    private function reader(): User
    {
        return $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::DASHBOARD_VIEW],
            [$this->company->id],
        );
    }
}
