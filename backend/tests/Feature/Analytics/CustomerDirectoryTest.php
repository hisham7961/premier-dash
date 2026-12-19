<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\SalesOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The customer surface, on a ledger small enough to add up by hand.
 *
 * June 2026, everything in KWD so nothing here depends on an exchange rate:
 *
 *   Orion Medical Centre      (Odoo partner 1000, a company)
 *     └── Orion Receiving Dock (partner 1001, commercial parent 1000)
 *        SO-1  6,000.000  05 Jun  billed to the centre
 *        SO-2  4,000.000  10 Jun  billed to the dock
 *        INV-1 6,000.000  residual 2,500.000
 *        PAY-1 1,500.000  20 Jun  PAID BY THE DOCK
 *   Zenith Polyclinic         (partner 2000, a company)
 *        SO-3  7,000.000  15 Jun
 *        INV-2 7,000.000  residual 0
 *        PAY-2 7,000.000  18 Jun
 *
 * Expected for Orion: revenue 10,000.000 over 2 orders, open balance 2,500.000, collected
 * 1,500.000. The dock is not a third customer; it is the same hospital's loading bay.
 *
 * The payment is the point of the second test. `payments` has no commercial partner column,
 * and the directory applied the commercial identity expression to it anyway, so every
 * request for a customer profile was answered with a 500: PostgreSQL has no such column.
 */
