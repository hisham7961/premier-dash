<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Models\CurrencyRate;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\SalesOrder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * How the customer list adds money up, and what it refuses to add.
 *
 * The list has to rank every customer in the window before it can cut a page, because the
 * richest customer is not findable from a page. How it builds those totals depends on whether
 * anything needs converting, and that is what these tests pin.
 *
 * Where the whole scope is already in the reporting currency there is no rate to look up, so
 * the database sums one row per customer. Where a foreign currency is present the sum has to
 * be grouped by (customer, currency, day, company) and folded in PHP, because a rate belongs
 * to a currency, a date and a company. Both produce identical figures; the second produces
 * them from far more rows, which is why the first exists at all. {@see
 * CustomerDirectoryTest} is the all-dinar ledger and therefore already covers the fast path's
 * arithmetic; this covers the converting one, and the two rules that keep the fast path from
 * being taken when it would lie.
 *
 * June 2026. The Kuwaiti company keeps its books in dinars, the Gulf company in dirhams, and
 * the rate on the 5th is 12.25 dirhams to the dinar.
 *
 *   Crescent Hospital   (partner 3000)
 *     SO-A  Kuwait  1,000.000 KWD   05 Jun
 *     SO-B  Gulf    1,225.00  AED   05 Jun   = 100.000 KWD
 *     INV-B Gulf      612.50  AED residual   =  50.000 KWD
 *   Marina Clinic       (partner 4000)
 *     SO-C  Kuwait    500.000 KWD   05 Jun
 *     INV-C Kuwait    200.000 KWD residual
 *
 * So Crescent is the richer customer at 1,100.000 KWD with 50.000 open, and Marina follows at
 * 500.000 with 200.000 open.
 */
