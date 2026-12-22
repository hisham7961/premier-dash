<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;

/** Orders against what was delivered, received and invoiced, and expenses against their categories. */
final class OrderChecksTest extends AuditTestCase
{
    // ─── Sales ───

    #[Test]
    public function an_order_invoiced_for_more_than_was_ordered_is_valued_at_its_own_price(): void
    {
        // Three for ten: a unit price of 3.333 would make the one extra unit worth less than it is.
        $order = $this->books->order('S00001', '2026-03-05', [
            ['ordered' => '3', 'invoiced' => '4', 'subtotal' => '10.000'],
            ['ordered' => '5', 'invoiced' => '5', 'subtotal' => '50.000'],
        ]);
        $this->books->order('S00002', '2026-03-05', [['ordered' => '2', 'invoiced' => '2']]);

        $result = $this->examine('invoiced_beyond_ordered');

        self::assertSame(['S00001'], $this->references($result));
        self::assertSame('3.333', substr((string) $result->amount, 0, 5));
        self::assertSame('KWD', $result->currency);
        self::assertSame(2, $result->examined);
        self::assertSame(['type' => 'order', 'id' => $order->id], $result->evidence[0]['link']);
        self::assertSame(1, (int) $result->evidence[0]['values'][0]['value']);
    }

    /** A deposit is an order line of nought units that is invoiced once. */
    #[Test]
    public function a_down_payment_is_not_an_over_invoiced_order(): void
    {
        $this->books->order('S00001', '2026-03-05', [
            ['ordered' => '1', 'invoiced' => '0'],
            ['ordered' => '0', 'invoiced' => '1', 'subtotal' => '0'],
        ]);

        self::assertSame(CheckResult::CLEAN, $this->examine('invoiced_beyond_ordered')->status);
    }

