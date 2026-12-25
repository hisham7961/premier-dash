<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Orders\Given;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Work\RunSeen;
use App\Domain\Workforce\Work\Started;
use App\Models\Approval;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderNote;

/** Offices whose people give work, with the pieces that come later answering as a test tells them to. */
trait WorkInAnOffice
{
    use WorkforceWorld;

    /** @var list<int> the orders a run was asked for */
    public array $begun = [];

    /** @var list<array{0: int, 1: string}> */
    public array $toldToStop = [];

    /** Whether something runs that has to come to a safe place first. */
    public bool $runs = false;

    /** @var array<int, int> the result that passed, by order */
    public array $passed = [];

    public ?string $forbidden = null;

    private function openTheWork(): void
    {
        $this->openTheOffices([P::WORKFORCE_ASSIGN, P::WORKFORCE_REVIEW, P::WORKFORCE_STOP, P::LEGAL_VIEW]);
        $test = $this;

        $this->app->bind(Runner::class, fn () => new class($test) implements Runner
        {
            public function __construct(private readonly object $test) {}

            public function begin(WorkforceOrder $order, ActingFor $by): Started
            {
                $this->test->begun[] = (int) $order->id;

                return Started::run(1);
            }

            public function stop(WorkforceOrder $order, ActingFor $by, string $why): bool
            {
                $this->test->toldToStop[] = [(int) $order->id, $why];

                return $this->test->runs;
            }

            public function seen(WorkforceOrder $order): ?RunSeen
            {
                return null;
            }
        });
        $this->app->bind(Deliverables::class, fn () => new class($test) implements Deliverables
        {
            public function __construct(private readonly object $test) {}

            public function make(WorkforceOrder $order, array $results): array
            {
                return [null, ['nothing_to_do']];
            }

            public function passed(WorkforceOrder $order): ?int
            {
                return $this->test->passed[(int) $order->id] ?? null;
            }

            public function calledOff(WorkforceOrder $order): void {}
        });
        $this->app->bind(Capabilities::class, fn () => new class($test) implements Capabilities
        {
            public function __construct(private readonly object $test) {}

            public function of(ActingFor $acting, string $act, ?SkillDefinition $skill = null): Verdict
            {
                return $this->test->forbidden === $act ? Verdict::refused('not_by_itself') : Verdict::allowed();
            }
        });
    }

    private function board(): OrderBoard
    {
        return app(OrderBoard::class);
    }

    /** @param  array<string, mixed>  $as */
    private function draft(User|WorkforceDeployment|null $to, array $as = []): OrderDraft
    {
        return new OrderDraft(...$as + ['title' => 'Look at the margin', 'purpose' => 'To know what is earned', 'to' => Assignee::of($to instanceof WorkforceDeployment ? Assignee::employee($to) : $to), 'expects' => ['result' => 'One page with the margin of each month']]);
    }

    /** @param  array<string, mixed>  $as */
    private function giveWork(User|WorkforceDeployment|null $to, array $as = [], ?User $by = null, ?WorkforceOffice $in = null): Given
    {
        $in ??= $this->oursOffice;
        $by ??= $this->insider;

        return $this->inOffice($in, $by, fn (): Given => $this->board()->give($this->draft($to, $as), ActingFor::person($by, $in)));
    }

    /** @param  array<string, mixed>  $as */
    private function given(User|WorkforceDeployment|null $to, array $as = [], ?User $by = null, ?WorkforceOffice $in = null): WorkforceOrder
    {
        $given = $this->giveWork($to, $as, $by, $in);
        self::assertSame([], $given->problems);

        return $given->order;
    }

    private function as(User|WorkforceDeployment $who, ?WorkforceOrder $order = null, ?WorkforceOffice $in = null): ActingFor
    {
        $in ??= $this->oursOffice;

        return $who instanceof User ? ActingFor::person($who, $in, $order) : ActingFor::employee($who, $this->insider, $in, [], $order);
    }

    private function now(WorkforceOrder $order): WorkforceOrder
    {
        return $this->pastTheDoors(static fn (): WorkforceOrder => WorkforceOrder::query()->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->findOrFail($order->id));
    }

    private function assertStands(string $stage, WorkforceOrder $order, ?string $why = null): void
    {
        $now = $this->now($order);
        self::assertSame([$stage, Stage::from($stage)->task()], [$now->stage->value, $now->task->state]);
        $why === null || self::assertSame($why, $now->stage_reason);
    }

    /** @return list<string> what happened to it, the latest last */
    private function told(WorkforceOrder $order): array
    {
        return $this->pastTheDoors(static fn (): array => WorkforceEvent::query()->where('order_id', $order->id)->orderBy('seq')->get()
            ->map(static fn (WorkforceEvent $one): string => $one->type->value.':'.($one->facts['to'] ?? $one->facts['stage'] ?? ''))->all());
    }

    /** Taken on by its run, as the runner of the platform does it. */
    private function take(WorkforceOrder $order): WorkforceOrder
    {
        self::assertSame([], $this->board()->move($order, Stage::Running, Actor::platform()));

        return $order;
    }

    private function complete(WorkforceOrder $order, int $result = 7): void
    {
        $this->passed[(int) $order->id] = $result;
        self::assertSame([], $this->board()->move($order, Stage::Completed, Actor::platform(), facts: ['deliverable' => $result]));
    }

    private function say(WorkforceOrder $order, string $kind): int
    {
        return $this->pastTheDoors(fn (): int => (int) WorkforceOrderNote::query()->create(['office_id' => $order->office_id, 'order_id' => $order->id, 'kind' => $kind, 'said' => 'Invented', 'by_user_id' => $this->insider->id])->id);
    }

    /** @param  array<string, mixed>  $as */
    private function approval(WorkforceOrder $order, array $as = []): int
    {
        return (int) Approval::query()->create($as + [
            'operation' => ApprovalOperation::RISK_CLOSE, 'scope_kind' => Approval::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->ours->id, 'subject_type' => $order->getMorphClass(), 'subject_id' => $order->id,
            'subject_version' => (string) $order->plan_version, 'payload' => ['order' => $order->id], 'payload_digest' => ApprovalDigest::of(['order' => $order->id]), 'status' => Approval::APPROVED,
            'requested_by' => $this->insider->id, 'requested_at' => now(), 'decided_by' => $this->owner->id, 'decided_at' => now(),
        ])->id;
    }

    private function legalTask(array $as = []): Task
    {
        return Task::query()->withoutGlobalScopes()->create($as + [
            'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->ours->id, 'kind' => Task::GENERAL, 'title' => 'Renew the licence', 'state' => Task::OPEN, 'origin' => Task::BY_A_PERSON, 'created_by' => $this->owner->id,
        ])->refresh();
    }
}