final class CustomerDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->partner(1000, 'Orion Medical Centre', isCompany: true);
        $this->partner(1001, 'Orion Receiving Dock', commercialParent: 1000);
        $this->partner(2000, 'Zenith Polyclinic', isCompany: true);

        $this->order('SO-1', 1000, '6000.000', '2026-06-05', commercialParent: 1000);
        $this->order('SO-2', 1001, '4000.000', '2026-06-10', commercialParent: 1000);
        $this->order('SO-3', 2000, '7000.000', '2026-06-15', commercialParent: 2000);

        $this->invoice('INV-1', 1000, '6000.000', '2500.000', '2026-06-05', commercialParent: 1000);
        $this->invoice('INV-2', 2000, '7000.000', '0.000', '2026-06-15', commercialParent: 2000);

        $this->payment('PAY-1', 1001, '1500.000', '2026-06-20');
        $this->payment('PAY-2', 2000, '7000.000', '2026-06-18');
    }

    #[Test]
    public function the_list_ranks_by_revenue_and_folds_contacts_into_one_customer(): void
    {
        $response = $this->actingAs($this->owner())->getJson($this->url());

        $response->assertOk();

        $rows = $response->json('data');

        self::assertCount(2, $rows, 'The dock is the same customer as the centre.');
        self::assertSame($this->identity(1000), $rows[0]['id']);
        self::assertSame('Orion Medical Centre', $rows[0]['name']);
        self::assertSame('10000.000', $rows[0]['revenue']['value']);
        self::assertSame(2, $rows[0]['orders']);
        self::assertSame('2500.000', $rows[0]['open_balance']['value']);
        self::assertSame($this->identity(2000), $rows[1]['id']);
        self::assertSame('7000.000', $rows[1]['revenue']['value']);
    }

    #[Test]
    public function a_profile_counts_a_payment_made_by_a_branch_contact(): void
    {
        $response = $this->actingAs($this->owner())->getJson($this->url('/'.$this->identity(1000)));

        $response->assertOk();

        self::assertSame('1500.000', $response->json('data.window.collected.value'));
        self::assertSame('10000.000', $response->json('data.window.revenue.value'));
        self::assertSame('2500.000', $response->json('data.open_balance.value'));
        self::assertSame(['PAY-1'], array_column($response->json('data.recent_payments'), 'reference'));
        self::assertSame(['SO-2', 'SO-1'], array_column($response->json('data.recent_orders'), 'number'));
    }

    /*
     * The two finance gates on this screen, triangulated.
     *
     * One customer's collections used to be reached through three different gates: the period
     * figure through none at all, the payment rows through `finance.view_receivables`, and the
     * same payments in the reports centre's register through `finance.view`. So a Sales viewer —
     * a role whose own description reads "No financial, cost or margin figures" — was handed the
     * money collected from a customer, while a reader who could already list every payment in
     * the company was refused that customer's rows.
     *
     * One gate now: `finance.view` for receipts, as the permission catalogue promises
     * ("Invoiced sales, collections and financial summaries"), and `finance.view_receivables`
     * for what is still outstanding ("Outstanding customer balances and ageing"). The two are
     * independent, which is what these three tests establish — each holds one and not the other.
     */
    #[Test]
    public function a_reader_of_customers_alone_is_given_no_collections_figure(): void
    {
        $reader = $this->userWith([Permissions::SALES_VIEW_CUSTOMERS], [$this->companyId]);

        $response = $this->actingAs($reader)->getJson($this->url('/'.$this->identity(1000)));

        $response->assertOk();
        self::assertSame('unavailable', $response->json('data.window.collected.state'));
        self::assertSame(Unavailable::NOT_PERMITTED, $response->json('data.window.collected.reason'));
        self::assertSame([], $response->json('data.recent_payments'));

        // The figure that is not gated on finance at all, so the refusal above is a gate and not
        // an empty screen.
        self::assertSame('10000.000', $response->json('data.window.revenue.value'));
    }

    #[Test]
    public function a_receivables_reader_is_given_the_balance_and_not_the_receipts(): void
    {
        $reader = $this->userWith(
            [Permissions::SALES_VIEW_CUSTOMERS, Permissions::FINANCE_VIEW_RECEIVABLES],
            [$this->companyId],
        );

        $response = $this->actingAs($reader)->getJson($this->url('/'.$this->identity(1000)));

        $response->assertOk();
        self::assertSame('2500.000', $response->json('data.open_balance.value'));
        self::assertSame(Unavailable::NOT_PERMITTED, $response->json('data.window.collected.reason'));
        self::assertSame([], $response->json('data.recent_payments'));

        // And the empty list says why it is empty. `recentDocuments()` fills it behind
        // `finance.view`, which this reader does not hold, so an empty list with no reason would
        // read as "this customer has paid nothing" — the silent zero, on the one screen where a
        // reader is deciding whether to chase somebody.
        self::assertSame(
            Unavailable::NOT_PERMITTED,
            $response->json('data.payments_unavailable_reason'),
        );
    }

    #[Test]
    public function a_finance_reader_is_given_the_receipts_and_not_the_balance(): void
    {
        $reader = $this->userWith(
            [Permissions::SALES_VIEW_CUSTOMERS, Permissions::FINANCE_VIEW],
            [$this->companyId],
        );

        $response = $this->actingAs($reader)->getJson($this->url('/'.$this->identity(1000)));

        $response->assertOk();
        self::assertSame('1500.000', $response->json('data.window.collected.value'));
        self::assertSame(['PAY-1'], array_column($response->json('data.recent_payments'), 'reference'));
        self::assertSame(Unavailable::NOT_PERMITTED, $response->json('data.open_balance.reason'));

        // The receipts are here, so nothing was withheld. The flag asked for
        // `finance.view_receivables` until this cycle and therefore contradicted the very rows
        // beside it: a reader was handed PAY-1 and told the payments were not permitted.
        self::assertNull($response->json('data.payments_unavailable_reason'));
    }

    #[Test]
    public function the_aging_of_one_customer_adds_up_to_its_open_balance(): void
    {
        $response = $this->actingAs($this->owner())->getJson($this->url('/'.$this->identity(1000)));

        $aging = $response->json('data.aging');

        $total = array_sum(array_map(
            static fn (array $bucket): float => (float) ($bucket['value'] ?? 0),
            $aging,
        ));

        self::assertEqualsWithDelta(2500.0, $total, 0.0005, 'The buckets must account for the whole balance.');
    }

    #[Test]
    public function a_customer_of_another_company_is_not_found_rather_than_forbidden(): void
    {
        // Answering 403 here would confirm the customer exists in a company the caller cannot
        // see, which turns the status code into a directory of the other company's customers.
        $outsider = $this->userWith([Permissions::SALES_VIEW_CUSTOMERS], [$this->otherCompanyId]);

        $this->actingAs($outsider)->getJson($this->url('/'.$this->identity(1000)))->assertNotFound();
        $this->actingAs($outsider)->getJson($this->url())->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function an_open_balance_is_withheld_without_the_receivables_permission(): void
    {
        $limited = $this->userWith([Permissions::SALES_VIEW_CUSTOMERS], [$this->companyId]);

        $list = $this->actingAs($limited)->getJson($this->url());
        $list->assertOk();
        self::assertSame('unavailable', $list->json('data.0.open_balance.state'));
        self::assertSame('not_permitted', $list->json('data.0.open_balance.reason'));
        // Revenue is a sales figure, so it is still answered.
        self::assertSame('ok', $list->json('data.0.revenue.state'));

        $profile = $this->actingAs($limited)->getJson($this->url('/'.$this->identity(1000)));
        $profile->assertOk();
        self::assertSame('unavailable', $profile->json('data.open_balance.state'));
        self::assertNull($profile->json('data.aging'));
        self::assertSame([], $profile->json('data.recent_payments'));
        self::assertSame('not_permitted', $profile->json('data.payments_unavailable_reason'));
    }

    #[Test]
    public function the_list_pages_without_repeating_or_losing_a_customer(): void
    {
        $first = $this->actingAs($this->owner())->getJson($this->url().'&per_page=1&page=1');
        $second = $this->actingAs($this->owner())->getJson($this->url().'&per_page=1&page=2');

        $first->assertOk();
        $second->assertOk();

        self::assertSame(2, $first->json('meta.total'));
        self::assertSame(2, $first->json('meta.last_page'));
        self::assertSame($this->identity(1000), $first->json('data.0.id'));
        self::assertSame($this->identity(2000), $second->json('data.0.id'));
    }

    #[Test]
    public function sorting_by_name_is_answered_in_either_direction(): void
    {
        $ascending = $this->actingAs($this->owner())->getJson($this->url().'&sort=name&direction=asc');
        $descending = $this->actingAs($this->owner())->getJson($this->url().'&sort=name&direction=desc');

        self::assertSame(
            ['Orion Medical Centre', 'Zenith Polyclinic'],
            array_column($ascending->json('data'), 'name'),
        );
        self::assertSame(
            ['Zenith Polyclinic', 'Orion Medical Centre'],
            array_column($descending->json('data'), 'name'),
        );
    }

    #[Test]
    public function a_search_matches_a_branch_contact_and_returns_its_parent(): void
    {
        // Searching for the loading bay must find the hospital, not nothing: the dock is how
        // the delivery note names it, and the owner types what they have in front of them.
        $response = $this->actingAs($this->owner())->getJson($this->url().'&search=Receiving');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        self::assertSame($this->identity(1000), $response->json('data.0.id'));
    }

    #[Test]
    public function a_customer_who_did_not_trade_in_the_window_is_not_in_the_with_orders_view(): void
    {
        $response = $this->actingAs($this->owner())
            ->getJson('/api/v1/customers?view=with_orders&range=custom&start=2026-07-01&end=2026-07-31');

        $response->assertOk()->assertJsonCount(0, 'data');
        self::assertSame(0, $response->json('meta.total'));
    }

    #[Test]
    public function the_default_view_lists_every_customer_even_with_no_trade_in_the_window(): void
    {
        // The owner asked for every customer, not only those who ordered this month. Their
        // figures for the empty period are zero because the mirror holds no order in it.
        $response = $this->actingAs($this->owner())
            ->getJson('/api/v1/customers?range=custom&start=2026-07-01&end=2026-07-31');

        $response->assertOk()->assertJsonCount(2, 'data');
        self::assertSame('all', $response->json('meta.view'));
        self::assertSame(0, $response->json('data.0.orders'));

        $dormant = $this->actingAs($this->owner())
            ->getJson('/api/v1/customers?view=dormant&range=custom&start=2026-07-01&end=2026-07-31');
        $dormant->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function a_customer_with_no_orders_is_in_all_but_not_in_the_trading_views(): void
    {
        $this->rankedPartner(3000, 'Quiet Clinic', $this->companyId, customerRank: 1);

        $ids = fn (string $view): array => array_column(
            $this->actingAs($this->owner())->getJson($this->url().'&view='.$view)->assertOk()->json('data'),
            'id',
        );

        self::assertContains($this->identity(3000), $ids('all'));
        self::assertNotContains($this->identity(3000), $ids('active'));
        self::assertNotContains($this->identity(3000), $ids('with_orders'));
        self::assertNotContains($this->identity(3000), $ids('dormant'), 'It never traded, so it is not dormant either.');

        // The profile opens although the customer has no order in the period or ever; its
        // activity is zero because the mirror holds no order for it, not because of a filter.
        $profile = $this->actingAs($this->owner())->getJson($this->url('/'.$this->identity(3000)))->assertOk();
        self::assertSame(0, $profile->json('data.lifetime.orders'));
        self::assertSame('0.000', $profile->json('data.window.revenue.value'));
    }

    #[Test]
    public function an_invoice_only_customer_is_listed_with_its_invoices(): void
    {
        $this->rankedPartner(4000, 'Invoice Only Labs', $this->companyId, customerRank: 0);
        $this->invoice('INV-4', 4000, '900.000', '900.000', '2026-06-20', commercialParent: 4000);

        $ids = fn (string $view): array => array_column(
            $this->actingAs($this->owner())->getJson($this->url().'&view='.$view)->assertOk()->json('data'),
            'id',
        );

        self::assertContains($this->identity(4000), $ids('all'));
        self::assertContains($this->identity(4000), $ids('active'));
        self::assertContains($this->identity(4000), $ids('with_invoices'));
        self::assertContains($this->identity(4000), $ids('outstanding'));
        self::assertNotContains($this->identity(4000), $ids('with_orders'));
        // 2000 settled its invoice in full, so it owes nothing.
        self::assertNotContains($this->identity(2000), $ids('outstanding'));
    }

    #[Test]
    public function a_customer_of_another_company_never_leaks_into_the_list(): void
    {
        $this->rankedPartner(5000, 'Other Company Customer', $this->otherCompanyId, customerRank: 3);

        foreach (['all', 'suppliers', 'dormant', 'active'] as $view) {
            $ids = array_column($this->actingAs($this->owner())->getJson($this->url().'&view='.$view)->assertOk()->json('data'), 'id');
            self::assertNotContains($this->identity(5000), $ids, "visible in the {$view} view");
        }

        $this->actingAs($this->owner())->getJson($this->url('/'.$this->identity(5000)))->assertNotFound();
    }

    #[Test]
    public function the_suppliers_view_lists_partners_odoo_ranks_as_suppliers(): void
    {
        $this->rankedPartner(6000, 'Gulf Medical Supplies', $this->companyId, customerRank: 0, supplierRank: 2);

        $response = $this->actingAs($this->owner())->getJson($this->url().'&view=suppliers')->assertOk();

        self::assertSame([$this->identity(6000)], array_column($response->json('data'), 'id'));
        self::assertTrue($response->json('data.0.is_supplier'));
        self::assertNotContains($this->identity(6000), array_column($this->actingAs($this->owner())->getJson($this->url())->json('data'), 'id'),
            'A supplier that is not a customer is not listed as one.');
    }

    #[Test]
    public function an_unknown_view_is_refused(): void
    {
        $this->actingAs($this->owner())->getJson($this->url().'&view=everyone')->assertUnprocessable();
    }

    private function rankedPartner(int $odooId, string $name, int $companyId, int $customerRank = 0, int $supplierRank = 0): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => $name,
            'display_name' => $name,
            'is_company' => true,
            'commercial_partner_odoo_id' => $odooId,
            'is_customer' => $customerRank > 0,
            'is_supplier' => $supplierRank > 0,
            'customer_rank' => $customerRank,
            'supplier_rank' => $supplierRank,
            'active' => true,
        ]);
    }

    /**
     * A counterparty identity as the API now spells it: `<connectionId>:<odooId>`.
     *
     * The id was the bare Odoo commercial-partner id until the identity became a pair. These
     * assertions passed on that bare id and could not have failed on a merge, because the merged
     * row carried the same id as the correct one — which is how a total cross-account collision
     * survived two audits with this file green. Naming the account is what makes them able to
     * tell the two apart.
     */
    private function identity(int $odooId): string
    {
        return $this->connectionId.':'.$odooId;
    }

    private function url(string $suffix = ''): string
    {
        return '/api/v1/customers'.$suffix.'?range=custom&start=2026-06-01&end=2026-06-30';
    }

    /**
     * A reader entitled to everything this screen shows.
     *
     * `FINANCE_VIEW` joined the list in V2.1. The customer's collections — the period figure and
     * the payment rows behind it — are gated on it now, as every other door into the payment
     * register is; this set held only `FINANCE_VIEW_RECEIVABLES`, which the permission catalogue
     * describes as "Outstanding customer balances and ageing" rather than receipts.
     * The three tests below assert the gates themselves; this helper exists so the tests about
     * identity and arithmetic are not also about permissions.
     */
    private function owner(): User
    {
        return $this->userWith(
            [
                Permissions::SALES_VIEW_CUSTOMERS,
                Permissions::FINANCE_VIEW,
                Permissions::FINANCE_VIEW_RECEIVABLES,
            ],
            [$this->companyId],
        );
    }

    private function partner(int $odooId, string $name, bool $isCompany = false, ?int $commercialParent = null): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'display_name' => $name,
            'is_company' => $isCompany,
            'commercial_partner_odoo_id' => $commercialParent,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
        ]);
    }

    private function order(string $number, int $partnerOdooId, string $amount, string $date, int $commercialParent): void
    {
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $commercialParent,
            'state' => 'sale',
            'date_order' => CarbonImmutable::parse($date.' 09:00:00'),
            'amount_untaxed' => $amount,
            'amount_tax' => '0.000',
            'amount_total' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'invoice_status' => 'invoiced',
        ]);
    }

    private function invoice(string $number, int $partnerOdooId, string $total, string $residual, string $date, int $commercialParent): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $commercialParent,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => $residual === '0.000' ? 'paid' : 'partial',
            'invoice_date' => $date,
            'invoice_date_due' => CarbonImmutable::parse($date)->addDays(30)->toDateString(),
            'date' => $date,
            'amount_untaxed' => $total,
            'amount_tax' => '0.000',
            'amount_total' => $total,
            // Both bases, for the reason given in SupplierDirectoryTest: the invoiced tile
            // reads whichever one the tax switch asks for. No tax here, so they agree.
            'amount_untaxed_signed' => $total,
            'amount_total_signed' => $total,
            'amount_residual' => $residual,
            'amount_residual_signed' => $residual,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
        ]);
    }

    private function payment(string $reference, int $partnerOdooId, string $amount, string $date): void
    {
        Payment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($reference),
            'company_id' => $this->companyId,
            'name' => $reference,
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'partner_odoo_id' => $partnerOdooId,
            'state' => 'paid',
            'date' => $date,
            'amount' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'is_internal_transfer' => false,
        ]);
    }

    /**
     * Ranking by a converted figure has the engine's own ceiling, and had none at all before.
     *
     * Sorting by revenue or balance cannot be paged in SQL: the value the page is cut on does
     * not exist until every candidate's money has been converted. `QueryEngine` declines that
     * fold past `max_fold_rows` and answers `RESULT_TOO_LARGE`; this list folded whatever the
     * window held. The window is every customer who traded in it.
     *
     * The ceiling is lowered to one here rather than seeding a hundred thousand customers,
     * which is the same technique the engine's own ceiling tests use.
     */
    #[Test]
    public function a_ranking_too_large_to_fold_is_refused_rather_than_attempted(): void
    {
        config(['premier.analytics.max_fold_rows' => 1]);

        $response = $this->actingAs($this->owner())->getJson($this->url().'&sort=revenue&view=with_orders');

        $response->assertOk();

        $ranking = $response->json('meta.ranking');

        self::assertIsArray($ranking, 'the refusal was not reported to the reader');
        self::assertSame('revenue', $ranking['requested']);
        self::assertSame('last_order', $ranking['applied']);
        self::assertSame('result_too_large', $ranking['reason']);
        self::assertSame(1, $ranking['ceiling']);
        self::assertGreaterThan(1, $ranking['candidates']);

        // The page is still served, and the money on it is still real: `decorate` folds the
        // page, and a page is bounded.
        self::assertNotSame([], $response->json('data'));
    }

    #[Test]
    public function an_ordinary_ranking_says_nothing_about_a_ceiling(): void
    {
        $response = $this->actingAs($this->owner())->getJson($this->url().'&sort=revenue&view=with_orders');

        $response->assertOk();
        self::assertNull($response->json('meta.ranking'));
    }
}
