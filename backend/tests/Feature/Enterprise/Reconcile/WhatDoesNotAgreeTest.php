<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Domain\Enterprise\Reconciled\MoneySaid;
use App\Domain\Fabric\Reconcile\CaseMoved;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\TestCase;

/**
 * What was expected next to what was seen: late, wrong or not to be told, one case for one thing.
 *
 * The example of §5.2 of V7: 300 are taken, 6 kept, 294 expected. As long as no movement of the bank is tied to them,
 * they are expected and not received.
 */
final class WhatDoesNotAgreeTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-15 09:00:00');
        $this->openTheEnterprise();
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
    }

    #[Test]
    public function money_that_was_paid_out_is_expected_until_the_bank_shows_it_and_the_case_says_when_it_closed(): void
    {
        Event::fake([CaseMoved::class]);
        $this->oneSale();
        $this->reconciled($this->ours, '2026-05-10', '2026-05-15');

        // 300 less 6 is 294: the payment and its payout agree, and nothing is said of them.
        $this->assertSame(['payout_bank po-1 | 294 - none | explained: timing'], $this->cases($this->ours));
        Event::assertNotDispatched(CaseMoved::class);

        // The day it was told for has passed, and the bank was read beyond it.
        $this->travelTo('2026-05-20 09:00:00');
        $this->allWasRead();
        $this->reconciled($this->ours, '2026-05-20', '2026-05-20');
        $this->assertSame(['payout_bank po-1 | 294 - none | open: discrepancy'], $this->cases($this->ours));
        $case = $this->caseOf($this->ours, 'payout_bank', 'po-1');
        Event::assertDispatched(CaseMoved::class, static fn (CaseMoved $told): bool => $told->name === CaseMoved::OPENED && $told->cases === [$case->id]);

        // A movement that is only announced is not money.
        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-20', 'PAY2026', ['state' => 'pending']);
        $this->reconciled($this->ours, '2026-05-20', '2026-05-20');
        $this->assertSame(['payout_bank po-1 | 294 - none | open: discrepancy'], $this->cases($this->ours));

        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-20', 'PAY2026', ['seen_at' => '2026-05-21T08:00:00Z']);
        $this->reconciled($this->ours, '2026-05-20', '2026-05-20');
        $this->assertSame(['payout_bank po-1 | 294 - 294 | settled: agreed'], $this->cases($this->ours));
        Event::assertDispatched(CaseMoved::class, static fn (CaseMoved $told): bool => $told->name === CaseMoved::SETTLED && $told->cases === [$case->id]);

        // It is taken back: the same case is open again.
        $this->moved($this->at['bank'], 'm-2', '-294', '2026-05-21', 'BACK', ['reverses_key' => 'm-1']);
        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-20', 'PAY2026', ['state' => 'reversed', 'seen_at' => '2026-05-21T09:00:00Z']);
        $this->travelTo('2026-05-22 09:00:00');
        $this->allWasRead();
        $this->reconciled($this->ours, '2026-05-20', '2026-05-22');
        $this->assertSame(['payout_bank po-1 | 294 - none | reopened: discrepancy'], $this->cases($this->ours));
        $this->assertSame($case->id, $this->caseOf($this->ours, 'payout_bank', 'po-1')->id);
        $this->assertSame(['explained', 'opened', 'settled', 'reopened'], DB::table('fabric_case_steps')->where('fabric_case_id', $case->id)->orderBy('id')->pluck('what')->all());

        // The same again says nothing new.
        $this->reconciled($this->ours, '2026-05-01', '2026-05-22');
        $this->assertSame(4, DB::table('fabric_case_steps')->count());
    }

    #[Test]
    public function what_was_not_read_that_far_or_is_not_connected_is_not_called_wrong(): void
    {
        $this->oneSale();
        $this->travelTo('2026-05-25 09:00:00');
        $this->allWasRead('2026-05-15T09:00:00Z', 'movements');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame(['payout_bank po-1 | 294 - none | open: not_enough_evidence'], $this->cases($this->ours));
        $this->assertSame(['not_read_that_far'], $this->caseOf($this->ours, 'payout_bank', 'po-1')->evidence['limits']);

        $this->allWasRead();
        DB::table('connect_sources')->where('id', $this->at['bank']->id)->update(['kind' => 'table']);
        $this->reconciled($this->ours, '2026-05-25', '2026-05-25');
        $this->assertSame(['no_bank_is_connected'], $this->caseOf($this->ours, 'payout_bank', 'po-1')->evidence['limits']);
    }

    #[Test]
    public function how_long_a_payer_usually_takes_is_counted_and_never_guessed(): void
    {
        $this->travelTo('2026-05-15 09:00:00');

        // Five payouts came after 2, 2, 3, 3 and 4 days. Nine of ten were there on the fourth.
        foreach ([2, 2, 3, 3, 4] as $at => $days) {
            $day = sprintf('2026-04-%02d', 3 + 4 * $at);
            $this->paidOut($this->at['gateway'], 'po-'.$at, '50', $day, [], ['reference' => 'BATCH'.$at.'X77']);
            $this->moved($this->at['bank'], 'm-'.$at, '50', date('Y-m-d', strtotime("{$day} +{$days} days")), 'BATCH'.$at.'X77');
        }

        $this->paidOut($this->at['gateway'], 'po-a', '70', '2026-05-12', [], ['reference' => 'LATER1X77']);
        $this->paidOut($this->at['gateway'], 'po-b', '80', '2026-05-10', [], ['reference' => 'LATER2X77']);
        $this->paidOut($this->at['carrier'], 'po-c', '90', '2026-05-10', [], ['reference' => 'LATER3X77']);
        $this->reconciled($this->ours, '2026-04-01', '2026-05-15');

        $this->assertSame([
            'payout_bank po-a | 70 - none | explained: timing', 'payout_bank po-b | 80 - none | open: discrepancy', 'payout_bank po-c | 90 - none | open: not_enough_evidence',
        ], $this->cases($this->ours, 'payout_bank'));
        $this->assertSame(['2026-05-16', 4], [$this->caseOf($this->ours, 'payout_bank', 'po-a')->due_on->toDateString(), $this->caseOf($this->ours, 'payout_bank', 'po-a')->evidence['usual_days']]);
        $this->assertSame(['usual_days_unknown'], $this->caseOf($this->ours, 'payout_bank', 'po-c')->evidence['limits']);
    }

    #[Test]
    public function a_payout_is_followed_from_its_payments_over_fees_refunds_a_dispute_and_what_is_held(): void
    {
        // 300 and 200 taken, 50 given back, a dispute over 100 lost with 5 for it, 16 in fees, 40 held: 289.
        foreach (['p-1' => ['300', '10'], 'p-2' => ['200', '6']] as $key => [$amount, $fee]) {
            $this->charged($this->at['gateway'], $key, $amount, '2026-05-10', ['fee' => $fee]);
        }
        $this->takeIn($this->at['gateway'], 'refunds', [['key' => 'r-1', 'charge_key' => 'p-1', 'amount' => '50', 'currency' => 'KWD', 'state' => 'done', 'made_at' => '2026-05-11T08:00:00Z']]);
        $this->takeIn($this->at['gateway'], 'disputes', [['key' => 'd-1', 'charge_key' => 'p-2', 'amount' => '100', 'currency' => 'KWD', 'state' => 'lost', 'opened_at' => '2026-05-11T08:00:00Z']]);
        $items = [['charge', 'p-1', '300', '10'], ['charge', 'p-2', '200', '6'], ['refund', 'r-1', '-50'], ['dispute', 'd-1', '-100', '5'], ['reserve', 'held', '-40']];
        $this->paidOut($this->at['gateway'], 'po-1', '289', '2026-05-14', $items, ['expected_on' => '2026-05-18']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $this->assertSame([], $this->cases($this->ours, 'payment_payout'));

        // A dispute that is won comes back in a later payout, and one that says less than its lines is 3 short.
        $this->takeIn($this->at['gateway'], 'disputes', [['key' => 'd-1', 'seen_at' => '2026-05-13T08:00:00Z', 'state' => 'won', 'recovered' => '100']]);
        $this->paidOut($this->at['gateway'], 'po-2', '137', '2026-05-15', [['adjustment', 'd-1', '100'], ['release', 'held', '40']]);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $this->assertSame(['payment_payout po-2 | - - 137 | open: not_enough_evidence'], $this->cases($this->ours, 'payment_payout'));

        $this->paidOut($this->at['gateway'], 'po-1', '286', '2026-05-14', $items, ['seen_at' => '2026-05-15T08:00:00Z']);
        $this->reconciled($this->ours, '2026-05-14', '2026-05-14');
        $this->assertSame('payment_payout po-1 | 289 - 286 | open: discrepancy', $this->cases($this->ours, 'payment_payout')[0]);
        $this->assertEquals(['fee' => 21, 'reserve' => 40], array_column($this->caseOf($this->ours, 'payment_payout', 'po-1')->evidence['way'], 'amount', 'code'));
    }

    #[Test]
    public function payments_that_are_in_no_payout_stand_in_one_case_for_their_day(): void
    {
        $this->oneSale();

        foreach (['q-1' => '20', 'q-2' => '30'] as $key => $amount) {
            $this->charged($this->at['gateway'], $key, $amount, '2026-05-12', ['fee' => '1', 'expected_on' => '2026-05-14']);
        }

        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $this->assertSame(['payment_payout day:2026-05-12 | 48 - none | open: discrepancy'], $this->cases($this->ours, 'payment_payout'));
        $this->assertSame(2, $this->caseOf($this->ours, 'payment_payout', 'day:2026-05-12')->counted);

        $this->paidOut($this->at['gateway'], 'po-2', '48', '2026-05-15', [['charge', 'q-1', '20', '1'], ['charge', 'q-2', '30', '1']]);
        $this->reconciled($this->ours, '2026-05-15', '2026-05-15');
        $this->assertSame(['payment_payout day:2026-05-12 | - - none | settled: agreed'], $this->cases($this->ours, 'payment_payout'));
    }

    #[Test]
    public function an_order_paid_in_two_parts_agrees_one_paid_twice_does_not_and_a_claim_that_never_becomes_money_is_none(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '100', '2026-05-10', ['order_number' => '1001']);
        $this->charged($this->at['gateway'], 'p-2', '200', '2026-05-11', ['order_number' => '1001']);
        $this->ordered($this->at['store'], '1002', '40', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-3', '40', '2026-05-10', ['order_number' => '1002']);
        $this->charged($this->at['gateway'], 'p-4', '40', '2026-05-10', ['order_number' => '1002']);
        $this->ordered($this->at['store'], '1003', '60', '2026-05-10', ['payment_state' => 'authorised']);
        $this->charged($this->at['gateway'], 'p-5', '60', '2026-05-10', ['order_number' => '1003', 'state' => 'authorised', 'captured' => '0']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');

        // Authorised is not taken, and the five payments of this shop came within a day.
        $this->assertSame(['invoice_payment 1002 | 40 - 80 | open: discrepancy', 'invoice_payment 1003 | 60 - none | open: discrepancy'], $this->cases($this->ours));

        $this->charged($this->at['gateway'], 'p-5', '60', '2026-05-10', ['order_number' => '1003', 'state' => 'expired', 'captured' => '0', 'seen_at' => '2026-05-14T08:00:00Z']);
        $this->ordered($this->at['store'], '1003', '60', '2026-05-10', ['state' => 'cancelled', 'payment_state' => 'failed', 'seen_at' => '2026-05-14T08:00:00Z']);
        $this->reconciled($this->ours, '2026-05-10', '2026-05-10');
        $this->assertSame('invoice_payment 1003 | - - none | settled: gone', $this->cases($this->ours)[1]);
    }

    #[Test]
    public function what_was_returned_is_owed_until_it_was_given_back_in_whole(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '1001']);
        $this->takeIn($this->at['store'], 'returns', [['key' => 'b-1', 'order_key' => '1001', 'kind' => 'return', 'stage' => 'received', 'currency' => 'KWD', 'amount' => '50', 'made_at' => '2026-05-12T08:00:00Z']]);
        $refund = fn (string $key, string $amount) => $this->takeIn($this->at['gateway'], 'refunds', [['key' => $key, 'charge_key' => 'p-1', 'amount' => $amount, 'currency' => 'KWD', 'state' => 'done', 'made_at' => '2026-05-14T08:00:00Z']]);
        $refund('r-1', '30');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $this->assertSame(['refund 1001 | 50 - 30 | open: not_enough_evidence'], $this->cases($this->ours, 'refund'));
        $refund('r-2', '20');
        $this->reconciled($this->ours, '2026-05-14', '2026-05-14');
        $this->assertSame(['refund 1001 | 50 - 50 | settled: agreed'], $this->cases($this->ours, 'refund'));
    }

    #[Test]
    public function cash_at_the_door_comes_weeks_later_and_less_than_was_taken(): void
    {
        $parcel = fn (string $key, string $cash) => $this->takeIn($this->at['carrier'], 'parcels', [['key' => $key, 'direction' => 'out', 'state' => 'delivered', 'made_at' => '2026-04-10T08:00:00Z', 'delivered_at' => '2026-04-12T08:00:00Z', 'cod_amount' => $cash, 'cod_currency' => 'KWD', 'cod_collected_at' => '2026-04-12T08:00:00Z']]);
        $this->paidOut($this->at['carrier'], 'c-0', '10', '2026-04-01');
        array_map($parcel, ['w-1', 'w-2'], ['18.5', '20']);
        $this->reconciled($this->ours, '2026-04-01', '2026-04-30');
        $this->assertSame(['cod day:2026-04-10 | 38.5 - none | open: not_enough_evidence'], $this->cases($this->ours, 'cod'));

        $this->paidOut($this->at['carrier'], 'c-1', '32.25', '2026-05-12', [['cod', 'w-1', '18.5', '1.25'], ['cod', 'w-2', '16', '1']]);
        $this->reconciled($this->ours, '2026-05-12', '2026-05-12');
        $this->assertSame(['cod day:2026-04-10 | - - none | settled: agreed', 'cod w-2 | 20 - 16 | open: discrepancy'], $this->cases($this->ours, 'cod'));
    }

    #[Test]
    public function an_invoice_of_the_books_is_laid_next_to_its_order_and_what_came_in_next_to_what_the_books_say_was_paid(): void
    {
        $books = $this->mirror('ours');
        $right = $books->invoice('INV/1', '2026-05-11', ['untaxed' => '300']);
        $less = $books->invoice('INV/2', '2026-05-11', ['untaxed' => '90']);
        DB::table('invoices')->where('id', $right->id)->update(['amount_residual' => '0', 'payment_state' => 'paid']);
        DB::table('invoices')->where('id', $less->id)->update(['amount_residual' => '90', 'payment_state' => 'not_paid']);
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10', ['refs' => ['invoice' => 'INV/1']]);
        $this->ordered($this->at['store'], '1002', '100', '2026-05-10', ['refs' => ['invoice' => 'INV/2']]);
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '1001']);
        $this->charged($this->at['gateway'], 'p-2', '100', '2026-05-10', ['order_number' => '1002']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');

        $this->assertSame(["invoice_payment {$less->odoo_id} | 90 - none | open: not_enough_evidence", 'order_invoice 1002 | 100 - 90 | open: discrepancy'], $this->cases($this->ours));
    }

    #[Test]
    public function goods_that_were_sent_and_did_not_all_come_in_are_a_case_in_pieces_and_no_money(): void
    {
        $this->travelTo('2026-05-25 09:00:00');
        $this->allWasRead();
        $at = $this->at['carrier'];
        $this->takeIn($at, 'supplies', [['key' => 's-1', 'number' => 'PO-7', 'state' => 'received', 'ordered_on' => '2026-05-01', 'received_on' => '2026-05-20', 'currency' => 'KWD', 'seen_at' => '2026-05-20T08:00:00Z', 'children' => ['supply_lines' => [['key' => 'a', 'sku' => 'ROSE', 'quantity' => '12.5', 'received' => '10', 'refused' => '1']]]]]);
        $this->takeIn($at, 'freights', [['key' => 'f-1', 'mode' => 'sea', 'state' => 'received', 'booked_on' => '2026-05-03', 'received_on' => '2026-05-20', 'seen_at' => '2026-05-20T08:00:00Z', 'children' => ['freight_lines' => [['key' => 'a', 'supply_key' => 's-1', 'sku' => 'ROSE', 'quantity' => '12.5']]]]]);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');

        $this->assertSame(['stock s-1 | 12.5 - 10 | open: discrepancy'], $this->cases($this->ours));
        $case = $this->caseOf($this->ours, 'stock', 's-1');
        $this->assertSame('pcs', $case->currency);
        $told = json_decode((string) json_encode(MoneySaid::amount($case->expected, $case->currency)), true);
        $this->assertSame(['ok', '12.5', false], [$told['state'], $told['value'], isset($told['currency'])]);
    }

    /** Twelve were booked and called off, and went with the next ship. Twelve were sent and twelve came. */
    #[Test]
    public function a_consignment_that_was_called_off_sent_nothing(): void
    {
        $this->travelTo('2026-05-25 09:00:00');
        $this->allWasRead();
        $at = $this->at['carrier'];
        $this->takeIn($at, 'supplies', [['key' => 's-1', 'number' => 'PO-7', 'state' => 'received', 'ordered_on' => '2026-05-01', 'received_on' => '2026-05-20', 'currency' => 'KWD', 'seen_at' => '2026-05-20T08:00:00Z', 'children' => ['supply_lines' => [['key' => 'a', 'sku' => 'ROSE', 'quantity' => '12', 'received' => '12']]]]]);
        $sent = static fn (string $key, array $as): array => $as + ['key' => $key, 'mode' => 'sea', 'booked_on' => '2026-05-03', 'seen_at' => '2026-05-20T08:00:00Z', 'children' => ['freight_lines' => [['key' => 'a', 'supply_key' => 's-1', 'sku' => 'ROSE', 'quantity' => '12']]]];
        $this->takeIn($at, 'freights', [$sent('f-1', ['state' => 'cancelled', 'received_on' => '2026-05-04']), $sent('f-2', ['state' => 'received', 'received_on' => '2026-05-20'])]);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');

        $this->assertSame([], $this->cases($this->ours));
    }

    #[Test]
    public function the_fee_a_payment_told_and_the_fee_that_was_kept_are_one_or_a_case(): void
    {
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['fee' => '6']);
        $this->paidOut($this->at['gateway'], 'po-1', '291', '2026-05-14', [['charge', 'p-1', '300', '9']]);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $this->assertSame(['fee po-1 | 6 - 9 | open: discrepancy'], $this->cases($this->ours, 'fee'));
    }

    /** Of 100 with a fee of 2 of which 30 went back, 68 are still to come, and of one that went back in whole nothing is. */
    #[Test]
    public function what_a_refund_gave_back_is_not_waited_for_when_the_payment_itself_does_not_say_it(): void
    {
        $this->oneSale();
        $this->charged($this->at['gateway'], 'q-1', '100', '2026-05-12', ['fee' => '2', 'expected_on' => '2026-05-14']);
        $this->charged($this->at['gateway'], 'q-2', '50', '2026-05-12', ['fee' => '0', 'expected_on' => '2026-05-14']);
        $this->takeIn($this->at['gateway'], 'refunds', array_map(static fn (string $of, string $amount): array => [
            'key' => 're-'.$of, 'charge_key' => $of, 'amount' => $amount, 'currency' => 'KWD', 'state' => 'done', 'made_at' => '2026-05-13T09:00:00Z',
        ], ['q-1', 'q-2'], ['30', '50']));
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');

        $this->assertSame(['payment_payout day:2026-05-12 | 68 - none | open: discrepancy'], $this->cases($this->ours, 'payment_payout'));
        $this->assertSame(1, $this->caseOf($this->ours, 'payment_payout', 'day:2026-05-12')->counted);
    }

    /** 300 ordered and taken, 6 kept, 294 paid out for the 18th. */
    private function oneSale(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '1001', 'fee' => '6']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [['charge', 'p-1', '300', '6']], ['reference' => 'PAY2026', 'expected_on' => '2026-05-18']);
    }
}
