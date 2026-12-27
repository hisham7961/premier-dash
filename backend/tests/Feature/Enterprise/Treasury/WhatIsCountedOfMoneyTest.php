<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Treasury;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use App\Models\EnterpriseMovementWord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\TreasuryWorld;
use Tests\TestCase;

/** The same money is counted once, credit never, and nothing that is old, left out or not known is told as sure. Every figure is worked out by hand beside it. */
final class WhatIsCountedOfMoneyTest extends TestCase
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
        $this->openTheEnterprise([...self::TREASURER, P::ENTERPRISE_VIEW_TRUST, P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::INVENTORY_VIEW_VALUATION]);
        $this->at = $this->sources($this->ours);
    }

    #[Test]
    public function a_line_of_credit_is_no_money_of_the_company_on_a_day_only_the_available_is_told_either(): void
    {
        $this->holds($this->at['bank'], ['booked' => '1000', 'available' => '6000', 'credit_line' => '5000'], '2026-05-13');
        self::assertSame('1000 KWD', $this->free());

        // 6000 less 5000 of credit.
        $this->holds($this->at['bank'], ['available' => '6000'], '2026-05-14');
        self::assertSame('~1000 KWD', $this->free());
        // 5400 less 5000. A smaller amount is believed.
        $this->holds($this->at['bank'], ['available' => '5400'], '2026-05-15');
        self::assertSame('~400 KWD', $this->free());

        // Another bank leaves credit out of that word, as its last day with both shows. There a newer available is believed whole.
        $second = $this->second();
        $this->holds($second, ['booked' => '70', 'available' => '70', 'credit_line' => '5000'], '2026-05-13');
        $this->holds($second, ['available' => '90'], '2026-05-15');
        self::assertSame('~490 KWD', $this->free());
    }

    #[Test]
    public function what_is_pending_and_goes_out_is_not_free_and_all_of_it_is_added_up(): void
    {
        $this->holds($this->at['bank'], ['booked' => '1000']);
        $this->takeIn($this->at['bank'], 'movements', array_map(static fn (int $one): array => ['key' => 'p'.$one, 'state' => 'pending', 'booked_on' => '2026-05-15', 'seen_at' => '2026-05-15T06:00:00Z', 'amount' => '-1', 'currency' => 'KWD', 'kind' => 'card'], range(1, 600)));
        $this->moved($this->at['bank'], 'in', '50', '2026-05-15', as: ['state' => 'pending']);
        $told = $this->look('position', $this->ours);

        // 1000 less 600. The 50 that come in are shown among the pending, 50 - 600, and are not to be used yet.
        self::assertSame(['free_kwd' => '~400 KWD', 'restricted' => '-', 'pending' => '-550 KWD'], self::tiles($told, 'free'));
        self::assertStringContainsString('goes out is taken off', $told['blocks']['free']['tiles'][0]['value']['basis']);
        self::assertSame([['pending', '-600 KWD']], self::steps($told));
    }

    #[Test]
    public function a_statement_brought_in_as_a_table_beside_the_bank_is_named_and_not_counted_again(): void
    {
        $this->allWasRead();
        $this->everythingIsReadSince('2026-01-01');
        $this->holds($this->at['ads'], ['available' => '900']);

        $this->holds($this->at['table'], ['booked' => '500', 'available' => '500']);
        self::assertSame('~500 KWD', $this->free(), 'as long as nobody else tells of a bank it is what there is, and what is prepaid for ads is at no bank');

        $this->holds($this->at['bank'], ['booked' => '500', 'available' => '500']);

        foreach (['bank', 'table'] as $one) {
            $this->moved($this->at[$one], 'm', '5', '2026-05-14');
        }

        $told = $this->look('position', $this->ours);
        self::assertSame(['500 KWD', 'partial'], [self::tiles($told, 'free')['free_kwd'], $told['state']]);
        self::assertStringContainsString('may be the same money', self::sentences($told, 'left_out')[0]);
        self::assertSame('/enterprise/authority?entity='.$this->ours->id, $told['blocks']['left_out']['items'][0]['link'] ?? $told['blocks']['left_out']['sentences'][0]['link']);

        $told = $this->look('movements', $this->ours, self::DAYS);
        self::assertStringContainsString('5 KWD', self::tiles($told, 'at_a_glance')['received']);
        self::assertSame([[$this->at['bank']->name]], array_values(self::rows($told, 'movements', 'account')), 'the list holds what the figure counts');
        self::assertSame(['partial'], array_values(array_unique(array_column(array_filter($told['coverage'], fn (array $one): bool => $one['source'] === $this->at['table']->id), 'state'))));

        // Where a person decided that both speak, both count.
        $this->believed($this->at['bank'], $this->at['table']);
        self::assertSame('1000 KWD', $this->free());
    }

    #[Test]
    public function an_account_connected_after_a_decision_who_speaks_is_there_and_named(): void
    {
        $this->allWasRead();
        $this->everythingIsReadSince('2026-01-01');
        $this->holds($this->at['bank'], ['booked' => '500', 'available' => '500']);
        $this->moved($this->at['bank'], 'm', '5', '2026-05-14');
        $this->believed($this->at['bank']);
        $this->travelTo('2026-05-15 10:00:00');
        $second = $this->second();
        $this->holds($second, ['booked' => '9000', 'available' => '9000']);
        $this->moved($second, 'x', '9000', '2026-05-14');
        $told = $this->look('position', $this->ours);

        self::assertSame(['9500 KWD', 'partial'], [self::tiles($told, 'free')['free_kwd'], $told['state']], 'another account is no second voice');
        self::assertStringContainsString('was connected after somebody decided', self::sentences($told, 'left_out')[0]);

        // Its movements are in no figure until that is decided again, so they are not listed under one either.
        $told = $this->look('movements', $this->ours, self::DAYS);
        self::assertCount(1, $told['blocks']['movements']['rows']);
        self::assertArrayHasKey('left_out', $told['blocks']);

        $accounts = $this->actingAs($this->insider)->getJson("/api/v1/enterprise/companies/{$this->ours->id}/treasury/accounts")->assertOk()->json('data.accounts');
        self::assertSame([null, 'later'], array_map(static fn (array $one): ?string => $one['left_out']['key'] ?? null, $accounts), 'what is on it can be restricted and explained');
    }

    #[Test]
    public function a_balance_of_an_earlier_day_is_told_with_that_day_and_covers_nothing_of_today(): void
    {
        $this->mirror('ours')->bill('BILL/1', '2026-05-02', ['untaxed' => '100']);
        // Eleven weeks ago, and only beside a movement.
        $this->moved($this->at['bank'], 'a', '40', '2026-03-01', as: ['balance_after' => '1140']);
        $told = $this->look('position', $this->ours);

        self::assertSame('~1140 KWD', self::tiles($told, 'free')['free_kwd']);
        self::assertStringContainsString('of 1 March 2026', $told['blocks']['free']['tiles'][0]['value']['basis']);
        self::assertSame([['~1140 KWD', '100 KWD', 'It did on 1 March 2026. Today is not known', '2026-03-01']], array_values(self::rows($told, 'companies', 'free', 'owed', 'enough', 'balance_of')));
        self::assertSame('unknown', array_values($told['blocks']['companies']['rows'])[0]['cells']['enough']['tone']);
        self::assertSame([['~1140 KWD', '2026-03-01']], array_values(self::rows($this->look('currencies', $this->ours, self::DAYS), 'by_currency', 'free', 'balance_of')));

        $this->holds($this->at['bank'], ['booked' => '1140', 'available' => '1140']);
        self::assertSame([['1140 KWD', 'Covers what is owed']], array_values(self::rows($this->look('position', $this->ours), 'companies', 'free', 'enough')));
    }

    #[Test]
    public function money_is_said_to_rest_only_where_somebody_looked_lately(): void
    {
        $this->moved($this->at['bank'], 'old', '500', '2026-02-20', 'long ago');
        $this->holds($this->at['bank'], ['booked' => '500', 'available' => '500'], '2026-02-21');
        self::assertStringContainsString('was last read up to 21 February 2026', self::sentences($this->look('working_capital', $this->ours, self::DAYS), 'questions')[0]);
    }

    #[Test]
    public function money_rests_where_the_bank_is_asked_every_day_and_tells_of_nothing_new(): void
    {
        $this->allWasRead();
        $this->moved($this->at['bank'], 'old', '500', '2026-02-20', 'long ago');
        $this->holds($this->at['bank'], ['booked' => '500', 'available' => '500'], '2026-02-21');
        self::assertStringContainsString('nothing has moved since 20 February 2026', self::sentences($this->look('working_capital', $this->ours, self::DAYS), 'questions')[0]);
    }

    #[Test]
    public function what_an_account_is_below_nought_stands_by_itself_and_goes_off_before_a_company_has_enough(): void
    {
        $this->mirror('ours')->bill('BILL/1', '2026-05-02', ['untaxed' => '450']);
        $this->holds($this->at['bank'], ['booked' => '500', 'available' => '500']);
        $this->holds($this->second(), ['booked' => '-400', 'available' => '-400']);
        $told = $this->look('position', $this->ours);

        self::assertSame(['500 KWD', '400 KWD'], array_slice(array_values(self::tiles($told, 'free')), 0, 2));
        // 500 less 400 is 100, and 450 is owed.
        self::assertSame([['500 KWD', '400 KWD', '450 KWD', '350.000 KWD too little']], array_values(self::rows($told, 'companies', 'free', 'below', 'owed', 'enough')));
        self::assertSame([['below', '400 KWD']], self::steps($told));
    }

    #[Test]
    public function a_transfer_between_own_accounts_is_no_income_in_any_currency_over_any_edge_and_beside_others(): void
    {
        $this->allWasRead();
        $this->everythingIsReadSince('2026-01-01');
        $this->mirror('ours')->rate('USD', '2026-04-09', '3.25');
        [$second, $dollars, $others] = [$this->second(), $this->second('usd-1', ['currency' => 'USD']), $this->second('usd-2', ['currency' => 'USD'])];
        $this->moved($this->at['bank'], 'sale', '30', '2026-05-03');
        $this->transferred($dollars, $others, '3250', '2026-05-10', '2026-05-10', 'USD');
        // One side lies before the days.
        $this->transferred($this->at['bank'], $second, '200', '2026-04-30', '2026-05-02');
        $told = $this->look('movements', $this->ours, self::DAYS);

        self::assertSame(['30 KWD', '0 KWD', '30 KWD'], array_slice(array_values(self::tiles($told, 'at_a_glance')), 0, 3));
        self::assertSame('Without transfers between accounts of the company.', $told['blocks']['at_a_glance']['tiles'][0]['says']['text']);

        $beside = $this->look('movements', [$this->ours, $this->ownBooks], self::DAYS);
        self::assertSame(['30 KWD', '0 KWD', '30 KWD'], self::rows($beside, 'at_a_glance', 'received', 'paid_from_bank', 'bank_net')['company-'.$this->ours->id]);

        // Said to be one, and nobody saw where it came from: it stays in, and the figure says so.
        $this->moved($second, 'alone', '7', '2026-05-06');
        $this->said($second, 'alone', []);
        $told = $this->look('movements', $this->ours, self::DAYS);
        self::assertSame('37 KWD', self::tiles($told, 'at_a_glance')['received']);
        self::assertStringContainsString('are still in it', $told['blocks']['at_a_glance']['tiles'][0]['says']['text']);
    }

    #[Test]
    public function what_a_payer_keeps_is_left_out_only_where_the_fees_of_its_own_payments_are_told(): void
    {
        $this->allWasRead();
        $this->everythingIsReadSince('2026-01-01');
        $market = $this->giveSource($this->accountOf($this->ours, 'invented_market'), $this->ours, 'marketplace', 'mk-1');
        $this->charged($this->at['gateway'], 'a', '300', '2026-05-10', ['fee' => '6', 'net' => '294']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-12', [['charge', 'a', '300', '6']], ['gross' => '300', 'fees' => '6']);
        $this->paidOut($market, 'po-m', '850', '2026-05-12', as: ['gross' => '1000', 'fees' => '150']);
        $told = $this->look('fees', $this->ours, self::DAYS);

        // 6 of the payments and 150 of the marketplace. The 6 of the payout are those of its payment.
        self::assertSame('~156 KWD', self::tiles($told, 'at_a_glance')['costs']);
        $rows = self::rows($told, 'costs', 'amount', 'counted');
        self::assertSame([['6 KWD', 'Counted'], ['150 KWD', 'Counted'], ['6 KWD', 'Told twice, left out']], [$rows['payments-'.$this->ours->id], $rows['payouts-'.$this->ours->id], $rows['payouts_twice-'.$this->ours->id]]);
        self::assertSame(['~156 KWD'], self::rows($this->look('fees', [$this->ours, $this->ownBooks], self::DAYS), 'at_a_glance', 'total')['company-'.$this->ours->id]);
    }

    private function free(): string
    {
        return self::tiles($this->look('position', $this->ours), 'free')['free_kwd'];
    }

    /**
     * @param  array<string, mixed>  $told
     * @return list<array{0: string, 1: string}>
     */
    private static function steps(array $told): array
    {
        return array_map(static fn (array $one): array => [$one['key'], self::cell($one['value'])], $told['blocks']['from_booked']['steps']);
    }

    /** @param  array<string, mixed>  $as */
    private function second(string $key = 'bank-2', array $as = []): ConnectSource
    {
        return $this->giveSource($this->accountOf($this->ours, 'invented_second_bank'), $this->ours, 'bank_account', $key, $as);
    }

    private function transferred(ConnectSource $from, ConnectSource $to, string $amount, string $left, string $came, string $in = 'KWD'): void
    {
        $this->moved($from, 'out-'.$amount, '-'.$amount, $left, as: ['currency' => $in]);
        $this->moved($to, 'in-'.$amount, $amount, $came, as: ['currency' => $in]);
        $this->said($from, 'out-'.$amount, ['other_source_id' => $to->id, 'other_key' => 'in-'.$amount]);
        $this->said($to, 'in-'.$amount, ['other_source_id' => $from->id, 'other_key' => 'out-'.$amount]);
    }

    /** @param  array<string, mixed>  $as */
    private function said(ConnectSource $account, string $key, array $as): void
    {
        $this->unattended($this->ours, fn (): EnterpriseMovementWord => EnterpriseMovementWord::query()->create($as + ['is_a' => EnterpriseMovementWord::OWN_TRANSFER, 'legal_entity_id' => $this->ours->id, 'connect_source_id' => $account->id, 'movement_key' => $key, 'said_by' => $this->owner->id, 'said_at' => now()]));
    }

    private function believed(ConnectSource ...$sources): void
    {
        $id = DB::table('fabric_authorities')->insertGetId([
            'legal_entity_id' => $this->ours->id, 'fact' => 'bank_movement', 'version' => 1, 'from_day' => '2026-01-01', 'is_usual' => false, 'state' => 'stands', 'because' => 'Agreed by two people',
            'proposed_by' => $this->insider->id, 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($sources as $one) {
            DB::table('fabric_authority_voices')->insert(['legal_entity_id' => $this->ours->id, 'fabric_authority_id' => $id, 'connect_source_id' => $one->id]);
        }
    }
}
