<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Plans\FollowsUp;
use App\Domain\Workforce\Plans\ProjectRights;
use App\Models\Approval;
use App\Models\StrategyDecision;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ProjectsInAnOffice;
use Tests\TestCase;

/** A yes is a yes to one result, by somebody who may say it where it belongs. */
final class WhichResultWasDecidedTest extends TestCase
{
    use ProjectsInAnOffice;
    use RefreshDatabase;

    private const WAREHOUSE = 'Should we invest in a second warehouse?';

    public function test_a_yes_of_the_board_to_one_result_is_no_yes_to_the_next(): void
    {
        $first = $this->toDecide('investment', self::WAREHOUSE);
        $before = (int) $first->led_to[0]['id'];
        self::assertSame($first->result_id, $first->led_to[0]['result']);

        self::assertSame([], $this->does('change', $first, known: [], because: 'Another one', request: 'Should we invest in a factory?'));
        // Only proposed, nothing has changed for what lies on the board.
        self::assertSame(StrategyDecision::OPEN, $this->onTheBoard($before)->state);
        // The board said yes to the warehouse, and the project goes on for the factory.
        $this->theBoardSays($before, StrategyDecision::APPROVED);
        self::assertSame([], $this->does('accept', $first, number: 2));

        $second = $this->workersCome($first);
        self::assertSame([WorkforceProject::TO_DECIDE, 'lies_strategy_decision'], [$second->state, $second->why]);
        self::assertGreaterThan($first->result_id, $second->result_id);
        $now = array_column($second->led_to, 'id', 'result');
        self::assertCount(2, array_unique($now));
        app(FollowsUp::class)->look();
        self::assertSame([WorkforceProject::TO_DECIDE, null], [$this->fresh($second)->state, $this->fresh($second)->verdict]);

        $this->theBoardSays((int) $now[$second->result_id], StrategyDecision::APPROVED);
        app(FollowsUp::class)->look();
        self::assertSame([WorkforceProject::COMPLETED, 'accepted'], [$this->fresh($second)->state, $this->fresh($second)->verdict]);
    }

    public function test_the_board_is_not_asked_any_more_once_another_version_is_accepted_or_the_project_is_called_off(): void
    {
        $project = $this->toDecide('investment', self::WAREHOUSE);
        $first = (int) $project->led_to[0]['id'];
        self::assertSame([], $this->does('change', $project, known: ['without' => ['market']], because: null));
        self::assertSame([], $this->does('accept', $project, number: 2));
        self::assertSame(StrategyDecision::CLOSED, $this->onTheBoard($first)->state);

        $project = $this->workersCome($project);
        $second = (int) last($project->led_to)['id'];
        self::assertSame([StrategyDecision::OPEN, true], [$this->onTheBoard($second)->state, $first !== $second]);
        self::assertSame([], $this->does('cancel', $project, why: 'Not now'));
        self::assertSame([WorkforceProject::CANCELLED, StrategyDecision::CLOSED], [$this->fresh($project)->state, $this->onTheBoard($second)->state]);
    }

    public function test_a_question_the_board_closes_without_a_word_is_no_yes(): void
    {
        $project = $this->toDecide('investment', self::WAREHOUSE);
        $this->theBoardSays((int) $project->led_to[0]['id'], StrategyDecision::CLOSED);
        app(FollowsUp::class)->look();
        self::assertSame([WorkforceProject::TO_DECIDE, 'the_board_closed_it', null], [$this->fresh($project)->state, $this->fresh($project)->why, $this->fresh($project)->verdict]);

        // The insider prepares strategy and approves none.
        self::assertSame([false, ['needs_the_right_to_decide']], [$this->holds($this->insider, P::STRATEGY_APPROVE), $this->does('decide', $project, yes: true, note: null)]);
        self::assertSame([], $this->does('decide', $project, yes: false, note: 'Not this year', by: $this->owner));
        self::assertSame([WorkforceProject::COMPLETED, 'refused', $this->owner->id], [$this->fresh($project)->state, $this->fresh($project)->verdict, $this->fresh($project)->decided_by]);
    }

