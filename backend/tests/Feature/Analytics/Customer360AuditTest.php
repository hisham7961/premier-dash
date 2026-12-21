<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\SalesOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Figures the Customer 360 module published that were wrong, each with the input that showed it.
 *
 * An audit of every figure the module publishes found these, and each was reproduced against the
 * real endpoint before it was fixed. They are gathered in one file because they are one piece of
 * work; each test names the figure, the input that makes it wrong, and what it used to say.
 *
 *  - **New versus returning** read a business-local `date` column against UTC instants, and
 *    PostgreSQL truncated the time: the window was one whole day early at both ends, so a
 *    customer whose first order ever was the last day of the month was filed as returning.
 *  - **Top customers** sorted a revenue that could not be converted as though it were nought.
 *  - **A settled customer's open balance** was a bare decimal rather than money, so it was the
 *    one figure on the profile with no currency and no precision.
 *  - **`meta.total`** counted identities that reconciliation had marked as gone from Odoo, and
 *    the page then served no row for them.
 *  - **The dormant view's order dates** were read from the period the view is defined as having
 *    no orders in, so they were null for every row of it by construction.
 *
 * One Odoo account, one company, dinars throughout — none of these is about conversion.
 */
final class Customer360AuditTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $company->id;
    }

    /**
     * A customer whose first order ever is the last day of the window is new.
     *
     * Kuwait is +03:00, so `utcStart()` for 1 June is `2026-05-31 21:00` and PostgreSQL resolved
     * that against a `date` column by truncating it to `2026-05-31`. The window became
     * [31 May, 30 June) in business-local days — one day early at each end — so the 30 June
     * customer fell outside it and was published as returning. Nothing on screen contradicted
     * it: `new + returning = total` by construction.
     */
    #[Test]
    public function a_first_ever_order_on_the_last_day_of_the_window_is_new(): void
    {
        $this->partner(3000, 'Last Day Clinic');
        $this->order('SO-LAST', 3000, '2026-06-30 12:00:00');

        $block = $this->dashboardCustomers();

        self::assertSame(1, $block['total']['value']);
        self::assertSame(1, $block['new']['value'], 'their first order ever is inside the window');
        self::assertSame(0, $block['returning']['value']);
    }

    /**
     * And one whose first order was the evening before it is not.
     *
     * The other end of the same error. A customer of long standing whose first order was
     * 31 May in Kuwait, trading again inside June, was published as new — which reads as
     * ordinary good news and is the one an owner cannot sanity-check.
     */
    #[Test]
    public function a_customer_whose_first_order_predates_the_window_is_returning(): void
    {
        $this->partner(3100, 'Long Standing Supply');
        $this->order('SO-EVE', 3100, '2026-05-31 12:00:00');
        $this->order('SO-MID', 3100, '2026-06-15 12:00:00');

        $block = $this->dashboardCustomers();

        self::assertSame(1, $block['total']['value']);
        self::assertSame(0, $block['new']['value'], 'they first ordered before the window opened');
        self::assertSame(1, $block['returning']['value']);
    }

    /**
     * A revenue that could not be converted sorts below every known amount, not as nought.
     *
     * The comparator coerced a missing figure to zero, and `decimal()` is null exactly when the
     * fold reported unavailable. So a customer with no rate on file sat among known amounts as
     * though their revenue were nought — and could hold a slot in the top ten carrying a null.
     */
    #[Test]
    public function a_customer_whose_revenue_cannot_be_converted_ranks_last(): void
    {
        $this->partner(3200, 'Unconvertible Trading');
        $this->partner(3300, 'Net Returns Clinic');

        // No rate is recorded for the dirham at all, so this customer's revenue is withheld.
        $this->order('SO-AED', 3200, '2026-06-10 09:00:00', amount: '5000.00', currency: 'AED');

        /*
         * A customer whose window nets below nought — returns outweighing orders, which Odoo
         * writes as a negative order total. This is what makes the case the case: coercing the
         * withheld figure to nought put it ABOVE a known amount, so the top of the list was
         * occupied by a row carrying `value: null` while a real figure sat under it.
         */
        $this->order('SO-NET', 3300, '2026-06-11 09:00:00', amount: '-200.000');

        $top = $this->sales()['top_customers'];

        self::assertCount(2, $top);
        self::assertSame('ok', $top[0]['state'], 'a known amount comes first, even a negative one');
        self::assertSame('-200.000', $top[0]['value']);
        self::assertSame('unavailable', $top[1]['state']);
        self::assertNull($top[1]['value'], 'and it is published as unavailable, not as nought');
    }

    /**
     * A customer with nothing outstanding still has a currency.
     *
     * The fallback was `Metric::ok(BigDecimal::zero())`, and `Metric::jsonSerialize()` attaches
     * a currency and a precision for money and not for a bare decimal. So the one tile a settled
     * customer sees was the one tile with no code, and the two clients disagreed about its
     * places: the web fell back to two, the handset to three.
     */
    #[Test]
    public function a_settled_customers_open_balance_is_money_and_not_a_bare_nought(): void
    {
        $this->partner(3400, 'Pays On Time Medical');
        $this->order('SO-PAID', 3400, '2026-06-10 09:00:00');

        $row = $this->list()[0];

        self::assertSame('ok', $row['open_balance']['state']);
        self::assertSame('0.000', $row['open_balance']['value']);
        self::assertSame('KWD', $row['open_balance']['currency'], 'a nought is money too');
        self::assertSame(3, $row['open_balance']['decimals']);
    }

    /**
     * The count in `meta` is the number of rows the list can actually serve.
     *
     * `heads()` is a query-builder read, so no global scope reached it and nothing wrote the
     * removal predicate out: a partner reconciliation had marked as gone from Odoo was still a
     * head, so the list counted its identity and then served no row for it. A page of one said
     * two, and the second was unfindable at any page size.
     */
    #[Test]
    public function a_partner_odoo_no_longer_has_is_counted_in_neither_the_rows_nor_the_total(): void
    {
        $this->partner(3500, 'Still Trading Clinic');
        $this->partner(3600, 'Merged Away Clinic', removed: true);

        $this->order('SO-LIVE', 3500, '2026-06-10 09:00:00');
        $this->order('SO-GONE', 3600, '2026-06-11 09:00:00');

        $body = $this->listBody();

        self::assertCount(1, $body['data'], 'only the partner Odoo still has');
        self::assertSame(1, $body['meta']['total'], 'and the count agrees with the rows');
    }

    /**
     * The dormant view says when they last ordered.
     *
     * `viewIdentities()` defines `dormant` as the identities that traded before and have NOT
     * ordered or been invoiced inside the window — and the order dates were read from a subquery
     * restricted to that same window, so every dormant row left-joined to nothing. The column
     * was null for the whole view by construction, while the web still offered it as sortable.
     * A dormant list exists to answer when they last bought.
     */
    #[Test]
    public function a_dormant_customers_last_order_is_the_date_they_last_ordered(): void
    {
        $this->partner(3700, 'Gone Quiet Hospital');
        $this->order('SO-OLD', 3700, '2026-03-04 09:00:00');

        $row = $this->list('&view=dormant')[0];

        self::assertNotNull($row['last_order_at'], 'the one thing a dormant list is read for');
        self::assertStringStartsWith('2026-03-04', $row['last_order_at']);
        self::assertStringStartsWith('2026-03-04', $row['first_order_at']);
        // The count stays the period's, which every view's scope note says in as many words.
        self::assertSame(0, $row['orders']);
    }

    /**
     * A credit note is never overdue, whatever its residual says.
     *
     * Odoo reports a customer credit note's `amount_residual` as a positive magnitude and keeps
     * the sign on `amount_residual_signed`, so a past due date and a positive residual made this
     * test true of an unapplied credit: the register drew it with the same red "N days overdue"
     * chip as a debt. The handset's own register had stopped drawing the chip; the day count
     * behind it was still published, so every other reader of the payload had the wrong fact.
     */
    #[Test]
    public function a_credit_note_is_not_published_as_overdue(): void
    {
        $this->partner(3800, 'Credited Clinic');

        $this->invoice('INV-DEBT', 3800, '400.000');
        $this->creditNote('CN-OWED', 3800, '300.000');

        $user = $this->userWith([Permissions::FINANCE_VIEW], [$this->companyId]);

        $rows = $this->actingAs($user)
            ->getJson('/api/v1/invoices?range=custom&start=2026-06-01&end=2026-06-30')
            ->assertOk()
            ->json('data');

        $byNumber = array_column($rows, null, 'number');

        self::assertTrue($byNumber['CN-OWED']['is_credit_note']);
        self::assertNull(
            $byNumber['CN-OWED']['days_overdue'],
            'a credit note was published with a day count, which the register draws in red',
        );

        // And the invoice beside it still is overdue, so the test is not passing by accident.
        self::assertFalse($byNumber['INV-DEBT']['is_credit_note']);
        self::assertGreaterThan(0, $byNumber['INV-DEBT']['days_overdue']);
    }

    /**
     * A payment from a contact Odoo has since merged away is still this customer's payment.
     *
     * `contactsUnder()` read partners through Eloquent, so `PresentInOdooScope` dropped a
     * removed branch — while the payment row itself is present and `open_balance` comes from the
     * invoice's own residual, which Odoo has already netted. So the three tiles on one screen did
     * not reconcile: 900 owed, 100 collected, 400 outstanding.
     *
     * The opposite rule from `heads()` above, deliberately: that answers who the customer is,
     * and this answers which documents are theirs.
     */
    #[Test]
    public function a_payment_from_a_contact_odoo_merged_away_is_still_collected(): void
    {
        $this->partner(3900, 'Trust Hospital');
        // A branch under the same commercial parent, which reconciliation has since marked gone.
        $this->partner(3901, 'Trust Hospital — Ward 4', removed: true, commercialParent: 3900);

        $this->payment('PAY-WARD', 3901, '400.000');

        $user = $this->userWith(
            [Permissions::SALES_VIEW_CUSTOMERS, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_RECEIVABLES],
            [$this->companyId],
        );

        $body = $this->actingAs($user)
            ->getJson('/api/v1/customers/'.$this->connectionId.':3900?range=custom&start=2026-06-01&end=2026-06-30')
            ->assertOk()
            ->json('data');

        self::assertSame(
            '400.000',
            $body['window']['collected']['value'],
            'a payment the business really received was dropped because a contact row was merged',
        );
        self::assertCount(1, $body['recent_payments']);
    }

    private function payment(string $reference, int $partnerOdooId, string $amount): void
    {
        Payment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($reference),
            'company_id' => $this->companyId,
            'name' => $reference,
            'partner_odoo_id' => $partnerOdooId,
            'partner_type' => 'customer',
            'payment_type' => 'inbound',
            'state' => 'paid',
            // `scopeExternal` is `= false`, which in Postgres excludes null too: a payment Odoo
            // never classified is not a collection.
            'is_internal_transfer' => false,
            'date' => '2026-06-12',
            'amount' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
        ]);
    }

    private function creditNote(string $number, int $partnerOdooId, string $residual): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'move_type' => 'out_refund',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-05',
            'invoice_date_due' => '2026-06-10',
            'date' => '2026-06-05',
            'amount_untaxed' => $residual,
            'amount_tax' => '0.000',
            // Odoo's own shape: the magnitude is positive and the sign lives on the signed
            // columns. This is the whole reason the register could not tell one from a debt.
            'amount_total' => $residual,
            'amount_total_signed' => '-'.$residual,
            'amount_residual' => $residual,
            'amount_residual_signed' => '-'.$residual,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function dashboardCustomers(): array
    {
        $user = $this->userWith(
            [Permissions::SALES_VIEW_CUSTOMERS, Permissions::DASHBOARD_VIEW],
            [$this->companyId],
        );

        return $this->actingAs($user)
            ->getJson('/api/v1/dashboard?range=custom&start=2026-06-01&end=2026-06-30')
            ->assertOk()
            ->json('data.customers');
    }

    /**
     * @return array<string, mixed>
     */
    private function sales(): array
    {
        $user = $this->userWith([Permissions::SALES_VIEW_CUSTOMERS, Permissions::SALES_VIEW], [$this->companyId]);

        return $this->actingAs($user)
            ->getJson('/api/v1/sales?range=custom&start=2026-06-01&end=2026-06-30')
            ->assertOk()
            ->json('data');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(string $query = ''): array
    {
        return $this->listBody($query)['data'];
    }

    /**
     * @return array<string, mixed>
     */
    private function listBody(string $query = ''): array
    {
        $user = $this->userWith(
            [Permissions::SALES_VIEW_CUSTOMERS, Permissions::FINANCE_VIEW_RECEIVABLES],
            [$this->companyId],
        );

        return $this->actingAs($user)
            ->getJson('/api/v1/customers?range=custom&start=2026-06-01&end=2026-06-30'.$query)
            ->assertOk()
            ->json();
    }

    private function partner(
        int $odooId,
        string $name,
        bool $removed = false,
        ?int $commercialParent = null,
    ): void {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'display_name' => $name,
            'is_company' => $commercialParent === null,
            'commercial_partner_odoo_id' => $commercialParent,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
            'removed_at' => $removed ? CarbonImmutable::parse('2026-06-20 10:00:00') : null,
        ]);
    }

    private function order(
        string $number,
        int $partnerOdooId,
        string $at,
        string $amount = '100.000',
        string $currency = 'KWD',
    ): void {
        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'state' => 'sale',
            // Business-local wall clock written as the instant the mirror holds: Kuwait is
            // +03:00, which is the whole point of the two window tests above.
            'date_order' => CarbonImmutable::parse($at, 'Asia/Kuwait')->setTimezone('UTC'),
            'amount_untaxed' => $amount,
            'amount_tax' => '0.000',
            'amount_total' => $amount,
            'currency_code' => $currency,
            'company_currency_code' => $currency,
            'invoice_status' => 'invoiced',
        ]);
    }

    private function invoice(string $number, int $partnerOdooId, string $residual): void
    {
        Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $this->companyId,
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
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
        ]);
    }
}
