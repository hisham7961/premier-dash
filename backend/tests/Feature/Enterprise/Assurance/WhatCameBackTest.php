<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Assurance;

use App\Jobs\Enterprise\LookWhatCameOfIt;
use App\Models\EnterpriseImprovementOverlap;
use App\Models\EnterpriseLeak;
use App\Models\EnterpriseValue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ImprovementsOfTheWorld;
use Tests\Support\LeaksOfTheWorld;
use Tests\TestCase;

/** Recovered is what was really paid of what was suspected, after it was suspected, as long as nobody gave it back, and once wherever it was missing. */
final class WhatCameBackTest extends TestCase
{
    use ImprovementsOfTheWorld;
    use LeaksOfTheWorld;
    use RefreshDatabase;

    private const array BILL = ['issued_at' => '2026-04-01T08:00:00Z', 'due_on' => '2026-04-15', 'subscription_key' => null];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLedger();
        $this->at = $this->sources($this->ownBooks);
        $this->allWasRead();
    }

    /** A period nobody billed is billed late, not paid, and paid at last: two leaks and one payment of 30. */
    public function test_one_payment_for_two_leaks_is_recovered_and_verified_once(): void
    {
        $late = ['issued_at' => '2026-05-15T06:00:00Z', 'due_on' => '2026-05-15'];
        $this->subscribed([]);
        $this->lookForIt();
        $first = $this->followed('subscription_unbilled', '30');
        $this->billed('b-1', '30', '2026-05-01', ['state' => 'open'] + $late);
        $this->lookForIt();
        $second = $this->followed('bill_unpaid', '30');
        self::assertSame([EnterpriseImprovementOverlap::ASKED], EnterpriseImprovementOverlap::query()->withoutGlobalScopes()->pluck('state')->all(), 'It is asked as soon as both are followed.');

        $this->billed('b-1', '30', '2026-05-01', ['state' => 'paid', 'paid' => '30', 'paid_at' => '2026-05-16T07:00:00Z', 'seen_at' => '2026-05-16T08:00:00Z'] + $late);
        $this->theNight();
        $this->verified($first, '30')->assertOk();
        $this->verified($second, '30')->assertOk();
        self::assertSame(['bill_unpaid b-1 | settled: suspected 30 KWD, back 30', 'subscription_unbilled sub-1 | settled: suspected 30 KWD, back 30'], $this->leaks());
        self::assertSame(['30 KWD', '30 KWD'], [$this->tile('recovered'), $this->tile('verified')]);
        self::assertSame('30 KWD', self::tiles($this->look('value', $this->ownBooks, ['end' => '2026-05-16']), 'words')['verified']);
    }

    public function test_one_improvement_that_holds_two_leaks_of_one_payment_brought_it_once(): void
    {
        $this->subscribed([]);
        $this->lookForIt();
        $id = $this->followed('subscription_unbilled', '30');
        $this->billed('b-1', '30', '2026-05-01', ['state' => 'open', 'issued_at' => '2026-05-15T06:00:00Z', 'due_on' => '2026-05-15']);
        $this->lookForIt();
        $this->on($id, 'links', ['kind' => 'leak', 'id' => $this->one('bill_unpaid')->id])->assertOk();
        $this->billed('b-1', '30', '2026-05-01', ['state' => 'paid', 'paid' => '30', 'seen_at' => '2026-05-16T08:00:00Z']);
        $this->theNight();
        self::assertSame('30.000000', $this->brought($id));
    }

    /** The customer paid 100 late, and of the payout with that payment 7 came later still. They are 7 of the same 100. */
    public function test_what_a_payout_still_owed_of_a_sale_is_no_second_recovery_of_it(): void
    {
        $this->ordered($this->at['store'], '1001', '100', '2026-03-01', ['payment_state' => 'unpaid']);
        $this->travelTo('2026-05-10 09:00:00');
        $this->lookForIt();
        $order = $this->followed('order_unpaid', '100');
        $this->travelTo('2026-05-16 09:00:00');
        $this->charged($this->at['gateway'], 'p-1', '100', '2026-05-11', ['fee' => '3', 'order_number' => '1001', 'captured_at' => '2026-05-11T08:05:00Z']);
        $this->tied($this->ownBooks, '2026-03-01', '2026-05-15');
        $case = $this->shortPayout();
        $payout = $this->act('leaks/follow', ['kind' => 'case', 'id' => $case->id, 'area' => 'treasury'])->assertCreated()->json('data.id');
        self::assertSame([[$order, $payout, 'same_record']], EnterpriseImprovementOverlap::query()->withoutGlobalScopes()->get()->map(static fn ($one): array => [$one->first_id, $one->second_id, $one->seen_by])->all());

        $this->shortPayout('97', '2026-05-15T10:00:00Z');
        $this->theNight();
        self::assertSame('settled', $case->refresh()->state);
        $this->movedInTheseDays();
        self::assertSame(['order_unpaid 1001 | settled: suspected 100 KWD, back 100'], $this->leaks());
        self::assertSame('100 KWD', $this->tile('recovered'));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> what the bill of 40 says after it was suspected, and how much of it came in */
    public static function bills(): iterable
    {
        yield 'credited in full and called paid' => [['state' => 'paid', 'paid' => '0', 'credit' => '40'], ''];
        yield 'called paid, and a part of it was credited' => [['state' => 'paid', 'credit' => '10'], ', back 30'];
        yield 'paid, and credited afterwards' => [['state' => 'paid', 'paid' => '40', 'credit' => '40'], ''];
        yield 'void' => [['state' => 'void'], ''];
        yield 'paid before anybody could suspect it, and read late' => [['state' => 'paid', 'paid' => '40', 'paid_at' => '2026-04-10T08:00:00Z'], ''];
        yield 'paid' => [['state' => 'paid', 'paid' => '40', 'paid_at' => '2026-05-16T07:30:00Z'], ', back 40'];
    }

    /** @param  array<string, mixed>  $by */
    #[DataProvider('bills')]
    public function test_only_what_was_paid_of_a_bill_came_back(array $by, string $back): void
    {
        $this->billed('b-2', '40', null, ['state' => 'open'] + self::BILL);
        $this->lookForIt();
        $this->billed('b-2', '40', null, $by + ['seen_at' => '2026-05-16T07:45:00Z'] + self::BILL);
        $this->lookForIt();
        self::assertSame(['bill_unpaid b-2 | settled: suspected 40 KWD'.$back], $this->leaks());
        self::assertSame(($back === '' ? '0' : substr($back, 7)).' KWD', $this->tile('recovered'));
    }

    /** The payment names its bill and says nothing of a refund. The refund names the payment. */
    public function test_what_a_refund_gave_back_of_a_bill_did_not_come_in(): void
    {
        $this->billed('b-2', '40', null, ['state' => 'open', 'number' => 'B-2'] + self::BILL);
        $this->lookForIt();
        $this->billed('b-2', '40', null, ['state' => 'paid', 'number' => 'B-2', 'paid' => '40', 'paid_at' => '2026-05-16T07:30:00Z', 'seen_at' => '2026-05-16T07:45:00Z'] + self::BILL);
        $this->charged($this->at['store'], 'c-9', '40', '2026-05-16', ['invoice_number' => 'B-2', 'captured_at' => '2026-05-16T07:30:00Z', 'seen_at' => '2026-05-16T07:45:00Z']);
        $this->takeIn($this->at['store'], 'refunds', [['key' => 're-9', 'charge_key' => 'c-9', 'amount' => '15', 'currency' => 'KWD', 'state' => 'done', 'made_at' => '2026-05-16T08:00:00Z', 'seen_at' => '2026-05-16T08:05:00Z']]);
        $this->tied($this->ownBooks, '2026-04-01', '2026-05-16');
        $this->lookForIt();
        self::assertSame(['bill_unpaid b-2 | settled: suspected 40 KWD, back 25'], $this->leaks());
    }

    public function test_a_payment_that_was_there_all_along_did_not_come_back(): void
    {
        $this->ordered($this->at['store'], '1001', '100', '2026-03-01', ['payment_state' => 'unpaid']);
        $this->lookForIt();
        $this->charged($this->at['gateway'], 'c-1', '100', '2026-03-01', ['order_number' => '1001', 'captured_at' => '2026-03-01T08:05:00Z']);
        $this->tied($this->ownBooks, '2026-03-01', '2026-05-16');
        $this->lookForIt();
        self::assertSame(['order_unpaid 1001 | settled: suspected 100 KWD'], $this->leaks());
        self::assertSame('0 KWD', $this->tile('recovered'));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string|null, 2: string}> what the payment says later, what a dispute took of it, and what is left */
    public static function givenBack(): iterable
    {
        yield 'refunded in full' => [['refunded' => '100'], null, '0'];
        yield 'refunded in part' => [['refunded' => '30'], null, '70'];
        yield 'a dispute was lost' => [[], '100', '0'];
    }

    /** @param  array<string, mixed>  $by */
    #[DataProvider('givenBack')]
    public function test_what_is_given_back_is_recovered_no_more_and_the_verified_amount_is_marked(array $by, ?string $lost, string $left): void
    {
        $this->ordered($this->at['store'], '1001', '100', '2026-03-01', ['payment_state' => 'unpaid']);
        $this->travelTo('2026-05-14 09:00:00');
        $this->lookForIt();
        $id = $this->followed('order_unpaid', '100');
        $this->travelTo('2026-05-16 09:00:00');
        $as = ['order_number' => '1001', 'captured_at' => '2026-05-15T08:05:00Z'];
        $this->charged($this->at['gateway'], 'c-1', '100', '2026-05-15', $as);
        $this->tied($this->ownBooks, '2026-03-01', '2026-05-16');
        $this->theNight();
        $this->verified($id, '100')->assertOk();
        self::assertSame('100 KWD', $this->tile('recovered'));

        $by === [] || $this->charged($this->at['gateway'], 'c-1', '100', '2026-05-15', $by + $as + ['seen_at' => '2026-05-16T08:05:00Z']);
        $lost === null || $this->takeIn($this->at['gateway'], 'disputes', [['key' => 'd-1', 'seen_at' => '2026-05-16T08:05:00Z', 'charge_key' => 'c-1', 'amount' => $lost, 'currency' => 'KWD', 'state' => 'lost', 'opened_at' => '2026-05-15T12:00:00Z']]);
        $this->tied($this->ownBooks, '2026-03-01', '2026-05-16');
        $this->theNight();
        self::assertSame($left.' KWD', $this->tile('recovered'));
        self::assertSame([['measured', $left], ['verified', $left]], EnterpriseValue::query()->withoutGlobalScopes()->whereNotNull('moved_at')->orderBy('kind')->get()->map(static fn (EnterpriseValue $one): array => [$one->kind, self::inPlain($one->moved_to['amount'])])->all());
    }

    /** Of a bill of 40 there were 15 before anybody followed it. Only the 25 that come after are its result. */
    public function test_what_came_in_before_it_was_followed_is_not_its_result(): void
    {
        $this->billed('b-2', '40', null, ['state' => 'open'] + self::BILL);
        $this->lookForIt();
        $this->billed('b-2', '40', null, ['state' => 'open', 'paid' => '15', 'seen_at' => '2026-05-16T07:00:00Z'] + self::BILL);
        $this->lookForIt();
        $id = $this->followed('bill_unpaid', '25');
        $this->theNight();
        self::assertSame('0.000000', $this->brought($id));

        $this->billed('b-2', '40', null, ['state' => 'paid', 'paid' => '40', 'seen_at' => '2026-05-16T08:00:00Z'] + self::BILL);
        $this->theNight();
        self::assertSame('25', self::inPlain(EnterpriseValue::query()->withoutGlobalScopes()->where('enterprise_improvement_id', $id)->where('kind', 'measured')->sole()->moved_to['amount']));
    }

    /** One that is joined to another brings what it followed with it, as it was when it took hold of it. */
    public function test_a_join_keeps_since_when_the_money_is_followed(): void
    {
        $this->billed('b-2', '40', null, ['state' => 'open'] + self::BILL);
        $this->lookForIt();
        $first = $this->act('leaks/follow', ['kind' => 'leak', 'id' => $this->one('bill_unpaid')->id, 'area' => 'treasury'])->assertCreated()->json('data.id');
        $this->billed('b-2', '40', null, ['state' => 'open', 'paid' => '15', 'seen_at' => '2026-05-16T07:00:00Z'] + self::BILL);
        $this->lookForIt();
        $other = $this->begin('Late payers', as: ['kind' => 'leak', 'cause' => 'money_missing'])['id'];
        $this->on($first, 'overlap', ['with' => $other, 'is' => 'one'])->assertOk();
        $this->carriedOut($other, '40');
        $this->theNight();
        self::assertSame('15.000000', $this->brought($other));
    }

    /** The sale was paid all along and invoiced for 10 too little. An invoice that is put right is no money that came in. */
    public function test_an_invoice_that_is_put_right_is_no_recovery(): void
    {
        $at = $this->sources($this->ours);
        $bill = $this->mirror('ours')->invoice('INV/7', '2026-05-11', ['untaxed' => '90']);
        $this->ordered($at['store'], '1002', '100', '2026-05-11', ['refs' => ['invoice' => 'INV/7'], 'payment_state' => 'paid']);
        $this->charged($at['gateway'], 'p-2', '100', '2026-05-11', ['order_number' => '1002']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        self::assertSame(['open', 'discrepancy'], [$this->caseOf($this->ours, 'order_invoice', '1002')?->state, $this->caseOf($this->ours, 'order_invoice', '1002')?->reason]);

        DB::table('invoices')->where('id', $bill->id)->update(['amount_untaxed' => '100', 'amount_total' => '100']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-16');
        self::assertSame('settled', $this->caseOf($this->ours, 'order_invoice', '1002')?->state);
        $this->movedInTheseDays();
        self::assertSame('0 KWD', self::tiles($this->see(with: ['companies' => $this->ours->id, 'end' => '2026-05-16']), 'missing')['recovered']);
    }

    public function test_one_older_than_is_asked_about_is_missing_no_more_once_it_is_paid(): void
    {
        $this->travelTo('2025-06-01 09:00:00');
        $this->allWasRead();
        $this->ordered($this->at['store'], '1001', '100', '2025-04-15', ['payment_state' => 'unpaid']);
        $this->billed('b-9', '40', null, ['state' => 'open', 'issued_at' => '2025-04-01T08:00:00Z', 'due_on' => '2025-04-15', 'subscription_key' => null, 'seen_at' => '2025-05-31T08:00:00Z']);
        $this->lookForIt();
        $this->travelTo('2026-05-30 09:00:00');
        $this->allWasRead();
        $this->ordered($this->at['store'], '1001', '100', '2025-04-15', ['payment_state' => 'paid', 'seen_at' => '2026-05-29T08:00:00Z']);
        $this->billed('b-9', '40', null, ['state' => 'open', 'issued_at' => '2025-04-01T08:00:00Z', 'due_on' => '2025-04-15', 'subscription_key' => null, 'paid' => '15', 'seen_at' => '2026-05-29T08:00:00Z']);
        $this->lookForIt();
        self::assertSame(['bill_unpaid b-9 | open: suspected 25 KWD, back 15', 'order_unpaid 1001 | settled: suspected 100 KWD, back 100'], $this->leaks());
        $told = self::tiles($this->see(with: ['start' => '2026-05-01', 'end' => '2026-05-30']), 'missing');
        self::assertSame(['25 KWD', '115 KWD'], [$told['collected'], $told['recovered']]);
    }

    /** A case is marked by the clock of the database, which does not travel with the test. */
    private function movedInTheseDays(): void
    {
        self::assertGreaterThan(0, DB::table('fabric_cases')->where('state', 'settled')->update(['moved_at' => '2026-05-16T08:00:00Z']));
    }

    private function theNight(): void
    {
        LookWhatCameOfIt::dispatchSync((int) $this->ownBooks->id);
    }

    private function one(string $kind): EnterpriseLeak
    {
        return EnterpriseLeak::query()->withoutGlobalScopes()->where('kind', $kind)->sole();
    }

    private function followed(string $kind, string $worth): int
    {
        $id = $this->act('leaks/follow', ['kind' => 'leak', 'id' => $this->one($kind)->id, 'area' => 'treasury'])->assertCreated()->json('data.id');
        $this->carriedOut($id, $worth);

        return $id;
    }

    private function brought(int $id): string
    {
        return EnterpriseValue::query()->withoutGlobalScopes()->where('enterprise_improvement_id', $id)->where('kind', 'measured')->sole()->amount_from;
    }

    private function tile(string $which): string
    {
        return self::tiles($this->see(with: ['end' => '2026-05-16']), 'missing')[$which];
    }
}