    #[Test]
    public function a_quotation_and_a_cancelled_order_are_not_examined(): void
    {
        $this->books->order('S00001', '2026-03-05', [['ordered' => '1', 'invoiced' => '9']], ['state' => 'draft']);
        $this->books->order('S00002', '2026-03-05', [['ordered' => '1', 'invoiced' => '9']], ['state' => 'cancel']);

        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine('invoiced_beyond_ordered')->code);
    }

    #[Test]
    public function boxes_and_litres_are_never_added_up(): void
    {
        $this->books->order('S00001', '2026-03-05', [
            ['ordered' => '1', 'invoiced' => '3', 'uom' => 1],
            ['ordered' => '1', 'invoiced' => '2', 'uom' => 2],
        ]);
        $this->books->order('S00002', '2026-03-06', [
            ['ordered' => '1', 'invoiced' => '3', 'uom' => 1],
            ['ordered' => '1', 'invoiced' => '2', 'uom' => 1],
        ]);

        $rows = array_column($this->examine('invoiced_beyond_ordered')->evidence, null, 'reference');

        self::assertSame(['count', 'money'], array_column($rows['S00001']['values'], 'kind'));
        self::assertSame(['count', 'quantity', 'money'], array_column($rows['S00002']['values'], 'kind'));
        self::assertSame(3, (int) $rows['S00002']['values'][1]['value']);
    }

    #[Test]
    public function a_delivery_without_an_invoice_is_found_and_an_order_only_waiting_is_counted(): void
    {
        $this->books->order('S00001', '2026-03-05', [
            ['ordered' => '4', 'moved' => '3', 'invoiced' => '1', 'subtotal' => '40.000'],
        ], ['invoice_status' => 'to invoice', 'delivery_status' => 'partial']);
        $this->books->order('S00002', '2026-03-05', [['ordered' => '4']], ['invoice_status' => 'to invoice', 'delivery_status' => 'pending']);
        $this->books->order('S00003', '2026-03-05', [['ordered' => '4', 'moved' => '4', 'invoiced' => '4']], ['invoice_status' => 'invoiced']);
        // Delivered in full and settled some other way: Odoo says there is nothing left to invoice.
        $this->books->order('S00004', '2026-03-05', [['ordered' => '4', 'moved' => '4']], ['invoice_status' => 'no']);

        $result = $this->examine('delivered_not_invoiced');

        self::assertSame(['S00001'], $this->references($result));
        self::assertSame(20, (int) $result->amount);
        self::assertSame(['orders_examined' => 4, 'orders_to_invoice' => 2], array_diff_key($result->figures, ['conditions' => 0]));
        self::assertSame(1, $result->unjudged[0]['count']);
    }

    /** A subscription is billed on its own calendar, and a check of its own reads that. */
    #[Test]
    public function a_recurring_order_is_not_missing_an_invoice_for_being_active(): void
    {
        $this->books->order('S00001', '2026-03-05', [['ordered' => '1', 'moved' => '1']], ['invoice_status' => 'to invoice', 'is_subscription' => true]);

        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine('delivered_not_invoiced')->code);
    }

    /** A month whose invoices were never read must not look like a month with nothing left to invoice. */
    #[Test]
    public function a_missing_invoice_is_not_looked_for_until_orders_and_invoices_have_been_read(): void
    {
        $this->books->order('S00001', '2026-03-05', [['ordered' => '4', 'moved' => '4', 'invoiced' => '4']], ['invoice_status' => 'invoiced']);

        foreach (['sales_orders', 'sales_order_lines', 'invoices'] as $step) {
            DB::table('sync_checkpoints')->where('step_key', $step)->update(['last_success_at' => null]);
            $result = $this->examine('delivered_not_invoiced');
            self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NEVER_SYNCHRONISED], [$result->status, $result->code], $step);
            DB::table('sync_checkpoints')->where('step_key', $step)->update(['last_success_at' => now()]);
        }

        self::assertSame(CheckResult::CLEAN, $this->examine('delivered_not_invoiced')->status);
    }

    #[Test]
    public function goods_invoiced_and_not_delivered_are_found_and_what_may_be_on_its_way_is_counted(): void
    {
        $goods = $this->books->product('Fixture goods');
        $line = static fn (string $ordered, string $moved, string $invoiced, int $product): array => [
            'ordered' => $ordered, 'moved' => $moved, 'invoiced' => $invoiced, 'subtotal' => '40.000', 'product' => $product,
        ];
        // 15 July less thirty days.
        $this->books->order('S00001', '2026-06-15', [$line('4', '1', '3', $goods), $line('4', '4', '4', $goods)]);
        $this->books->order('S00002', '2026-06-16', [$line('4', '0', '4', $goods)]);
        // Two of the six were never ordered. That is the other check's to say.
        $this->books->order('S00003', '2026-03-05', [$line('4', '0', '6', $goods)]);
        $this->books->order('S00004', '2026-03-05', [$line('4', '0', '4', $this->books->product('Fixture work', 'service'))]);
        $this->books->order('S00005', '2026-03-05', [$line('4', '0', '4', 900001)]);
        $this->books->order('S00006', '2026-03-05', [$line('4', '0', '4', $goods)], ['is_subscription' => true]);
        $this->books->order('S00007', '2026-03-05', [$line('4', '0', '0', $goods), $line('0', '0', '1', $goods)]);

        $result = $this->examine('invoiced_not_delivered', to: '2026-07-15');
        $rows = array_column($result->evidence, null, 'reference');

        self::assertEqualsCanonicalizing(['S00001', 'S00003'], array_keys($rows));
        self::assertSame(['20.000000', '40.000000'], [$rows['S00001']['amount'], $rows['S00003']['amount']]);
        self::assertSame([1, 2, 20], array_map(static fn (array $fact): int => (int) $fact['value'], $rows['S00001']['values']));
        self::assertSame(4, $result->examined, 'Orders with goods on them, and no recurring one.');
        self::assertSame([1, 1], array_column($result->unjudged, 'count'), 'One may be on its way, and one is of a product nobody can name.');
    }

    /** A company that ships without telling Odoo has not failed to ship. */
    #[Test]
    public function where_no_delivery_was_ever_recorded_nothing_is_concluded_from_its_absence(): void
    {
        $goods = $this->books->product('Fixture goods');
        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->examine('invoiced_not_delivered')->code);

        $this->books->order('S00001', '2026-03-05', [['ordered' => '4', 'invoiced' => '4', 'product' => $goods]]);
        self::assertSame(CheckResult::SOURCE_NOT_HELD, $this->examine('invoiced_not_delivered')->code);

        // One delivery, years ago, says that deliveries are kept here.
        $this->books->order('S00002', '2024-03-05', [['ordered' => '1', 'moved' => '1', 'invoiced' => '1', 'product' => $goods]]);
        self::assertSame(['S00001'], $this->references($this->examine('invoiced_not_delivered')));

        DB::table('sync_checkpoints')->where('step_key', 'products')->delete();
        self::assertSame(CheckResult::NEVER_SYNCHRONISED, $this->examine('invoiced_not_delivered')->code);
    }

    // ─── Purchases ───

    #[Test]
    public function a_bill_beyond_the_order_and_a_bill_before_the_goods_are_told_apart(): void
    {
        $goods = $this->books->product('Fixture goods');
        $work = $this->books->product('Fixture work', 'service');

        $this->books->purchase('P00001', '2026-03-05', [['ordered' => '2', 'moved' => '2', 'invoiced' => '3', 'subtotal' => '20.000', 'product' => $goods]]);
        $this->books->purchase('P00002', '2026-03-05', [['ordered' => '5', 'moved' => '1', 'invoiced' => '4', 'subtotal' => '50.000', 'product' => $goods]]);
        // Nobody types a received quantity for a service, so nothing is concluded from its absence.
        $this->books->purchase('P00003', '2026-03-05', [['ordered' => '1', 'moved' => '0', 'invoiced' => '1', 'product' => $work]]);
        $this->books->purchase('P00004', '2026-03-05', [['ordered' => '1', 'moved' => '1', 'invoiced' => '1', 'product' => $goods]]);

        $result = $this->examine('purchase_agreement');
        $rows = array_column($result->evidence, null, 'condition');

        self::assertSame(['billed_beyond_ordered' => 1, 'billed_before_received' => 1], $this->conditions($result));
        self::assertSame(['P00001', 'P00002'], [$rows['billed_beyond_ordered']['reference'], $rows['billed_before_received']['reference']]);
        self::assertSame(10, (int) $rows['billed_beyond_ordered']['amount']);
        self::assertSame(30, (int) $rows['billed_before_received']['amount']);
        self::assertSame('purchase_order', $rows['billed_beyond_ordered']['link']['type']);
        self::assertNull($result->amount, 'Two conditions are two questions, and their amounts have no sum.');
    }

    #[Test]
    public function a_receipt_without_a_bill_is_found(): void
    {
        $this->books->purchase('P00001', '2026-03-05', [['ordered' => '4', 'moved' => '4', 'invoiced' => '1', 'subtotal' => '40.000']], ['invoice_status' => 'to invoice', 'receipt_status' => 'full']);
        $this->books->purchase('P00002', '2026-03-05', [['ordered' => '4', 'moved' => '4', 'invoiced' => '4']], ['invoice_status' => 'invoiced']);

        $result = $this->examine('received_not_billed');

        self::assertSame(['P00001'], $this->references($result));
        self::assertSame(30, (int) $result->amount);
        self::assertSame(1, $result->figures['orders_waiting_for_a_bill']);
    }

    // ─── Expenses ───

    #[Test]
    public function an_expense_on_an_account_nobody_classified_names_the_account_and_the_amount(): void
    {
        $rent = $this->books->account('expense', 'Fixture rent', '520100');
        $travel = $this->books->account('expense', 'Fixture travel', '520200');
        $wear = $this->books->account('expense_depreciation', 'Fixture depreciation', '520300');
        $goods = $this->books->account('expense_direct_cost', 'Fixture cost of sales', '500100');
        $bank = $this->books->account('asset_cash', 'Fixture bank');
        $this->classify($rent, ExpenseCategory::RENT);

        foreach ([[$rent, '2026-02-01'], [$travel, '2026-02-01'], [$travel, '2026-04-01'], [$wear, '2026-02-01'], [$goods, '2026-02-01']] as $place => [$account, $date]) {
            $this->books->entry('MISC/2026/0000'.($place + 1), $date, [[$account, '50.000', '0'], [$bank, '0', '50.000']]);
        }

        $result = $this->examine('unclassified_expenses');

        self::assertSame(1, $result->affected, 'An account is one finding however often it was used.');
        self::assertSame('520200 Fixture travel', $result->evidence[0]['reference']);
        self::assertSame(100, (int) $result->amount);
        self::assertSame(['2026-02', '2026-04'], $result->affectedPeriods);
        self::assertSame(2, $result->examined, 'Two expense accounts beyond cost of sales and depreciation.');

        $this->classify($travel, ExpenseCategory::OTHER);
        self::assertSame(CheckResult::CLEAN, $this->examine('unclassified_expenses')->status);
    }

    #[Test]
    public function another_company_classifying_its_own_account_says_nothing_about_this_one(): void
    {
        $other = (new MirroredBooks($this->other))->readEverything();
        $theirs = $other->account('expense', 'Fixture travel', '520200');
        $ours = $this->books->account('expense', 'Fixture travel', '520200');
        self::assertSame($theirs->odoo_id, $ours->odoo_id, 'The two databases number their accounts alike.');
        $this->classify($theirs, ExpenseCategory::OTHER, $this->other);

        $this->books->entry('MISC/2026/00001', '2026-02-01', [[$ours, '50.000', '0'], [$this->books->account('asset_cash', 'Fixture bank'), '0', '50.000']]);

        self::assertSame(['520200 Fixture travel'], $this->references($this->examine('unclassified_expenses')));
    }

    #[Test]
    public function an_order_is_read_from_the_account_of_its_own_company_only(): void
    {
        $other = (new MirroredBooks($this->other))->readEverything();
        $other->order('S00001', '2026-03-05', [['ordered' => '1', 'moved' => '1', 'invoiced' => '9']], ['invoice_status' => 'to invoice']);
        $this->books->order('S00001', '2026-03-05', [['ordered' => '1', 'moved' => '1', 'invoiced' => '1']], ['invoice_status' => 'invoiced']);

        foreach (['invoiced_beyond_ordered', 'delivered_not_invoiced'] as $key) {
            self::assertSame(CheckResult::CLEAN, $this->examine($key)->status, $key);
        }
        self::assertSame(['S00001'], $this->references($this->examine('invoiced_beyond_ordered', [$this->other])));
    }

    #[Test]
    public function each_side_is_opened_by_its_own_permission(): void
    {
        $asked = [];

        foreach (app(BooksAudit::class)->checks() as $check) {
            $asked[$check->key()] = $check->permission();
        }

        self::assertSame(Permissions::SALES_VIEW, $asked['invoiced_beyond_ordered']);
        self::assertSame(Permissions::SALES_VIEW, $asked['delivered_not_invoiced']);
        self::assertSame(Permissions::SALES_VIEW, $asked['invoiced_not_delivered']);
        self::assertSame(Permissions::PURCHASES_VIEW, $asked['purchase_agreement']);
        self::assertSame(Permissions::PURCHASES_VIEW, $asked['received_not_billed']);
        self::assertSame(Permissions::FINANCE_VIEW_EXPENSES, $asked['unclassified_expenses']);
    }
}
