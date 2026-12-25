<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Support\HeldRow;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\Approval;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderAim;
use App\Models\WorkforceOrderNeed;
use App\Models\WorkforceOrderNote;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of orders. Each act happens whole or not at all: the stage of the order, the state of the task
 * beside it, the event of the office, the trail and the notice.
 *
 * Everything that is done to the orders of one office is done one after the other. That is what makes a double
 * click one order, and keeps a count from being passed by two at once. Whoever read before somebody else wrote
 * says which version they saw, and is told that it changed.
 */
final readonly class OrderBoard
{
    /** Two of the same from the same giver within so many seconds are one click too many. */
    private const DOUBLE_CLICK = 60;

    /** What a halt between two stages is for, and where it leads once nothing runs any more. */
    private const HALTS = ['to_pause' => Stage::Paused, 'to_cancel' => Stage::Cancelled, 'to_redirect' => Stage::Queued, 'to_hand_on' => Stage::Queued];

    /** Somebody else wrote since. */
    public const CHANGED = 'changed_meanwhile';

    public const FAILED_BEFORE = 'what_it_needs_failed';

    public const CANCELLED_BEFORE = 'what_it_needs_was_called_off';

    public const NO_RESULT_BEFORE = 'what_it_needs_has_no_result';

    public const ITS_TURN = 'its_turn_among_the_parts';

    public const AFTER_ANOTHER = 'after_another';

    /** @var list<string> the reasons above that end by themselves */
    private const ENDS_WITH_WHAT_IT_NEEDS = [self::FAILED_BEFORE, self::CANCELLED_BEFORE, self::NO_RESULT_BEFORE];

    public function __construct(
        private DraftRules $rules,
        private OrderStanding $standing,
        private OrderNotices $notices,
        private TaskBoard $board,
        private TaskTrail $tasksTrail,
        private OfficeEvents $events,
        private OfficeContext $offices,
        private AuditLogger $audit,
        private ApprovalGate $approvals,
    ) {}

    /** Give work. The same twice is one order, and the answer says that it stood there. */
    public function give(OrderDraft $draft, ActingFor $by): Given
    {
        // Asked in the name and the scope of whoever gives, before anything is held.
        $verdict = $this->rules->mayGive($draft, $by);

        if (! $verdict->allowed && ! $verdict->needsAnApproval()) {
            return Given::not([(string) $verdict->why]);
        }

        return $this->inOrder($by->office, function (WorkforceOffice $office) use ($draft, $by, $verdict): Given {
            if (($there = $this->stoodThere($draft, $by)) !== null) {
                return Given::stoodThere($there);
            }

            [$to, $noHolder] = $this->rules->holder($draft, $office);
            [$follows, $problems] = $this->rules->read($draft, $by, $to);
            $before = array_values(array_unique([...$draft->after, ...$draft->resultsOf]));
            $needed = WorkforceOrder::query()->whereKey($before)->get();
            $problems = [
                ...$noHolder, ...$problems, ...$this->rules->room($office, $draft->parent),
                ...($needed->count() === count($before) ? [] : ['what_it_needs_is_not_there']),
                ...($needed->contains(static fn (WorkforceOrder $one): bool => $one->stage === Stage::Cancelled) ? [self::CANCELLED_BEFORE] : []),
                ...($draft->parent !== null && array_any($before, static fn (int $one): bool => OrderGraph::waitsFor((int) $office->id, $one, (int) $draft->parent->id)) ? ['this_would_go_in_a_circle'] : []),
                ...($draft->task !== null && DB::table('workforce_orders')->where('task_id', $draft->task->id)->exists() ? ['this_work_is_given_already'] : []),
            ];

            if ($problems !== []) {
                return Given::not($problems);
            }

            $asks = $by->isAnEmployee() ? null : $by->user;
            $order = new WorkforceOrder([
                'office_id' => $office->id, 'project_id' => $draft->project, 'parent_id' => $draft->parent?->id, 'depth' => $draft->parent === null ? 0 : $draft->parent->depth + 1,
                'kind' => $draft->kind, 'asked_by_user_id' => $draft->cameFrom === null ? $asks?->id : null, 'asked_by_deployment_id' => $by->deployment?->id, 'on_behalf_of' => $by->user->id,
                'department_id' => $draft->department ?? $to?->employee?->department_id, 'deployment_id' => $to?->employee?->id, 'version_id' => $to?->employee?->version_id,
                'purpose' => trim($draft->purpose), 'skill_key' => $draft->skill, 'playbook_key' => $draft->playbook, 'input' => $draft->input, 'expects' => $draft->expects, 'sources' => $draft->sources,
                'input_digest' => OrderDraft::digest($draft->purpose, $draft->input, $draft->expects, $draft->sources), 'priority' => $draft->priority, 'risk' => $draft->risk,
                'expected_outcome' => $draft->expectedOutcome, 'needs' => $this->needsOf($draft), 'dedupe_key' => $draft->onceAs(), 'about' => $draft->about, 'came_from' => $draft->cameFrom, 'came_from_id' => $draft->cameFromId,
            ] + $follows);
            // The task names the order it is about, so the number of the order is known before either is written.
            $order->id = (int) DB::selectOne("select nextval(pg_get_serial_sequence('workforce_orders', 'id')) as id")->id;
            $order->setRelation('office', $office);

            [$task, $problems] = $this->taskFor($order, $draft, $to, $asks);

            if ($problems !== []) {
                return Given::not($problems);
            }

            $order->fill(['task_id' => $task->id, 'found_by' => self::foundBy((string) $task->title, $order->purpose)]);
            [$stage, $why, $awaits] = $this->firstStage($order, $draft, $verdict->why, $verdict->needsAnApproval(), $needed->all());
            $order->fill(['stage' => $stage, 'stage_reason' => $why, 'awaits' => $awaits, 'stage_at' => now()])->save();
            $order->setRelation('task', $task);
            $this->keepAim($order, $by->actor(), null);

            foreach ($before as $one) {
                WorkforceOrderNeed::query()->create(['office_id' => $office->id, 'order_id' => $order->id, 'needs_order_id' => $one, 'kind' => in_array($one, $draft->resultsOf, true) ? 'result' : 'finished']);
            }

            if ($stage->task() !== $task->state) {
                $problems = $this->board->move($task, $stage->task(), $asks, $this->inWords($order))[1];

                if ($problems !== []) {
                    return Given::not($problems);
                }
            }

            $this->events->tell($office, new OfficeEvent(EventType::OrderGiven, $by->actor(), deployment: $order->deployment_id, order: (int) $order->id, department: $order->department_id, facts: [
                'kind' => $order->kind, 'stage' => $order->stage->value, 'risk' => $order->risk, 'priority' => $order->priority, 'parent' => $order->parent_id,
            ]));
            $this->onTheTrail('workforce.order.given', $order, $office, $by->actor(), ['kind' => ['before' => null, 'after' => $order->kind], 'deployment_id' => ['before' => null, 'after' => $order->deployment_id]]);
            $this->notices->given($order, $task, $office, $asks);
            $this->notices->moved($order, $task, $office, $asks);
            $this->beginAfterwards($order);

            return Given::made($order);
        }, static fn (Given $given): bool => $given->problems === []);
    }

    /**
     * Move a piece of work. Whoever runs it uses this, and so does every act below.
     *
     * @param  array{note?: string|null, answer?: int, approval?: int, deliverable?: int, retry_at?: DateTimeInterface, goes_on?: bool}  $facts  what the move asks for: {@see OrderMoves::asks()}
     * @param  int|null  $seen  the version whoever moves it looked at
     * @return list<string> what stood in the way
     */
    public function move(WorkforceOrder $order, Stage $to, ActingFor|Actor $by, ?string $reason = null, array $facts = [], ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $to, $by, $reason, $facts): array {
            $actor = $by instanceof ActingFor ? $by->actor() : $by;
            $from = $order->stage;

            if (! OrderMoves::may($from, $to, $actor) || ($to === Stage::Closed && $from !== Stage::Completed && ! $this->isWorkOfAPerson($order))) {
                return ['this_cannot_happen_now'];
            }

            // Whoever is at work on it says how it goes, and an employee says nothing of the work of another.
            if ($actor->kind === Actor::EMPLOYEE && ! $this->isTheirs($order, (int) $actor->id)) {
                return ['this_is_not_your_work'];
            }

            if (($missing = $this->missing($order, $from, $to, $reason, $facts)) !== []) {
                return $missing;
            }

            $why = in_array($to, [Stage::Running, Stage::Completed], true) || (OrderMoves::goesOn($to) && ! $actor->isPerson()) ? $this->standing->whyNot($order, $office) : null;

            // What was finished while the office went to rest is finished. Nothing new begins.
            if ($why === OrderStanding::OFFICE_RESTS && $to !== Stage::Running) {
                $why = null;
            }

            if ($why !== null) {
                // Refused, and put down so that whoever answers for it sees it.
                if (OrderStanding::stops($why) && OrderMoves::may($from, Stage::Blocked, Actor::platform())) {
                    $this->put($order, $office, Stage::Blocked, Actor::platform(), $why);

                    return ['kept' => $why];
                }

                return [$why];
            }

            // How often a person took something up again is not counted.
            if ($to === Stage::Running && $order->deployment_id !== null) {
                // What was only laid by, because something was held or its office went to rest, goes on with the same attempt.
                $isTheSame = ($facts['goes_on'] ?? false) && $order->attempts > 0;

                if (! $isTheSame && $order->attempts >= (int) ($order->limits['attempts'] ?? config('premier.workforce.ceilings.attempts'))) {
                    return ['no_attempt_is_left'];
                }

                $order->fill(['attempts' => $order->attempts + ($isTheSame ? 0 : 1), 'version_id' => $order->version_id ?? $order->deployment?->version_id, 'retry_at' => null]);
            }

            if (in_array($to, [Stage::Completed, Stage::Closed], true) && $from !== Stage::Completed && OrderGraph::openUnder($order) !== []) {
                return ['its_parts_are_still_open'];
            }

            if ($to === Stage::Queued && ! $this->hasItsTurn($order)) {
                $to = Stage::Waiting;
                $reason = self::ITS_TURN;
            }

            return $this->put($order, $office, $to, $actor, $reason, $facts, $by instanceof ActingFor && ! $by->isAnEmployee() ? $by->user : null);
        });
    }

    /** One waits for the other: until it is finished, or for what comes out of it as well. */
    public function needs(WorkforceOrder $order, WorkforceOrder $other, ActingFor|Actor $by, string $kind = 'finished', ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $other, $by, $kind): array {
            $actor = $by instanceof ActingFor ? $by->actor() : $by;
            $other = WorkforceOrder::query()->find($other->id);

            $problems = array_keys(array_filter([
                'order_not_found' => $other === null,
                'this_is_not_your_work' => $actor->kind === Actor::EMPLOYEE && ! $this->isTheirs($order, (int) $actor->id),
                'this_work_is_finished' => $order->stage->isSettled(),
                self::CANCELLED_BEFORE => $other?->stage === Stage::Cancelled,
                'this_would_go_in_a_circle' => $other !== null && OrderGraph::waitsFor((int) $office->id, (int) $other->id, (int) $order->id),
            ]));

            if ($problems !== []) {
                return $problems;
            }

            WorkforceOrderNeed::query()->updateOrCreate(['order_id' => $order->id, 'needs_order_id' => $other->id], ['office_id' => $office->id, 'kind' => $kind]);
            $this->onTheTrail('workforce.order.waits_for_another', $order, $office, $actor, ['needs' => ['before' => null, 'after' => (int) $other->id]]);

            return $order->stage === Stage::Queued ? $this->release($order, $office) : [];
        });
    }

    /** Answer what it asked. It goes on with that. */
    public function answer(WorkforceOrder $order, ActingFor $by, string $answer, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $answer): array {
            if ($order->awaits !== OrderMoves::ANSWER) {
                return ['nothing_was_asked'];
            }

            if (trim($answer) === '' || ($by->isAnEmployee() && ! $this->isTheirs($order, (int) $by->deployment->id, above: true))) {
                return [trim($answer) === '' ? 'say_the_answer' : 'this_is_not_your_work'];
            }

            $note = $this->keepNote($order, WorkforceOrderNote::ANSWER, $answer, $by->actor());
            $this->onTheTrail('workforce.order.answered', $order, $office, $by->actor());

            if ($order->stage !== Stage::NeedsAnswer) {
                $order->fill(['awaits' => null])->save();

                return [];
            }

            return $this->goOnWith($order, $office, $by, ['answer' => (int) $note->id]);
        });
    }

    /**
     * Another aim, or more to work with: a new version of it, and the former ones stay. What runs is told to stop at
     * its next safe place and begins again with the new one.
     *
     * @param  array{purpose?: string, input?: array<string, mixed>, expects?: array<string, mixed>, sources?: list<array<string, mixed>>, due_on?: string|null}  $changes
     */
    public function redirect(WorkforceOrder $order, ActingFor $by, array $changes, string $why, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $changes, $why): array {
            $aim = array_intersect_key($changes, array_flip(['purpose', 'input', 'expects', 'sources'])) + $order->only(['purpose', 'input', 'expects', 'sources']);
            [$days, $wrongDays] = array_key_exists('due_on', $changes) ? $this->rules->days($changes['due_on'], null, $office) : [[], []];
            unset($days['look_on']);
            $problems = [
                ...array_keys(array_filter([
                    'this_work_is_finished' => $order->stage->isSettled(),
                    'say_why' => trim($why) === '',
                    'say_what_it_is_for' => trim((string) $aim['purpose']) === '' || mb_strlen((string) $aim['purpose']) > 2000,
                ])),
                ...$this->rules->content($aim['input'], $aim['expects'], $aim['sources']), ...$wrongDays,
            ];
            $digest = OrderDraft::digest((string) $aim['purpose'], $aim['input'], $aim['expects'], $aim['sources']);

            if ($problems !== [] || ($digest === $order->input_digest && $days === [])) {
                return $problems === [] ? ['nothing_is_different'] : $problems;
            }

            $task = $this->taskOf($order);
            $order->fill($aim + $days + ['input_digest' => $digest, 'plan_version' => $order->plan_version + 1, 'found_by' => self::foundBy((string) $task->title, (string) $aim['purpose'])]);
            $order->awaits = $order->awaits === OrderMoves::ANSWER ? null : $order->awaits;
            $order->lock_version++;
            $order->save();
            $this->keepAim($order, $by->actor(), $why);

            if (array_key_exists('due_on', $days)) {
                $this->board->setTarget($task, $days['due_on']);
            }

            $this->onTheTrail('workforce.order.redirected', $order, $office, $by->actor(), ['plan_version' => ['before' => $order->plan_version - 1, 'after' => $order->plan_version]]);

            return match (true) {
                $order->stage === Stage::Running && ! $this->isWorkOfAPerson($order) => $this->halt($order, $office, $by, 'to_redirect'),
                in_array($order->stage, [Stage::InReview, Stage::NeedsAnswer], true) => $this->goOnWith($order, $office, $by),
                default => [],
            };
        });
    }

    /**
     * Hand it on to somebody else, a person or an employee, with what is done and what is still open.
     */
    public function reassign(WorkforceOrder $order, ActingFor $by, Assignee $to, string $done, ?string $open = null, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $to, $done, $open): array {
            $task = $this->taskOf($order);
            [$limits, $overLimits] = OrderLimits::within([], $to->employee?->version, $order->parent);
            $problems = [
                ...array_keys(array_filter([
                    'this_work_is_finished' => $order->stage->isSettled(),
                    'say_what_is_done' => trim($done) === '',
                    'they_have_it_already' => $to->has($task),
                    'the_reviewer_did_the_work' => ($to->person !== null && (int) $to->person->id === $order->reviewer_user_id) || ($to->employee !== null && (int) $to->employee->id === $order->reviewer_deployment_id),
                    'handed_back_to_where_it_came_from' => $order->parent !== null && OrderGraph::handsBack($order->parent, $to, $by->isAnEmployee() && $to->employee?->id === $by->deployment->id),
                    'the_employee_has_not_this_skill' => $to->employee !== null && $order->skill_key !== null && ! in_array($order->skill_key, array_column($to->employee->version?->terms['skills'] ?? [], 'key'), true),
                ])),
                ...$this->rules->keepsFrom($to, $office, $order->needs), ...$overLimits,
            ];

            if ($problems !== []) {
                return $problems;
            }

            $before = $this->tasksTrail->of($task);
            $from = $order->deployment_id;
            $runs = $order->stage === Stage::Running && $from !== null;
            $stopping = $runs && app(Runner::class)->stop($order, $by, 'to_hand_on');

            // Each limit stays what was given with the work, or becomes what the new one is held to.
            foreach ($order->limits as $key => $limit) {
                $limits[$key] = is_int($limit) && isset($limits[$key]) ? min($limit, $limits[$key]) : $limit;
            }

            $order->fill(['deployment_id' => $to->employee?->id, 'version_id' => $to->employee?->version_id, 'limits' => $limits, 'department_id' => $to->employee?->department_id ?? $order->department_id]);
            $order->lock_version++;
            $order->save();
            $order->unsetRelation('deployment')->unsetRelation('version');
            $problems = $this->board->assign($task, $to, $by->isAnEmployee() ? null : $by->user)[1];

            if ($problems !== []) {
                return $problems;
            }

            $this->keepNote($order, WorkforceOrderNote::HANDOVER, $done, $by->actor(), $open);
            $this->trailOfOlderWork($task, $before, $by->isAnEmployee() ? null : $by->user);
            $this->onTheTrail('workforce.order.handed_on', $order, $office, $by->actor(), ['deployment_id' => ['before' => $from, 'after' => $order->deployment_id], 'assigned_to' => ['before' => $before['assigned_to'], 'after' => $task->assigned_to]]);
            $this->notices->given($order, $task, $office, $by->isAnEmployee() ? null : $by->user);

            return match (true) {
                $stopping => $this->put($order, $office, Stage::Stopping, $by->actor(), 'to_hand_on'),
                in_array($order->stage, [Stage::Running, Stage::InReview, Stage::Blocked, Stage::Failed], true) => $this->goOnWith($order, $office, $by),
                default => $this->handedOver($order, $office, $by),
            };
        });
    }

    /** Whoever has it with their own hands begins. The work of an employee is begun by its run. */
    public function start(WorkforceOrder $order, ActingFor $by, ?int $seen = null): array
    {
        return $order->deployment_id !== null ? ['this_cannot_happen_now'] : $this->move($order, Stage::Running, $by, seen: $seen);
    }

    public function pause(WorkforceOrder $order, ActingFor $by, string $why, ?int $seen = null): array
    {
        return $this->act($order, $seen, fn (WorkforceOffice $office): array => match (true) {
            trim($why) === '' => ['say_why'],
            $order->stage === Stage::Running && ! $this->isWorkOfAPerson($order) => $this->halt($order, $office, $by, 'to_pause', $why),
            ! OrderMoves::may($order->stage, Stage::Paused, $by->actor()) => ['this_cannot_happen_now'],
            default => $this->put($order, $office, Stage::Paused, $by->actor(), 'paused_by_a_person', ['note' => $why], $by->user),
        });
    }

    /** Go on after a pause, a halt, a failure or a finish that was opened again; or begin what was planned. */
    public function goOn(WorkforceOrder $order, ActingFor $by, ?int $seen = null): array
    {
        return $this->act($order, $seen, fn (WorkforceOffice $office): array => $this->goOnWith($order, $office, $by));
    }

    /** Call it off, with everything under it that is still open or without. */
    public function cancel(WorkforceOrder $order, ActingFor $by, string $why, bool $withParts = true, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $why, $withParts): array {
            if (trim($why) === '') {
                return ['say_why'];
            }

            $problems = $this->callOff($order, $office, $by, 'called_off', $why);

            foreach ($problems === [] && $withParts ? array_reverse(OrderGraph::openUnder($order)) : [] as $part) {
                $part = self::alone($part);
                $problems = $this->callOff($part, $office, $by, 'the_whole_was_called_off');

                if ($problems !== []) {
                    return $problems;
                }
            }

            return $problems;
        });
    }

    /** Take up again what was finished or called off, in the same piece of work. */
    public function reopen(WorkforceOrder $order, ActingFor $by, string $why, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $why): array {
            $problems = array_keys(array_filter([
                'say_why' => trim($why) === '',
                'this_cannot_happen_now' => ! OrderMoves::may($order->stage, Stage::Reopened, $by->actor()),
                'its_whole_is_finished' => $order->parent?->stage->isSettled() === true,
            ]));

            if ($problems !== []) {
                return $problems;
            }

            $order->attempts = 0;

            return $this->put($order, $office, Stage::Reopened, $by->actor(), 'opened_again', ['note' => $why], $by->user);
        });
    }

    /**
     * Nothing more is expected of it. What is completed is laid away; what a person did with their own hands is
     * finished by their word, and stands as such: no result of an employee is claimed.
     */
    public function close(WorkforceOrder $order, ActingFor $by, ?string $done = null, ?int $seen = null): array
    {
        return $this->move($order, Stage::Closed, $by, $order->stage === Stage::Completed ? null : 'done_by_hand', ['note' => $done], $seen);
    }

    /** Nothing runs any more: what the halt was for happens now. Said by whoever ran it. */
    public function stopped(WorkforceOrder $order): array
    {
        return $this->act($order, null, function (WorkforceOffice $office) use ($order): array {
            $for = self::HALTS[$order->stage_reason] ?? null;

            if ($order->stage !== Stage::Stopping || $for === null) {
                return ['nothing_was_stopped'];
            }

            return match ($for) {
                Stage::Queued => $this->release($order, $office, evenRunning: true),
                Stage::Paused => $this->put($order, $office, $for, Actor::platform(), 'paused_by_a_person'),
                default => $this->put($order, $office, $for, Actor::platform(), 'called_off'),
            };
        });
    }

    /**
     * What stands still although nothing holds it any more goes on, and what may no longer go on is put down. For
     * the regular look over an office, which makes up for what was missed.
     *
     * @return int how many it changed
     */
    public function tidy(WorkforceOffice $office): int
    {
        $changed = 0;
        $live = fn (array $stages): array => $this->offices->upkeep(static fn (): array => WorkforceOrder::query()->whereIn('stage', $stages)->orderBy('id')->get()->all(), $office);

        foreach ($live([Stage::Waiting->value, Stage::Blocked->value]) as $one) {
            $order = $this->offices->upkeep(static fn (): WorkforceOrder => self::alone($one), $office);
            $this->act($order, null, fn (WorkforceOffice $held): array => $this->holdsNoMore($order) ? $this->release($order, $held) : ['nothing_to_do']) === [] && $changed++;
        }

        // Changed while something that knows no orders wrote on the board, as an older release does.
        foreach ($this->offices->upkeep(static fn (): array => Task::query()->withoutGlobalScopes()->whereIn('id', self::apart($office))->get()->all(), $office) as $task) {
            $this->inOrder($office, fn (): bool => $this->follow($task, null) === null, static fn (): bool => true);
            $changed++;
        }

        foreach ($live([Stage::Queued->value, Stage::Waiting->value, Stage::InReview->value, Stage::RetryScheduled->value]) as $one) {
            $order = $this->offices->upkeep(static fn (): WorkforceOrder => self::alone($one), $office);
            $this->act($order, null, function (WorkforceOffice $held) use ($order): array {
                $why = $order->stage->isSettled() ? null : $this->standing->whyNot($order, $held);

                return $why !== null && OrderStanding::stops($why) && OrderMoves::may($order->stage, Stage::Blocked, Actor::platform())
                    ? $this->put($order, $held, Stage::Blocked, Actor::platform(), $why) : ['nothing_to_do'];
            }) === [] && $changed++;
        }

        return $changed;
    }

    /** Tasks whose state or holder is not the one of their order. */
    private static function apart(WorkforceOffice $office): Builder
    {
        $states = implode(' ', array_map(static fn (Stage $one): string => "when '{$one->value}' then '{$one->task()}'", Stage::cases()));

        return DB::table('workforce_orders as o')->join('tasks as t', 't.id', '=', 'o.task_id')->where('o.office_id', $office->id)
            ->where(static fn (Builder $any): Builder => $any->whereRaw("t.state <> case o.stage {$states} end")->orWhereRaw('t.assigned_deployment_id is distinct from o.deployment_id'))->select('t.id');
    }

    /**
     * The task was changed on a page that knows nothing of orders: finished, called off, stopped or given to
     * somebody else there. The order follows, in the same transaction.
     */
    public function follow(Task $task, ?User $by): void
    {
        $this->offices->upkeep(function () use ($task, $by): void {
            $order = WorkforceOrder::query()->where('task_id', $task->id)->first();

            // Written from here, the two agree already.
            if ($order === null || ($order->stage->task() === $task->state && $order->deployment_id === ($task->assigned_deployment_id === null ? null : (int) $task->assigned_deployment_id))) {
                return;
            }

            $office = WorkforceOffice::query()->findOrFail($order->office_id);
            $actor = $by === null ? Actor::platform() : Actor::person($by);
            $changed = $order->deployment_id !== ($task->assigned_deployment_id === null ? null : (int) $task->assigned_deployment_id);
            $settled = $task->isSettled();

            if (($settled || $changed) && $order->stage === Stage::Running && $order->deployment_id !== null) {
                app(Runner::class)->stop($order, ActingFor::employee($order->deployment, $order->behalf, $office, [], $order), 'changed_on_the_board');
            }

            if ($changed) {
                $before = $order->deployment_id;
                $employee = $task->assigned_deployment_id === null ? null : WorkforceDeployment::query()->findOrFail($task->assigned_deployment_id);
                $order->fill(['deployment_id' => $employee?->id, 'version_id' => $employee?->version_id])->save();
                $this->onTheTrail('workforce.order.handed_on', $order, $office, $actor, ['deployment_id' => ['before' => $before, 'after' => $order->deployment_id]]);
            }

            $changed && $this->notices->given($order, $task, $office, $by);

            if ($order->stage->task() !== $task->state) {
                [$stage, $why] = match ($task->state) {
                    Task::DONE => [Stage::Closed, 'done_on_the_board'],
                    Task::CANCELLED => [Stage::Cancelled, 'called_off_on_the_board'],
                    Task::BLOCKED => [Stage::Blocked, 'stopped_on_the_board'],
                    Task::IN_PROGRESS => [$this->isWorkOfAPerson($order) ? Stage::Running : Stage::InReview, 'begun_on_the_board'],
                    default => [Stage::Planned, 'put_back_on_the_board'],
                };
                $this->put($order, $office, $stage, $actor, $why, person: $by, task: $task);
            }
        });
    }

    /** What is held while an office changes its work. Taken before any row of it, by everybody. */
    public static function holdTheWorkOf(int $office): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext('workforce.orders'), ?)", [$office]);
    }

    /**
     * @template T
     *
     * @param  Closure(WorkforceOffice): T  $act
     * @param  Closure(T): bool  $isDone  whether it stays
     * @return T
     */
    private function inOrder(WorkforceOffice $office, Closure $act, Closure $isDone): mixed
    {
        DB::beginTransaction();

        try {
            self::holdTheWorkOf((int) $office->id);
            $answer = $this->offices->upkeep(static fn (): mixed => $act($office), $office);
        } catch (\Throwable $failed) {
            DB::rollBack();

            throw $failed;
        }

        $isDone($answer) ? DB::commit() : DB::rollBack();

        return $answer;
    }

    /**
     * One act on one order as it stands now.
     *
     * @param  Closure(WorkforceOffice): array<int|string, string>  $act  what stood in the way; under `kept`, something that was written down all the same
     * @return list<string>
     */
    private function act(WorkforceOrder $order, ?int $seen, Closure $act): array
    {
        $office = $this->offices->upkeep(static fn (): WorkforceOffice => WorkforceOffice::query()->findOrFail($order->office_id));

        $problems = $this->inOrder($office, function (WorkforceOffice $office) use ($order, $seen, $act): array {
            // Read past the scopes: whoever has it in hand was let see it, and a run is nobody.
            HeldRow::now($order);
            $order->unsetRelations();

            return $seen !== null && $seen !== $order->lock_version ? [self::CHANGED] : $act($office);
        }, static fn (array $problems): bool => $problems === [] || array_key_exists('kept', $problems));

        if ($problems !== [] && ! array_key_exists('kept', $problems)) {
            $this->offices->upkeep(static fn (): WorkforceOrder => $order->refresh());
        }

        return array_values(array_unique($problems));
    }

    /** @return list<string> beside the door of the office: what the work itself asks of whoever reads it on the board */
    private function needsOf(OrderDraft $draft): array
    {
        $kind = $draft->task === null ? null : app(TaskSubjects::class)->kind((string) $draft->task->kind);

        return array_values(array_unique([...$draft->needs, ...($draft->task === null ? [] : [$kind->permission ?? Permissions::LEGAL_VIEW])]));
    }

    /** One out of several, by itself: what hangs on it is read when it is needed. */
    private static function alone(WorkforceOrder $one): WorkforceOrder
    {
        return WorkforceOrder::query()->findOrFail($one->id);
    }

    private function stoodThere(OrderDraft $draft, ActingFor $by): ?WorkforceOrder
    {
        $all = static fn () => WorkforceOrder::query()->whateverItNeeds()->where('office_id', $by->office->id);
        $key = $draft->onceAs();

        return ($key === null ? null : $all()->where('dedupe_key', $key)->first())
            // Its evidence is new, and what was made of the former one is not finished: that is where it belongs.
            ?? ($draft->about === null ? null : $all()->where('about', $draft->about)->whereNotIn('stage', Stage::settled())->orderByDesc('id')->first())
            ?? ($key !== null ? null : $all()->where('asked_by_user_id', $by->isAnEmployee() ? null : $by->user->id)->where('asked_by_deployment_id', $by->deployment?->id)->where('parent_id', $draft->parent?->id)
                ->where('deployment_id', $draft->to?->employee?->id)->where('input_digest', OrderDraft::digest($draft->purpose, $draft->input, $draft->expects, $draft->sources))
                ->where(['priority' => $draft->priority, 'risk' => $draft->risk, 'project_id' => $draft->project, 'skill_key' => $draft->skill])
                // As words: a day that is none of the calendar is said to be one below, and not by the database.
                ->whereRaw('due_on::text is not distinct from ?', [$draft->dueOn])
                ->when($draft->department !== null, static fn ($some) => $some->where('department_id', $draft->department))
                ->whereNotIn('stage', Stage::settled())->where('created_at', '>=', now()->subSeconds(self::DOUBLE_CLICK))
                ->whereHas('task', static fn ($task) => $task->withoutGlobalScopes()->where('title', trim($draft->title))->where('assigned_to', $draft->to?->person?->id))->first());
    }

    /** @return array{0: Task|null, 1: list<string>} a new task, or the one that stood on the board, with whoever has it */
    private function taskFor(WorkforceOrder $order, OrderDraft $draft, ?Assignee $to, ?User $asks): array
    {
        if ($draft->task === null) {
            [$task, $problems] = $this->board->openFor($order, OrderWork::KIND, [
                'title' => $draft->title, 'detail' => $draft->detail, 'target_on' => $order->due_on?->toDateString(), 'origin' => $asks === null || $draft->cameFrom !== null ? Task::BY_THE_WORKFORCE : Task::BY_A_PERSON,
            ], $asks ?? ($to?->person === null ? null : User::query()->find($order->on_behalf_of)), $to);

            return [$task, $problems];
        }

        $task = $draft->task;
        $before = $this->tasksTrail->of($task);
        // Taken before its office stands on it, so that it follows nothing yet.
        HeldRow::now($task);

        if ($to !== null && ! $to->has($task)) {
            [, $problems] = $this->board->assign($task, $to, $asks);

            if ($problems !== []) {
                return [null, $problems];
            }
        }

        if ($task->state !== Task::OPEN) {
            $this->board->move($task, Task::OPEN);
        }

        $task->workforce_office_id === null && $this->board->standsIn($task, (int) $order->office_id);
        $this->trailOfOlderWork($task, $before, $asks);

        return [$task, []];
    }

    /** @param  list<WorkforceOrder>  $needed */
    private function firstStage(WorkforceOrder $order, OrderDraft $draft, ?string $why, bool $needsApproval, array $needed): array
    {
        return match (true) {
            $needsApproval => [Stage::NeedsApproval, $why, OrderMoves::APPROVAL],
            ! $draft->begins => [Stage::Planned, null, null],
            array_any($needed, static fn (WorkforceOrder $one): bool => ! in_array($one->stage, [Stage::Completed, Stage::Closed], true)) => [Stage::Waiting, self::AFTER_ANOTHER, null],
            ! $this->hasItsTurn($order) => [Stage::Waiting, self::ITS_TURN, null],
            default => [Stage::Queued, null, null],
        };
    }

    /** Whether one more part of the same whole may be worked on now. */
    private function hasItsTurn(WorkforceOrder $order): bool
    {
        return $order->parent_id === null || WorkforceOrder::query()->where('parent_id', $order->parent_id)->whereKeyNot($order->id)->whereIn('stage', Stage::underway())->count()
            < (int) config('premier.workforce.orders.children_at_once');
    }

    /** @return list<string> what the move asks for and was not brought, or does not hold */
    private function missing(WorkforceOrder $order, Stage $from, Stage $to, ?string $reason, array $facts): array
    {
        $missing = [];

        foreach (OrderMoves::asks($from, $to, $order->awaits) as $asked) {
            $isThere = match ($asked) {
                OrderMoves::REASON => $reason !== null && preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $reason) === 1,
                OrderMoves::MOMENT => ($facts['retry_at'] ?? null) instanceof DateTimeInterface && $facts['retry_at'] > now(),
                OrderMoves::DELIVERABLE => isset($facts['deliverable']) && app(Deliverables::class)->passed($order) === $facts['deliverable'],
                OrderMoves::ANSWER => isset($facts['answer']) && $this->isAnswered($order, (int) $facts['answer']),
                OrderMoves::APPROVAL => isset($facts['approval']) && $this->isApproved($order, (int) $facts['approval']),
                OrderMoves::BY_HAND => trim((string) ($facts['note'] ?? '')) !== '',
            };
            $isThere || $missing[] = ['reason' => 'say_why', 'retry_at' => 'say_when_it_is_tried_again', 'deliverable' => 'no_result_has_passed', 'answer' => 'it_waits_for_an_answer', 'approval' => 'it_waits_for_an_approval', 'by_hand' => 'say_what_is_done'][$asked];
        }

        return $missing;
    }

    private function isAnswered(WorkforceOrder $order, int $answer): bool
    {
        $notes = WorkforceOrderNote::query()->where('order_id', $order->id);

        return $notes->clone()->whereKey($answer)->where('kind', WorkforceOrderNote::ANSWER)->exists() && $answer > (int) $notes->clone()->where('kind', WorkforceOrderNote::QUESTION)->max('id');
    }

    /** An approval of this very work, given since it was asked for, by somebody who could give it today, for the aim it has now. */
    private function isApproved(WorkforceOrder $order, int $approval): bool
    {
        $given = Approval::query()->withoutGlobalScopes()->forSubject($order->getMorphClass(), (int) $order->id)->usable()->find($approval);
        $asked = WorkforceEvent::query()->where('order_id', $order->id)->where(static fn ($told) => $told->where('facts->to', Stage::NeedsApproval->value)->orWhere('facts->stage', Stage::NeedsApproval->value))->max('at');

        return $given !== null && $asked !== null && $given->decided_at->startOfSecond() >= CarbonImmutable::parse($asked)->startOfSecond() && in_array((string) $given->subject_version, ['', (string) $order->plan_version], true) && $this->approvals->stillGivenBy($given);
    }

    /** Whether it is the work of this employee; with `above`, or came out of work of theirs, or was asked for by them. */
    private function isTheirs(WorkforceOrder $order, int $deployment, bool $above = false): bool
    {
        return $order->deployment_id === $deployment || $order->reviewer_deployment_id === $deployment || $order->asked_by_deployment_id === $deployment
            || ($above && $order->parent?->deployment_id === $deployment);
    }

    private function isWorkOfAPerson(WorkforceOrder $order): bool
    {
        return $order->deployment_id === null && $this->taskOf($order)->assigned_to !== null;
    }

    private function taskOf(WorkforceOrder $order): Task
    {
        if (! $order->relationLoaded('task') || $order->task === null) {
            $order->setRelation('task', Task::query()->withoutGlobalScopes()->findOrFail($order->task_id));
        }

        return $order->task;
    }

    /**
     * Write it down: the stage, the state of the task, the event, the trail and the notice, and then what follows
     * for whatever waited for it.
     *
     * @return list<string>
     */
    private function put(WorkforceOrder $order, WorkforceOffice $office, Stage $to, Actor $actor, ?string $reason = null, array $facts = [], ?User $person = null, ?Task $task = null): array
    {
        $from = $order->stage;
        $note = trim((string) ($facts['note'] ?? ''));
        $task ??= $this->taskOf($order);
        $order->fill([
            'stage' => $to, 'stage_reason' => $reason, 'stage_note' => $note === '' ? null : mb_substr($note, 0, 2000), 'stage_at' => now(),
            'retry_at' => $to === Stage::RetryScheduled ? $facts['retry_at'] : null,
            'awaits' => match (true) {
                $to === Stage::NeedsAnswer => OrderMoves::ANSWER,
                $to === Stage::NeedsApproval => OrderMoves::APPROVAL,
                $to->isSettled() || OrderMoves::goesOn($to) || $to === Stage::Reopened => null,
                default => $order->awaits,
            },
            'lock_version' => $order->lock_version + 1,
        ])->save();

        if ($note !== '') {
            $this->keepNote($order, match ($to) {
                Stage::NeedsAnswer => WorkforceOrderNote::QUESTION,
                Stage::Closed => WorkforceOrderNote::DONE,
                default => WorkforceOrderNote::REASON,
            }, $note, $actor);
        }

        if ($task->state !== $to->task()) {
            $before = $this->tasksTrail->of($task);
            [, $problems] = $from->isSettled()
                ? $this->board->reopen($task, $person)
                : $this->board->move($task, $to->task(), $this->whoFinished($order, $task, $person), $this->inWords($order), $to->task() === Task::DONE ? ['note' => $this->whatWasDone($order, $note, $facts)] : []);

            if ($problems !== []) {
                return $problems;
            }

            $this->trailOfOlderWork($task, $before, $person);
        }

        $this->events->tell($office, new OfficeEvent(EventType::OrderStage, $actor, deployment: $order->deployment_id, order: (int) $order->id, department: $order->department_id, facts: ['from' => $from->value, 'to' => $to->value, 'why' => $reason]));
        $this->onTheTrail('workforce.order.moved', $order, $office, $actor, ['stage' => ['before' => $from->value, 'after' => $to->value]], $reason);
        $this->notices->moved($order, $task, $office, $person);

        if ($to === Stage::Queued) {
            $this->beginAfterwards($order);
        }

        $this->whatFollows($order, $office);

        return [];
    }

    /** What waited for it goes on, or is told what failed before it, and the next part of the same whole gets its turn. */
    private function whatFollows(WorkforceOrder $order, WorkforceOffice $office): void
    {
        if (in_array($order->stage, [Stage::Completed, Stage::Closed, Stage::Cancelled, Stage::Failed], true)) {
            $waiting = WorkforceOrder::query()->whereIn('id', WorkforceOrderNeed::query()->where('needs_order_id', $order->id)->select('order_id'))->whereIn('stage', [Stage::Waiting->value, Stage::Blocked->value])->orderBy('id')->get();

            foreach ($waiting as $one) {
                $this->holdsNoMore($one) && $this->release(self::alone($one), $office);
            }
        }

        if ($order->parent_id !== null && ! in_array($order->stage->value, Stage::underway(), true) && $order->parent?->stage->isSettled() === false) {
            $next = WorkforceOrder::query()->where('parent_id', $order->parent_id)->whereKeyNot($order->id)->where('stage', Stage::Waiting->value)->where('stage_reason', self::ITS_TURN)->orderBy('id')->first();
            $next !== null && $this->release($next, $office);
        }
    }

    /** Whether it stands only because of what it needs, or for its turn. */
    private function holdsNoMore(WorkforceOrder $order): bool
    {
        return $order->awaits === null && ($order->stage === Stage::Waiting ? in_array($order->stage_reason, [self::AFTER_ANOTHER, self::ITS_TURN], true)
            : $order->stage === Stage::Blocked && in_array($order->stage_reason, self::ENDS_WITH_WHAT_IT_NEEDS, true));
    }

    /**
     * To work with it, or to where it has to wait, by what it needs as that stands now.
     *
     * @return list<string>
     */
    private function release(WorkforceOrder $order, WorkforceOffice $office, bool $evenRunning = false, ?ActingFor $by = null, array $facts = []): array
    {
        [$to, $why] = $this->whereTo($order);

        if (! $evenRunning && $order->stage === $to && $order->stage_reason === $why) {
            return ['nothing_to_do'];
        }

        return $this->put($order, $office, $to, $by?->actor() ?? Actor::platform(), $why, $facts, $by === null || $by->isAnEmployee() ? null : $by->user);
    }

    /** @return array{0: Stage, 1: string|null} */
    private function whereTo(WorkforceOrder $order): array
    {
        $needs = $order->waitsFor()->get();
        $any = static fn (Closure $of): bool => $needs->contains($of);
        $isOver = static fn (WorkforceOrder $one): bool => in_array($one->stage, [Stage::Completed, Stage::Closed], true);

        return match (true) {
            $any(static fn (WorkforceOrder $one): bool => $one->stage === Stage::Failed) => [Stage::Blocked, self::FAILED_BEFORE],
            $any(static fn (WorkforceOrder $one): bool => $one->stage === Stage::Cancelled) => [Stage::Blocked, self::CANCELLED_BEFORE],
            // What a person closed by hand is finished, and nothing came out of it that could be handed on.
            $any(static fn (WorkforceOrder $one): bool => $one->stage === Stage::Closed && $one->pivot->kind === 'result' && app(Deliverables::class)->passed($one) === null) => [Stage::Blocked, self::NO_RESULT_BEFORE],
            $any(static fn (WorkforceOrder $one): bool => ! $isOver($one)) => [Stage::Waiting, self::AFTER_ANOTHER],
            ! $this->hasItsTurn($order) => [Stage::Waiting, self::ITS_TURN],
            default => [Stage::Queued, null],
        };
    }

    /** @return list<string> */
    private function goOnWith(WorkforceOrder $order, WorkforceOffice $office, ActingFor $by, array $facts = []): array
    {
        [$to, $why] = $this->whereTo($order);

        // Laid by with a question or an approval still open, it comes back to where that is asked.
        if ($order->awaits !== null && $facts === []) {
            $asks = $order->awaits === OrderMoves::ANSWER ? Stage::NeedsAnswer : Stage::NeedsApproval;

            return $order->stage === $asks || ! OrderMoves::may($order->stage, $asks, $by->actor())
                ? [$order->awaits === OrderMoves::ANSWER ? 'it_waits_for_an_answer' : 'it_waits_for_an_approval']
                : $this->put($order, $office, $asks, $by->actor(), 'still_open', [], $by->user);
        }

        if (! OrderMoves::may($order->stage, $to, $by->actor()) && ! ($order->stage === Stage::Running && $to === Stage::Queued)) {
            return ['this_cannot_happen_now'];
        }

        if ($to === Stage::Queued && ($standing = $this->standing->whyNot($order, $office)) !== null) {
            return [$standing];
        }

        if (($missing = $this->missing($order, $order->stage, $to, $why, $facts)) !== []) {
            return $missing;
        }

        // Somebody looked at it and lets it go on, so the attempts begin anew.
        if (in_array($order->stage, [Stage::Failed, Stage::Blocked], true) && ! $by->isAnEmployee()) {
            $order->attempts = 0;
        }

        return $this->release($order, $office, true, $by, $facts);
    }

    /** What stands planned or waits stays where it is with its new holder. What asked nobody is asked for anew. */
    private function handedOver(WorkforceOrder $order, WorkforceOffice $office, ActingFor $by): array
    {
        $order->stage === Stage::Queued && $this->beginAfterwards($order);

        return [];
    }

    /** Tell what runs to stop. Where nothing does, what it was to stop for happens at once. */
    private function halt(WorkforceOrder $order, WorkforceOffice $office, ActingFor $by, string $for, ?string $note = null): array
    {
        if (app(Runner::class)->stop($order, $by, $for)) {
            return $this->put($order, $office, Stage::Stopping, $by->actor(), $for, ['note' => $note], $by->user);
        }

        return match (self::HALTS[$for]) {
            Stage::Queued => $this->release($order, $office, true),
            Stage::Paused => $this->put($order, $office, Stage::Paused, $by->actor(), 'paused_by_a_person', ['note' => $note], $by->user),
            default => $this->put($order, $office, Stage::Cancelled, $by->actor(), 'called_off', ['note' => $note], $by->user),
        };
    }

    /** @return list<string> */
    private function callOff(WorkforceOrder $order, WorkforceOffice $office, ActingFor $by, string $reason, ?string $note = null): array
    {
        return match (true) {
            $order->stage === Stage::Stopping => $this->put($order, $office, Stage::Stopping, $by->actor(), 'to_cancel', ['note' => $note], $by->user),
            $order->stage === Stage::Running && ! $this->isWorkOfAPerson($order) => $this->halt($order, $office, $by, 'to_cancel', $note),
            // An employee calls off what it asked for itself, and nothing else.
            ! OrderMoves::may($order->stage, Stage::Cancelled, $by->actor()) || ($by->isAnEmployee() && $order->asked_by_deployment_id !== (int) $by->deployment->id && $order->parent?->deployment_id !== (int) $by->deployment->id) => ['this_cannot_happen_now'],
            default => $this->put($order, $office, Stage::Cancelled, $by->actor(), $reason, ['note' => $note], $by->user),
        };
    }

    private function whoFinished(WorkforceOrder $order, Task $task, ?User $person): User|Assignee|null
    {
        return $order->deployment_id !== null && $order->stage === Stage::Completed ? Assignee::employee(WorkforceDeployment::query()->findOrFail($order->deployment_id))
            : $person ?? $task->assignee ?? User::query()->find($order->on_behalf_of);
    }

    /** What the board keeps of a finished piece of work: what a person said, or what was asked for and the number of the result. */
    private function whatWasDone(WorkforceOrder $order, string $note, array $facts): string
    {
        return $note !== '' ? $note : trim((string) ($order->expects['result'] ?? '').(isset($facts['deliverable']) ? ' (#'.$facts['deliverable'].')' : ''));
    }

    /** Why it stands still, on a page that shows the task and knows no order. */
    private function inWords(WorkforceOrder $order): ?string
    {
        if ($order->stage->task() !== Task::BLOCKED) {
            return null;
        }

        $said = static fn (string $locale): string => WhyItStands::said((string) $order->stage_reason, $locale) ?? (string) __('workforce_board.why.'.$order->stage->value, locale: $locale);

        return $order->stage_note ?? $said('ar')."\n".$said('en');
    }

    private function keepAim(WorkforceOrder $order, Actor $actor, ?string $why): void
    {
        WorkforceOrderAim::query()->create([
            'office_id' => $order->office_id, 'order_id' => $order->id, 'number' => $order->plan_version, 'due_on' => $order->due_on, 'why' => $why, ...self::by($actor),
            ...$order->only(['purpose', 'input', 'expects', 'sources', 'limits', 'input_digest']),
        ]);
    }

    private function keepNote(WorkforceOrder $order, string $kind, string $said, Actor $actor, ?string $open = null): WorkforceOrderNote
    {
        return WorkforceOrderNote::query()->create([
            'office_id' => $order->office_id, 'order_id' => $order->id, 'kind' => $kind, 'said' => mb_substr(trim($said), 0, 4000), 'open' => trim((string) $open) === '' ? null : mb_substr(trim((string) $open), 0, 4000), ...self::by($actor),
        ]);
    }

    /** @return array{by_user_id: int|null, by_deployment_id: int|null} */
    private static function by(Actor $actor): array
    {
        return ['by_user_id' => $actor->isPerson() ? $actor->id : null, 'by_deployment_id' => $actor->kind === Actor::EMPLOYEE ? $actor->id : null];
    }

    private static function foundBy(string $title, string $purpose): string
    {
        return mb_strtolower(Folded::text($title.' '.$purpose));
    }

    /** A duty, an action or a plan keeps the trail it has in its own center. */
    private function trailOfOlderWork(Task $task, array $before, ?User $by): void
    {
        $task->kind === OrderWork::KIND || $this->tasksTrail->changed($task, $before, $by);
    }

    /** One entry for each company of the office. Nothing a person typed is repeated in it. */
    private function onTheTrail(string $action, WorkforceOrder $order, WorkforceOffice $office, Actor $actor, array $changes = [], ?string $reason = null): void
    {
        $companies = $office->companyIds();
        $who = $actor->isPerson() ? User::query()->withTrashed()->find($actor->id) : null;

        foreach ($companies as $company) {
            $this->audit->log($action, $order, $changes, array_filter([
                'legal_entity_id' => $company, 'legal_entity_ids' => count($companies) === 1 ? null : $companies, 'task_id' => (int) $order->task_id, 'by' => $actor->kind, 'deployment_id' => $actor->kind === Actor::EMPLOYEE ? $actor->id : null, 'reason' => $reason,
            ], static fn (mixed $one): bool => $one !== null), $who);
        }
    }

    /** Hand it to whoever runs the work of employees, once it stands in the database. What cannot begin yet stays in the queue. */
    private function beginAfterwards(WorkforceOrder $order): void
    {
        if ($order->deployment_id === null) {
            return;
        }

        [$id, $office] = [(int) $order->id, (int) $order->office_id];

        DB::afterCommit(function () use ($id, $office): void {
            $this->offices->upkeep(static function () use ($id): void {
                $order = WorkforceOrder::query()->with(['deployment.version', 'behalf', 'office'])->find($id);

                if ($order?->stage === Stage::Queued && $order->deployment !== null && $order->behalf !== null) {
                    app(Runner::class)->begin($order, ActingFor::employee($order->deployment, $order->behalf, $order->office, $order->deployment->version?->terms['permissions'] ?? [], $order));
                }
            }, WorkforceOffice::query()->whateverTheOffice()->find($office));
        });
    }

    /** Whether somebody may give work in this office, asked where a page offers it. */
    public static function mayBeGivenBy(User $person, WorkforceOffice $office): bool
    {
        return OfficesInReach::holdsFor($person, Permissions::WORKFORCE_ASSIGN, $office);
    }
}
