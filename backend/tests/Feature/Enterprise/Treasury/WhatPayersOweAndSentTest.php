<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Treasury;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\TreasuryWorld;
use Tests\TestCase;

/** Payouts: expected is not arrived, and what is late or short has its case behind it. */
final class WhatPayersOweAndSentTest extends TestCase
{
    use AsksForFigures;
    use RefreshDatabase;
    use TreasuryWorld;

    private const DAYS = ['start' => '2026-05-01', 'end' => '2026-05-31'];

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-15 09:00:00');
        $this->openTheEnterprise(self::TREASURER);
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
        $this->everythingIsReadSince('2026-01-01');
    }

    #[Test]
    public function three_hundred_taken_less_six_is_expected_as_two_hundred_and_ninety_four_until_the_bank_shows_it(): void
    {
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['fee' => '6', 'net' => '294']);
        $told = $this->look('payouts', $this->ours, self::DAYS);
        // Taken and in no payout: expected, and nothing is called settled for having been taken.
        self::assertSame(['payments_not_settled' => '294 KWD', 'payouts_coming' => '-', 'settled' => '-', 'payouts_held' => '-'], array_map(static fn (string $one): string => $one === '0 KWD' ? '-' : $one, self::tiles($told, 'at_a_glance')));
        self::assertSame([], $told['blocks']['payouts']['rows']);

        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-12', [['charge', 'p-1', '300', '6']], ['reference' => 'PAY-2026-1', 'gross' => '300', 'fees' => '6', 'expected_on' => '2026-05-16']);
        $this->reconciled($this->ours, '2026-05-10', '2026-05-15');
        $told = $this->look('payouts', $this->ours, self::DAYS);
        self::assertSame([['294 KWD', '294 KWD', '-', '-', 'On its way']], array_values(self::rows($told, 'payouts', 'expected', 'told', 'arrived', 'difference', 'state')));

        // An equal amount that nothing ties to it settles nothing.
        $this->moved($this->at['bank'], 'm-0', '294', '2026-05-13', 'something else');
        $this->reconciled($this->ours, '2026-05-10', '2026-05-15');
        self::assertSame('On its way', array_values(self::rows($this->look('payouts', $this->ours, self::DAYS), 'payouts', 'state'))[0][0]);

        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-13', 'transfer PAY-2026-1');
        $this->reconciled($this->ours, '2026-05-10', '2026-05-15');
        self::assertSame([['294 KWD', '0 KWD', 'Arrived', '-']], array_values(self::rows($this->look('payouts', $this->ours, self::DAYS), 'payouts', 'arrived', 'difference', 'state', 'late')));
    }

    #[Test]
    public function what_is_short_late_held_and_failed_is_told_apart_and_leads_to_its_case(): void
    {
        $gateway = $this->at['gateway'];
        $this->paidOut($gateway, 'short', '294', '2026-05-02', as: ['reference' => 'SHORT-1', 'gross' => '300', 'fees' => '6', 'expected_on' => '2026-05-03']);
        $this->moved($this->at['bank'], 'm-1', '290', '2026-05-03', 'SHORT-1');
        $this->paidOut($gateway, 'late', '50', '2026-05-02', as: ['reference' => 'LATE-1', 'expected_on' => '2026-05-05']);
        $this->paidOut($gateway, 'held', '20', '2026-05-02', as: ['state' => 'held']);
        $this->paidOut($gateway, 'failed', '10', '2026-05-02', as: ['state' => 'failed']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $told = $this->look('payouts', $this->ours, self::DAYS);
        $rows = array_combine(array_column(array_column($told['blocks']['payouts']['rows'], 'cells'), 'payout'), array_values(self::rows($told, 'payouts', 'state', 'expected', 'arrived', 'difference', 'late')));

        self::assertSame(['failed', 'SHORT-1', 'LATE-1', 'held'], array_keys($rows));
        self::assertSame([['Failed', '10 KWD', '-', '-', '-'], ['Less arrived', '294 KWD', '290 KWD', '-4 KWD', '12'], ['Late', '50 KWD', '-', '-', '10'], ['Kept back', '20 KWD', '-', '-', '-']], array_values($rows));
        $case = $this->caseOf($this->ours, 'payout_bank', 'late');
        self::assertSame('/enterprise/cases/'.$case->id.'?entity='.$this->ours->id, $told['blocks']['payouts']['rows'][2]['link']);
        self::assertStringContainsString('4.000 KWD is missing from what', self::sentences($told, 'look_at')[1]);
        // Late by ten days: 50. Without a day: 20 held and 10 failed. The one that came short is no payout that did not come.
        self::assertSame([['0 KWD', '0 KWD', '50 KWD', '0 KWD', '30 KWD']], array_values(self::rows($told, 'ageing', 'not_due', 'week', 'month', 'longer', 'no_day')));
        self::assertSame(['LATE-1'], array_column(array_column($this->look('payouts', $this->ours, self::DAYS + ['state' => 'late'])['blocks']['payouts']['rows'], 'cells'), 'payout'));
    }

    /** The bank shows 50 on the next day and names nothing. It may be this payout, so it is neither late nor there. */
    #[Test]
    public function a_payout_that_a_movement_looks_like_is_not_called_late_and_waits_for_a_person(): void
    {
        $this->paidOut($this->at['gateway'], 'like', '50', '2026-05-02', as: ['reference' => 'PAY-1', 'expected_on' => '2026-05-03']);
        $this->moved($this->at['bank'], 'm-1', '50', '2026-05-03');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        self::assertSame(['payout like > movement m-1 | 50 KWD | proposed'], $this->ties($this->ours, 'movement'));
        $told = $this->look('payouts', $this->ours, self::DAYS);

        self::assertSame([['Seen at the bank, not confirmed', '50 KWD', '-', '-']], array_values(self::rows($told, 'payouts', 'state', 'expected', 'arrived', 'late')));
        self::assertCount(1, self::sentences($told, 'look_at'));
        self::assertStringContainsString('nobody has said yet that they are. The first is PAY-1.', self::sentences($told, 'look_at')[0]);
        self::assertSame([], self::rows($told, 'ageing', 'month'));
    }

    #[Test]
    public function a_payout_in_dollars_for_sales_in_three_currencies_stays_in_dollars(): void
    {
        foreach ([['a', 'KWD', '30'], ['b', 'EUR', '100'], ['c', 'USD', '50']] as [$key, $in, $amount]) {
            $this->charged($this->at['gateway'], $key, $amount, '2026-05-10', ['currency' => $in, 'paid_currency' => 'USD', 'paid_amount' => ['a' => '97.50', 'b' => '108', 'c' => '50'][$key]]);
        }

        // 97.50 + 108 + 50 = 255.50 less 5.50.
        $this->paidOut($this->at['gateway'], 'po-usd', '250', '2026-05-12', [['charge', 'a', '97.50'], ['charge', 'b', '108'], ['charge', 'c', '50']], ['currency' => 'USD', 'gross' => '255.50', 'fees' => '5.50', 'reference' => 'USD-2026-1']);
        $this->moved($this->at['bank'], 'm-usd', '250', '2026-05-13', 'USD-2026-1', ['currency' => 'USD']);
        $this->reconciled($this->ours, '2026-05-10', '2026-05-15');
        $told = $this->look('payouts', $this->ours, self::DAYS);

        self::assertSame([['250 USD', '250 USD', '0 USD', 'Arrived']], array_values(self::rows($told, 'payouts', 'expected', 'arrived', 'difference', 'state')));
    }

    #[Test]
    public function an_older_payout_that_never_came_stays_in_sight_and_the_bank_that_was_not_read_is_no_proof(): void
    {
        $this->paidOut($this->at['gateway'], 'old', '40', '2026-04-02', as: ['reference' => 'OLD-1', 'expected_on' => '2026-04-05']);
        $this->allWasRead('2026-04-04', 'movements');
        $this->reconciled($this->ours, '2026-04-01', '2026-05-15');
        self::assertSame([['Cannot be told yet']], array_values(self::rows($this->look('payouts', $this->ours, self::DAYS), 'payouts', 'state')));

        $this->allWasRead();
        $this->reconciled($this->ours, '2026-04-01', '2026-05-15');
        self::assertSame([['Late', '40']], array_values(self::rows($this->look('payouts', $this->ours, self::DAYS), 'payouts', 'state', 'late')));
    }

    #[Test]
    public function who_may_not_see_the_bank_sees_what_payers_say_and_no_more(): void
    {
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-12');
        $told = $this->look('payouts', $this->ours, self::DAYS, $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY], [$this->books['ours']->id]));

        self::assertSame(['at_a_glance'], array_keys($told['blocks']));
        self::assertSame('294 KWD', self::tiles($told, 'at_a_glance')['settled']);
        self::assertSame(['payouts'], array_column($told['withheld'], 'block'));
    }

    #[Test]
    public function the_same_number_of_a_payout_in_another_company_is_another_payout(): void
    {
        $theirs = $this->sources($this->theirs);

        foreach ([[$this->at, '100', $this->ours], [$theirs, '700', $this->theirs]] as [$at, $amount, $company]) {
            $this->paidOut($at['gateway'], 'po-1', $amount, '2026-05-02', as: ['reference' => 'SAME-1']);
            $this->moved($at['bank'], 'm-1', $amount, '2026-05-03', 'SAME-1');
            $this->reconciled($company, '2026-05-01', '2026-05-15');
        }

        self::assertSame([['100 KWD', 'Arrived']], array_values(self::rows($this->look('payouts', $this->ours, self::DAYS), 'payouts', 'arrived', 'state')));
        self::assertSame([['700 KWD', 'Arrived']], array_values(self::rows($this->look('payouts', $this->theirs, self::DAYS, $this->stranger), 'payouts', 'arrived', 'state')));
    }
}
