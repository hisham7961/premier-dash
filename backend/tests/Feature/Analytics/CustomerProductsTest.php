<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\Product;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The customer's products tab, on a ledger small enough to add up by hand.
 *
 * Note ٣ asked for "كل المنتجات اللي بياخذها بفواتيره" — every product this customer takes on his
 * invoices. Everything below is June 2026 and everything is priced in KWD, so no assertion here
 * depends on an exchange rate; the conversion path has its own tests.
 *
 *   Orion Medical Centre     (Odoo partner 1000, a company)
 *     └── Orion Receiving Dock (partner 1001, commercial parent 1000)
 *        INV-1  05 Jun  First Company
 *            Sterile dressing   10 × 5.000  =  50.000
 *            Syringe 10ml        4 × 25.000 = 100.000
 *            Courier charge                  =   7.000   (no product on the line)
 *        CN-1   12 Jun  First Company   credit note, billed to the dock
 *            Sterile dressing    2 × 5.000  =  10.000   (subtracts)
 *        INV-3  20 Jun  Second Company
 *            Sterile dressing    5 × 5.000  =  25.000
 *   Zenith Polyclinic        (partner 2000)
 *        INV-2  15 Jun  First Company
 *            Sterile dressing  100 × 5.000  = 500.000
 *
 * So, for Orion inside First Company alone: the syringe is 4 units worth 100.000 and the dressing
 * is 8 units worth 40.000, ranked in that order, totalling 140.000 over one courier line that no
 * product accounts for. Zenith's hundred dressings belong to Zenith, and Second Company's five
 * belong to a reader who holds Second Company.
 */
