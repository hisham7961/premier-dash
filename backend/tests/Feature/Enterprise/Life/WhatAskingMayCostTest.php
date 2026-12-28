<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Life;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Connect\Life\Spending;
use App\Domain\Connect\Manifest\Manifest;
use App\Models\Approval;
use App\Models\ConnectAccount;
use App\Models\ConnectBudget;
use App\Models\ConnectRun;
use App\Models\ConnectSpending;
use App\Models\ConnectStream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LivesWithAnAccount;
use Tests\TestCase;

/** A question that costs is asked only within a sum of a month that one person said and another approved. */
final class WhatAskingMayCostTest extends TestCase
{
    use LivesWithAnAccount;
    use RefreshDatabase;

    private ConnectAccount $account;

    private ConnectStream $stream;

    private Manifest $costly;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLife();
        $this->costly = $this->aNewerVersion(static function (array $told): array {
            $told['datasets']['orders']['costs'] = ['each' => ['amount' => '0.01', 'currency' => 'USD'], 'en' => 'Each question costs a cent.', 'ar' => 'كل سؤال يكلّف سنتاً.'];

            return $told;
        });
        [$this->account, , $this->stream] = $this->shopThatIsRead(manifest: $this->costly);
        $this->provider($this->costly, folder: base_path('tests/Fixtures/connect/_shape/shape_shop'));
    }

    #[Test]
    public function without_a_sum_nothing_that_costs_is_asked_and_with_one_each_question_is_counted_before_it_leaves(): void
    {
        self::assertSame([ConnectRun::STOPPED, 'costs_without_a_budget'], $this->read());
        self::assertSame([], $this->sent);
        self::assertSame(['costs_without_a_budget', 'set_budget'], $this->waitsFor(), 'no reading helps it');

        $this->propose('0.03')->assertCreated()->assertJsonPath('data.waits.amount', '0.03')->assertJsonPath('data.in_force', null);
        self::assertSame([ConnectRun::STOPPED, 'costs_without_a_budget'], $this->read(), 'one that waits is none');
        $this->propose('0.05')->assertStatus(422)->assertJsonPath('problems', ['sum_waits_already']);
        $this->decide($this->insider)->assertForbidden();
        $this->decide($this->owner)->assertOk();

        $this->travel(2)->hours();
        self::assertSame(ConnectRun::WHOLE, $this->read()[0]);
        $told = $this->say('get', "accounts/{$this->account->id}/budget")->assertOk()->json('data');
        self::assertSame([true, 'USD', 2], [$told['this_month']['worked_out'], $told['this_month']['currency'], $told['this_month']['questions']]);
        self::assertSame(['0.02', '0.01'], [$told['this_month']['spent'], $told['this_month']['left']]);

        // One more fits, the next does not. The month after it begins anew.
        $this->travel(2)->hours();
        $this->provider($this->costly, folder: base_path('tests/Fixtures/connect/_shape/shape_shop'));
        self::assertSame('costs_used_up', $this->read()[1]);
        self::assertSame(['costs_used_up', 'set_budget'], $this->waitsFor());
        self::assertSame(3, (int) ConnectSpending::query()->withoutLegalEntityScope()->sole()->questions);
        $this->travelTo('2027-01-02 09:00:00');
        self::assertSame([ConnectRun::WHOLE, null], $this->read(), 'it goes on at the page it could not pay for');
        self::assertSame([3, 1], ConnectSpending::query()->withoutLegalEntityScope()->orderBy('month')->pluck('questions')->map(intval(...))->all());
    }

    /** What the statement itself decides holds for two at once: the second waits for the row of the first and finds the sum used up. */
    #[Test]
    public function two_questions_at_the_same_moment_do_not_both_take_what_is_left_for_one(): void
    {
        $this->propose('0.01')->assertCreated();
        $this->decide($this->owner)->assertOk();
        $costs = $this->costly->costsOf('orders');
        $spending = app(Spending::class);
        app(LegalEntityContext::class)->runOnly((int) $this->ours->id, function () use ($spending, $costs): void {
            self::assertSame([null, null], [$spending->whyNot($this->account, $costs), $spending->whyNot($this->account, $costs)], 'both were told that there is enough');
            DB::statement('insert into connect_spendings (legal_entity_id, connect_account_id, month, currency, questions, amount, created_at, updated_at) values (?, ?, ?, ?, 1, ?, now(), now())', [$this->account->legal_entity_id, $this->account->id, '2026-12-01', 'USD', '0.01']);
            self::assertSame('costs_used_up', $spending->count($this->account, $costs));
        });
        self::assertSame(1, (int) ConnectSpending::query()->withoutLegalEntityScope()->sole()->questions);
    }

    #[Test]
    public function a_sum_ends_with_its_account_and_one_that_was_turned_down_never_held(): void
    {
        $this->propose('5.00')->assertCreated();
        $this->decide($this->owner, 'refusal')->assertOk();
        self::assertSame(ConnectBudget::REFUSED, ConnectBudget::query()->withoutLegalEntityScope()->sole()->state);
        $this->propose('6.00')->assertCreated();
        $this->decide($this->owner)->assertOk();
        self::assertSame(['0.01', 'USD'], array_values($this->say('get', "accounts/{$this->account->id}/life")->json('data.budget.price')));
        $this->say('post', "accounts/{$this->account->id}/disconnect", ['lock_version' => $this->again($this->account)->lock_version, 'why' => 'The shop was closed'])->assertOk();
        self::assertSame([ConnectBudget::REFUSED, ConnectBudget::ENDED], ConnectBudget::query()->withoutLegalEntityScope()->orderBy('id')->pluck('state')->all());
        $this->propose('7.00')->assertStatus(422)->assertJsonPath('problems', ['account_is_over']);
    }

    #[Test]
    public function an_account_that_costs_nothing_has_no_sum_and_no_other_company_sees_one(): void
    {
        [$free] = $this->connected($this->shape('shape_ads'), $this->ours);
        $this->say('post', "accounts/{$free->id}/budget", ['amount' => '5.00', 'why' => 'Just in case'])->assertStatus(422);
        $this->propose('5.00')->assertCreated();
        $this->say('get', "accounts/{$this->account->id}/budget", as: $this->stranger)->assertNotFound();
        $this->say('get', "accounts/{$this->account->id}/budget", as: $this->stranger, company: $this->theirs)->assertNotFound();
        app(LegalEntityContext::class)->runOnly((int) $this->theirs->id, static fn () => self::assertSame([0, 0], [ConnectBudget::query()->count(), ConnectSpending::query()->count()]));
    }

    private function propose(string $amount): TestResponse
    {
        return $this->say('post', "accounts/{$this->account->id}/budget", ['amount' => $amount, 'why' => 'The orders of this shop decide what is bought'], as: $this->insider);
    }

    private function decide(User $by, string $how = 'approval'): TestResponse
    {
        $request = Approval::query()->withoutGlobalScopes()->where('operation', ApprovalOperation::ENTERPRISE_ASKING_BUDGET)->where('status', Approval::PENDING)->sole();

        return $this->actingAs($by)->postJson("/api/v1/legal/approvals/{$request->id}/{$how}", ['note' => 'Worth it.', 'seen_digest' => (string) $request->payload_digest]);
    }

    /** @return array{0: string, 1: ?string} */
    private function read(): array
    {
        $run = $this->readNow($this->stream);

        return [$run->state, $run->why];
    }

    /** @return array{0: ?string, 1: ?string} */
    private function waitsFor(): array
    {
        $its = $this->say('get', "accounts/{$this->account->id}/health")->assertOk()->json('data');

        return [$its['why']['code'] ?? null, $its['next']['code'] ?? null];
    }
}
