<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Models\ConnectSource;
use App\Models\FabricTie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** Which payment pays which order, which payout which payments, which movement which payout: found by what they name, never by an equal amount alone. */
final class WhatFollowsFromWhatTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use ThingsOfTheWorld;

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 09:00:00');
        $this->openTheEnterprise();
        $this->at = $this->sources($this->ours);
    }

    #[Test]
    public function one_sale_is_followed_from_the_order_to_the_bank_and_looked_at_again_nothing_changes(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '#1001', 'fee' => '6']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [['charge', 'p-1', '300', '6']], ['reference' => 'PAY-2026/77']);
        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-16', 'TRANSFER pay 2026 77 INVENTED PAY');

        $done = $this->tied($this->ours, '2026-05-01', '2026-05-31');

        $this->assertSame([3, 0, 0, 0], [$done->made, $done->changed, $done->ended, $done->asked]);
        $this->assertSame(['charge p-1 > payout po-1 | 300 KWD | tied', 'order 1001 > charge p-1 | 300 KWD | tied', 'payout po-1 > movement m-1 | 294 KWD | tied'], $this->ties($this->ours));
        $this->assertSame('294.000000', FabricTie::query()->withoutLegalEntityScope()->where('to_kind', 'payout')->value('to_amount'));
        $this->assertTrue($this->tied($this->ours, '2026-05-01', '2026-05-31')->isNothing());
        $this->assertTrue($this->tied($this->ours, '2026-05-16', '2026-05-16')->isNothing(), 'the day of the movement alone');
        $this->assertSame(3, $this->countTies($this->ours));
    }

    #[Test]
    public function whichever_of_them_comes_last_finds_the_others(): void
    {
        $steps = [
            fn () => $this->moved($this->at['bank'], 'm-1', '294', '2026-05-16', 'PAY202677'),
            fn () => $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [['charge', 'p-1', '300', '6']], ['reference' => 'PAY202677']),
            fn () => $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '1001']),
            fn () => $this->ordered($this->at['store'], '1001', '300', '2026-05-09'),
        ];

        foreach ([['2026-05-16', 0], ['2026-05-14', 1], ['2026-05-10', 2], ['2026-05-09', 3]] as $at => [$day, $standing]) {
            $steps[$at]();
            $this->tied($this->ours, $day, $day);
            $this->assertCount($standing, $this->ties($this->ours), $day);
        }
    }

    #[Test]
    public function an_order_number_that_two_stores_have_ties_nothing_and_one_of_another_company_is_never_seen(): void
    {
        $of = $this->sources($this->ownBooks);
        $this->ordered($this->at['store'], self::SAME_ORDER, '20', '2026-05-10');
        $this->ordered($this->at['storeTwo'], self::SAME_ORDER, '20', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '20', '2026-05-10', ['order_number' => self::SAME_ORDER]);
        $this->charged($of['gateway'], 'p-1', '20', '2026-05-10', ['order_number' => self::SAME_ORDER]);
        $this->tied($this->ours, '2026-05-01', '2026-05-31');
        $this->tied($this->ownBooks, '2026-05-01', '2026-05-31');

        $this->assertSame([[], []], [$this->ties($this->ours), $this->ties($this->ownBooks)]);

        // Of two that carry it one also fits: that is a question, and no answer.
        $this->ordered($this->at['storeTwo'], self::SAME_ORDER, '35', '2026-05-10', ['seen_at' => '2026-05-11T08:00:00Z']);
        $this->tied($this->ours, '2026-05-10', '2026-05-10');
        $this->assertSame(['order 1001 > charge p-1 | 20 KWD | proposed'], $this->ties($this->ours));
        $this->assertSame(['stands_more_than_once'], array_column(FabricTie::query()->withoutLegalEntityScope()->sole()->against, 'code'));

        // One of them says which payment it was.
        $this->ordered($this->at['storeTwo'], self::SAME_ORDER, '35', '2026-05-10', ['seen_at' => '2026-05-12T08:00:00Z', 'refs' => ['payment' => 'p-1']]);
        $this->tied($this->ours, '2026-05-10', '2026-05-10');
        $this->assertSame(['order 1001 > charge p-1 | 20 KWD | tied'], $this->ties($this->ours));
        $this->assertSame((int) $this->at['storeTwo']->id, FabricTie::query()->withoutLegalEntityScope()->whereNull('valid_to')->sole()->from_source_id);
    }

    #[Test]
    public function one_order_is_paid_in_parts_one_payment_given_back_in_parts_and_two_stores_of_one_sale_are_no_doubt(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10', ['refs' => ['marketplace' => 'M-9']]);
        $this->ordered($this->at['storeTwo'], 'M-9', '300', '2026-05-10', ['number' => '1001']);
        $this->look($this->ours, 'order');
        $this->charged($this->at['gateway'], 'p-1', '100', '2026-05-10', ['order_number' => '1001']);
        $this->charged($this->at['gateway'], 'p-2', '200', '2026-05-12', ['order_number' => '1001']);
        $this->takeIn($this->at['gateway'], 'refunds', [
            ['key' => 'r-1', 'charge_key' => 'p-2', 'amount' => '30', 'currency' => 'KWD', 'state' => 'done', 'made_at' => '2026-05-15T08:00:00Z'],
            ['key' => 'r-2', 'charge_key' => 'p-2', 'amount' => '20', 'currency' => 'KWD', 'state' => 'done', 'made_at' => '2026-05-20T08:00:00Z'],
        ]);
        $this->takeIn($this->at['gateway'], 'disputes', [['key' => 'd-1', 'charge_key' => 'p-1', 'amount' => '100', 'currency' => 'KWD', 'state' => 'open', 'opened_at' => '2026-05-25T08:00:00Z']]);
        $this->tied($this->ours, '2026-05-01', '2026-05-31');

        $this->assertSame([
            'charge p-1 > dispute d-1 | 100 KWD | tied', 'charge p-2 > refund r-1 | 30 KWD | tied', 'charge p-2 > refund r-2 | 20 KWD | tied',
            'order 1001 > charge p-1 | 100 KWD | tied', 'order 1001 > charge p-2 | 200 KWD | tied',
        ], $this->ties($this->ours));
    }

    #[Test]
    public function an_invoice_in_the_books_is_the_one_the_order_names_or_its_own_order_there_raised_and_its_credit_note_follows(): void
    {
        $books = $this->mirror('ours');
        $named = $books->invoice('INV/2026/0001', '2026-05-11', ['untaxed' => '300']);
        $raised = $books->invoice('INV/2026/0002', '2026-05-12', ['untaxed' => '80']);
        $credit = $books->creditNote('RINV/2026/0001', '2026-05-20', ['untaxed' => '10']);
        $payment = $books->payment('PAY/1', '2026-05-13', '80');
        $books->match($books->openLine($raised), $payment->receivable_line, '80', '2026-05-13');
        $order = $books->order('S0002', '2026-05-10', []);
        DB::table('sales_orders')->where('id', $order->id)->update(['client_order_ref' => '1002', 'amount_total' => '80', 'currency_code' => 'KWD']);
        DB::table('invoices')->where('id', $raised->id)->update(['invoice_origin' => 'S0002']);
        DB::table('invoices')->where('id', $credit->id)->update(['reversed_entry_odoo_id' => $raised->odoo_id]);
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10', ['refs' => ['invoice' => 'INV/2026/0001']]);
        $this->ordered($this->at['store'], '1002', '80', '2026-05-10');
        $this->look($this->ours, 'order');
        $this->tied($this->ours, '2026-05-10', '2026-05-10');

        $this->assertSame([
            "order 1001 > invoice {$named->odoo_id} | 300 KWD | tied", "order 1002 > invoice {$raised->odoo_id} | 80 KWD | tied", "order 1002 > invoice {$credit->odoo_id} | -10 KWD | tied",
        ], $this->ties($this->ours, 'invoice'));
        $this->assertSame(["invoice {$raised->odoo_id} > charge {$payment->odoo_id} | 80 KWD | tied"], $this->ties($this->ours, 'charge'));

        // One invoice for two orders tells what each has of it only where it is their sum.
        DB::table('invoices')->where('id', $named->id)->update(['invoice_origin' => '1003, 1004', 'name' => 'INV/2026/0009']);
        $this->ordered($this->at['store'], '1003', '100', '2026-05-11');
        $this->ordered($this->at['store'], '1004', '200', '2026-05-11');
        $this->tied($this->ours, '2026-05-10', '2026-05-11');
        $this->assertSame(["order 1003 > invoice {$named->odoo_id} | 100 KWD | tied", "order 1004 > invoice {$named->odoo_id} | 200 KWD | tied"], array_slice($this->ties($this->ours, 'invoice'), 2));
    }

    #[Test]
    public function an_equal_amount_is_only_asked_and_two_payouts_of_one_amount_are_not_even_that(): void
    {
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-04');
        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-06', 'CARD COMPANY');
        $this->tied($this->ours, '2026-05-01', '2026-05-31');
        $this->assertSame(['payout po-1 > movement m-1 | 294 KWD | proposed'], $this->ties($this->ours));

        $this->paidOut($this->at['gateway'], 'po-2', '294', '2026-05-08');
        $this->moved($this->at['bank'], 'm-2', '294', '2026-05-10', 'CARD COMPANY');
        $this->tied($this->ours, '2026-05-08', '2026-05-10');
        $this->assertSame([], $this->ties($this->ours));

        // The payer writes the same under each. With the amount and the days it is one, once only one fits.
        foreach (['po-3' => ['100', '2026-06-01'], 'po-4' => ['200', '2026-06-08']] as $key => [$amount, $day]) {
            $this->paidOut($this->at['gateway'], $key, $amount, $day, [], ['reference' => 'MERCHANT 88123']);
            $this->moved($this->at['bank'], 'm-'.$key, $amount, date('Y-m-d', strtotime($day.' +2 days')), 'MERCHANT 88123');
        }
        $this->tied($this->ours, '2026-06-01', '2026-06-10');
        $this->assertSame(['payout po-3 > movement m-po-3 | 100 KWD | tied', 'payout po-4 > movement m-po-4 | 200 KWD | tied'], $this->ties($this->ours));
    }

    #[Test]
    public function a_payout_comes_in_two_parts_one_movement_brings_two_payouts_and_a_reference_inside_another_is_none(): void
    {
        $this->paidOut($this->at['gateway'], 'po-1', '100', '2026-05-04', [], ['reference' => 'REF-1000']);
        $this->paidOut($this->at['gateway'], 'po-2', '50', '2026-05-04', [], ['reference' => 'REF-2000']);
        $this->paidOut($this->at['gateway'], 'po-3', '70', '2026-05-04', [], ['reference' => 'REF-3000']);
        $this->moved($this->at['bank'], 'm-1', '60', '2026-05-05', 'REF-1000');
        $this->moved($this->at['bank'], 'm-2', '40', '2026-05-07', 'REF 1000 REST');
        $this->moved($this->at['bank'], 'm-3', '120', '2026-05-07', 'REF-2000 / REF-3000');
        $this->moved($this->at['bank'], 'm-4', '9', '2026-05-07', 'XREF-10009');
        $this->tied($this->ours, '2026-05-01', '2026-05-31');

        $this->assertSame([
            'payout po-1 > movement m-1 | 60 KWD | tied', 'payout po-1 > movement m-2 | 40 KWD | tied', 'payout po-2 > movement m-3 | 50 KWD | tied', 'payout po-3 > movement m-3 | 70 KWD | tied',
        ], $this->ties($this->ours));
    }

    #[Test]
    public function what_is_gone_a_test_or_says_something_else_now_loses_its_tie_and_the_tie_stays_to_be_read(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->ordered($this->at['store'], '1002', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '1001']);
        $this->charged($this->at['gateway'], 'p-t', '300', '2026-05-10', ['order_number' => '1001', 'is_test' => true]);
        $this->tied($this->ours, '2026-05-01', '2026-05-31');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '1002', 'seen_at' => '2026-05-11T08:00:00Z']);
        $this->tied($this->ours, '2026-05-10', '2026-05-10');
        $this->assertSame(['order 1002 > charge p-1 | 300 KWD | tied'], $this->ties($this->ours));

        $this->takeIn($this->at['gateway'], 'charges', [['key' => 'p-1', 'seen_at' => '2026-05-12T08:00:00Z', 'is_gone' => true]]);
        $this->tied($this->ours, '2026-05-10', '2026-05-10');
        $this->assertSame([[], 2], [$this->ties($this->ours), $this->countTies($this->ours)]);
    }

    #[Test]
    public function a_payout_that_names_a_payment_and_its_order_is_tied_to_the_payment_and_to_the_order_only_where_the_payment_is_not_known(): void
    {
        foreach (['1001' => '100', '1002' => '50', '1003' => '70'] as $number => $total) {
            $this->ordered($this->at['store'], (string) $number, $total, '2026-05-10');
        }

        $this->charged($this->at['gateway'], 'p-1', '100', '2026-05-10');
        $line = static fn (string $key, string $kind, string $payment, string $order, string $amount): array => ['key' => $key, 'kind' => $kind, 'for_kind' => 'charge', 'for_key' => $payment, 'order_number' => $order, 'amount' => $amount, 'currency' => 'KWD'];
        // Of 1001 ten are held in reserve. Two payments say 1003, so whose it is stays open.
        $this->paidOut($this->at['gateway'], 'po-1', '270', '2026-05-14', [], ['children' => ['payout_items' => [$line('a', 'charge', 'p-1', '1001', '100'), $line('b', 'reserve', 'p-1', '1001', '-10'), $line('c', 'charge', 'p-2', '1002', '50'), $line('d', 'charge', 'p-3', '1003', '70'), $line('e', 'charge', 'p-4', '1003', '60')]]]);
        $this->tied($this->ours, '2026-05-01', '2026-05-31');

        $this->assertSame(['charge p-1 > payout po-1 | 100 KWD | tied', 'order 1002 > payout po-1 | 50 KWD | tied'], array_values(array_filter($this->ties($this->ours), static fn (string $one): bool => str_contains($one, 'po-1'))));
    }

    #[Test]
    public function a_payout_in_another_currency_keeps_both_amounts_and_the_rate_with_its_day(): void
    {
        $this->charged($this->at['gateway'], 'p-1', '10', '2026-05-10', ['fee' => '0.5']);
        $this->takeIn($this->at['gateway'], 'payouts', [['key' => 'po-1', 'state' => 'paid', 'made_on' => '2026-05-14', 'amount' => '118.75', 'currency' => 'SAR', 'children' => ['payout_items' => [['key' => 'a', 'kind' => 'charge', 'for_key' => 'p-1', 'amount' => '125', 'fee' => '6.25', 'net' => '118.75', 'currency' => 'SAR']]]]]);
        $this->tied($this->ours, '2026-05-01', '2026-05-31');
        $tie = FabricTie::query()->withoutLegalEntityScope()->sole();

        $this->assertSame(['10.000000', 'KWD', '118.750000', 'SAR', '12.500000000000', '2026-05-14'], [$tie->amount, $tie->currency, $tie->to_amount, $tie->to_currency, $tie->rate, $tie->rate_on->toDateString()]);
    }

    #[Test]
    public function an_order_at_night_belongs_to_the_day_the_company_had(): void
    {
        // 22:30 of the last of February in London is the first of March in Kuwait.
        $this->ordered($this->at['store'], '1001', '300', '2026-02-28', ['placed_at' => '2026-02-28T22:30:00Z']);
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-02-28', ['made_at' => '2026-02-28T22:31:00Z', 'order_number' => '1001']);
        $this->tied($this->ours, '2026-02-01', '2026-02-28');
        $this->assertSame([], $this->ties($this->ours));
        $this->tied($this->ours, '2026-03-01', '2026-03-01');
        $this->assertSame(['order 1001 > charge p-1 | 300 KWD | tied'], $this->ties($this->ours));
        $this->assertSame('2026-03-01', FabricTie::query()->withoutLegalEntityScope()->sole()->from_day->toDateString());
    }
}