final class CustomerMoneyGroupingTest extends TestCase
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

        $this->partner(3000, 'Crescent Hospital');
        $this->partner(4000, 'Marina Clinic');

        $this->order('SO-A', 3000, $this->kuwait, '1000.000', 'KWD');
        $this->order('SO-B', 3000, $this->gulf, '1225.00', 'AED');
        $this->order('SO-C', 4000, $this->kuwait, '500.000', 'KWD');

        $this->invoice('INV-B', 3000, $this->gulf, '612.50', 'AED');
        $this->invoice('INV-C', 4000, $this->kuwait, '200.000', 'KWD');
    }

    #[Test]
    public function a_customer_who_buys_in_two_currencies_has_one_converted_total(): void
    {
        $this->rate('12.25');

        $rows = $this->list();

        self::assertCount(2, $rows);
        self::assertSame($this->identity(3000), $rows[0]['id']);
        self::assertSame(
            '1100.000',
            $rows[0]['revenue']['value'],
            '1,000.000 KWD plus 1,225.00 AED at 12.25 to the dinar.',
        );
        self::assertSame('50.000', $rows[0]['open_balance']['value'], '612.50 AED at 12.25.');
        self::assertSame($this->identity(4000), $rows[1]['id']);
        self::assertSame('500.000', $rows[1]['revenue']['value']);
        self::assertSame('200.000', $rows[1]['open_balance']['value']);
    }

    #[Test]
    public function a_missing_rate_leaves_that_customer_unavailable_rather_than_short(): void
    {
        // No rate is recorded at all. Crescent's dirhams cannot be priced, so its total is
        // withheld; Marina's dinars need no rate and its total is unaffected. A list that
        // reported Crescent as 1,000.000 would be ranking it on the half of its trade that
        // happened to be convertible.
        $rows = $this->list();

        $byId = array_column($rows, null, 'id');

        self::assertSame('unavailable', $byId[$this->identity(3000)]['revenue']['state']);
        self::assertSame('missing_exchange_rate', $byId[$this->identity(3000)]['revenue']['reason']);
        self::assertSame('ok', $byId[$this->identity(4000)]['revenue']['state']);
        self::assertSame('500.000', $byId[$this->identity(4000)]['revenue']['value']);
    }

    #[Test]
    public function an_amount_with_no_currency_code_is_not_read_as_the_reporting_currency(): void
    {
        // The rule the fast path turns on: a scope may be summed in the database only when
        // every code in it is the reporting currency, and a blank code is not one. Treating it
        // as one would be an exchange rate of 1.0 asserted on no evidence, which is the single
        // thing CurrencyConverter never does.
        //
        // The scope is the Kuwaiti company alone, so the only codes in it are KWD and the
        // blank. With a foreign currency also present the fold would run for that reason
        // instead and this would pass whatever the blank was taken to mean.
        $this->order('SO-D', 4000, $this->kuwait, '750.000', '');

        $byId = array_column($this->list(companyIds: [$this->kuwait]), null, 'id');

        self::assertSame(
            'unavailable',
            $byId[$this->identity(4000)]['revenue']['state'],
            'Marina has 500.000 in dinars and 750.000 in nothing; 1,250.000 would be a guess.',
        );
        self::assertSame('missing_exchange_rate', $byId[$this->identity(4000)]['revenue']['reason']);
        self::assertSame(
            '1000.000',
            $byId[$this->identity(3000)]['revenue']['value'],
            'Crescent is unaffected, and in this scope its Gulf order is out of sight.',
        );
    }

    #[Test]
    public function the_balance_column_is_right_on_a_page_that_is_not_the_first(): void
    {
        // Ranking by revenue builds revenue for every customer in the window and the open
        // balance only for the page, so a page that is not the first is where that would show
        // up as a blank or as the wrong customer's figure.
        $this->rate('12.25');

        $second = $this->list(query: '&per_page=1&page=2');

        self::assertCount(1, $second);
        self::assertSame($this->identity(4000), $second[0]['id']);
        self::assertSame('500.000', $second[0]['revenue']['value']);
        self::assertSame('200.000', $second[0]['open_balance']['value']);
    }

    #[Test]
    public function ranking_by_open_balance_builds_the_balance_for_everyone_and_revenue_for_the_page(): void
    {
        // The mirror image: Marina owes more than Crescent, so sorting by balance reverses the
        // order, and revenue must still be correct on the page that results.
        $this->rate('12.25');

        $rows = $this->list(query: '&sort=balance');

        self::assertSame($this->identity(4000), $rows[0]['id']);
        self::assertSame('200.000', $rows[0]['open_balance']['value']);
        self::assertSame('500.000', $rows[0]['revenue']['value']);
        self::assertSame($this->identity(3000), $rows[1]['id']);
        self::assertSame('50.000', $rows[1]['open_balance']['value']);
        self::assertSame('1100.000', $rows[1]['revenue']['value']);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param  list<int>|null  $companyIds  the companies the reader may see; both by default
     * @return list<array<string, mixed>>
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

    private function list(string $query = '', ?array $companyIds = null): array
    {
        $user = $this->userWith(
            [Permissions::SALES_VIEW_CUSTOMERS, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::REPORTS_VIEW_COMBINED],
            $companyIds ?? [$this->kuwait, $this->gulf],
        );

        $response = $this->actingAs($user)->getJson(
            $this->acrossCompanies('/api/v1/customers?range=custom&start=2026-06-01&end=2026-06-30'.$query),
        );

        $response->assertOk();

        return $response->json('data');
    }

    private function partner(int $odooId, string $name): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->kuwait,
            'name' => $name,
            'display_name' => $name,
            'is_company' => true,
            'commercial_partner_odoo_id' => null,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
        ]);
    }

    private function order(string $number, int $partnerOdooId, int $companyId, string $amount, string $currency): void
    {
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'state' => 'sale',
            'date_order' => CarbonImmutable::parse('2026-06-05 09:00:00'),
            'amount_untaxed' => $amount,
            'amount_tax' => '0.000',
            'amount_total' => $amount,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'invoice_status' => 'invoiced',
        ]);
    }

    private function invoice(string $number, int $partnerOdooId, int $companyId, string $residual, string $currency): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'partial',
            'invoice_date' => '2026-06-05',
            'invoice_date_due' => '2026-07-05',
            'date' => '2026-06-05',
            'amount_untaxed' => $residual,
            'amount_tax' => '0.000',
            'amount_total' => $residual,
            'amount_total_signed' => $residual,
            'amount_residual' => $residual,
            'amount_residual_signed' => $residual,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
        ]);
    }

    /**
     * Odoo keeps rates relative to each company's own functional currency, so the dirham
     * against the dinar and the dinar against the dirham are both recorded.
     */
    private function rate(string $rate): void
    {
        foreach ([['AED', 'KWD', $rate], ['KWD', 'AED', (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp)]] as [$currency, $base, $value]) {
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
}
