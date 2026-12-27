<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Treasury;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TreasuryWorld;
use Tests\TestCase;

/** The position: what is there, what of it may be used, whose it is and of which day. */
final class WhatIsThereAndMayBeUsedTest extends TestCase
{
    use RefreshDatabase;
    use TreasuryWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-15 09:00:00');
        $this->openTheEnterprise(self::TREASURER);
    }

    #[Test]
    public function without_a_bank_there_is_no_nought_anywhere(): void
    {
        $told = $this->look('position', $this->ours);

        self::assertSame('unavailable', $told['state']);
        self::assertSame([], self::tiles($told, 'free'));
        self::assertStringContainsString('No bank account is connected', $told['coverage'][0]['why']['text']);
        self::assertDoesNotMatchRegularExpression('/"value":"?0/', (string) json_encode($told['blocks']));

        // An account that is there and never told a balance is named, and still holds no nought.
        $this->sources($this->ours);
        $told = $this->look('position', $this->ours);
        self::assertSame(['free_kwd' => '-', 'restricted' => '-', 'pending' => '-'], self::tiles($told, 'free'));
        self::assertStringContainsString('was ever told', self::sentences($told, 'look_at')[0]);
        self::assertDoesNotMatchRegularExpression('/"value":"?0/', (string) json_encode($told['blocks']));
    }

    #[Test]
    public function what_is_restricted_is_taken_off_once_and_told_with_its_reason(): void
    {
        $bank = $this->sources($this->ours)['bank'];
        $this->holds($bank, ['booked' => '1000', 'available' => '5700', 'restricted' => '300', 'credit_line' => '5000']);
        // 1000 booked, 300 of it restricted by the bank and 200 by a letter the bank does not know of: 500.
        $mark = $this->restricted($this->ours, $bank, '200', ['paper' => 'Invented letter 7']);
        $told = $this->look('position', $this->ours);

        self::assertSame(['free_kwd' => '500 KWD', 'restricted' => '500 KWD', 'pending' => '-'], self::tiles($told, 'free'));
        self::assertSame(['restriction-'.$mark->id => ['200 KWD', 'Guarantee', 'Invented letter 7', '-']], self::rows($told, 'restrictions', 'amount', 'reason', 'paper', 'until'));
        self::assertSame(['1000 KWD', '500 KWD', '500 KWD', '5000 KWD', '2026-05-15'], self::rows($told, 'accounts', 'booked', 'restricted', 'free', 'credit', 'day')["account-{$bank->id}-KWD"]);
        self::assertSame(['restricted' => '-500 KWD'], array_map(self::cell(...), array_column($told['blocks']['from_booked']['steps'], 'value', 'key')));

        // One that ended yesterday, or begins tomorrow, takes nothing off.
        $mark->forceFill(['until_day' => '2026-05-14'])->save();
        $this->restricted($this->ours, $bank, '400', ['from_day' => '2026-05-16']);
        self::assertSame('700 KWD', self::tiles($this->look('position', $this->ours), 'free')['free_kwd']);
    }

    #[Test]
    public function an_old_balance_is_told_with_its_day_and_not_as_that_of_today(): void
    {
        $bank = $this->sources($this->ours)['bank'];
        $this->holds($bank, ['booked' => '900', 'available' => '900'], '2026-05-04');
        $told = $this->look('position', $this->ours);

        self::assertSame('stale', $told['state']);
        self::assertStringContainsString('is of 4 May 2026', self::sentences($told, 'look_at')[0]);
    }

    #[Test]
    public function a_statement_without_a_balance_is_read_by_what_stands_beside_its_last_movement(): void
    {
        $bank = $this->sources($this->ours)['bank'];
        // 100 + 40 = 140, 140 - 15 = 125, told in another order than they happened.
        $this->moved($bank, 'b', '-15', '2026-05-14', as: ['balance_after' => '125']);
        $this->moved($bank, 'a', '40', '2026-05-14', as: ['balance_after' => '140']);
        self::assertSame('~125 KWD', self::tiles($this->look('position', $this->ours), 'free')['free_kwd']);
    }

    #[Test]
    public function money_a_payer_holds_is_on_its_way_and_in_no_figure_of_what_is_free(): void
    {
        $at = $this->sources($this->ours);
        $this->holds($at['bank'], ['booked' => '100', 'available' => '100']);
        $this->holds($at['gateway'], ['available' => '200', 'pending' => '94', 'reserved' => '30']);
        $told = $this->look('position', $this->ours);

        self::assertSame('100 KWD', self::tiles($told, 'free')['free_kwd']);
        self::assertSame([['294 KWD', '30 KWD']], array_values(self::rows($told, 'with_payers', 'coming', 'reserve')));
    }

    #[Test]
    public function two_companies_stand_beside_each_other_and_their_sum_hides_nothing(): void
    {
        $this->mirror('ours')->bill('BILL/1', '2026-05-02', ['untaxed' => '100']);
        $ours = $this->sources($this->ours)['bank'];
        $own = $this->sources($this->ownBooks)['bank'];
        $this->holds($ours, ['booked' => '1', 'available' => '1']);
        $this->holds($own, ['booked' => '900000', 'available' => '900000']);
        $told = $this->look('position', [$this->ours, $this->ownBooks]);

        self::assertSame('900001 KWD', self::tiles($told, 'free')['free_kwd']);
        self::assertStringContainsString('does not move freely', $told['blocks']['free']['tiles'][0]['says']['text']);
        self::assertStringContainsString('does not pay the debts of another', implode(' ', self::sentences($told, 'hidden')));
        // The first owes 100 and may use 1: what the other has does not help it. What the other owes nobody here knows.
        self::assertSame(['1 KWD', '100 KWD', '99.000 KWD too little'], self::rows($told, 'companies', 'free', 'owed', 'enough')['company-'.$this->ours->id]);
        self::assertSame(['900000 KWD', '-', 'Cannot be told'], self::rows($told, 'companies', 'free', 'owed', 'enough')['company-'.$this->ownBooks->id]);
        self::assertCount(2, $told['blocks']['companies']['rows']);
        self::assertCount(2, $told['blocks']['accounts']['rows']);
    }

    #[Test]
    public function the_account_of_another_company_is_never_seen_and_whoever_may_not_see_balances_sees_none(): void
    {
        $this->holds($this->sources($this->ours)['bank'], ['booked' => '111', 'available' => '111']);
        $this->holds($this->sources($this->theirs)['bank'], ['booked' => '7770001', 'available' => '7770001']);

        self::assertSame('7770001 KWD', self::tiles($this->look('position', $this->theirs, by: $this->stranger), 'free')['free_kwd']);
        self::assertStringNotContainsString('7770001', (string) json_encode($this->look('position', $this->ours)));
        $this->actingAs($this->insider)->getJson('/api/v1/enterprise/views/treasury.position?companies='.$this->theirs->id)->assertNotFound();

        $without = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY], [$this->books['ours']->id]);
        $this->actingAs($without)->getJson('/api/v1/enterprise/views/treasury.position?companies='.$this->ours->id)->assertForbidden();
    }

    #[Test]
    public function an_account_that_was_read_and_brought_by_file_too_is_counted_once_where_somebody_said_who_speaks(): void
    {
        $bank = $this->sources($this->ours)['bank'];
        $file = $this->giveSource($this->accountOf($this->ours, 'invented_bank'), $this->ours, 'bank_account', 'bank-by-file');
        self::assertInstanceOf(ConnectSource::class, $file);

        foreach ([$bank, $file] as $one) {
            $this->holds($one, ['booked' => '500', 'available' => '500']);
            $this->moved($one, 'm', '5', '2026-05-14');
        }

        self::assertSame('1000 KWD', self::tiles($this->look('position', $this->ours), 'free')['free_kwd'], 'two accounts, as far as anybody knows');
        $this->believed($bank);
        self::assertSame('500 KWD', self::tiles($this->look('position', $this->ours), 'free')['free_kwd']);
    }

    private function believed(ConnectSource $source): void
    {
        $id = DB::table('fabric_authorities')->insertGetId([
            'legal_entity_id' => $source->legal_entity_id, 'fact' => 'bank_movement', 'version' => 1, 'from_day' => '2026-01-01', 'is_usual' => false, 'state' => 'stands', 'because' => 'Agreed by two people',
            'proposed_by' => $this->insider->id, 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('fabric_authority_voices')->insert(['legal_entity_id' => $source->legal_entity_id, 'fabric_authority_id' => $id, 'connect_source_id' => $source->id]);
    }
}