    public function test_a_plan_that_is_only_proposed_leaves_the_result_where_it_is_decided(): void
    {
        $this->openTheProjects();
        $project = $this->toDecide('compliance_health', 'How is our compliance?', ['reviewer' => 'u'.$this->owner->id]);
        $asked = (int) $project->led_to[0]['id'];
        self::assertSame([], $this->does('change', $project, known: ['without' => ['papers']], because: null));
        self::assertSame([], $this->does('refuse', $project, number: 2, why: 'Stay with it'));
        self::assertSame([WorkforceProject::TO_DECIDE, Approval::PENDING], [$this->fresh($project)->state, Approval::query()->withoutGlobalScopes()->findOrFail($asked)->status]);
        self::assertSame([], $this->answerAtTheGate($asked, $this->owner, 'Seen'));
        self::assertSame('accepted', $this->fresh($project)->verdict);
    }

    public function test_nothing_is_followed_while_the_center_is_off_and_it_is_laid_where_it_belongs_after(): void
    {
        foreach ([['compliance_health', 'How is our compliance?', 'lies_approval'], ['investment', self::WAREHOUSE, 'lies_strategy_decision']] as $at => [$book, $words, $lies]) {
            $at === 0 && $this->openTheProjects();
            $this->hire($this->rolesOf($book));
            $project = $this->begun($words, ['reviewer' => 'u'.$this->owner->id]);

            for ($i = 0; $i < 30; $i++) {
                $this->aWorkerComes();
                $this->reviewersPass($project);
            }

            $this->turnTheWorkforce(false);
            app(FollowsUp::class)->look();
            app(FollowsUp::class)->follow($project->id);
            self::assertSame(WorkforceProject::RUNNING, $this->fresh($project)->state, $book);

            $this->turnTheWorkforce(true);
            app(FollowsUp::class)->look();
            self::assertSame([WorkforceProject::TO_DECIDE, $lies], [$this->fresh($project)->state, $this->fresh($project)->why], $book);
        }
    }

    public function test_a_legal_result_the_gate_did_not_take_is_accepted_by_nobody_who_asked_for_it_and_laid_there_as_soon_as_it_can_be(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('compliance_health'));
        $project = $this->begun('How is our compliance?', ['reviewer' => 'u'.$this->owner->id]);
        // Whoever asked is away for a day, and the work ends meanwhile.
        for ($i = 0; $i < 30; $i++) {
            $this->aWorkerComes();
            $this->reviewersPass($project);
        }

        User::query()->whereKey($this->insider->id)->update(['is_active' => false]);
        app(FollowsUp::class)->look();
        $project = $this->fresh($project);
        self::assertSame([WorkforceProject::TO_DECIDE, 'the_gate_did_not_take_it'], [$project->state, $project->why]);
        $seen = $project->lock_version;
        app(FollowsUp::class)->look();
        self::assertSame($seen, $this->fresh($project)->lock_version);

        User::query()->whereKey($this->insider->id)->update(['is_active' => true]);
        self::assertSame(['needs_the_right_to_decide'], $this->does('decide', $project, yes: true, note: null));
        self::assertNotContains('decide', $this->may($project, $this->insider));
        self::assertContains('decide', $this->may($project, $this->owner));

        app(FollowsUp::class)->look();
        self::assertSame('lies_approval', $this->fresh($project)->why);
        self::assertSame($project->result_id, last($this->fresh($project)->led_to)['result']);
    }

    /** @param  array<string, mixed>  $known */
    private function toDecide(string $book, string $words, array $known = []): WorkforceProject
    {
        isset($this->owner) || $this->openTheProjects();
        $this->hire($this->rolesOf($book));
        $project = $this->workersCome($this->begun($words, $known));
        self::assertSame(WorkforceProject::TO_DECIDE, $project->state);

        return $project;
    }

    private function onTheBoard(int $decision): StrategyDecision
    {
        return $this->pastTheDoors(static fn (): StrategyDecision => StrategyDecision::query()->withoutGlobalScopes()->findOrFail($decision));
    }

    private function theBoardSays(int $decision, string $state): void
    {
        $this->pastTheDoors(static fn () => StrategyDecision::query()->withoutGlobalScopes()->whereKey($decision)->update(['state' => $state]));
    }

    private function holds(User $who, string $right): bool
    {
        return in_array($right, OfficesInReach::heldAt($who, (int) $this->oursOffice->id), true);
    }

    /** @return list<string> */
    private function may(WorkforceProject $project, User $who): array
    {
        return $this->inOffice($this->oursOffice, $who, fn (WorkforceOffice $office, User $by): array => ProjectRights::of($this->fresh($project), null, $by, $office));
    }
}
