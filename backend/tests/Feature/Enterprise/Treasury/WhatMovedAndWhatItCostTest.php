<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Treasury;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use App\Models\EnterpriseMovementWord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\TreasuryWorld;
use Tests\TestCase;

/** Movements, payments, cash of carriers, refunds, fees, currencies and working capital, with the figures worked out by hand. */
final class WhatMovedAndWhatItCostTest extends TestCase
{
    use AsksForFigures;
    use RefreshDatabase;
    use TreasuryWorld;

    private const DAYS = ['start' => '2026-05-01', 'end' => '2026-05-15'];

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-15 09:00:00');
        $this->openTheEnterprise([...self::TREASURER, P::STRATEGY_VIEW_FINANCE, P::ENTERPRISE_VIEW_SUPPLY, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::INVENTORY_VIEW_VALUATION]);
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
        $this->everythingIsReadSince('2026-01-01');
    }

    #[Test]
    public function a_statement_read_twice_counts_once_and_the_day_missing_between_two_balances_is_asked_for(): void
    {
        $bank = $this->at['bank'];

        foreach ([1, 2] as $_) {
            // 1000 and 40 make 1040 on the fourth. On the eighth stands 1100, and only 25 more came in: 35 are missing.
            $this->closedWith($bank, '1000', '2026-05-03');
            $this->moved($bank, 'a', '40', '2026-05-04', 'one');
            $this->closedWith($bank, '1040', '2026-05-04');
            $this->moved($bank, 'b', '25', '2026-05-08', 'two');
            $this->closedWith($bank, '1100', '2026-05-08');
        }

        $told = $this->look('movements', $this->ours, self::DAYS);
        self::assertSame(['received' => '65 KWD', 'paid_from_bank' => '0 KWD', 'bank_net' => '65 KWD'], array_diff_key(self::tiles($told, 'at_a_glance'), ['received_from_payouts' => 1]));
        self::assertSame(['Between 4 May 2026 and 8 May 2026 the balance of Invented acc-1 of Rosalie Trading changed by 35.000 KWD more or less than its movements say. A day may be missing from the statement.'],
            array_slice(self::sentences($told, 'questions'), 0, 1));
        self::assertCount(2, $told['blocks']['movements']['rows']);
    }

    #[Test]
    public function what_a_person_said_explains_a_movement_and_money_between_own_accounts_is_no_income(): void
    {
        $other = $this->giveSource($this->accountOf($this->ours, 'invented_second_bank'), $this->ours, 'bank_account', 'bank-2');
        $this->moved($this->at['bank'], 'out', '-200', '2026-05-02', 'to the other');
        $this->moved($other, 'in', '200', '2026-05-02', 'from the other');
        $this->moved($this->at['bank'], 'sale', '30', '2026-05-03', 'a customer');
        $told = $this->look('movements', $this->ours, self::DAYS);
        self::assertSame(['230 KWD', '200 KWD', '30 KWD'], array_slice(array_values(self::tiles($told, 'at_a_glance')), 0, 3));
        self::assertCount(3, $told['blocks']['movements']['rows']);
        self::assertStringContainsString('Nobody has said for', implode(' ', self::sentences($told, 'questions')));

        $this->said($this->at['bank'], 'out', ['is_a' => 'own_transfer', 'other_source_id' => $other->id, 'other_key' => 'in']);
        $this->said($other, 'in', ['is_a' => 'own_transfer', 'other_source_id' => $this->at['bank']->id, 'other_key' => 'out']);
        $this->said($this->at['bank'], 'sale', ['is_a' => 'customer']);
        $told = $this->look('movements', $this->ours, self::DAYS);
        self::assertSame(['30 KWD', '0 KWD', '30 KWD'], array_slice(array_values(self::tiles($told, 'at_a_glance')), 0, 3), 'told on both sides, taken off once');
        self::assertArrayNotHasKey('questions', $told['blocks']);
        self::assertSame(['From a customer', 'Between own accounts', 'Between own accounts'], array_column(self::rows($told, 'movements', 'settles'), 0));
        self::assertSame([], $this->look('movements', $this->ours, self::DAYS + ['state' => 'open'])['blocks']['movements']['rows']);
    }

    #[Test]
    public function the_words_of_the_bank_are_for_those_who_may_see_details(): void
    {
        $this->moved($this->at['bank'], 'a', '40', '2026-05-04', as: ['about' => 'Invented words of a person']);
        self::assertStringNotContainsString('Invented words', (string) json_encode($this->look('movements', $this->ours, self::DAYS)));

        $may = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_BANK_DETAILS, ...self::TREASURER], [$this->books['ours']->id]);
        self::assertSame([['Invented words of a person']], array_values(self::rows($this->look('movements', $this->ours, self::DAYS, $may), 'movements', 'words')));
    }

    #[Test]
    public function a_payment_that_was_only_allowed_is_not_taken_and_why_others_failed_is_told(): void
    {
        $gateway = $this->at['gateway'];
        $this->charged($gateway, 'a', '300', '2026-05-10', ['fee' => '6', 'net' => '294']);
        $this->charged($gateway, 'b', '500', '2026-05-10', ['state' => 'authorised', 'captured' => null]);
        $this->charged($gateway, 'c', '80', '2026-05-10', ['state' => 'failed', 'captured' => null, 'failure' => 'insufficient_funds']);
        $this->charged($gateway, 'd', '100', '2026-05-10', ['fee' => '2', 'net' => '98']);
        $told = $this->look('gateways', $this->ours, self::DAYS);

        // Of four tried one failed: 25. Of 400 taken 8 were kept: 2.
        self::assertSame(['captured' => '400 KWD', 'payments_only_held' => '500 KWD', 'payment_failure_rate' => '25', 'payments_refunded' => '-', 'payment_fees' => '8 KWD', 'payment_fee_rate' => '2'], self::tiles($told, 'at_a_glance'));
        self::assertSame([['insufficient funds', '1']], array_values(self::rows($told, 'failure', 'failure', 'payments_failed')));
        self::assertEqualsCanonicalizing([['Taken', '2'], ['Held and not taken', '1'], ['Failed', '1']], array_values(self::rows($told, 'stands', 'stands', 'payments_tried')));
    }

    #[Test]
    public function cash_of_a_carrier_is_followed_from_the_door_to_the_bank_less_its_fee(): void
    {
        $carrier = $this->at['carrier'];

        foreach ([['p1', '40', '2026-05-02'], ['p2', '60', '2026-05-02'], ['p3', '25', '2026-05-03']] as [$key, $amount, $day]) {
            $this->takeIn($carrier, 'parcels', [['key' => $key, 'direction' => 'out', 'order_number' => 'N-'.$key, 'state' => 'delivered', 'made_at' => $day.'T06:00:00Z', 'delivered_at' => $day.'T08:00:00Z', 'cod_collected_at' => $day.'T08:00:00Z', 'seen_at' => $day.'T08:00:00Z', 'cod_amount' => $amount, 'cod_currency' => 'KWD', 'currency' => 'KWD']]);
        }

        // 40 and 60 were handed over less 3: 97. The 25 are still with the carrier.
        $this->paidOut($carrier, 'cod-1', '97', '2026-05-05', [['cod', 'p1', '40', '1'], ['cod', 'p2', '60', '2']], ['reference' => 'COD-2026-1', 'gross' => '100', 'fees' => '3', 'expected_on' => '2026-05-06']);
        // The carrier says of each parcel in which handover it is.
        foreach ([['p1', '40'], ['p2', '60']] as [$key, $amount]) {
            $this->takeIn($carrier, 'parcels', [['key' => $key, 'direction' => 'out', 'order_number' => 'N-'.$key, 'state' => 'delivered', 'made_at' => '2026-05-02T06:00:00Z', 'delivered_at' => '2026-05-02T08:00:00Z', 'cod_collected_at' => '2026-05-02T08:00:00Z', 'seen_at' => '2026-05-05T08:00:00Z', 'cod_amount' => $amount, 'cod_currency' => 'KWD', 'cod_payout_key' => 'cod-1', 'currency' => 'KWD']]);
        }

        $this->moved($this->at['bank'], 'm-cod', '97', '2026-05-06', 'COD-2026-1');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $told = $this->look('cod', $this->ours, self::DAYS);

        self::assertSame(['cod_to_collect' => '125 KWD', 'cod_collected' => '125 KWD', 'cod_with_carriers' => '25 KWD', 'cod_handed_over' => '100 KWD'], self::tiles($told, 'at_a_glance'));
        self::assertSame([['97 KWD', '97 KWD', '0 KWD', 'Arrived']], array_values(self::rows($told, 'handed_over', 'expected', 'arrived', 'difference', 'state')));
        self::assertSame([['1 parcels of 3 May 2026', '25 KWD', '-']], array_values(self::rows($told, 'cases', 'parcel', 'expected', 'arrived')));
    }

    #[Test]
    public function a_dispute_that_wants_an_answer_is_told_before_its_day_and_a_refund_that_waits_by_its_age(): void
    {
        $gateway = $this->at['gateway'];
        $this->charged($gateway, 'a', '300', '2026-04-10');
        $dispute = static fn (string $key, string $state, array $as = []): array => $as + ['key' => $key, 'charge_key' => 'a', 'opened_at' => '2026-05-04T08:00:00Z', 'seen_at' => '2026-05-14T08:00:00Z', 'state' => $state, 'amount' => '50', 'currency' => 'KWD', 'fee' => '5'];
        $this->takeIn($gateway, 'disputes', [
            $dispute('soon', 'open', ['answer_by' => '2026-05-18T12:00:00Z']), $dispute('won', 'won', ['recovered' => '50', 'closed_at' => '2026-05-12T08:00:00Z']), $dispute('lost', 'lost', ['recovered' => '10', 'closed_at' => '2026-05-12T08:00:00Z']),
        ]);
        $this->takeIn($gateway, 'refunds', [['key' => 'r1', 'charge_key' => 'a', 'made_at' => '2026-05-01T08:00:00Z', 'seen_at' => '2026-05-01T08:00:00Z', 'state' => 'asked', 'amount' => '12', 'currency' => 'KWD']]);
        $told = $this->look('refunds', $this->ours, self::DAYS);

        // Lost 50 and its fee of 5 less 10 that came back: 45. Back came 50 and 10. Three fees of 5.
        self::assertSame(['payments_refunded' => '0 KWD', 'payment_refunds' => '0', 'disputes_waiting' => '50 KWD', 'disputes_lost' => '45 KWD', 'disputes_recovered' => '60 KWD', 'dispute_fees' => '15 KWD'], self::tiles($told, 'at_a_glance'));
        self::assertStringContainsString('wants an answer by 18 May 2026', self::sentences($told, 'look_at')[0]);
        self::assertSame(['Wants an answer', '50 KWD', '11'], array_values(self::rows($told, 'dispute', 'state', 'amount', 'open_days'))[0]);
        // Asked for on the first, today is the fifteenth: fourteen days.
        self::assertSame([['0 KWD', '12 KWD']], array_values(self::rows($told, 'ageing', 'week', 'month')));
    }

    #[Test]
    public function a_fee_told_with_the_payment_and_with_its_payout_is_counted_once(): void
    {
        $this->charged($this->at['gateway'], 'a', '300', '2026-05-10', ['fee' => '6', 'net' => '294']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-12', [['charge', 'a', '300', '6']], ['gross' => '300', 'fees' => '6']);
        $this->moved($this->at['bank'], 'fee', '-1.500', '2026-05-12', as: ['kind' => 'fee']);
        $told = $this->look('fees', $this->ours, self::DAYS);

        self::assertSame(['payments' => ['6 KWD', 'Counted'], 'payouts' => ['6 KWD', 'Told twice, left out'], 'bank' => ['1.5 KWD', 'Counted']],
            array_intersect_key(array_combine(array_map(static fn (string $one): string => explode('-', $one)[0], array_keys($rows = self::rows($told, 'costs', 'amount', 'counted'))), array_values($rows)), ['payments' => 1, 'payouts' => 1, 'bank' => 1]));
        // 6 and 1.500, and what is not told of (disputes: none opened) makes it no less certain than it is.
        self::assertStringContainsString('7.5 KWD', self::tiles($told, 'at_a_glance')['costs']);
    }

    #[Test]
    public function the_rate_of_the_bank_stands_beside_that_of_the_day_and_an_exchange_between_own_accounts_is_one(): void
    {
        $books = $this->mirror('ours');
        $books->rate('USD', '2026-05-09', '3.25');
        $dollars = $this->giveSource($this->accountOf($this->ours, 'invented_second_bank'), $this->ours, 'bank_account', 'bank-usd', ['currency' => 'USD']);
        // 325 dollars are 100 dinars at the rate of the day. The bank gave 98.
        $this->moved($dollars, 'x-out', '-325', '2026-05-10', as: ['currency' => 'USD', 'kind' => 'exchange', 'original_amount' => '98', 'original_currency' => 'KWD']);
        $this->moved($this->at['bank'], 'x-in', '98', '2026-05-10', as: ['kind' => 'exchange', 'original_amount' => '325', 'original_currency' => 'USD', 'rate' => '0.30153846']);
        $this->holds($dollars, ['booked' => '650', 'available' => '650'], in: 'USD');
        $told = $this->look('currencies', $this->ours, self::DAYS);

        self::assertSame([['325 USD', '98 KWD', '100 KWD', '2026-05-09', '2 KWD', '2']], array_values(self::rows($told, 'exchanges', 'original', 'became', 'at_the_day', 'rate_on', 'spread', 'percent')));
        self::assertSame(['650 USD', '200 KWD', '2026-05-09'], self::rows($told, 'by_currency', 'free', 'in_own', 'rate_on')["currency-{$this->ours->id}-USD"]);
    }

    #[Test]
    public function working_capital_says_what_it_cannot_know_and_asks_where_money_rests(): void
    {
        $told = $this->look('working_capital', $this->ownBooks, self::DAYS);
        self::assertSame(['-', '-', '-', '-', '-'], array_values(self::tiles($told, 'at_a_glance')));
        self::assertDoesNotMatchRegularExpression('/"value":"?0/', (string) json_encode($told['blocks']));

        $books = $this->mirror('ours');
        // 150 sold in 15 days and 90 of it open: 9 days. No goods were sold with a cost, so nothing is said of the days of the suppliers.
        $books->invoice('INV/1', '2026-05-05', ['untaxed' => '150', 'tax' => '0']);
        $this->moved($this->at['bank'], 'old', '500', '2026-02-01', 'long ago');
        $this->holds($this->at['bank'], ['booked' => '500', 'available' => '500']);
        $told = $this->look('working_capital', $this->ours, self::DAYS);
        self::assertSame('15', self::tiles($told, 'at_a_glance')['customer_days']);
        self::assertSame('-', self::tiles($told, 'at_a_glance')['cycle']);
        self::assertStringContainsString('nothing has moved since 1 February 2026. Is it meant to?', self::sentences($told, 'questions')[0]);
        self::assertSame(['500 KWD', '150 KWD'], [self::rows($told, 'rests', 'amount')['banks-'.$this->ours->id][0], self::rows($told, 'rests', 'amount')['customers-'.$this->ours->id][0]]);
    }

    private function closedWith(ConnectSource $account, string $amount, string $day): void
    {
        $this->takeIn($account, 'balances', [['key' => 'closing-'.$day, 'at' => $day.'T20:59:59Z', 'seen_at' => $day.'T20:59:59Z', 'kind' => 'booked', 'amount' => $amount, 'currency' => 'KWD']]);
    }

    /** @param  array<string, mixed>  $as */
    private function said(ConnectSource $account, string $key, array $as): void
    {
        $this->unattended($this->ours, fn (): EnterpriseMovementWord => EnterpriseMovementWord::query()->create($as + ['legal_entity_id' => $this->ours->id, 'connect_source_id' => $account->id, 'movement_key' => $key, 'said_by' => $this->owner->id, 'said_at' => now()]));
    }
}
