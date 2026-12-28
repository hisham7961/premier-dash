<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Treasury;

use App\Domain\Access\Permissions as P;
use App\Models\AuditLog;
use App\Models\ConnectSource;
use App\Models\EnterpriseMovementWord;
use App\Models\EnterpriseRestriction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\KeepsBooks;
use Tests\Support\TreasuryWorld;
use Tests\TestCase;

/** A person restricts an amount, says what a movement was and connects an account to its journal. The page then says so, and nothing else moves. */
final class WhatAPersonSaysOfMoneyTest extends TestCase
{
    use AsksForFigures;
    use KeepsBooks;
    use RefreshDatabase;
    use TreasuryWorld;

    private const GUARANTEE = ['amount' => '100', 'currency' => 'KWD', 'reason' => 'guarantee', 'about' => 'Invented rent guarantee', 'paper' => 'Invented letter 7', 'from_day' => '2026-05-01'];

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-15 09:00:00');
        $this->openTheEnterprise([...self::TREASURER, P::ENTERPRISE_RECONCILE]);
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
        $this->everythingIsReadSince('2026-01-01');
    }

    #[Test]
    public function what_is_restricted_here_is_not_free_until_a_person_ends_it_with_a_reason(): void
    {
        $this->holds($this->at['bank'], ['booked' => '1000', 'available' => '1000']);
        $made = $this->says("accounts/{$this->at['bank']->id}/restrictions", self::GUARANTEE)->assertCreated()->json('data');
        self::assertSame('900 KWD', self::cell($this->accounts()['accounts'][0]['holds'][0]['free']));
        self::assertSame('Invented letter 7', $this->accounts()['accounts'][0]['restrictions'][0]['paper']);
        self::assertSame('100 KWD', self::cell($this->accounts()['accounts'][0]['holds'][0]['restricted']));

        $this->says("accounts/{$this->at['bank']->id}/restrictions", self::GUARANTEE)->assertStatus(409)->assertJsonPath('problems', ['stands_already']);
        self::assertSame(1, EnterpriseRestriction::query()->withoutLegalEntityScope()->count(), 'sent twice, taken off once');

        $this->says("restrictions/{$made['id']}/end", ['lock_version' => 1])->assertStatus(422);
        $this->says("restrictions/{$made['id']}/end", ['lock_version' => 1, 'why' => 'The bank gave it back'])->assertOk()->assertJsonPath('data.state', 'ended');
        $this->says("restrictions/{$made['id']}/end", ['lock_version' => 1, 'why' => 'Once more'])->assertStatus(409);
        self::assertSame('1000 KWD', self::cell($this->accounts()['accounts'][0]['holds'][0]['free']));
        self::assertSame(['The bank gave it back'], array_column($this->accounts()['accounts'][0]['restrictions'], 'ended_why'), 'it stays in sight with who ended it');
        self::assertSame(['enterprise.restriction.recorded', 'enterprise.restriction.ended'], AuditLog::query()->where('action', 'like', 'enterprise.restriction.%')->orderBy('id')->pluck('action')->all());
        self::assertStringNotContainsString('Invented rent', (string) AuditLog::query()->where('action', 'like', 'enterprise.restriction.%')->get()->toJson(), 'the trail says that it was done and not what stands in it');
    }

    #[Test]
    public function an_amount_the_bank_leaves_out_already_is_not_taken_off_twice(): void
    {
        $this->holds($this->at['bank'], ['booked' => '1000', 'available' => '900']);
        $this->says("accounts/{$this->at['bank']->id}/restrictions", ['is_left_out' => true] + self::GUARANTEE)->assertCreated();
        self::assertSame('900 KWD', self::cell($this->accounts()['accounts'][0]['holds'][0]['free']));
    }

    #[Test]
    public function what_would_restrict_nothing_is_refused_with_its_reason(): void
    {
        $this->holds($this->at['bank'], ['booked' => '1000']);
        $to = "accounts/{$this->at['bank']->id}/restrictions";
        $this->says($to, ['currency' => 'USD'] + self::GUARANTEE)->assertStatus(422)->assertJsonPath('problems', ['another_currency']);
        $this->says($to, ['until_day' => '2026-05-14'] + self::GUARANTEE)->assertStatus(422)->assertJsonPath('problems', ['is_over']);
        $this->says($to, ['amount' => '0'] + self::GUARANTEE)->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->says($to, ['reason' => 'because'] + self::GUARANTEE)->assertStatus(422)->assertJsonValidationErrors('reason');
        self::assertSame(0, EnterpriseRestriction::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_transfer_is_said_on_both_sides_at_once_and_taken_back_on_both(): void
    {
        [$out, $in, $other] = $this->aTransfer();
        $open = $this->movements(['movement' => $out])['rows'];
        self::assertSame([$in], array_column($open[0]['other_sides'], 'id'), 'the same amount the other way at another account, and not the one of another amount');

        $this->says("movements/{$out}/said", ['is_a' => 'own_transfer', 'other_side' => $in])->assertOk()->assertJsonPath('data.has_other_side', true);
        self::assertSame([$other], array_column($this->movements()['rows'], 'id'));
        self::assertEqualsCanonicalizing([$in, $out], array_column($this->movements(['said' => 1])['rows'], 'id'));

        // Said anew of one side alone, the other one is open again and points at nothing.
        $this->says("movements/{$in}/said", ['is_a' => 'owner_in', 'about' => 'Invented owner'])->assertOk();
        self::assertEqualsCanonicalizing([$other, $out], array_column($this->movements()['rows'], 'id'));

        $this->says("movements/{$in}/said/undo")->assertOk();
        $this->says("movements/{$in}/said/undo")->assertStatus(409);
        self::assertCount(3, $this->movements()['rows']);
        self::assertSame(3, EnterpriseMovementWord::query()->withoutLegalEntityScope()->whereNotNull('valid_to')->whereNotNull('ended_by')->count(), 'what was said before is ended and never erased');
    }

    #[Test]
    public function a_transfer_keeps_its_other_side_when_only_its_note_is_changed(): void
    {
        [$out, $in, $other] = $this->aTransfer();
        $this->says("movements/{$out}/said", ['is_a' => 'own_transfer', 'other_side' => $in])->assertOk();
        self::assertEquals([$in => [$out], $out => [$in]], collect($this->movements(['said' => 1])['rows'])->mapWithKeys(static fn (array $one): array => [$one['id'] => array_column($one['other_sides'], 'id')])->all(), 'whoever says it again has it before them');

        $this->says("movements/{$out}/said", ['is_a' => 'own_transfer', 'about' => 'Invented note'])->assertOk()->assertJsonPath('data.has_other_side', true);
        self::assertSame([$other], array_column($this->movements()['rows'], 'id'), 'both are explained still');

        // That it has none after all is said on purpose.
        $this->says("movements/{$out}/said", ['is_a' => 'own_transfer', 'other_side' => null])->assertOk()->assertJsonPath('data.has_other_side', false);
        self::assertEqualsCanonicalizing([$other, $in], array_column($this->movements()['rows'], 'id'));
    }

    #[Test]
    public function what_does_not_fit_a_movement_is_refused(): void
    {
        [$out, , $other] = $this->aTransfer();
        $this->says("movements/{$out}/said", ['is_a' => 'own_transfer', 'other_side' => $other])->assertStatus(422)->assertJsonPath('problems', ['not_its_other_side']);
        $this->says("movements/{$out}/said", ['is_a' => 'loan_in'])->assertStatus(422)->assertJsonPath('problems', ['the_other_way']);
        $this->says("movements/{$out}/said", ['is_a' => 'stolen'])->assertStatus(422)->assertJsonValidationErrors('is_a');
        $this->moved($this->at['bank'], 'later', '-5', '2026-05-14', as: ['state' => 'pending']);
        $this->says('movements/'.$this->idOf('later').'/said', ['is_a' => 'supplier'])->assertStatus(422)->assertJsonPath('problems', ['not_booked']);
        self::assertSame(0, EnterpriseMovementWord::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function an_account_is_one_journal_and_stands_beside_what_the_books_hold(): void
    {
        $this->holds($this->at['bank'], ['booked' => '1000']);
        $second = $this->giveSource($this->accountOf($this->ours, 'invented_second_bank'), $this->ours, 'bank_account', 'bank-2');
        $this->openBook($this->books['ours']);
        $this->journalEntry($this->books['ours'], '2026-05-10', [['1010', '950', '0'], ['3000', '0', '950']], 'bank');
        $this->booksRead($this->books['ours'], now());
        $key = array_column($this->accounts()['journals'], 'key', 'name')['Main bank'];

        $this->says("accounts/{$this->at['bank']->id}/journal", ['journal' => $key])->assertOk();
        $said = array_column($this->accounts()['accounts'], null, 'id')[$this->at['bank']->id];
        self::assertSame(['Main bank', '950 KWD', '1000 KWD'], [$said['journal']['name'], self::cell($said['journal']['in_the_books']), self::cell($said['holds'][0]['booked'])], 'beside each other, and nobody says that they agree');
        $this->says("accounts/{$second->id}/journal", ['journal' => $key])->assertStatus(409)->assertJsonPath('problems', ['journal_is_taken']);
        $this->says("accounts/{$second->id}/journal", ['journal' => '1-1-999999'])->assertStatus(422)->assertJsonPath('problems', ['no_such_journal']);

        $this->says("accounts/{$this->at['bank']->id}/journal", ['journal' => null])->assertOk();
        self::assertNull(array_column($this->accounts()['accounts'], null, 'id')[$this->at['bank']->id]['journal']);
        $this->says("accounts/{$second->id}/journal", ['journal' => $key])->assertOk();
    }

    #[Test]
    public function what_belongs_to_another_company_is_not_there_whatever_is_done_to_it(): void
    {
        $this->holds($this->at['bank'], ['booked' => '1000']);
        $this->moved($this->at['bank'], 'mine', '40', '2026-05-04');
        $its = $this->sources($this->theirs)['bank'];
        $this->holds($its, ['booked' => '5000']);
        $this->moved($its, 'mine', '40', '2026-05-04');
        $movement = $this->idOf('mine', $its);
        $restriction = $this->restricted($this->theirs, $its, '10');

        $this->says("accounts/{$its->id}/restrictions", self::GUARANTEE)->assertNotFound();
        $this->says("accounts/{$its->id}/journal", ['journal' => null])->assertNotFound();
        $this->says("restrictions/{$restriction->id}/end", ['lock_version' => 1, 'why' => 'Not mine'])->assertNotFound();
        $this->says("movements/{$movement}/said", ['is_a' => 'customer'])->assertNotFound();
        $this->says("movements/{$movement}/said/undo")->assertNotFound();
        $this->says('movements/'.$this->idOf('mine').'/said', ['is_a' => 'own_transfer', 'other_side' => $movement])->assertNotFound();
        self::assertSame([(int) $this->at['bank']->id], array_column($this->accounts()['accounts'], 'id'));
        self::assertSame([$this->idOf('mine')], array_column($this->movements()['rows'], 'id'));
        self::assertSame([], $this->movements(['account' => $its->id])['rows']);
        self::assertSame('stands', EnterpriseRestriction::query()->withoutLegalEntityScope()->findOrFail($restriction->id)->state);
        $this->actingAs($this->insider)->getJson('/api/v1/enterprise/companies/'.$this->theirs->id.'/treasury/accounts')->assertNotFound();
    }

    #[Test]
    public function whoever_only_reads_says_nothing_and_whoever_may_not_see_balances_opens_nothing(): void
    {
        $this->moved($this->at['bank'], 'mine', '40', '2026-05-04', 'Invented words of the bank');
        $base = [P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY];
        $ours = [$this->books['ours']->id];
        // People of a test share a role, so what each holds is given for the company.
        $may = $this->userWith([...$base, P::FINANCE_VIEW_BANK_BALANCES, P::ENTERPRISE_RECONCILE, P::ENTERPRISE_VIEW_BANK_DETAILS], $ours);
        self::assertSame('Invented words of the bank', $this->movements(by: $may)['rows'][0]['words']);
        self::assertTrue($this->accounts($may)['may']['decide']);

        $reads = $this->userWith([...$base, P::FINANCE_VIEW_BANK_BALANCES], $ours);
        self::assertFalse($this->accounts($reads)['may']['decide']);
        self::assertStringNotContainsString('Invented words', (string) json_encode($this->movements(by: $reads)));
        $this->says("accounts/{$this->at['bank']->id}/restrictions", self::GUARANTEE, $reads)->assertForbidden();
        $this->says('movements/'.$this->idOf('mine').'/said', ['is_a' => 'customer'], $reads)->assertForbidden();

        $blind = $this->userWith($base, $ours);
        $this->actingAs($blind)->getJson($this->path().'accounts')->assertForbidden();
        $this->actingAs($blind)->getJson($this->path().'movements')->assertForbidden();
    }

    /** @return array{0: int, 1: int, 2: int} out, its other side at a second bank, and one of another amount there */
    private function aTransfer(): array
    {
        $second = $this->giveSource($this->accountOf($this->ours, 'invented_second_bank'), $this->ours, 'bank_account', 'bank-2');
        $this->moved($this->at['bank'], 'out', '-200', '2026-05-02');
        $this->moved($second, 'in', '200', '2026-05-03');
        $this->moved($second, 'else', '199', '2026-05-03');

        return [$this->idOf('out'), $this->idOf('in', $second), $this->idOf('else', $second)];
    }

    private function idOf(string $key, ?ConnectSource $at = null): int
    {
        return (int) DB::table('fabric_movements')->where('connect_source_id', ($at ?? $this->at['bank'])->id)->where('key', $key)->value('id');
    }

    /** @param  array<string, mixed>  $what */
    private function says(string $to, array $what = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->insider)->postJson($this->path().$to, $what);
    }

    /** @return array<string, mixed> */
    private function accounts(?User $by = null): array
    {
        return $this->actingAs($by ?? $this->insider)->getJson($this->path().'accounts')->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function movements(array $with = [], ?User $by = null): array
    {
        $told = $this->actingAs($by ?? $this->insider)->getJson($this->path().'movements?'.http_build_query($with))->assertOk()->json();

        return ['rows' => $told['data']] + $told['meta'];
    }

    private function path(?LegalEntity $of = null): string
    {
        return '/api/v1/enterprise/companies/'.($of ?? $this->ours)->id.'/treasury/';
    }
}
