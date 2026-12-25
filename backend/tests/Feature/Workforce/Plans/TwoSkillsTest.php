<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** An employee puts work on the board and brings a question to a person, within what it and the person behind it may. */
final class TwoSkillsTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    private WorkforceDeployment $layla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_ASSIGN, P::WORKFORCE_USE_AI, P::WORKFORCE_REVIEW]);
        // Whoever answers for the skills looked at what leaves something behind.
        $all = array_map(static fn (Skill $one): int => $one->definition()->version, app(SkillCatalogue::class)->all());
        self::assertSame([], app(SkillRegister::class)->review(array_intersect_key($all, ['open_task' => 1, 'ask_approval' => 1]), 'Invented', $this->owner));
        $this->layla = $this->works(3);
    }

    public function test_an_employee_opens_one_piece_of_work_for_itself_which_a_person_lets_begin(): void
    {
        $as = ['title' => 'Look at the three largest customers', 'what' => 'Each owes more than last month'];
        $result = $this->uses('open_task', $as);
        self::assertSame(SkillResult::DONE, $result->state, (string) $result->why);

        $order = $this->pastTheDoors(static fn (): WorkforceOrder => WorkforceOrder::query()->findOrFail($result->made[0]['id']));
        self::assertSame(['planned', (int) $this->layla->id, (int) $this->layla->id, $this->insider->id], [$order->stage->value, $order->asked_by_deployment_id, $order->deployment_id, $order->on_behalf_of]);
        // Said once more it is the same piece of work.
        self::assertSame($order->id, $this->uses('open_task', ['title' => '  Look at the three LARGEST customers '] + $as)->made[0]['id']);
        self::assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceOrder::query()->count()));
    }

    public function test_it_opens_nothing_where_its_level_or_the_person_behind_it_does_not_let_it(): void
    {
        $as = ['title' => 'Look at the three largest customers'];
        self::assertSame(SkillResult::REFUSED, $this->uses('open_task', $as, by: $this->works(2))->state);
        // Its terms name what it may use of the rights of the person behind it. Giving work is not among these.
        self::assertSame(SkillResult::REFUSED, $this->uses('open_task', $as, by: $this->works(3, givesWork: false))->state);

        $viewer = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI], [$this->books['ours']->id]);
        self::assertSame(SkillResult::REFUSED, $this->uses('open_task', $as, for: $viewer)->state);
        self::assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceOrder::query()->count()));
    }

    public function test_a_question_in_the_middle_of_work_lets_that_work_wait_for_a_yes(): void
    {
        $order = $this->order($this->oursOffice, $this->layla, ['stage' => 'running']);
        $result = $this->uses('ask_approval', ['what' => 'May the terms of this customer change?'], order: $order);

        self::assertSame([SkillResult::REFUSED, 'needs_approval'], [$result->state, $result->why]);
    }

    public function test_a_question_outside_of_work_goes_to_whoever_answers_for_the_employee(): void
    {
        $result = $this->uses('ask_approval', ['what' => 'Shall we look at the second supplier as well?', 'why' => 'It is cheaper']);
        self::assertSame(SkillResult::DONE, $result->state, (string) $result->why);

        $order = $this->pastTheDoors(static fn (): WorkforceOrder => WorkforceOrder::query()->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->findOrFail($result->made[0]['id']));
        self::assertSame(['approval', null, $this->owner->id], [$order->kind, $order->deployment_id, (int) $order->task->assigned_to]);
        self::assertSame($order->id, $this->uses('ask_approval', ['what' => 'Shall we look at the second supplier as well?'])->made[0]['id']);
    }

    private function works(int $level, bool $givesWork = true): WorkforceDeployment
    {
        $terms = TemplateCatalogue::get('receivables_analyst')->terms();
        $all = app(SkillCatalogue::class)->all();
        $terms = ['level' => $level, 'skills' => [...$terms['skills'], ...array_map(static fn (string $key): array => ['key' => $key, 'version' => $all[$key]->definition()->version], ['open_task', 'ask_approval'])], 'permissions' => [...$terms['permissions'], ...($givesWork ? [P::WORKFORCE_ASSIGN] : [])]] + $terms;

        return $this->employ($this->oursOffice, $terms, ['template_key' => 'receivables_analyst', 'template_version' => 1]);
    }

    /** @param  array<string, mixed>  $input */
    private function uses(string $skill, array $input, ?WorkforceDeployment $by = null, ?User $for = null, ?WorkforceOrder $order = null): SkillResult
    {
        $by ??= $this->layla;

        return $this->inOffice($this->oursOffice, $for ?? $this->insider, static fn (WorkforceOffice $office, User $user): SkillResult => app(SkillDesk::class)->use(ActingFor::employee($by, $user, $office, $by->version->terms['permissions'], $order), $skill, $input));
    }
}
