<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation as Op;
use App\Domain\Strategy\Board\DecisionDesk;
use App\Domain\Strategy\Board\Holder;
use App\Domain\Strategy\Center\WhoAsked;
use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Discovery\ResearchRuns;
use App\Domain\Strategy\Officer\MandateDesk;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyResearchRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SitsWithTheBoard;
use Tests\TestCase;

/** What a person said on record counts by their own rights, whatever the work that finds it may do. */
final class WordsThatStandUnderACeilingTest extends TestCase
{
    use RefreshDatabase;
    use SitsWithTheBoard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->theBoardIsReady();
    }

    private function ceiling(): AuthorityCeiling
    {
        return app(AuthorityCeiling::class);
    }

    /** @return list<string> */
    private static function allBut(string ...$permissions): array
    {
        return array_values(array_diff(array_keys(P::catalogue()), $permissions));
    }

    #[Test]
    public function an_approval_the_owner_gave_is_used_under_a_ceiling_that_holds_no_right_to_approve(): void
    {
        $company = $this->books['ours'];
        $asks = $this->userWith([P::LEGAL_VIEW], [$company->id]);
        $sum = ['amount' => '1200.000', 'recipient' => 'authority'];
        $as = function (User $who) use ($company): ApprovalGate {
            $this->app->forgetScopedInstances();
            app(CompanyContext::class)->resolve($who->fresh(), [$company->id]);
            app(LegalEntityContext::class)->resolve($who->fresh());

            return app(ApprovalGate::class);
        };
        $given = function (int $subject) use ($as, $asks, $sum, $company): Approval {
            [$asked] = $as($asks)->request(Op::PAYMENT_AUTHORISE, $asks, $sum, companyId: $company->id, subjectType: 'payment', subjectId: $subject);
            [$yes, $problems] = $as($this->owner)->approve((int) $asked->id, $this->owner, ApprovalDigest::of($sum), null, 'Counsel');
            self::assertSame([], $problems);

            return $yes;
        };

        [$first, $second, $waits] = [$given(7), $given(8), $as($asks)->request(Op::PAYMENT_AUTHORISE, $asks, $sum, companyId: $company->id, subjectType: 'payment', subjectId: 9)[0]];
        $gate = $as($asks);
        $use = function (Approval $one) use (&$gate, $asks, $sum): array {
            return $this->ceiling()->within([P::LEGAL_VIEW], static fn (): array => $gate->consume(Op::PAYMENT_AUTHORISE, (int) $one->id, $asks, $sum)[1]);
        };

        self::assertSame((int) $first->id, $this->ceiling()->within([P::LEGAL_VIEW], static fn (): ?int => $gate->standingFor(Op::PAYMENT_AUTHORISE, 'payment', 7)?->id));
        self::assertSame([], $use($first));
        self::assertSame([ApprovalEvent::REQUESTED, ApprovalEvent::APPROVED, ApprovalEvent::CONSUMED], ApprovalEvent::query()->where('approval_id', $first->id)->orderBy('id')->pluck('action')->all());

        // It gives nobody a right to say yes under it, the owner included.
        $gate = $as($this->owner);
        self::assertTrue($gate->mayAnswer($this->owner, $waits));
        self::assertFalse($this->ceiling()->within([P::LEGAL_VIEW], fn (): bool => $gate->mayAnswer($this->owner, $waits)));
        $gate = $as($asks);

        // Whoever really lost it is told of as before, under a ceiling and without one.
        $this->owner->forceFill(['is_active' => false])->save();
        self::assertSame(['approver_may_not_any_more'], $use($second));
    }

    #[Test]
    public function an_approved_decision_stays_approved_whatever_the_ceiling_of_the_work_that_looks_at_it(): void
    {
        $decision = $this->opened();
        $this->answers($this->asked($decision))->assertOk();
        $look = fn (): bool => $this->unattended($this->ours, fn (): bool => app(DecisionDesk::class)->lookAgain($this->decision($decision->id)));
        $lists = [[], [P::STRATEGY_VIEW], self::allBut(P::STRATEGY_APPROVE), self::allBut(P::LEGAL_VIEW), self::allBut(P::FINANCE_VIEW), self::allBut(P::STRATEGY_VIEW_FINANCE), self::allBut(P::SALES_VIEW)];

        foreach ($lists as $list) {
            // What the law of the center answers where the list does not open it.
            $this->law->state = in_array(P::LEGAL_VIEW, $list, true) ? LegalStanding::CLEAR : LegalStanding::NOT_PERMITTED;
            self::assertFalse($this->ceiling()->within($list, $look));
            $now = $this->decision($decision->id);
            self::assertSame([StrategyDecision::APPROVED, []], [$now->state, $now->look_again ?? []]);
        }

        $this->law->state = LegalStanding::CLEAR;

        // Taken from whoever approved it, the yes is gone, and work without the right to give one finds that as well.
        $this->approver->forceFill(['is_active' => false])->save();
        self::assertTrue($this->ceiling()->within(self::allBut(P::STRATEGY_APPROVE), $look));
        self::assertSame(StrategyDecision::REOPENED, $this->decision($decision->id)->state);
        self::assertSame(['strategy_board.changed.nobody_stands_behind_it'], array_column(StrategyDecisionVersion::query()->whateverItNeeds()->where('decision_id', $decision->id)->firstOrFail()->void_because, 'key'));
    }

    #[Test]
    public function research_somebody_asked_for_waits_where_the_work_may_not_look_and_stops_where_they_may_not_ask(): void
    {
        $run = StrategyResearchRun::query()->forceCreate([
            'legal_entity_id' => $this->ours->id, 'kind' => 'competitor', 'state' => StrategyResearchRun::WAITING, 'asked_by' => $this->owner->id,
            'aim' => (new Aim('competitor', words: ['cosmetics']))->toKept(), 'aim_digest' => str_repeat('a', 64), 'asked_on' => '2027-02-10',
        ]);
        $who = $this->known();
        $goOn = fn (): StrategyResearchRun => $this->ceiling()->within([P::STRATEGY_VIEW], fn (): StrategyResearchRun => $this->unattended(
            $this->ours, static fn (): StrategyResearchRun => app(ResearchRuns::class)->carryOn($run->fresh(), $who, now()->addMinute()),
        ));

        self::assertSame([StrategyResearchRun::WAITING, null], [$goOn()->state, $run->fresh()->reason]);
        self::assertFalse($this->ceiling()->within([P::STRATEGY_VIEW], fn (): bool => WhoAsked::stillMay((int) $this->owner->id, (int) $this->ours->id)));
        self::assertFalse($this->ceiling()->within([P::STRATEGY_VIEW], fn (): bool => WhoAsked::stillMay(null, (int) $this->ours->id)));
        self::assertTrue(WhoAsked::stillMay(null, (int) $this->ours->id));

        $this->owner->forceFill(['is_active' => false])->save();
        self::assertSame([StrategyResearchRun::STOPPED, 'asked_by_nobody_who_may'], [$goOn()->state, $run->fresh()->reason]);
    }

    #[Test]
    public function whoever_answers_for_the_officer_or_for_a_decision_is_told_by_their_own_rights(): void
    {
        $may = fn (User $one): bool => $this->ceiling()->within([P::STRATEGY_VIEW], fn (): bool => MandateDesk::mayAnswerForIt((int) $one->id, (int) $this->ours->id));

        self::assertTrue($may($this->owner));
        self::assertFalse($may($this->insider));

        $decision = $this->opened();
        self::assertTrue($this->ceiling()->within([], fn (): bool => Holder::may($this->insider, $decision)));
        self::assertFalse($this->ceiling()->within([], fn (): bool => Holder::may($this->userWith([P::LEGAL_VIEW], [$this->books['ours']->id]), $decision)));
    }

    #[Test]
    public function to_ask_of_a_word_on_record_leaves_the_ceiling_as_it_was(): void
    {
        $this->ceiling()->within([P::STRATEGY_VIEW], function (): void {
            $mark = $this->ceiling()->mark();
            self::assertTrue($this->ceiling()->ofTheirOwn(fn (): bool => $this->owner->hasPermission(P::FINANCE_VIEW)));

            try {
                $this->ceiling()->ofTheirOwn(static fn (): bool => throw new \RuntimeException);
            } catch (\RuntimeException) {
                // What broke is not the matter here.
            }

            self::assertSame([[P::STRATEGY_VIEW], $mark, false], [$this->ceiling()->permissions(), $this->ceiling()->mark(), $this->owner->hasPermission(P::FINANCE_VIEW)]);
        });
    }
}
