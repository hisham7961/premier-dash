<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Reorder\LeadTime;
use App\Domain\Intelligence\Reorder\LeadTimeReader;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §34's supplier lead time, measured from the purchase history rather than asserted.
 *
 * Odoo keeps a supplier's own quoted lead time on `product.supplierinfo.delay`, which this mirror
 * does not hold and which is in any case what the supplier says rather than what it does. Every
 * figure downstream of this one — reorder point, depletion date, recommended quantity — is a lead
 * time multiplied by a demand rate, so a guessed lead time would make all of them a guess wearing
 * an exact decimal.
 */
final class LeadTimeTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private int $connectionId;

    private int $productId;

    private LeadTimeReader $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;
        $this->reader = app(LeadTimeReader::class);

        $this->productId = $this->product(601, 'Amoxicillin 500mg');
    }

    #[Test]
    public function the_wait_is_measured_to_the_day_the_last_receipt_completed(): void
    {
        /*
         * A supplier who ships a tenth of the order in two days and the rest in twelve waited
         * twelve, because a reorder asks for a quantity and needs all of it. Reading the first
         * receipt would put the reorder point at a sixth of where it belongs.
         */
        $order = $this->order(4001, supplier: 700, orderedOn: '2026-05-01');
        $this->receipt($order, 9001, doneOn: '2026-05-03');
        $this->receipt($order, 9002, doneOn: '2026-05-13');

        $lead = $this->read();

        self::assertTrue($lead->measured);
        self::assertSame('12.00', $lead->jsonSerialize()['days']);
        self::assertSame(1, $lead->observations);
        self::assertSame(700, $lead->supplierOdooId);
        self::assertSame('Wholesaler 700', $lead->supplierName);
    }

    #[Test]
    public function one_order_gives_a_figure_and_says_it_cannot_give_a_spread(): void
    {
        // The uncertainty warning §34 asks for. One order says nothing about whether the next
        // will look like it, and a safety stock exists to absorb exactly that variation.
        $this->completedOrder(4001, supplier: 700, orderedOn: '2026-05-01', doneOn: '2026-05-10');

        $lead = $this->read();

        self::assertSame(1, $lead->observations);
        self::assertNull($lead->deviation);
        self::assertFalse($lead->hasSpread());
        self::assertStringContainsString('too few to say how much it varies', $lead->jsonSerialize()['basis']);
        self::assertStringContainsString('أقل من أن يُقال', $lead->jsonSerialize()['basis_ar']);
    }

    #[Test]
    public function two_orders_still_give_no_spread(): void
    {
        /*
         * The boundary, and it is where the honest line falls rather than where a round number
         * does. A spread from two observations is one subtraction wearing a statistic's name: two
         * orders at 5 and 15 days produce a standard deviation of 5 that a safety stock would
         * treat with exactly the confidence it would give one built on twenty orders.
         */
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-06');
        $this->completedOrder(4002, 700, '2026-05-10', '2026-05-25');

        $lead = $this->read();

        self::assertSame(2, $lead->observations);
        self::assertNull($lead->deviation);
        self::assertNull($lead->jsonSerialize()['deviation_days']);
        self::assertFalse($lead->hasSpread());
        self::assertStringContainsString('too few to say how much it varies', $lead->jsonSerialize()['basis']);

        // And the third observation is what turns it into one.
        $this->completedOrder(4003, 700, '2026-06-01', '2026-06-11');

        $third = $this->read();

        self::assertSame(3, $third->observations);
        self::assertTrue($third->hasSpread());
    }

    #[Test]
    public function goods_returned_to_the_supplier_are_not_the_wait_for_them_to_arrive(): void
    {
        /*
         * Returning goods to a supplier creates an outgoing picking linked to the same purchase
         * order, and it is usually dated long after the receipt. Read as a receipt it would make
         * the wait as long as the time the warehouse took to notice the problem — on this fixture,
         * a ten-day supplier reading as a hundred-and-twenty-day one.
         */
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-11');

        DB::table('shipments')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 9500,
            'company_id' => $this->companyId, 'name' => 'WH/OUT/9500',
            'picking_type_code' => 'outgoing', 'state' => 'done',
            'scheduled_date' => '2026-08-01 10:00:00', 'date_done' => '2026-08-29 10:00:00',
            'purchase_order_odoo_id' => 4001, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        self::assertSame('10.00', $this->read()->jsonSerialize()['days']);
    }

    #[Test]
    public function three_orders_give_a_mean_a_median_and_a_spread(): void
    {
        /*
         * Waits of 5, 9 and 10 days. Mean 8, median 9, and a population standard deviation of
         * sqrt(((5−8)² + (9−8)² + (10−8)²) ÷ 3) = sqrt(14/3) = 2.1602 — the population form and
         * not the sample one, because these are every order the mirror holds rather than a draw
         * from some larger set of orders that might exist.
         */
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-06');
        $this->completedOrder(4002, 700, '2026-05-10', '2026-05-19');
        $this->completedOrder(4003, 700, '2026-06-01', '2026-06-11');

        $lead = $this->read();
        $payload = $lead->jsonSerialize();

        self::assertSame(3, $lead->observations);
        self::assertSame(LeadTime::MEASURED_PRODUCT, $lead->source);
        self::assertSame('8.00', $payload['days']);
        self::assertSame('9.00', $payload['median_days']);
        self::assertSame('2.16', $payload['deviation_days']);
        self::assertSame(5, $lead->shortest);
        self::assertSame(10, $lead->longest);
        self::assertTrue($lead->hasSpread());
        self::assertStringContainsString('3 completed purchase orders', $payload['basis']);
    }

    #[Test]
    public function a_wait_that_doubles_says_the_average_is_a_poor_single_answer(): void
    {
        // Three, three and twenty days. The mean of nine is arithmetically correct and would send
        // a reader away believing the supplier is reliable.
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-04');
        $this->completedOrder(4002, 700, '2026-05-10', '2026-05-13');
        $this->completedOrder(4003, 700, '2026-06-01', '2026-06-21');

        $payload = $this->read()->jsonSerialize();

        self::assertSame('8.67', $payload['days']);
        self::assertStringContainsString('longest of them took 20 days and the shortest 3', $payload['basis']);
        self::assertStringContainsString('أطولها 20 يوماً وأقصرها 3', $payload['basis_ar']);
    }

    #[Test]
    public function the_suppliers_other_orders_answer_for_a_product_bought_once(): void
    {
        /*
         * A wholesaler who takes nine days takes nine days. Where this product's own orders are
         * too few, the supplier's whole history is read instead and the answer says which question
         * it answered, so a reader is not told a figure is about this product when it is not.
         */
        $other = $this->product(602, 'Paracetamol 500mg');

        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-10', product: $this->productId);
        $this->completedOrder(4002, 700, '2026-05-02', '2026-05-11', product: $other);
        $this->completedOrder(4003, 700, '2026-05-03', '2026-05-13', product: $other);
        $this->completedOrder(4004, 700, '2026-05-04', '2026-05-12', product: $other);

        $lead = $this->read();

        self::assertSame(LeadTime::MEASURED_SUPPLIER, $lead->source);
        self::assertSame(4, $lead->observations);
        self::assertStringContainsString("this supplier's orders, this product among them", $lead->jsonSerialize()['basis']);
    }

    #[Test]
    public function the_products_own_orders_are_preferred_once_there_are_enough_of_them(): void
    {
        $other = $this->product(602, 'Paracetamol 500mg');

        // Three of this product at 10 days, and one of the other at 30. Read across the supplier
        // the mean would be 15; read on the product it is 10, which is what this product does.
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-11', product: $this->productId);
        $this->completedOrder(4002, 700, '2026-05-02', '2026-05-12', product: $this->productId);
        $this->completedOrder(4003, 700, '2026-05-03', '2026-05-13', product: $this->productId);
        $this->completedOrder(4004, 700, '2026-05-04', '2026-06-03', product: $other);

        $lead = $this->read();

        self::assertSame(LeadTime::MEASURED_PRODUCT, $lead->source);
        self::assertSame(3, $lead->observations);
        self::assertSame('10.00', $lead->jsonSerialize()['days']);
    }

    #[Test]
    public function the_supplier_is_the_one_last_bought_from(): void
    {
        /*
         * Named for what it is. A preference lives on `product.supplierinfo`, which this mirror
         * does not hold, so calling a recency a preference would put a claim on the screen that
         * no record supports — and the figure would still be the right one to use.
         */
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-06');
        $this->completedOrder(4002, 800, '2026-06-01', '2026-06-21');

        $lead = $this->read();

        self::assertSame(800, $lead->supplierOdooId);
        self::assertSame('Wholesaler 800', $lead->supplierName);
        // 20 days, from the one order placed with 800 — not 13, the mean across both suppliers.
        self::assertSame('20.00', $lead->jsonSerialize()['days']);
    }

    #[Test]
    public function an_order_still_waiting_is_not_a_measured_wait(): void
    {
        // Reading an unfinished wait as finished today measures the calendar, not the supplier.
        $order = $this->order(4001, supplier: 700, orderedOn: '2026-05-01', received: '0');
        $this->receipt($order, 9001, doneOn: null, state: 'assigned');

        $lead = $this->read();

        self::assertFalse($lead->measured);
        // The sentence says what the test is: no receipt of this supplier's orders has completed.
        // It used to claim no order had been received in full, which is a different and stronger
        // statement — and one this branch cannot make, because it is reached before any quantity
        // has been looked at.
        self::assertStringContainsString('no receipt has completed', (string) $lead->reason);
        self::assertStringContainsString('Wholesaler 700', (string) $lead->reason);
        self::assertNotSame('', (string) $lead->reasonAr);
    }

    #[Test]
    public function a_partially_received_order_is_not_a_measured_wait(): void
    {
        /*
         * Odoo raises a backorder picking on every partial validation, so this is the ordinary
         * shape of an order still in flight: ten ordered, one arrived, the first receipt done and
         * the backorder still assigned. Completeness read off the existence of a done receipt
         * calls that a finished wait of two days — and with three of them the engine publishes a
         * two-day lead time with no deviation at all over three waits that have not finished.
         * The wait is over when the quantity has arrived, not when any receipt has.
         */
        foreach ([4001, 4002, 4003] as $index => $odooId) {
            $order = $this->order($odooId, supplier: 700, orderedOn: '2026-05-01', received: '1');
            $this->receipt($order, 9000 + $index * 2, doneOn: '2026-05-03');
            $this->receipt($order, 9001 + $index * 2, doneOn: null, state: 'assigned');
        }

        $lead = $this->read();
        $payload = $lead->jsonSerialize();

        self::assertFalse($lead->measured);
        self::assertSame(3, $payload['ignored_partly_received']);
        self::assertSame(0, $payload['ignored_out_of_order']);
        self::assertStringContainsString('not yet arrived in full', (string) $lead->reason);
    }

    #[Test]
    public function the_wait_is_measured_to_the_last_receipt_of_a_fully_received_order(): void
    {
        // Half on day two and half on day nine is one finished wait of nine days: the quantity was
        // complete on the ninth, and that is the day a reorder would have had to be placed by.
        $order = $this->order(4001, supplier: 700, orderedOn: '2026-05-01', received: '10');
        $this->receipt($order, 9001, doneOn: '2026-05-03');
        $this->receipt($order, 9002, doneOn: '2026-05-10');

        $lead = $this->read();

        self::assertTrue($lead->measured);
        self::assertSame('9.00', $lead->jsonSerialize()['days']);
        self::assertSame(1, $lead->observations);
        self::assertSame(0, $lead->jsonSerialize()['ignored_partly_received']);
    }

    #[Test]
    public function a_part_received_order_is_set_aside_without_silencing_the_finished_ones(): void
    {
        // The set-aside orders are counted and named rather than dropped quietly, so a figure
        // measured over one order out of four does not read as the whole purchase history.
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-11');

        $open = $this->order(4002, supplier: 700, orderedOn: '2026-05-01', received: '4');
        $this->receipt($open, 9101, doneOn: '2026-05-03');

        $lead = $this->read();
        $payload = $lead->jsonSerialize();

        self::assertTrue($lead->measured);
        self::assertSame('10.00', $payload['days']);
        self::assertSame(1, $lead->observations);
        self::assertSame(1, $payload['ignored_partly_received']);
        self::assertStringContainsString('not yet arrived in full', $payload['basis']);
    }

    #[Test]
    public function a_product_never_bought_has_no_lead_time_and_no_supplier_to_ask(): void
    {
        $lead = $this->read();

        self::assertFalse($lead->measured);
        self::assertSame(0, $lead->observations);
        self::assertStringContainsString('never been bought on a confirmed purchase order', (string) $lead->reason);
        self::assertStringContainsString('لم يُشترَ هذا المنتج قط', (string) $lead->reasonAr);
    }

    /** The refusal says that entering a wait would answer it, and it does. */
    #[Test]
    public function a_wait_entered_for_a_product_never_bought_is_used_and_names_no_supplier(): void
    {
        $lead = $this->readWithConfigured(['7']);

        self::assertSame([true, LeadTime::CONFIGURED, '7.00', null], [$lead->measured, $lead->source, $lead->jsonSerialize()['days'], $lead->jsonSerialize()['supplier']]);
        self::assertStringContainsString('was entered, not measured', $lead->jsonSerialize()['basis']);
    }

    #[Test]
    public function an_entered_lead_time_is_used_where_nothing_was_measured_and_says_so(): void
    {
        $order = $this->order(4001, supplier: 700, orderedOn: '2026-05-01', received: '0');
        $this->receipt($order, 9001, doneOn: null, state: 'assigned');

        $lead = $this->readWithConfigured(['7']);

        self::assertTrue($lead->measured);
        self::assertSame(LeadTime::CONFIGURED, $lead->source);
        self::assertSame('7.00', $lead->jsonSerialize()['days']);
        self::assertSame(0, $lead->observations);
        self::assertStringContainsString('was entered, not measured', $lead->jsonSerialize()['basis']);
    }

    #[Test]
    public function a_measured_wait_beats_an_entered_one(): void
    {
        // The owner's figure is a stand-in for evidence, not an override of it.
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-16');

        $lead = $this->readWithConfigured(['7']);

        self::assertSame(LeadTime::MEASURED_PRODUCT, $lead->source);
        self::assertSame('15.00', $lead->jsonSerialize()['days']);
    }

    #[Test]
    public function a_receipt_dated_before_its_order_is_left_out_and_counted(): void
    {
        /*
         * Not clamped to nought. A negative wait is evidence that one of the two dates is not what
         * this engine reads it as, and clamping would fold it into the average as a very fast
         * supplier — which is the direction that lowers a reorder point.
         */
        $this->completedOrder(4001, 700, '2026-05-10', '2026-05-01');
        $this->completedOrder(4002, 700, '2026-05-10', '2026-05-20');

        $lead = $this->read();
        $payload = $lead->jsonSerialize();

        self::assertSame(1, $lead->observations);
        self::assertSame('10.00', $payload['days']);
        self::assertSame(1, $payload['ignored_out_of_order']);
        self::assertStringContainsString('received before being ordered', $payload['basis']);
    }

    #[Test]
    public function only_a_confirmed_order_and_a_completed_receipt_are_read(): void
    {
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-11');
        DB::table('purchase_orders')->where('odoo_id', 4001)->update(['state' => 'draft']);

        self::assertFalse($this->read()->measured);

        DB::table('purchase_orders')->where('odoo_id', 4001)->update(['state' => 'purchase']);
        DB::table('shipments')->update(['state' => 'assigned']);

        self::assertFalse($this->read()->measured);
    }

    #[Test]
    public function another_companys_purchase_history_is_not_this_companys_lead_time(): void
    {
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-11');
        $this->completedOrder(4002, 700, '2026-05-01', '2026-08-01', companyId: $this->otherCompanyId);
        $this->completedOrder(4003, 700, '2026-05-02', '2026-08-02', companyId: $this->otherCompanyId);

        $lead = $this->read();

        self::assertSame(1, $lead->observations);
        self::assertSame('10.00', $lead->jsonSerialize()['days']);
    }

    #[Test]
    public function a_receipt_belonging_to_another_connections_order_of_the_same_number_is_not_read(): void
    {
        /*
         * `odoo_id` is unique per connection and not across them, so two Odoo accounts can each
         * hold a purchase order 4001. Joining on the number alone would pair this company's order
         * with the other account's receipt and measure a wait that never happened.
         */
        $this->completedOrder(4001, 700, '2026-05-01', '2026-05-11');

        $second = DB::table('odoo_connections')->insertGetId([
            'name' => 'Second', 'base_url' => 'https://other.odoo.com', 'provider' => 'mock',
            'is_active' => true, 'timeout_seconds' => 30, 'max_concurrency' => 2,
            'max_retries' => 1, 'page_size' => 100, 'circuit_state' => 'closed',
            'consecutive_failures' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('shipments')->insert([
            'odoo_connection_id' => $second, 'odoo_id' => 9999,
            'company_id' => $this->companyId, 'name' => 'WH/IN/9999',
            'picking_type_code' => 'incoming', 'state' => 'done',
            'scheduled_date' => '2026-05-01 10:00:00', 'date_done' => '2026-09-01 10:00:00',
            'purchase_order_odoo_id' => 4001, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        self::assertSame('10.00', $this->read()->jsonSerialize()['days']);
    }

    #[Test]
    public function each_company_measures_its_own_wait_rather_than_one_between_them(): void
    {
        /*
         * The same wholesaler, two companies, two different waits — which is ordinary: a stocking
         * agreement with one company and none with the other is a commercial arrangement, not an
         * anomaly. Measured across the scope the two average to eight and neither company's reorder
         * point is right. The cost of splitting them is visible in the answer rather than hidden in
         * it: each figure says it rests on three orders.
         */
        $this->completedOrder(7001, 900, '2026-03-01', '2026-03-04');
        $this->completedOrder(7002, 900, '2026-03-10', '2026-03-13');
        $this->completedOrder(7003, 900, '2026-03-20', '2026-03-23');

        $this->completedOrder(7011, 900, '2026-03-01', '2026-03-14', companyId: $this->otherCompanyId);
        $this->completedOrder(7012, 900, '2026-03-10', '2026-03-23', companyId: $this->otherCompanyId);
        $this->completedOrder(7013, 900, '2026-03-20', '2026-04-02', companyId: $this->otherCompanyId);

        $leads = $this->readAcross([$this->companyId, $this->otherCompanyId]);

        $mine = $leads[$this->companyId][$this->productId];
        $theirs = $leads[$this->otherCompanyId][$this->productId];

        self::assertSame('3.00', $mine->jsonSerialize()['days']);
        self::assertSame(3, $mine->observations);
        self::assertSame('13.00', $theirs->jsonSerialize()['days']);
        self::assertSame(3, $theirs->observations);
    }

    #[Test]
    public function a_company_that_has_never_bought_it_is_told_so_rather_than_handed_the_others_answer(): void
    {
        $this->completedOrder(7021, 900, '2026-03-01', '2026-03-04');
        $this->completedOrder(7022, 900, '2026-03-10', '2026-03-13');
        $this->completedOrder(7023, 900, '2026-03-20', '2026-03-23');

        $leads = $this->readAcross([$this->companyId, $this->otherCompanyId]);
        $theirs = $leads[$this->otherCompanyId][$this->productId];

        self::assertFalse($theirs->measured);
        self::assertStringContainsString('never been bought', (string) $theirs->reason);
        self::assertFalse($theirs->hasSpread());
    }

    #[Test]
    public function the_suppliers_wider_history_is_that_companys_own_history(): void
    {
        /*
         * The fallback that reads a supplier's orders of anything, when the product's own are too
         * few, reads only the orders of the company being answered. Both companies buy from this
         * wholesaler and one of them waits a month; folding the two together would answer a company
         * that waits five days with a figure of twenty, and the label would still read "measured
         * across this supplier", which would be true of the supplier and false of the company.
         */
        $partnerId = $this->partner(900, 'Wholesaler 900');
        $other = $this->product(602, 'Syringe');

        $this->completedOrder(7051, 900, '2026-03-01', '2026-03-05', partnerId: $partnerId);
        $this->completedOrder(7052, 900, '2026-03-10', '2026-03-16', product: $other, partnerId: $partnerId);

        foreach ([['7061', '2026-03-01', '2026-04-01'], ['7062', '2026-03-10', '2026-04-10'], ['7063', '2026-03-20', '2026-04-20']] as [$id, $from, $to]) {
            $this->completedOrder(
                (int) $id, 900, $from, $to,
                product: $other, companyId: $this->otherCompanyId, partnerId: $partnerId,
            );
        }

        $lead = $this->readAcross([$this->companyId, $this->otherCompanyId])[$this->companyId][$this->productId];

        self::assertSame(LeadTime::MEASURED_SUPPLIER, $lead->source);
        self::assertSame(2, $lead->observations);
        self::assertSame('5.00', $lead->jsonSerialize()['days']);
        self::assertSame($partnerId, $lead->supplierId);
    }

    #[Test]
    public function a_wait_entered_against_the_supplier_answers_where_the_product_has_none(): void
    {
        /*
         * A wait belongs to a supplier, not to a product: one wholesaler against four hundred
         * products should be entered once. It is still only read where nothing was measured, since
         * what a supplier does outranks what anybody says it does.
         */
        $partnerId = $this->partner(900, 'Wholesaler 900');
        $this->order(7031, 900, '2026-03-01', partnerId: $partnerId, received: '0');

        $lead = $this->readAcross(
            [$this->companyId],
            bySupplier: [$this->companyId => [$partnerId => '11']],
        )[$this->companyId][$this->productId];

        self::assertTrue($lead->measured);
        self::assertSame(LeadTime::CONFIGURED, $lead->source);
        self::assertSame('11.00', $lead->jsonSerialize()['days']);
        self::assertSame($partnerId, $lead->supplierId);

        // The product's own entered wait is the narrower of the two and is preferred.
        $narrower = $this->readAcross(
            [$this->companyId],
            byProduct: [$this->companyId => [$this->productId => '4']],
            bySupplier: [$this->companyId => [$partnerId => '11']],
        )[$this->companyId][$this->productId];

        self::assertSame('4.00', $narrower->jsonSerialize()['days']);
    }

    #[Test]
    public function the_suppliers_local_id_travels_with_the_wait(): void
    {
        /*
         * An Odoo partner id is unique within one connection and not across them, so a setting
         * keyed on it would let two servers' partner 900 mean each other's wholesaler. The local
         * row is the identity, and it has to reach whatever matches a supplier's own rule.
         */
        $partnerId = $this->partner(900, 'Wholesaler 900');
        $this->completedOrder(7041, 900, '2026-03-01', '2026-03-04', partnerId: $partnerId);
        $this->completedOrder(7042, 900, '2026-03-10', '2026-03-13', partnerId: $partnerId);
        $this->completedOrder(7043, 900, '2026-03-20', '2026-03-23', partnerId: $partnerId);

        $lead = $this->read();

        self::assertSame($partnerId, $lead->supplierId);
        self::assertSame(900, $lead->supplierOdooId);
        self::assertSame($partnerId, $lead->jsonSerialize()['supplier_id']);
    }

    // ── Fixture ────────────────────────────────────────────────────────────────────────

    private function read(): LeadTime
    {
        return $this->readWithConfigured([]);
    }

    /** @param list<string> $configured */
    private function readWithConfigured(array $configured): LeadTime
    {
        $map = $configured === [] ? [] : [$this->companyId => [$this->productId => $configured[0]]];

        $leads = $this->reader->read([$this->productId], MetricContext::from(
            app(CompanyContext::class)->resolve(
                $this->userWithEverything([$this->companyId]),
                [$this->companyId],
            ),
            DateRange::of('2026-01-01', '2026-12-31'),
            'KWD',
        ), $map);

        self::assertArrayHasKey($this->companyId, $leads);
        self::assertArrayHasKey($this->productId, $leads[$this->companyId]);

        return $leads[$this->companyId][$this->productId];
    }

    /**
     * @param  array<int, array<int, string>>  $byProduct
     * @param  array<int, array<int, string>>  $bySupplier
     * @return array<int, array<int, LeadTime>>
     */
    private function readAcross(array $companyIds, array $byProduct = [], array $bySupplier = []): array
    {
        return $this->reader->read([$this->productId], MetricContext::from(
            app(CompanyContext::class)->resolve($this->userWithEverything($companyIds), $companyIds),
            DateRange::of('2026-01-01', '2026-12-31'),
            'KWD',
        ), $byProduct, $bySupplier);
    }

    private function partner(int $odooId, string $name): int
    {
        return DB::table('partners')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'is_company' => true, 'is_supplier' => true, 'supplier_rank' => 2,
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function product(int $odooId, string $name): int
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => 'P-'.$odooId, 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '3.000',
            'standard_price' => '1.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;
    }

    private function completedOrder(
        int $odooId,
        int $supplier,
        string $orderedOn,
        string $doneOn,
        ?int $product = null,
        ?int $companyId = null,
        ?int $partnerId = null,
    ): void {
        $order = $this->order($odooId, $supplier, $orderedOn, $product, $companyId, $partnerId);
        $this->receipt($order, $odooId + 5000, $doneOn, companyId: $companyId);
    }

    /**
     * @param  string|null  $received  what has arrived; the whole order by default, because an
     *                                 order whose receipts are done IS fully received in Odoo and
     *                                 the fixture must not encode that the quantity is irrelevant
     */
    private function order(
        int $odooId,
        int $supplier,
        string $orderedOn,
        ?int $product = null,
        ?int $companyId = null,
        ?int $partnerId = null,
        ?string $received = null,
    ): int {
        $companyId ??= $this->companyId;

        $orderId = DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'name' => 'PO/'.$odooId,
            'partner_id' => $partnerId,
            'partner_odoo_id' => $supplier, 'partner_name' => 'Wholesaler '.$supplier,
            'date_order' => $orderedOn.' 10:00:00', 'state' => 'purchase',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('purchase_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'purchase_order_id' => $orderId, 'order_odoo_id' => $odooId, 'company_id' => $companyId,
            'product_id' => $product ?? $this->productId, 'product_odoo_id' => 601,
            'name' => 'Line', 'product_qty' => '10', 'qty_received' => $received ?? '10', 'qty_invoiced' => '0',
            'price_unit' => '1.500', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'order_date' => $orderedOn.' 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $odooId;
    }

    private function receipt(
        int $orderOdooId,
        int $odooId,
        ?string $doneOn,
        string $state = 'done',
        ?int $companyId = null,
    ): void {
        DB::table('shipments')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId, 'name' => 'WH/IN/'.$odooId,
            'picking_type_code' => 'incoming', 'state' => $state,
            'scheduled_date' => '2026-05-01 10:00:00',
            'date_done' => $doneOn !== null ? $doneOn.' 10:00:00' : null,
            'purchase_order_odoo_id' => $orderOdooId, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
