<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Identity\Decision;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Reconcile\ByHand;
use App\Domain\Fabric\Reconcile\ToleranceDesk;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\FabricCase;
use App\Models\FabricCaseRule;
use App\Models\FabricTie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\TestCase;

/** What a person ties, unties or lets stand: with a reason, on the trail, by two people above what one may decide, and nothing outside is touched. */
final class APersonDecidesTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;

    private const SEES = [P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_RECONCILE];

    /** @var array<string, ConnectSource> */
    private array $at;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise(self::SEES);
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
        $this->second = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_ADMINISTER, ...self::SEES], [$this->books['ours']->id]);
    }

    #[Test]
    public function a_small_difference_is_let_stand_by_one_person_and_the_case_opens_again_when_the_amounts_move(): void
    {
        $this->oneMayDecideUpTo('10');
        $case = $this->aPayoutThatIsShort('291');
        $this->assertSame(['payout_bank po-1 | 294 - 291 | open: discrepancy'], $this->cases($this->ours));
        $this->inCompany($this->ours, $this->insider, fn (): FabricCase => app(ByHand::class)->accept($case, new Decision($this->insider, 'The bank kept its charge.', $case->lock_version)));
        $this->assertSame(['payout_bank po-1 | 294 - 291 | accepted: discrepancy'], $this->cases($this->ours));
        $this->assertDatabaseHas('audit_logs', ['action' => 'enterprise.case.accepted', 'user_id' => $this->insider->id]);

        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame(['payout_bank po-1 | 294 - 291 | accepted: discrepancy'], $this->cases($this->ours));

        $this->moved($this->at['bank'], 'm-1', '290', '2026-05-18', 'PAY2026', ['seen_at' => '2026-05-24T08:00:00Z']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame(['payout_bank po-1 | 294 - 290 | reopened: discrepancy'], $this->cases($this->ours));
        $this->assertNull($case->fresh()->accepted_by);
    }

    #[Test]
    public function above_that_or_where_nobody_said_how_much_the_second_person_says_yes_and_not_the_one_who_asked(): void
    {
        $case = $this->aPayoutThatIsShort('200');
        $this->inCompany($this->ours, $this->insider, fn (): FabricCase => app(ByHand::class)->accept($case, new Decision($this->insider, 'Agreed with the payer.', $case->lock_version)));
        $this->assertSame('open', $case->refresh()->state);
        $request = Approval::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['enterprise.case.accept', 'pending'], [$request->operation, $request->status]);
        $this->assertSame('waits_for_a_second_person', $this->refused(fn (): FabricCase => app(ByHand::class)->accept($case, new Decision($this->insider, 'Again.', $case->lock_version))));

        $this->assertContains('needs_a_second_person', $this->answers($this->insider, $request)[1]);
        $this->assertSame([], $this->answers($this->second, $request)[1]);
        $this->assertSame(['accepted', (int) $this->insider->id, (int) $request->id], [$case->refresh()->state, (int) $case->accepted_by, (int) $case->approval_id]);
    }

    #[Test]
    public function a_yes_to_a_case_that_moved_since_is_no_yes(): void
    {
        $case = $this->aPayoutThatIsShort('200');
        $this->inCompany($this->ours, $this->insider, fn (): FabricCase => app(ByHand::class)->accept($case, new Decision($this->insider, 'Agreed.', $case->lock_version)));
        $this->moved($this->at['bank'], 'm-1', '100', '2026-05-18', 'PAY2026', ['seen_at' => '2026-05-24T08:00:00Z']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame(['state_moved'], $this->answers($this->second, Approval::query()->withoutGlobalScopes()->sole())[1]);
        $this->assertSame('open', $case->refresh()->state);
    }

    #[Test]
    public function two_that_nothing_connects_are_tied_by_hand_and_stay_apart_once_somebody_says_so(): void
    {
        $this->oneMayDecideUpTo('300');
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [], ['expected_on' => '2026-05-16']);
        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-15', 'NOTHING SAID');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame(['payout_bank po-1 | 294 - none | open: discrepancy'], $this->cases($this->ours, 'payout_bank'));
        $asked = FabricTie::query()->withoutLegalEntityScope()->where('state', 'proposed')->sole();

        $this->assertSame('without_a_reason', $this->refused(fn (): FabricTie => app(ByHand::class)->decide($asked, true, new Decision($this->insider, ' ', 1))));
        $this->inCompany($this->ours, $this->insider, fn (): FabricTie => app(ByHand::class)->decide($asked, true, new Decision($this->insider, 'The statement of the payer names it.', 1)));
        $this->assertSame(['payout_bank po-1 | 294 - 294 | settled: agreed'], $this->cases($this->ours, 'payout_bank'));

        $this->inCompany($this->ours, $this->insider, fn (): FabricTie => app(ByHand::class)->decide($asked->refresh(), false, new Decision($this->insider, 'It was another payer.', 1)));
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame(['payout_bank po-1 | 294 - none | reopened: discrepancy'], $this->cases($this->ours, 'payout_bank'));
        $this->assertSame(['tied', 'untied'], DB::table('fabric_case_steps')->whereIn('what', ['tied', 'untied'])->orderBy('id')->pluck('what')->all());

        // It was said of these two and no rule asks again; a person may still think better of it.
        $this->inCompany($this->ours, $this->insider, fn (): FabricTie => app(ByHand::class)->tie((int) $this->ours->id, $asked->from(), $asked->to(), new Decision($this->insider, 'It is it after all.', 1)));
        $this->assertSame(['payout_bank po-1 | 294 - 294 | settled: agreed'], $this->cases($this->ours, 'payout_bank'));
        $this->assertSame(1, FabricTie::query()->withoutLegalEntityScope()->whereNull('valid_to')->count());
    }

    #[Test]
    public function a_tie_over_more_waits_and_leaves_nothing_behind_when_the_second_person_says_no(): void
    {
        $this->oneMayDecideUpTo('100');
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [], ['expected_on' => '2026-05-16']);
        $this->moved($this->at['bank'], 'm-9', '300', '2026-04-15', 'NOTHING SAID');
        $this->reconciled($this->ours, '2026-04-01', '2026-05-25');
        $theirs = $this->sources($this->ownBooks);
        $this->moved($theirs['bank'], 'm-9', '294', '2026-05-15', 'THEIRS');
        [$from, $to] = [new Reference('payout', 'source:'.$this->at['gateway']->id, 'po-1'), new Reference('movement', 'source:'.$this->at['bank']->id, 'm-9')];
        $tie = fn (Reference $other): FabricTie => app(ByHand::class)->tie((int) $this->ours->id, $from, $other, new Decision($this->insider, 'I think so.', 1));

        $this->assertSame('one_side_is_not_there', $this->refused(fn (): FabricTie => $tie(new Reference('movement', 'source:'.$theirs['bank']->id, 'm-9'))));
        $this->assertSame('no_such_way', $this->refused(fn (): FabricTie => $tie(new Reference('order', 'source:'.$this->at['store']->id, '1'))));
        $made = $this->inCompany($this->ours, $this->insider, fn (): FabricTie => $tie($to));
        $this->assertSame(['proposed', ['another_amount', 'earlier_than_it']], [$made->state, $made->against]);

        $request = Approval::query()->withoutGlobalScopes()->where('status', 'pending')->sole();
        $this->inCompany($this->ours, $this->second, fn (): array => app(ApprovalGate::class)->reject((int) $request->id, $this->second, $request->payload_digest, 'Another month.'));
        $this->assertSame(['undone', false], [$made->refresh()->state, $made->valid_to === null]);
        $this->assertSame(['payout_bank po-1 | 294 - none | open: discrepancy'], $this->cases($this->ours, 'payout_bank'));
    }

    #[Test]
    public function what_difference_may_pass_is_approved_by_another_and_an_earlier_version_ends(): void
    {
        $case = $this->aPayoutThatIsShort('291');
        $this->itMayPass(FabricCase::PAYOUT_BANK, '5', '1');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame(['payout_bank po-1 | 294 - 291 | settled: agreed'], $this->cases($this->ours));
        $this->assertSame('5.000000', $case->refresh()->tolerance);

        $this->itMayPass(FabricCase::PAYOUT_BANK, '2');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $this->assertSame(['payout_bank po-1 | 294 - 291 | reopened: discrepancy'], $this->cases($this->ours));
        $this->assertSame([[1, 'ended'], [2, 'approved']], FabricCaseRule::query()->withoutLegalEntityScope()->orderBy('version')->get()->map(static fn (FabricCaseRule $one): array => [$one->version, $one->state])->all());
        $this->assertSame(2, $case->refresh()->caseRule()->withoutGlobalScopes()->sole()->version);
    }

    private function aPayoutThatIsShort(string $came): FabricCase
    {
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [], ['reference' => 'PAY2026', 'expected_on' => '2026-05-18']);
        $this->moved($this->at['bank'], 'm-1', $came, '2026-05-18', 'PAY2026');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');

        return $this->caseOf($this->ours, 'payout_bank', 'po-1');
    }

    private function oneMayDecideUpTo(string $amount): void
    {
        $this->itMayPass(FabricCaseRule::BY_HAND, $amount);
    }

    private function itMayPass(string $kind, string $amount, ?string $percent = null): void
    {
        $rule = $this->inCompany($this->ours, $this->insider, fn (): FabricCaseRule => app(ToleranceDesk::class)->propose((int) $this->ours->id, $kind, $amount, 'KWD', $percent, 'As agreed with finance.', $this->insider));
        $this->assertSame([], $this->answers($this->second, Approval::query()->withoutGlobalScopes()->findOrFail($rule->approval_id))[1]);
    }

    /** @return array{0: ?Approval, 1: list<string>} */
    private function answers(User $by, Approval $request): array
    {
        return $this->inCompany($this->ours, $by, static fn (): array => app(ApprovalGate::class)->approve((int) $request->id, $by, $request->payload_digest));
    }

    private function refused(\Closure $does): string
    {
        try {
            $this->inCompany($this->ours, $this->insider, $does);
        } catch (DecisionRefused $not) {
            return $not->why;
        }

        $this->fail('It was not refused.');
    }
}