final class CustomerProductsTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private int $dressingId;

    private int $syringeId;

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

        $this->dressingId = $this->product(500, 'Sterile dressing', 'DRS-01');
        $this->syringeId = $this->product(501, 'Syringe 10ml', 'SYR-10');

        $one = $this->invoice('INV-1', 1000, '2026-06-05', commercialParent: 1000);
        $this->line($one, $this->dressingId, '10', '5.000', '50.000');
        $this->line($one, $this->syringeId, '4', '25.000', '100.000');
        // A line Odoo wrote with no product: a charge typed onto the invoice by hand. It is not a
        // product row and it must not be folded into one either.
        $this->line($one, null, '1', '7.000', '7.000', description: 'Courier charge');

        // Billed to the loading bay rather than to the hospital's head office, and still the same
        // customer: the identity is the commercial parent.
        $credit = $this->invoice('CN-1', 1001, '2026-06-12', commercialParent: 1000, type: 'out_refund');
        $this->line($credit, $this->dressingId, '2', '5.000', '10.000', sign: -1, type: 'out_refund');

        $zenith = $this->invoice('INV-2', 2000, '2026-06-15', commercialParent: 2000);
        $this->line($zenith, $this->dressingId, '100', '5.000', '500.000');

        $other = $this->invoice('INV-3', 1000, '2026-06-20', commercialParent: 1000, companyId: $this->otherCompanyId);
        $this->line($other, $this->dressingId, '5', '5.000', '25.000', companyId: $this->otherCompanyId);
    }

    #[Test]
    public function the_tab_lists_what_the_customer_bought_with_the_biggest_first(): void
    {
        $response = $this->actingAs($this->reader())->getJson($this->url());

        $response->assertOk();

        $rows = $response->json('data');

        self::assertCount(2, $rows, 'Two products, and the courier charge is not one of them.');

        self::assertSame($this->syringeId, $rows[0]['product_id']);
        self::assertSame('Syringe 10ml', $rows[0]['name']);
        self::assertSame('SYR-10', $rows[0]['sku']);
        self::assertSame('100.000', $rows[0]['value']['value']);
        self::assertSame('4', $rows[0]['quantity']['value']);
        self::assertSame(1, $rows[0]['invoices']);

        self::assertSame($this->dressingId, $rows[1]['product_id']);
        self::assertSame('40.000', $rows[1]['value']['value']);
        self::assertSame('8', $rows[1]['quantity']['value']);
        // One invoice and one credit note, which is two documents for this product.
        self::assertSame(2, $rows[1]['invoices']);
        /*
         * The dates the customer TOOK it, which is what both clients call them — "Last taken".
         *
         * This used to assert 2026-06-12, the credit note's date: the day some of it went back
         * was published as the day the customer last took it. The invoice is 2026-06-05 and the
         * refund is a week later, so the two answers are told apart here rather than left to
         * agree by accident. The quantity beside the date has always netted through the sign.
         */
        self::assertSame('2026-06-05', $rows[1]['first_invoice_date']);
        self::assertSame('2026-06-05', $rows[1]['last_invoice_date']);

        // Which of the owner's companies billed it, for the company label on the row.
        self::assertSame([$this->companyId], $rows[0]['company_ids']);
    }

    /**
     * The total is the column's own sum, not a separately computed figure beside it.
     *
     * A reader who adds the value column up on screen has to agree with the total under it. The
     * figures are summed in exact decimal from the rows themselves for that reason; a second
     * aggregate query converting from coarser cells can land a rounding unit away, and then the
     * reader is right and the screen is wrong.
     */
    #[Test]
    public function the_total_is_the_exact_sum_of_the_rows_it_sits_under(): void
    {
        $response = $this->actingAs($this->reader())->getJson($this->url());

        $response->assertOk();

        $rows = $response->json('data');
        $summed = array_sum(array_map(static fn (array $row): float => (float) $row['value']['value'], $rows));

        self::assertSame('140.000', $response->json('meta.total.value'));
        self::assertEqualsWithDelta(140.0, $summed, 0.0005);
        self::assertSame('ok', $response->json('meta.total.state'));
        self::assertSame(2, $response->json('meta.products'));
        self::assertSame(2, $response->json('meta.shown'));
    }

    /**
     * The share each product takes of what the customer spent.
     *
     * Checked against the total rather than asserted as a literal, so the assertion stays true if
     * the fixture's amounts ever change: the syringe is 100 of 140 and the dressing 40 of 140.
     */
    #[Test]
    public function each_row_carries_its_share_of_the_customers_spend(): void
    {
        $rows = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data');

        self::assertEqualsWithDelta(100 / 140 * 100, (float) $rows[0]['share_percent'], 0.0001);
        self::assertEqualsWithDelta(40 / 140 * 100, (float) $rows[1]['share_percent'], 0.0001);
    }

    /**
     * A credit note subtracts, through Odoo's own sign column.
     *
     * Ten dressings bought and two returned is eight, not twelve and not ten. The quantity and
     * the value both have to move, or the tab says the customer takes more of something than he
     * has kept.
     */
    #[Test]
    public function a_credit_note_subtracts_rather_than_adding_a_second_purchase(): void
    {
        $rows = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data');
        $dressing = $this->rowFor($rows, $this->dressingId);

        self::assertSame('8', $dressing['quantity']['value']);
        self::assertSame('40.000', $dressing['value']['value']);
    }

    /**
     * A line with no product is counted and named, not silently dropped.
     *
     * The courier charge is 7.000 of the invoice and no product accounts for it. A reader
     * comparing this tab against the invoice would otherwise be hunting a discrepancy that the
     * response can simply state.
     */
    #[Test]
    public function a_line_with_no_product_is_reported_rather_than_folded_into_one(): void
    {
        $response = $this->actingAs($this->reader())->getJson($this->url());

        $response->assertOk();
        self::assertSame(1, $response->json('meta.lines_without_product'));
        self::assertNotContains('Courier charge', array_column($response->json('data'), 'name'));
    }

    /*
     * ---------------------------------------------------------------------------------------
     * Isolation. Three different boundaries, and a product aggregation can breach any of them:
     * the customer's own identity, the company, and the connected Odoo account.
     * ---------------------------------------------------------------------------------------
     */

    #[Test]
    public function another_customers_lines_are_not_in_this_customers_products(): void
    {
        $rows = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data');

        // Zenith bought a hundred of the same dressing. If the identity predicate were wrong this
        // row would read 108 and nothing on the screen would say whose hundred it was.
        self::assertSame('8', $this->rowFor($rows, $this->dressingId)['quantity']['value']);
    }

    #[Test]
    public function a_company_the_reader_does_not_hold_contributes_nothing(): void
    {
        // First Company alone: the five dressings Second Company billed are out of scope.
        $alone = $this->actingAs($this->reader())->getJson($this->url())->assertOk();
        self::assertSame('8', $this->rowFor($alone->json('data'), $this->dressingId)['quantity']['value']);
        self::assertSame('140.000', $alone->json('meta.total.value'));

        // Both companies, asked for deliberately: the same customer, five dressings more.
        $both = $this->actingAs($this->readerOf([$this->companyId, $this->otherCompanyId]))
            ->getJson($this->acrossCompanies($this->url()))
            ->assertOk();

        $dressing = $this->rowFor($both->json('data'), $this->dressingId);
        self::assertSame('13', $dressing['quantity']['value']);
        self::assertSame('65.000', $dressing['value']['value']);
        self::assertSame('165.000', $both->json('meta.total.value'));
        self::assertSame([$this->companyId, $this->otherCompanyId], $dressing['company_ids']);
    }

    #[Test]
    public function a_customer_of_a_company_the_reader_does_not_hold_is_not_found(): void
    {
        // The same answer `show()` gives, and for the same reason: a 403 here would confirm that
        // the customer exists in a company this reader cannot see.
        $outsider = $this->readerOf([$this->otherCompanyId]);

        $this->actingAs($outsider)->getJson($this->url())->assertNotFound();
    }

    /**
     * Another Odoo account's partner 1000 is a different business.
     *
     * Odoo numbers every database's partners from 1, so a second connected account has a partner
     * 1000 of its own. Grouping on the bare partner id would fold its invoice lines into this
     * customer's products — and the reader below holds a company in both accounts, so no company
     * predicate would catch it. Only the identity pair does.
     */
    #[Test]
    public function another_odoo_accounts_partner_with_the_same_id_is_a_different_customer(): void
    {
        $elsewhere = $this->secondAccount();

        $reader = $this->readerOf([$this->companyId, $elsewhere->id]);

        $response = $this->actingAs($reader)->getJson($this->acrossCompanies($this->url()));

        $response->assertOk();

        $rows = $response->json('data');

        self::assertCount(2, $rows, 'The other account\'s product is not this customer\'s.');
        self::assertSame('8', $this->rowFor($rows, $this->dressingId)['quantity']['value']);
        self::assertSame('140.000', $response->json('meta.total.value'));
    }

    #[Test]
    public function a_reader_without_the_customer_permission_cannot_reach_the_tab(): void
    {
        // The route's own gate. `sales.view` is deliberately the permission held here: a reader
        // who may see orders but not customers must not reach a customer's purchasing through
        // this door.
        $reader = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        $this->actingAs($reader)->getJson($this->url())->assertForbidden();
    }

    /*
     * ---------------------------------------------------------------------------------------
     * Honesty about what the figures are.
     * ---------------------------------------------------------------------------------------
     */

    #[Test]
    public function the_period_basis_narrows_the_list_to_the_selected_range(): void
    {
        // 01–10 June holds INV-1 and not the credit note, so the dressing reads ten rather than
        // eight. The default is the whole history, and the response says which it answered.
        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/customers/'.$this->identity(1000).'/products?basis=period&range=custom&start=2026-06-01&end=2026-06-10');

        $response->assertOk();
        self::assertSame('period', $response->json('meta.basis'));
        self::assertSame('10', $this->rowFor($response->json('data'), $this->dressingId)['quantity']['value']);

        self::assertSame('all_time', $this->actingAs($this->reader())->getJson($this->url())->json('meta.basis'));
    }

    #[Test]
    public function an_unknown_basis_is_refused_rather_than_quietly_defaulted(): void
    {
        $this->actingAs($this->reader())
            ->getJson($this->url().'&basis=lifetime')
            ->assertUnprocessable();
    }

    /**
     * Quantities in units that do not convert into each other are not added.
     *
     * The same dressing billed by the box on one invoice and by the kilogram on another has no
     * combined count at all — there is no ratio between a box and a kilogram, and a sum of the
     * two would be a fabricated figure with a plausible shape. The value is still a value: money
     * adds whatever the goods were measured in.
     */
    #[Test]
    public function a_quantity_in_units_that_do_not_convert_is_unavailable_rather_than_summed(): void
    {
        $box = $this->unit(900, 'Box', category: 1);
        $kilogram = $this->unit(901, 'Kilogram', category: 2);

        $byBox = $this->invoice('INV-4', 1000, '2026-06-25', commercialParent: 1000);
        $this->line($byBox, $this->dressingId, '3', '5.000', '15.000', uomId: $box);

        $byWeight = $this->invoice('INV-5', 1000, '2026-06-26', commercialParent: 1000);
        $this->line($byWeight, $this->dressingId, '3', '5.000', '15.000', uomId: $kilogram);

        $rows = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data');
        $dressing = $this->rowFor($rows, $this->dressingId);

        self::assertSame('unavailable', $dressing['quantity']['state']);
        self::assertSame(Unavailable::UNITS_DO_NOT_CONVERT, $dressing['quantity']['reason']);
        // 40.000 already on file, plus the two new lines: money adds whatever the goods were
        // measured in, so the value is still answered while the count is not.
        self::assertSame('70.000', $dressing['value']['value']);
        // And the total still adds up to the rows beneath it: a product whose quantity cannot be
        // stated is not a product whose value is missing.
        self::assertSame('170.000', $this->actingAs($this->reader())->getJson($this->url())->json('meta.total.value'));
    }

    /**
     * A share of a total that is not positive is not a share.
     *
     * A window in which returns outweigh purchases has a negative total — `price_subtotal *
     * sign`, and a credit-note line's sign is −1, so this is an ordinary outcome and not an
     * edge case. The guard used to be "not zero", so the total was divided by: the only product
     * actually bought read *"Share of spend −200.0%"* and the one returned read *"300.0%"*.
     */
    #[Test]
    public function a_share_of_a_negative_total_is_withheld_rather_than_inverted(): void
    {
        $syringe = $this->product(4300, 'Syringe 20ml', 'SYR-20');
        $pack = $this->product(4301, 'Sterile pack', 'PACK-1');

        // July, so the window holds these two documents and nothing the fixture set up.
        $bought = $this->invoice('INV-80', 1000, '2026-07-10', commercialParent: 1000);
        $this->line($bought, $syringe, '4', '25.000', '100.000');

        // Returned more than was bought in the window — the goods were bought before it.
        $returned = $this->invoice('CN-80', 1000, '2026-07-12', commercialParent: 1000, type: 'out_refund');
        $this->line($returned, $pack, '30', '5.000', '150.000', sign: -1, type: 'out_refund');

        $url = $this->url().'&basis=period&range=custom&start=2026-07-01&end=2026-07-31';
        $body = $this->actingAs($this->reader())->getJson($url)->assertOk()->json();

        self::assertSame('-50.000', $body['meta']['total']['value'], 'the window really is negative');

        foreach ($body['data'] as $row) {
            self::assertNull(
                $row['share_percent'],
                'a share of a total that is not positive is arithmetic, not a statement: '
                .$row['name'].' claimed '.var_export($row['share_percent'], true),
            );
        }
    }

    /**
     * The footer adds up the rows the reader can see.
     *
     * The total was computed over every product while the rows were sliced to the limit, so a
     * cut list carried a figure that is not the sum of the column above it. Three places in this
     * codebase promise the opposite, this file's own `total()` docblock among them.
     */
    #[Test]
    public function a_cut_list_totals_the_rows_it_returns(): void
    {
        $gauze = $this->product(4400, 'Gauze A', 'GZ-A');
        $tape = $this->product(4401, 'Tape B', 'TP-B');

        $invoice = $this->invoice('INV-90', 1000, '2026-06-10', commercialParent: 1000);
        $this->line($invoice, $gauze, '1', '10.000', '10.000');
        $this->line($invoice, $tape, '1', '7.000', '7.000');

        $body = $this->actingAs($this->reader())->getJson($this->url().'&limit=1')->assertOk()->json();

        $rows = $body['data'];
        self::assertCount(1, $rows, 'the limit is what makes this case the case');

        $total = $body['meta']['total'];

        self::assertSame(
            $rows[0]['value']['value'],
            $total['value'],
            'the footer is not the sum of the one row under it',
        );
        // And the reader is still told the list was cut, so the figure is not mistaken for the
        // customer's whole spend.
        self::assertGreaterThan($body['meta']['shown'], $body['meta']['products']);
    }

    /**
     * The fold ceiling counts products, and a line with no product is not one.
     *
     * `$grouped` deliberately carries the null-`product_id` group — a courier charge, or a
     * product this mirror has not got yet — and that group is never folded. It was still
     * compared against the ceiling, so one product-less line took a place in a limit about how
     * many products may be converted, and a customer at exactly the limit was refused for being
     * one over it.
     */
    #[Test]
    public function a_line_with_no_product_takes_no_place_in_the_fold_ceiling(): void
    {
        // One product and one product-less line: two groups, one product.
        $swab = $this->product(4500, 'Swab', 'SWB-1');

        $invoice = $this->invoice('INV-100', 1000, '2026-07-05', commercialParent: 1000);
        $this->line($invoice, $swab, '2', '5.000', '10.000');
        $this->line($invoice, null, '1', '3.000', '3.000', description: 'Courier');

        config(['premier.analytics.max_fold_rows' => 1]);

        $body = $this->actingAs($this->reader())
            ->getJson($this->url().'&basis=period&range=custom&start=2026-07-01&end=2026-07-31')
            ->assertOk()
            ->json();

        self::assertNull(
            $body['meta']['unavailable_reason'],
            'one product and one product-less line is one product, which is at the ceiling',
        );
        self::assertSame(1, $body['meta']['products']);
        self::assertSame(1, $body['meta']['lines_without_product']);
    }

    /**
     * Two refusals at once are a refusal, not a crash.
     *
     * A product billed in two unit categories has no combined count, and a mirror part-way
     * through the full resynchronisation has some of that product's rows classified and some
     * not. Both facts are ordinary and they arrive together — the resync is the very thing the
     * second refusal tells the owner to run.
     *
     * `CommercialBasis::decide()` had no guard for a figure already refused and handed a null
     * value to `Metric::estimated()`, whose first argument cannot be null. The whole tab answered
     * 500: not one row missing a quantity, the entire purchased-products list gone, for a reader
     * whose only sin was to look during a resync.
     */
    #[Test]
    public function a_quantity_refused_for_its_units_survives_a_mirror_part_way_through_a_resync(): void
    {
        $box = $this->unit(910, 'Carton', category: 1);
        $kilogram = $this->unit(911, 'Kilo', category: 2);

        $gauze = $this->product(4100, 'Gauze roll', 'GZ-1');

        $byBox = $this->invoice('INV-60', 1000, '2026-06-25', commercialParent: 1000);
        $this->line($byBox, $gauze, '3', '5.000', '15.000', uomId: $box, displayType: 'product');

        // The same product on another invoice, in another unit category, on a row Odoo's kind
        // has not come across for yet.
        $byWeight = $this->invoice('INV-61', 1000, '2026-06-26', commercialParent: 1000);
        $this->line($byWeight, $gauze, '3', '5.000', '15.000', uomId: $kilogram, displayType: null);

        $rows = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data');
        $row = $this->rowFor($rows, $gauze);

        // The unit refusal is the one kept — it was written first and is the more specific of the
        // two — and what the classification reading learned is in the meta beside it.
        self::assertSame('unavailable', $row['quantity']['state']);
        self::assertSame(Unavailable::UNITS_DO_NOT_CONVERT, $row['quantity']['reason']);
        self::assertSame(1, $row['quantity']['meta']['unclassified_rows']);
        self::assertSame(1, $row['quantity']['meta']['classified_rows']);

        // The money is unaffected: it adds whatever the goods were measured in.
        self::assertSame('30.000', $row['value']['value']);
    }

    /**
     * A deposit product's quantity is a known nought, not a refusal about rows nobody counted.
     *
     * Odoo takes a deposit on one invoice and writes the cancelling deduction on the final one.
     * Both rows are down payments, so the quantity leaves both out and the answer is nought —
     * and the classification reading beside it has to be over those same rows, or it reports two
     * unclassified lines for a figure standing on none and loses the nought to a refusal.
     */
    #[Test]
    public function a_deposit_products_quantity_is_nought_whatever_its_rows_record(): void
    {
        $deposit = $this->product(4200, 'Deposit', 'DEP-1');

        $taken = $this->invoice('INV-70', 1000, '2026-06-25', commercialParent: 1000);
        $this->line($taken, $deposit, '1', '300.000', '300.000', isDownPayment: true, displayType: null);

        $final = $this->invoice('INV-71', 1000, '2026-06-26', commercialParent: 1000);
        $this->line($final, $deposit, '-1', '300.000', '-300.000', isDownPayment: true, displayType: null);

        $rows = $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data');
        $row = $this->rowFor($rows, $deposit);

        self::assertSame('ok', $row['quantity']['state']);
        self::assertSame('0', $row['quantity']['value']);
    }

    /**
     * Ranking by value cannot be paged in SQL, so it has the engine's own ceiling.
     *
     * The top of the list is not findable from a page: the value a page would be cut on does not
     * exist until every product's money has been converted. The ceiling is lowered to one here
     * rather than seeding a hundred thousand products, which is what the customer list's own
     * ceiling test does.
     */
    #[Test]
    public function a_fold_too_large_is_refused_rather_than_attempted(): void
    {
        config(['premier.analytics.max_fold_rows' => 1]);

        $response = $this->actingAs($this->reader())->getJson($this->url());

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
        self::assertSame(Unavailable::RESULT_TOO_LARGE, $response->json('meta.unavailable_reason'));
        self::assertSame(1, $response->json('meta.ceiling'));
        // Not zero. "No products" and "the products were not counted" are different statements.
        self::assertNull($response->json('meta.products'));
        self::assertNull($response->json('meta.total'));
    }

    /**
     * A product whose value could not be converted is not a product worth nothing.
     *
     * A dirham line on a day with no rate on file has no honest figure in dinars. The row says
     * so, it sorts below every known amount rather than being planted among them as though its
     * position were a fact, and the total goes with it — a total missing one product reads as a
     * smaller spend than the customer actually made.
     */
    #[Test]
    public function a_value_that_cannot_be_converted_is_unavailable_and_sorts_last(): void
    {
        $foreign = $this->invoice('INV-6', 1000, '2026-06-28', commercialParent: 1000);
        // A big figure deliberately: ranked on the number it would have had, this row would be
        // first. It is last, because an unavailable figure has no number to be ranked on.
        $this->line($foreign, $this->syringeId, '9', '1000.000', '9000.000', currency: 'AED');

        $response = $this->actingAs($this->reader())->getJson($this->url());

        $response->assertOk();

        $rows = $response->json('data');

        self::assertSame($this->dressingId, $rows[0]['product_id'], 'The known amount ranks first.');
        self::assertSame($this->syringeId, $rows[1]['product_id']);
        self::assertSame('unavailable', $rows[1]['value']['state']);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $rows[1]['value']['reason']);
        // No share of a spend that is not known, and no zero standing in for one.
        self::assertNull($rows[1]['share_percent']);
        self::assertSame('unavailable', $response->json('meta.total.state'));
        self::assertNull($response->json('meta.total.value'));
    }

    /**
     * A deposit is money this customer paid and nothing this customer took.
     *
     * Odoo bills one as an ordinary `display_type = 'product'` line at quantity 1 against a
     * deposit service product, so this screen — which answers "what does this customer take, and
     * how much of it" — would otherwise report one unit of it as a thing delivered. The row stays,
     * because its money is the customer's spend and leaving it out would make the total smaller
     * than the invoices; only the quantity leaves it out.
     */
    #[Test]
    public function a_deposit_line_is_spend_without_a_quantity(): void
    {
        $deposit = $this->product(2_600, 'Deposit', 'SKU-DEP');

        $invoice = $this->invoice('INV-7', 1000, '2026-06-29', commercialParent: 1000);
        $this->line($invoice, $deposit, '1', '300.000', '300.000', isDownPayment: true);

        $response = $this->actingAs($this->reader())->getJson($this->url());

        $response->assertOk();
        $row = $this->rowFor($response->json('data'), $deposit);

        self::assertSame('300.000', $row['value']['value'], 'A deposit is spend.');
        self::assertSame('0', $row['quantity']['value'],
            'And nought units of it were delivered — not the one unit Odoo writes on the line.');
        self::assertSame(1, $row['lines'], 'It is still a line of its document.');
    }

    /**
     * The owner's reopened P1, reproduced: one sale read as three.
     *
     * Where stock is valued at invoicing, Odoo posts the cost of the sale onto the invoice itself —
     * a debit to expense and a credit to stock valuation, both carrying the revenue line's product
     * **and its quantity**. One sale of N units therefore sits in `invoice_items` as three rows of
     * N, and the pair is equal and opposite in money so no total ever disagreed.
     *
     * `commercialLines()` was written to exclude them, and it does — *when Odoo has said what kind
     * of line each row is*. `COMMERCIAL_LINE_KINDS` is `[null, 'product']`, and the null is
     * deliberate: a row this mirror cannot classify is counted, because excluding it would empty
     * every quantity in the application on an Odoo too old to answer the field.
     *
     * **On a mirror written before the field was requested, every row is null.** So every row is
     * counted, the correction is in the code and absent from the data, and the owner reads three
     * times the quantity they sold with nothing on the screen to say the figure is not known.
     *
     * That is the defect, and it is not a quantity that is wrong by a factor. It is a quantity that
     * is **unknown** being published as a fact.
     */
    #[Test]
    public function a_quantity_counted_off_rows_this_mirror_cannot_classify_is_not_a_fact(): void
    {
        // A product of this test's own, so the arithmetic below is only this test's.
        $gauze = $this->product(2_700, 'Gauze roll', 'SKU-GAUZE');

        $invoice = $this->invoice('INV-8', 1000, '2026-06-30', commercialParent: 1000);

        // One sale of ten, and the two halves of its cost posting — exactly as a pre-correction
        // synchronisation wrote them: every row carrying the product, the quantity and no kind.
        $this->line($invoice, $gauze, '10', '5.000', '50.000', displayType: null);
        $this->line($invoice, $gauze, '10', '1.500', '15.000', displayType: null);
        $this->line($invoice, $gauze, '10', '-1.500', '-15.000', displayType: null);

        $response = $this->actingAs($this->reader())->getJson($this->url());

        $response->assertOk();
        $row = $this->rowFor($response->json('data'), $gauze);

        self::assertSame(
            'unavailable',
            $row['quantity']['state'],
            'thirty is not an estimate of ten: the mirror cannot tell which of the three rows is '
            .'the sale, so the quantity is not known and must not be published as one',
        );
        self::assertSame(Unavailable::LINES_NOT_CLASSIFIED, $row['quantity']['reason']);
        self::assertNull($row['quantity']['value'], 'and no number stands in for it');

        // The money is untouched. The cost pair is equal and opposite, so the spend was never
        // wrong — which is exactly why this went unnoticed for so long.
        self::assertSame('50.000', $row['value']['value']);
    }

    /** With the kinds recorded, the same three rows are one sale of ten and say so. */
    #[Test]
    public function the_same_three_rows_with_their_kinds_recorded_are_one_sale(): void
    {
        $gauze = $this->product(2_701, 'Gauze roll', 'SKU-GAUZE-2');

        $invoice = $this->invoice('INV-9', 1000, '2026-06-30', commercialParent: 1000);

        $this->line($invoice, $gauze, '10', '5.000', '50.000', displayType: 'product');
        $this->line($invoice, $gauze, '10', '1.500', '15.000', displayType: 'cogs');
        $this->line($invoice, $gauze, '10', '-1.500', '-15.000', displayType: 'cogs');

        $row = $this->rowFor(
            $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data'),
            $gauze,
        );

        self::assertSame('ok', $row['quantity']['state']);
        self::assertSame('10', $row['quantity']['value']);
    }

    /** A sale of which nobody said whether it is a down payment is counted, and is not called measured. */
    #[Test]
    public function a_line_without_an_answer_about_down_payments_makes_the_quantity_an_estimate(): void
    {
        $gauze = $this->product(2_702, 'Gauze roll', 'SKU-GAUZE-3');
        $this->line($this->invoice('INV-10', 1000, '2026-06-30', commercialParent: 1000), $gauze, '10', '5.000', '50.000', isDownPayment: null);

        $row = $this->rowFor(
            $this->actingAs($this->reader())->getJson($this->url())->assertOk()->json('data'),
            $gauze,
        );

        self::assertSame(['estimated', '10'], [$row['quantity']['state'], $row['quantity']['value']]);
        self::assertSame('ok', $row['value']['state'], 'the money is not in doubt');
    }

    #[Test]
    public function a_customer_with_no_invoice_lines_is_empty_without_a_refusal(): void
    {
        $this->partner(3000, 'Quiet Clinic', isCompany: true);

        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/customers/'.$this->identity(3000).'/products');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
        self::assertSame(0, $response->json('meta.products'));
        self::assertNull($response->json('meta.unavailable_reason'));
        self::assertNull($response->json('meta.total'));
    }

    /* ----------------------------------------------------------------------------------- */

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function rowFor(array $rows, int $productId): array
    {
        foreach ($rows as $row) {
            if ($row['product_id'] === $productId) {
                return $row;
            }
        }

        self::fail("No row for product {$productId}.");
    }

    private function identity(int $odooId): string
    {
        return $this->connectionId.':'.$odooId;
    }

    private function url(): string
    {
        return '/api/v1/customers/'.$this->identity(1000).'/products?range=custom&start=2026-06-01&end=2026-06-30';
    }

    /** A reader entitled to this screen and to one company. */
    private function reader(): User
    {
        return $this->readerOf([$this->companyId]);
    }

    /**
     * @param  list<int>  $companyIds
     */
    private function readerOf(array $companyIds): User
    {
        // `reports.view_combined` is what `acrossCompanies()` needs; `userWith` does not add it.
        return $this->userWith(
            [Permissions::SALES_VIEW_CUSTOMERS, Permissions::REPORTS_VIEW_COMBINED],
            $companyIds,
        );
    }

    /** A second connected Odoo account, with its own company and its own partner 1000. */
    private function secondAccount(): Company
    {
        $connection = OdooConnection::query()->create([
            'name' => 'Another account',
            'base_url' => 'https://another-account.odoo.example',
            'provider' => 'mock',
            'is_active' => true,
            'timeout_seconds' => 30,
            'max_concurrency' => 2,
            'max_retries' => 1,
            'page_size' => 100,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        $company = Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 1,
            'name' => 'A Different Business',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 3,
        ]);

        Partner::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 1000,
            'company_id' => $company->id,
            'name' => 'Unrelated Hospital',
            'display_name' => 'Unrelated Hospital',
            'is_company' => true,
            'commercial_partner_odoo_id' => 1000,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
        ]);

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 500,
            'company_id' => $company->id,
            'name' => 'Something else entirely',
            'default_code' => 'OTH-01',
            'product_type' => 'consu',
            'is_storable' => true,
            'list_price' => '5.000',
            'active' => true,
        ]);

        $invoice = Invoice::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 9001,
            'company_id' => $company->id,
            'name' => 'OTHER-1',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-18',
            'date' => '2026-06-18',
            'partner_odoo_id' => 1000,
            'commercial_partner_odoo_id' => 1000,
            'amount_untaxed' => '900.000',
            'amount_tax' => '0.000',
            'amount_total' => '900.000',
            'amount_untaxed_signed' => '900.000',
            'amount_total_signed' => '900.000',
            'amount_residual' => '900.000',
            'amount_residual_signed' => '900.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
        ]);

        InvoiceItem::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 9101,
            'invoice_id' => $invoice->id,
            'move_odoo_id' => $invoice->odoo_id,
            'company_id' => $company->id,
            'product_id' => $product->id,
            'product_odoo_id' => 500,
            'name' => 'Something else entirely',
            'quantity' => '180',
            'price_unit' => '5.000',
            'discount' => '0',
            'price_subtotal' => '900.000',
            'price_total' => '900.000',
            'currency_code' => 'KWD',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'invoice_date' => '2026-06-18',
            'sign' => 1,
        ]);

        return $company;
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

    private function product(int $odooId, string $name, string $sku): int
    {
        return (int) Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            // Null, as Odoo shares a product between the companies of one database. The lines
            // carry the company; the product does not.
            'company_id' => null,
            'name' => $name,
            'default_code' => $sku,
            'product_type' => 'consu',
            'is_storable' => true,
            'list_price' => '5.000',
            'active' => true,
        ])->id;
    }

    private function unit(int $odooId, string $name, int $category): int
    {
        return (int) UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'category_odoo_id' => $category,
            'category_name' => 'Category '.$category,
            'unit_group' => 'category:'.$category,
            'factor' => '1',
            'factor_inv' => '1',
            'uom_type' => 'reference',
            'reference_name' => $name,
            'active' => true,
        ])->id;
    }

    private function invoice(
        string $number,
        int $partnerOdooId,
        string $date,
        int $commercialParent,
        string $type = 'out_invoice',
        ?int $companyId = null,
    ): Invoice {
        return Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($number),
            'company_id' => $companyId ?? $this->companyId,
            'name' => $number,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $commercialParent,
            'move_type' => $type,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => $date,
            'date' => $date,
            'amount_untaxed' => '0.000',
            'amount_tax' => '0.000',
            'amount_total' => '0.000',
            'amount_untaxed_signed' => '0.000',
            'amount_total_signed' => '0.000',
            'amount_residual' => '0.000',
            'amount_residual_signed' => '0.000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
        ]);
    }

    private function line(
        Invoice $invoice,
        ?int $productId,
        string $quantity,
        string $unitPrice,
        string $subtotal,
        int $sign = 1,
        string $type = 'out_invoice',
        ?string $description = null,
        ?int $companyId = null,
        ?int $uomId = null,
        string $currency = 'KWD',
        // Odoo's own answer about an ordinary line. Null is no answer, and makes the quantity an estimate.
        ?bool $isDownPayment = false,
        /**
         * What kind of line Odoo called it. `product` by default, which is what a mirror holds
         * after one full synchronisation and what every test here is about.
         *
         * It used to be null, which is what a mirror written before this field was requested
         * holds on every row — and `CommercialBasis` now refuses to publish a quantity counted
         * off rows like that, correctly, because a cost posting cannot be told from a sale on
         * them. Leaving the default at null would have made every test in this file assert the
         * refusal rather than the figure.
         */
        ?string $displayType = 'product',
    ): void {
        static $sequence = 0;
        $sequence++;

        InvoiceItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000 + $sequence,
            'invoice_id' => $invoice->id,
            'move_odoo_id' => $invoice->odoo_id,
            'company_id' => $companyId ?? $invoice->company_id,
            'product_id' => $productId,
            'uom_id' => $uomId,
            'is_downpayment' => $isDownPayment,
            // Null by default, which is what a mirror written before `display_type` was requested
            // holds on every row — and the state the owner's own installation is in.
            'display_type' => $displayType,
            'name' => $description,
            'quantity' => $quantity,
            'price_unit' => $unitPrice,
            'discount' => '0',
            'price_subtotal' => $subtotal,
            'price_total' => $subtotal,
            'currency_code' => $currency,
            'move_type' => $type,
            'move_state' => 'posted',
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'sign' => $sign,
        ]);
    }
}
