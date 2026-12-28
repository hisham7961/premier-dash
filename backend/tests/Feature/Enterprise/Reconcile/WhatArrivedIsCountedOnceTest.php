<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Identity\Decision;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Reconcile\Agreed;
use App\Domain\Fabric\Reconcile\ByHand;
use App\Domain\Fabric\Reconcile\OneSale;
use App\Domain\Fabric\Reconcile\Reconciling;
use App\Domain\Fabric\Reconcile\ToleranceDesk;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\CurrencyRate;
use App\Models\FabricCaseRule;
use App\Models\FabricTie;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\TestCase;

/** T07, T10 and §5.2 of V7: no money settles twice, nothing settles because its other side cannot be seen any more, and what is not known is said to be that. */
final class WhatArrivedIsCountedOnceTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;

    /** @var array<string, ConnectSource> */
    private array $at;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-25 09:00:00');
        $sees = [P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_RECONCILE];
        $this->openTheEnterprise([...$sees, P::FINANCE_VIEW, P::SALES_VIEW]);
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
        $this->second = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_ADMINISTER, ...$sees], [$this->books['ours']->id]);
    }

    #[Test]
    public function one_movement_for_two_payouts_pays_each_its_amount_where_it_is_their_sum_and_settles_neither_where_it_is_not(): void
    {
        $this->paidOut($this->at['gateway'], 'po-2', '5000', '2026-05-04', [], ['reference' => 'REF-2000']);
        $this->paidOut($this->at['gateway'], 'po-3', '7000', '2026-05-04', [], ['reference' => 'REF-3000']);
        $this->moved($this->at['bank'], 'm-3', '120', '2026-05-07', 'REF-2000 / REF-3000');
        $this->all();
        $this->assertSame(['payout po-2 > movement m-3 | - | tied', 'payout po-3 > movement m-3 | - | tied'], $this->ties($this->ours));
        $this->assertSame(['payout_bank po-2 | 5000 - none | open: not_enough_evidence', 'payout_bank po-3 | 7000 - none | open: not_enough_evidence'], $this->cases($this->ours));
        $this->assertContains('part_not_known', array_column(FabricTie::query()->withoutLegalEntityScope()->first()->against, 'code'));
        $this->assertSame([2, 0, '0'], $this->howMuch('payouts'));

        $this->moved($this->at['bank'], 'm-3', '12000', '2026-05-07', 'REF-2000 / REF-3000', ['seen_at' => '2026-05-24T08:00:00Z']);
        $this->all();
        $this->assertSame(['payout_bank po-2 | 5000 - 5000 | settled: agreed', 'payout_bank po-3 | 7000 - 7000 | settled: agreed'], $this->cases($this->ours));
        $this->assertSame([2, 2, '12000.000000'], $this->howMuch('payouts'));
    }

    #[Test]
    public function what_arrives_in_another_currency_is_worth_the_rate_of_the_day_and_without_one_it_settles_nothing(): void
    {
        $this->paidOut($this->at['gateway'], 'po-1', '1000', '2026-05-14', [], ['reference' => 'PAY2026', 'currency' => 'USD']);
        $this->moved($this->at['bank'], 'm-1', '3', '2026-05-16', 'PAY2026');
        // 1 of another currency listed for a parcel that brought 100.
        $this->takeIn($this->at['carrier'], 'parcels', [['key' => 'b-1', 'direction' => 'out', 'state' => 'delivered', 'made_at' => '2026-05-04T08:00:00Z', 'cod_amount' => '100', 'cod_currency' => 'KWD', 'cod_collected_at' => '2026-05-06T08:00:00Z']]);
        $this->paidOut($this->at['carrier'], 'c-1', '1', '2026-05-14', [['cod', 'b-1', '1']], ['currency' => 'SAR']);
        $this->all();
        $this->assertSame('payout po-1 > movement m-1 | - | tied', $this->ties($this->ours, 'movement')[0]);
        $this->assertSame(['cod b-1 | 100 - none | open: not_enough_evidence'], $this->cases($this->ours, 'cod'));
        $this->assertSame('payout_bank po-1 | 1000 - none | open: not_enough_evidence', $this->cases($this->ours, 'payout_bank')[1]);

        // The books say 3.25 dollars and 12.2 riyals for a dinar: 3 dinars are 9.75 dollars, and 1 riyal is 0.081967 dinar.
        $this->mirror('ours');
        $this->rate('USD', '3.25');
        $this->rate('SAR', '12.2');
        $this->all();
        $this->assertSame(['cod b-1 | 100 - 0.081967 | open: discrepancy'], $this->cases($this->ours, 'cod'));
        $this->assertStringStartsWith('payout_bank po-1 | 1000 - 9.75', $this->cases($this->ours, 'payout_bank')[1]);

        // 305 for 1,000 dollars is a rate of 0.305 beside 0.3077: that is what a bank takes for it, and all of the payout.
        $this->moved($this->at['bank'], 'm-1', '305', '2026-05-16', 'PAY2026', ['seen_at' => '2026-05-24T08:00:00Z']);
        $this->all();
        $this->assertSame('payout_bank po-1 | 1000 - 1000 | settled: agreed', $this->cases($this->ours, 'payout_bank')[1]);
        $tie = FabricTie::query()->withoutLegalEntityScope()->whereNull('valid_to')->where('from_key', 'po-1')->sole();
        $this->assertSame(['0.305000000000', '305.000000', ['reference_in_the_bank', 'near_the_rate']], [$tie->rate, $tie->to_amount, array_column($tie->evidence, 'code')]);
    }

    #[Test]
    public function a_decision_is_about_the_pair_its_amounts_follow_the_facts_and_a_yes_is_given_to_the_amounts_of_now(): void
    {
        $this->oneMayDecideUpTo('500');
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [], ['expected_on' => '2026-05-16']);
        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-15', 'NOTHING SAID');
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-20');
        $this->all();
        $this->byUs(fn () => app(ByHand::class)->decide(FabricTie::query()->where('state', 'proposed')->sole(), true, new Decision($this->insider, 'It is this one.', 1)));
        $this->tieByHand(['order', 'store', '1001'], ['charge', 'gateway', 'p-1']);
        $this->assertSame(['payout_bank po-1 | 294 - 294 | settled: agreed'], $this->cases($this->ours, 'payout_bank'));

        $this->moved($this->at['bank'], 'm-1', '29.4', '2026-05-15', 'NOTHING SAID', ['seen_at' => '2026-05-24T08:00:00Z']);
        $this->charged($this->at['gateway'], 'p-1', '30', '2026-05-20', ['seen_at' => '2026-05-24T08:00:00Z']);
        $this->all();
        $this->assertSame(['order 1001 > charge p-1 | 30 KWD | tied', 'payout po-1 > movement m-1 | 29.4 KWD | tied'], $this->ties($this->ours));
        $this->assertSame(['invoice_payment 1001 | 300 - 30 | open: discrepancy', 'payout_bank po-1 | 294 - 29.4 | reopened: discrepancy'], [...$this->cases($this->ours, 'invoice_payment'), ...$this->cases($this->ours, 'payout_bank')]);
        $this->assertTrue($this->tied($this->ours, '2026-05-01', '2026-05-25')->isNothing());

        // Asked over 600, and the bank corrects it before anybody looked again.
        $this->paidOut($this->at['gateway'], 'po-9', '600', '2026-05-14', [], ['expected_on' => '2026-05-16']);
        $this->moved($this->at['bank'], 'm-9', '590', '2026-05-15', 'NOTHING SAID');
        $this->assertSame('proposed', $this->tieByHand(['payout', 'gateway', 'po-9'], ['movement', 'bank', 'm-9'])->state);
        $this->moved($this->at['bank'], 'm-9', '59', '2026-05-15', 'NOTHING SAID', ['seen_at' => '2026-05-24T08:00:00Z']);
        $this->assertSame(['state_moved'], $this->saysYes(Approval::query()->withoutGlobalScopes()->where('status', 'pending')->sole()));
    }

    #[Test]
    public function money_that_is_missing_stays_missing_when_nobody_can_say_any_more_how_long_it_usually_takes(): void
    {
        foreach (range(1, 5) as $n) {
            $this->ordered($this->at['store'], "10{$n}1", '50', '2026-05-02');
            $this->charged($this->at['gateway'], "p-{$n}", '50', '2026-05-02', ['order_number' => "10{$n}1"]);
        }
        $this->ordered($this->at['store'], '2002', '900', '2026-05-03');
        $this->all();
        $missing = ['invoice_payment day:2026-05-03 | 900 - none | open: discrepancy'];
        $this->assertSame($missing, $this->cases($this->ours));

        // Half a year later none of those five is looked at any more.
        $this->travelTo('2026-11-01 09:00:00');
        $this->allWasRead();
        $this->all('2026-10-20', '2026-11-01');
        $this->assertSame($missing, $this->cases($this->ours));

        // It is there: now both sides agree. An order that is cancelled instead agrees with nothing.
        $this->ordered($this->at['store'], '2003', '70', '2026-05-04');
        $this->charged($this->at['gateway'], 'p-9', '900', '2026-05-03', ['order_number' => '2002']);
        $this->all();
        $this->assertSame(['invoice_payment day:2026-05-03 | - - none | settled: agreed'], $this->cases($this->ours));
    }

    #[Test]
    public function an_order_whose_payment_is_taken_away_is_unpaid_and_its_case_ends_with_the_order_alone(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '200', '2026-05-10', ['order_number' => '1001']);
        $this->takeIn($this->at['carrier'], 'parcels', [['key' => 'b-1', 'direction' => 'out', 'state' => 'delivered', 'made_at' => '2026-05-04T08:00:00Z', 'cod_amount' => '20', 'cod_currency' => 'KWD', 'cod_collected_at' => '2026-05-06T08:00:00Z']]);
        $this->paidOut($this->at['carrier'], 'c-1', '16', '2026-05-12', [['cod', 'b-1', '16']]);
        $this->moved($this->at['bank'], 'm-1', '77', '2026-05-15', 'WHO', ['kind' => 'payout']);
        $this->all();
        $this->assertSame(['cod b-1 | 20 - 16 | open: discrepancy', 'invoice_payment 1001 | 300 - 200 | open: discrepancy'], [...$this->cases($this->ours, 'cod'), ...$this->cases($this->ours, 'invoice_payment')]);
        $this->assertSame('payout_bank m-1 | - - 77 | open: not_enough_evidence', $this->cases($this->ours, 'payout_bank')[1]);

        foreach ([['gateway', 'charges', 'p-1'], ['carrier', 'payouts', 'c-1'], ['bank', 'movements', 'm-1']] as [$at, $dataset, $key]) {
            $this->takeIn($this->at[$at], $dataset, [['key' => $key, 'seen_at' => '2026-05-24T08:00:00Z', 'is_gone' => true]]);
        }
        $this->all();
        $this->assertSame(['cod b-1 | 20 - none | open: not_enough_evidence', 'invoice_payment 1001 | 300 - none | open: not_enough_evidence', 'payout_bank c-1 | - - none | settled: gone', 'payout_bank m-1 | - - none | settled: gone'],
            [...$this->cases($this->ours, 'cod'), ...$this->cases($this->ours, 'invoice_payment'), ...$this->cases($this->ours, 'payout_bank')]);

        // Once the order itself is cancelled there is nothing left of it.
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10', ['state' => 'cancelled', 'payment_state' => 'failed', 'seen_at' => '2026-05-24T09:00:00Z']);
        $this->all();
        $this->assertSame(['invoice_payment 1001 | - - none | settled: gone'], $this->cases($this->ours, 'invoice_payment'));
    }

    #[Test]
    public function a_payment_the_shop_and_its_payment_account_both_tell_of_is_one_and_so_is_its_refund(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->charged($this->at['store'], 'tx-9', '300', '2026-05-10', ['order_key' => '1001', 'refunded' => '100']);
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '1001', 'fee' => '6', 'refunded' => '100']);
        $this->refunded('store', 'r-shop', '100', ['order_key' => '1001']);
        $this->refunded('gateway', 'r-1', '100', ['charge_key' => 'p-1']);
        $this->all();
        $this->assertSame([], $this->cases($this->ours, 'invoice_payment'));
        $this->assertSame(['told 300', 'told 100', 'expected 194'], $this->words('1001'));

        // What only the shop knows of is told by the shop. Where it knows of more than the account does, nobody is wrong yet.
        $this->ordered($this->at['store'], '1002', '80', '2026-05-10');
        $this->charged($this->at['store'], 'tx-10', '80', '2026-05-10', ['order_key' => '1002']);
        $this->ordered($this->at['store'], '1003', '90', '2026-05-10');
        $this->charged($this->at['store'], 'tx-11', '90', '2026-05-10', ['order_key' => '1003']);
        $this->charged($this->at['gateway'], 'p-3', '50', '2026-05-10', ['order_number' => '1003']);
        $this->all();
        $this->assertSame('told 80', $this->words('1002')[0]);
        $this->assertSame(['invoice_payment 1003 | 90 - 50 | open: not_enough_evidence'], $this->cases($this->ours, 'invoice_payment'));
    }

    #[Test]
    public function a_payout_is_seen_at_the_bank_once_all_of_it_is_there(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '1001', 'fee' => '6']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [['charge', 'p-1', '300', '6']], ['reference' => 'PAY2026']);
        $this->moved($this->at['bank'], 'm-1', '1', '2026-05-16', 'PAY2026');
        $this->all();
        $this->assertSame(['expected 294', [1, 0, '1.000000']], [$this->words('1001')[2], $this->howMuch('payouts')]);

        $this->moved($this->at['bank'], 'm-2', '293', '2026-05-17', 'PAY2026 REST');
        $this->all();
        $this->assertSame(['seen 294', [1, 1, '294.000000']], [$this->words('1001')[2], $this->howMuch('payouts')]);
    }

    #[Test]
    public function a_movement_that_is_spent_pays_nobody_else_by_hand_and_one_that_brings_both_is_shared_between_them(): void
    {
        $this->oneMayDecideUpTo('500');
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [], ['reference' => 'PAY2026', 'expected_on' => '2026-05-16']);
        $this->paidOut($this->at['gateway'], 'po-2', '294', '2026-05-14', [], ['reference' => 'PAY2027', 'expected_on' => '2026-05-16']);
        $this->paidOut($this->at['gateway'], 'po-3', '206', '2026-05-14', [], ['reference' => 'PAY2028', 'expected_on' => '2026-05-16']);
        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-15', 'PAY2026');
        $this->all();

        $this->isSpent(['payout', 'gateway', 'po-2'], ['movement', 'bank', 'm-1']);
        $this->assertSame(['payout_bank po-2 | 294 - none | open: discrepancy', 'payout_bank po-3 | 206 - none | open: discrepancy'], $this->cases($this->ours));

        // It was 500, for the first and the third.
        $this->moved($this->at['bank'], 'm-1', '500', '2026-05-15', 'PAY2026', ['seen_at' => '2026-05-24T08:00:00Z']);
        $this->all();
        $this->assertSame('payout_bank po-1 | 294 - 500 | open: discrepancy', $this->cases($this->ours)[0]);
        $tie = $this->tieByHand(['payout', 'gateway', 'po-3'], ['movement', 'bank', 'm-1']);
        $this->assertSame(['payout po-1 > movement m-1 | 294 KWD | tied', 'payout po-3 > movement m-1 | 206 KWD | tied'], $this->ties($this->ours));
        $this->assertSame(['payout_bank po-1 | 294 - 294 | settled: agreed', 'payout_bank po-3 | 206 - 206 | settled: agreed'], [$this->cases($this->ours)[0], $this->cases($this->ours)[2]]);
        $this->assertTrue($this->tied($this->ours, '2026-05-01', '2026-05-25')->isNothing());

        // Undone, the first has all of it again.
        $this->byUs(fn () => app(ByHand::class)->decide($tie, false, new Decision($this->insider, 'It was not.', 1)));
        $this->assertSame('payout po-1 > movement m-1 | 500 KWD | tied', $this->ties($this->ours)[0]);

        // The same holds for a payment and its order, and for a payment and its payout.
        $this->ordered($this->at['store'], '1001', '300', '2026-04-10');
        $this->ordered($this->at['store'], '1002', '300', '2026-04-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-04-10', ['order_number' => '1001']);
        $this->paidOut($this->at['gateway'], 'po-0', '300', '2026-04-11', [['charge', 'p-1', '300']]);
        $this->all('2026-04-10', '2026-04-11');
        $this->isSpent(['order', 'store', '1002'], ['charge', 'gateway', 'p-1']);
        $this->isSpent(['charge', 'gateway', 'p-1'], ['payout', 'gateway', 'po-2']);
    }

    /** 500 were taken for an order of 300 and one of 200, and only the first is named by the payment. */
    #[Test]
    public function one_payment_for_two_orders_pays_each_its_part(): void
    {
        $this->oneMayDecideUpTo('500');
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10');
        $this->ordered($this->at['store'], '1002', '200', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '500', '2026-05-10', ['order_number' => '1001']);
        $this->all();
        $this->tieByHand(['order', 'store', '1001'], ['charge', 'gateway', 'p-1']);
        $this->tieByHand(['order', 'store', '1002'], ['charge', 'gateway', 'p-1']);
        $this->all();

        $this->assertSame(['order 1001 > charge p-1 | 300 KWD | tied', 'order 1002 > charge p-1 | 200 KWD | tied'], $this->ties($this->ours));
        $this->assertSame(['invoice_payment 1001 | 300 - 300 | settled: agreed'], $this->cases($this->ours, 'invoice_payment'), 'What agreed from the start is no case.');
    }

    #[Test]
    public function whichever_days_are_looked_at_the_ties_are_the_same_and_a_night_that_brings_nothing_says_nothing(): void
    {
        foreach (['1' => ['500', '2026-03-01', '2026-03-03'], '2' => ['800', '2026-04-20', '2026-04-22']] as $n => [$amount, $sent, $came]) {
            $this->paidOut($this->at['gateway'], 'po-'.$n, $amount, $sent, [], ['reference' => 'MERCHANT 88123']);
            $this->moved($this->at['bank'], 'm-'.$n, $amount, $came, 'MERCHANT 88123');
        }
        $ties = ['payout po-1 > movement m-1 | 500 KWD | tied', 'payout po-2 > movement m-2 | 800 KWD | tied'];

        foreach ([['2026-03-01', '2026-05-25'], ['2026-03-01', '2026-03-03'], ['2026-04-22', '2026-04-22']] as [$from, $to]) {
            $this->all($from, $to);
            $this->assertSame($ties, $this->ties($this->ours), $from);
        }

        foreach ([1, 2] as $_) {
            $this->unattended($this->ours, fn () => app(Reconciling::class)->again((int) $this->ours->id, 120));
        }
        $this->assertSame([$ties, 2, 0], [$this->ties($this->ours), $this->countTies($this->ours), DB::table('fabric_case_steps')->count()]);

        // The only payout that is known has its own movement, and the next one under the same words is not a part of it.
        $this->paidOut($this->at['carrier'], 'c-1', '40', '2026-05-01', [], ['reference' => 'CARRIER 55210']);
        $this->moved($this->at['bank'], 'm-3', '40', '2026-05-03', 'CARRIER 55210');
        $this->moved($this->at['bank'], 'm-4', '60', '2026-05-13', 'CARRIER 55210');
        $this->all();
        $this->assertSame(['payout c-1 > movement m-3 | 40 KWD | tied'], array_values(array_filter($this->ties($this->ours), static fn (string $one): bool => str_contains($one, 'c-1'))));
    }

    #[Test]
    public function what_is_asked_of_an_amount_and_a_day_stays_asked_whichever_days_are_looked_at(): void
    {
        // 1001 is asked about with the payment that names it, so of the two orders of 60 it is the other one that p-2 may belong to.
        $this->ordered($this->at['store'], '1001', '60', '2026-05-09');
        $this->charged($this->at['gateway'], 'p-1', '45', '2026-05-20', ['order_number' => '1001', 'currency' => 'SAR']);
        $this->ordered($this->at['store'], '1002', '60', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-2', '60', '2026-05-10');
        $asked = ['order 1001 > charge p-1 | - | proposed', 'order 1002 > charge p-2 | 60 KWD | proposed'];

        foreach ([['2026-05-01', '2026-05-25'], ['2026-05-10', '2026-05-10'], ['2026-05-20', '2026-05-20'], ['2026-05-09', '2026-05-11'], ['2026-05-01', '2026-05-25']] as [$from, $to]) {
            $this->all($from, $to);
            $this->assertSame([$asked, 2], [$this->ties($this->ours), $this->countTies($this->ours)], $from.' '.$to);
        }
    }

    #[Test]
    public function an_equal_number_of_another_source_is_a_question_unless_amount_currency_and_days_go_with_it(): void
    {
        $this->ordered($this->at['store'], '1001', '900', '2024-01-10');
        $this->charged($this->at['gateway'], 'p-1', '45', '2026-05-10', ['order_number' => '1001', 'currency' => 'SAR']);
        $this->ordered($this->at['store'], '1002', '30', '2026-05-10');
        $invoice = $this->mirror('ours')->invoice('INV/77', '2026-05-20', ['untaxed' => '9000', 'ref' => '1002']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [], ['reference' => '10001']);
        $this->moved($this->at['bank'], 'm-1', '12.5', '2026-05-20', 'RENT UNIT 10001');
        $this->all();
        $this->assertSame(['order 1001 > charge p-1 | - | proposed', "order 1002 > invoice {$invoice->odoo_id} | 9000 KWD | proposed", 'payout po-1 > movement m-1 | 12.5 KWD | proposed'], $this->ties($this->ours));
        $this->assertSame([['currency_differs', 'far_away'], ['another_amount'], ['another_amount']], FabricTie::query()->withoutLegalEntityScope()->orderBy('from_kind')->orderBy('from_key')->get()->map(static fn (FabricTie $one): array => array_column($one->against, 'code'))->all());
        $this->assertSame('none', $this->words('1001')[0]);

        // Two parts under the number that make up the payout are the payout.
        $this->moved($this->at['bank'], 'm-2', '281.5', '2026-05-21', 'REST OF 10001');
        $this->all();
        $this->assertSame(['payout po-1 > movement m-1 | 12.5 KWD | tied', 'payout po-1 > movement m-2 | 281.5 KWD | tied'], $this->ties($this->ours, 'movement'));
    }

    #[Test]
    public function what_was_given_back_is_seen_whether_it_names_the_payment_or_the_order_and_goes_off_what_is_expected(): void
    {
        foreach (['1001', '1002'] as $n => $order) {
            $this->ordered($this->at['store'], $order, '300', '2026-05-10');
            $this->charged($this->at['gateway'], 'p-'.$order, '300', '2026-05-10', ['order_number' => $order, 'fee' => '6', ...$n === 1 ? ['refunded' => '300'] : []]);
        }
        $this->takeIn($this->at['store'], 'returns', [['key' => 'b-1', 'order_key' => '1001', 'kind' => 'return', 'stage' => 'received', 'currency' => 'KWD', 'amount' => '100', 'made_at' => '2026-05-12T08:00:00Z']]);
        $this->refunded('store', 'r-1', '100', ['order_key' => '1001']);
        $this->refunded('gateway', 'r-2', '300', ['charge_key' => 'p-1002']);
        $this->all();
        $this->assertSame([], $this->cases($this->ours, 'refund'));
        // 294 less 100; and 300 less the fee of 6 less all of 300.
        $this->assertSame([['told 300', 'told 100', 'expected 194'], ['told 300', 'told 300', 'expected -6']], [$this->words('1001'), $this->words('1002')]);

        // A payout that took the refund off has nothing more to take.
        $this->paidOut($this->at['gateway'], 'po-1', '-6', '2026-05-14', [['charge', 'p-1002', '300', '6'], ['refund', 'r-2', '-300']]);
        $this->all();
        $this->assertSame('expected -6', $this->words('1002')[2]);
    }

    #[Test]
    public function a_line_that_the_interface_of_a_bank_and_its_statement_both_tell_of_arrived_once(): void
    {
        $file = $this->giveSource($this->accountOf($this->ours, 'invented_bank', ['name' => 'Statement file']), $this->ours, 'bank_account', 'acc-1-file');
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [], ['reference' => 'PAY2026', 'expected_on' => '2026-05-16']);
        $this->moved($this->at['bank'], 'm-1', '147', '2026-05-15', 'PAY2026', ['kind' => 'payout']);
        $this->moved($file, 'line-9', '147', '2026-05-15', 'PAY2026', ['kind' => 'payout']);
        $this->all();
        $this->assertSame(['payout po-1 > movement m-1 | 147 KWD | tied'], $this->ties($this->ours));
        $this->assertSame(['payout_bank po-1 | 294 - 147 | open: discrepancy'], $this->cases($this->ours));
        $this->assertSame(['also_told_by', 'line-9', (int) $file->id], array_values(FabricTie::query()->withoutLegalEntityScope()->sole()->evidence[1]));
        $this->assertSame([1, 1, '147.000000'], $this->howMuch('movements'));

        // The other half comes the same way on another day.
        $this->moved($this->at['bank'], 'm-2', '147', '2026-05-18', 'PAY2026', ['kind' => 'payout']);
        $this->moved($file, 'line-10', '147', '2026-05-18', 'PAY2026', ['kind' => 'payout']);
        $this->all();
        $this->assertSame(['payout_bank po-1 | 294 - 294 | settled: agreed'], $this->cases($this->ours));
    }

    private function all(string $from = '2026-05-01', string $to = '2026-05-25'): void
    {
        $this->reconciled($this->ours, $from, $to);
    }

    /** @return list<string> what was paid, given back and comes in of an order of the store */
    private function words(string $key): array
    {
        $said = $this->inCompany($this->ours, $this->insider, fn (): array => OneSale::of((int) $this->ours->id, new Reference('order', 'source:'.$this->at['store']->id, $key))->words());

        return array_map(static fn (string $of): string => trim($said[$of]->state.' '.implode(' and ', array_map(static fn (array $one): string => self::inPlain($one['amount']), $said[$of]->amounts))), ['paid', 'given_back', 'paid_out']);
    }

    /** @return array{0: int, 1: int, 2: string} how many there are, how many hang together and with how much */
    private function howMuch(string $dataset): array
    {
        $said = $this->inCompany($this->ours, $this->insider, fn (): array => Agreed::of((int) $this->ours->id, $dataset, new Span(CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-25'))))[0];

        return [$said->count, $said->tied, $said->tiedAmount];
    }

    /** @param  array<string, string>  $of */
    private function refunded(string $at, string $key, string $amount, array $of): void
    {
        $this->takeIn($this->at[$at], 'refunds', [['key' => $key, 'amount' => $amount, 'currency' => 'KWD', 'state' => 'done', 'made_at' => '2026-05-13T08:00:00Z', ...$of]]);
    }

    /** So much of it for one dinar. */
    private function rate(string $currency, string $rate): void
    {
        CurrencyRate::query()->create(['odoo_connection_id' => $this->books['ours']->odoo_connection_id, 'currency_code' => $currency, 'base_currency_code' => 'KWD', 'rate_date' => '2026-05-10', 'rate' => $rate, 'inverse_rate' => bcdiv('1', $rate, 12), 'source' => 'test']);
    }

    private function byUs(\Closure $does): mixed
    {
        return $this->inCompany($this->ours, $this->insider, $does);
    }

    /**
     * @param  array{0: string, 1: string, 2: string}  $from  kind, source and key
     * @param  array{0: string, 1: string, 2: string}  $to
     */
    private function tieByHand(array $from, array $to): FabricTie
    {
        [$one, $other] = array_map(fn (array $of): Reference => new Reference($of[0], 'source:'.$this->at[$of[1]]->id, $of[2]), [$from, $to]);

        return $this->byUs(fn (): FabricTie => app(ByHand::class)->tie((int) $this->ours->id, $one, $other, new Decision($this->insider, 'The papers say so.', 1)));
    }

    /**
     * @param  array{0: string, 1: string, 2: string}  $from
     * @param  array{0: string, 1: string, 2: string}  $to
     */
    private function isSpent(array $from, array $to): void
    {
        try {
            $this->tieByHand($from, $to);
            $this->fail('It pays another one already.');
        } catch (DecisionRefused $not) {
            $this->assertSame('pays_another_already', $not->why);
        }
    }

    private function oneMayDecideUpTo(string $amount): void
    {
        $rule = $this->byUs(fn (): FabricCaseRule => app(ToleranceDesk::class)->propose((int) $this->ours->id, FabricCaseRule::BY_HAND, $amount, 'KWD', null, 'As agreed.', $this->insider));
        $this->assertSame([], $this->saysYes(Approval::query()->withoutGlobalScopes()->findOrFail($rule->approval_id)));
    }

    /** @return list<string> what stood against it */
    private function saysYes(Approval $request): array
    {
        return $this->inCompany($this->ours, $this->second, fn (): array => app(ApprovalGate::class)->approve((int) $request->id, $this->second, $request->payload_digest))[1];
    }
}
