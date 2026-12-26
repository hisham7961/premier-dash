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
use App\Domain\Support\Redactor;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Governance\WorkRequests;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Jobs\Workforce\FollowAProject;
use App\Models\Approval;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderAim;
use App\Models\WorkforceOrderNeed;
use App\Models\WorkforceOrderNote;
use App\Models\WorkforceRun;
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
    private const HALTS = [
        'to_pause' => Stage::Paused, 'to_cancel' => Stage::Cancelled, 'to_redirect' => Stage::Queued, 'to_hand_on' => Stage::Queued,
        'to_hold_up' => Stage::Blocked, 'to_put_back' => Stage::Planned,
    ];

    /** Told to what runs when somebody moved its task. */
    private const CHANGED_THERE = 'changed_on_the_board';

    /** The result is there, and what it was wanted for happens outside. A person says that it did. */
    public const CONFIRMED_OUTSIDE = 'a_person_confirms_it_outside';

    /** Whoever has it said that they do not do it, and why. Whoever answers for it gives it to another. */
    public const DECLINED = 'they_declined';

    /** Whoever has it asks whoever gave it. */
    public const ASKED_BACK = 'they_ask_back';

    /** Somebody finished it with their own hands, and its reviewer looks at it. */
    public const REVIEWED = 'its_reviewer_looks_at_it';

    /** Its result is made, and somebody looks at it before it counts. */
    public const LOOKED_AT = 'somebody_looks_at_it';

    /** The result came while everything or its office was stopped, or was begun before that. */
    public const AFTER_A_STOP = 'it_came_after_a_stop';

    public const CHANGED_SINCE_APPROVED = 'it_changed_since_it_was_approved';

    /** Kept in place of what was approved, where the handing on itself takes an approval. */
    private const APPROVED_NOTHING = 'nothing';

    /** Somebody else wrote since. */
    public const CHANGED = 'changed_meanwhile';

    public const FAILED_BEFORE = 'what_it_needs_failed';

    public const CANCELLED_BEFORE = 'what_it_needs_was_called_off';

    public const NO_RESULT_BEFORE = 'what_it_needs_has_no_result';

    public const ITS_TURN = 'its_turn_among_the_parts';

    public const AFTER_ANOTHER = 'after_another';

    /** @var list<string> the reasons above that end by themselves */
    public const ENDS_WITH_WHAT_IT_NEEDS = [self::FAILED_BEFORE, self::CANCELLED_BEFORE, self::NO_RESULT_BEFORE];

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
        private WorkRequests $requests,
    ) {}

    /** Give work. The same twice is one order, and the answer says that it stood there. */
    public function give(OrderDraft $draft, ActingFor $by): Given
    {
        // Asked in the name and the scope of whoever gives, before anything is held.
        $draft = $draft->withoutSecrets();
        $verdict = $this->rules->mayGive($draft, $by);

        if (! $verdict->allowed && ! $verdict->needsAnApproval()) {
            return Given::not([(string) $verdict->why]);
        }

        return $this->inOrder($by->office, function (WorkforceOffice $office) use ($draft, $by, $verdict): Given {
            [$to, $noHolder] = $this->rules->holder($draft, $office);

            if (($there = $this->stoodThere($draft, $by, $to)) !== null) {
                $this->pressMore($there, $draft, $by, $office);

                return Given::stoodThere($there);
            }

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
            // What is due or was heard of is asked by nobody: it is done for this person, who did not give it.
            $giver = $draft->cameFrom === null ? $by->actor() : Actor::platform();
            $order = new WorkforceOrder([
                'office_id' => $office->id, 'project_id' => $draft->project, 'meeting_id' => $draft->meeting ?? $draft->parent?->meeting_id, 'private_to' => $to?->employee?->isPersonal() === true ? $by->user->id : null, 'parent_id' => $draft->parent?->id, 'depth' => $draft->parent === null ? 0 : $draft->parent->depth + 1,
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
            $this->keepAim($order, $giver, null);

            foreach ($before as $one) {
                WorkforceOrderNeed::query()->create(['office_id' => $office->id, 'order_id' => $order->id, 'needs_order_id' => $one, 'kind' => in_array($one, $draft->resultsOf, true) ? 'result' : 'finished']);
            }

            if ($stage->task() !== $task->state) {
                $problems = $this->board->move($task, $stage->task(), $asks, $this->inWords($order))[1];

                if ($problems !== []) {
                    return Given::not($problems);
                }
            }

            $this->events->tell($office, new OfficeEvent(EventType::OrderGiven, $giver, deployment: $order->deployment_id, order: (int) $order->id, department: $order->department_id, facts: [
                'kind' => $order->kind, 'stage' => $order->stage->value, 'risk' => $order->risk, 'priority' => $order->priority, 'parent' => $order->parent_id,
            ]));
            $this->onTheTrail('workforce.order.given', $order, $office, $giver, ['kind' => ['before' => null, 'after' => $order->kind], 'deployment_id' => ['before' => null, 'after' => $order->deployment_id]]);
            $this->notices->given($order, $task, $office, $asks);
            $this->notices->moved($order, $task, $office, $asks);
            $this->requests->follow($office, $order, $asks);
            $this->beginAfterwards($order);

            return Given::made($order);
        }, static fn (Given $given): bool => $given->problems === []);
    }

    /**
     * Move a piece of work. Whoever runs it uses this, and so does every act below.
     *
     * @param  array{note?: string|null, answer?: int, approval?: int, acts?: list<string>, deliverable?: int, retry_at?: DateTimeInterface, goes_on?: bool}  $facts  what the move asks for: {@see OrderMoves::asks()}
     * @param  int|null  $seen  the version whoever moves it looked at
     * @return list<string> what stood in the way
     */
    public function move(WorkforceOrder $order, Stage $to, ActingFor|Actor $by, ?string $reason = null, array $facts = [], ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $to, $by, $reason, $facts): array {
            $actor = $by instanceof ActingFor ? $by->actor() : $by;
            $from = $order->stage;

            $byHand = $to === Stage::Closed && $from !== Stage::Completed;

            // The result of an employee was wanted for something outside, and a person shows that it happened.
            $isConfirmed = $byHand && $from === Stage::InReview && $order->stage_reason === self::CONFIRMED_OUTSIDE && isset($facts['shown']);

            if (! OrderMoves::may($from, $to, $actor) || ($byHand && ! $isConfirmed && ! $this->isWorkOfAPerson($order))) {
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
            if (OrderStanding::waits($why) && $to !== Stage::Running) {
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

            // Where somebody reviews it, whoever did it hands it in, and the word of the reviewer finishes it.
            if ($byHand && ! $isConfirmed && $order->reviewer_user_id !== null && ! $this->isReviewedBy($order, $actor)) {
                if (! in_array($from, [Stage::Queued, Stage::Running], true)) {
                    return [$from === Stage::InReview ? 'the_reviewer_says_whether_it_is_finished' : 'this_cannot_happen_now'];
                }

                [$to, $reason] = [Stage::InReview, self::REVIEWED];
            }

            // What was begun before an emergency stop is no result until a person has looked at it.
            if (! $actor->isPerson() && in_array($to, [Stage::InReview, Stage::Completed], true)) {
                if ($order->stage_reason === self::AFTER_A_STOP) {
                    return ['a_person_looks_at_it_first'];
                }

                if ($from === Stage::Running && $this->standing->wasStoppedSince($order, $facts['began_at'] ?? null)) {
                    [$to, $reason] = [Stage::InReview, self::AFTER_A_STOP];
                }
            }

            // A result is no act outside the house. The task stays open until a person says that it happened.
            if ($to === Stage::Completed && OrderWork::happensOutside($this->taskOf($order))) {
                if ($order->stage_reason === self::CONFIRMED_OUTSIDE) {
                    return ['this_work_ends_with_a_persons_word'];
                }

                [$to, $reason] = [Stage::InReview, self::CONFIRMED_OUTSIDE];
            }

            if ($to === Stage::Queued && ($holds = $this->holdsBack($order, $office)) !== null) {
                [$to, $reason] = [Stage::Waiting, $holds];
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

    /**
     * It goes on without what it waited for, which stays named beside it. For what may be missing: whoever joins the
     * parts says that it was not there.
     *
     * @return list<string>
     */
    public function goesWithout(WorkforceOrder $order, WorkforceOrder $other, ActingFor|Actor $by): array
    {
        return $this->act($order, null, function (WorkforceOffice $office) use ($order, $other, $by): array {
            $need = WorkforceOrderNeed::query()->where(['order_id' => $order->id, 'needs_order_id' => $other->id])->where('kind', '<>', WorkforceOrderNeed::WITHOUT)->first();

            if ($need === null || $order->stage->isSettled()) {
                return ['nothing_to_do'];
            }

            $need->newQuery()->whereKey($need->getKey())->update(['kind' => WorkforceOrderNeed::WITHOUT]);
            $this->onTheTrail('workforce.order.goes_without', $order, $office, $by instanceof ActingFor ? $by->actor() : $by, ['needs' => ['before' => (int) $other->id, 'after' => null]]);

            if ($this->holdsNoMore($order, $office)) {
                $this->release($order, $office);
            }

            return [];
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
     * Work that joins the parts of a plan becomes that of another version whole: its title, its risk with whoever
     * reviews it then, and its playbook. It is done again though its own words are the same, for its parts are others.
     *
     * @param  array{purpose?: string, input?: array<string, mixed>, expects?: array<string, mixed>, sources?: list<array<string, mixed>>, due_on?: string|null, title?: string, risk?: string, reviewer?: Assignee|null, playbook?: string|null}  $changes
     */
    public function redirect(WorkforceOrder $order, ActingFor $by, array $changes, string $why, ?int $seen = null, bool $evenTheSame = false): array
    {
        $changes = Redactor::array(array_intersect_key($changes, array_flip(['purpose', 'input', 'expects', 'title']))) + $changes;

        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $changes, $why, $evenTheSame): array {
            $aim = array_intersect_key($changes, array_flip(['purpose', 'input', 'expects', 'sources'])) + $order->only(['purpose', 'input', 'expects', 'sources']);
            [$days, $wrongDays] = array_key_exists('due_on', $changes) ? $this->rules->days($changes['due_on'], null, $office) : [[], []];
            unset($days['look_on']);
            [$reviewer, $wrongReviewer] = isset($changes['risk']) ? $this->rules->reviewerAnew($order, $changes['risk'], $changes['reviewer'] ?? null, $office) : [null, []];
            $problems = [
                ...array_keys(array_filter([
                    'this_is_not_your_work' => $this->isOfAnotherEmployee($order, $by),
                    'this_work_is_finished' => $order->stage->isSettled(),
                    'say_why' => trim($why) === '',
                    'say_what_it_is_for' => trim((string) $aim['purpose']) === '' || mb_strlen((string) $aim['purpose']) > 2000,
                ])),
                ...$this->rules->content($aim['input'], $aim['expects'], $aim['sources']), ...$wrongDays, ...$wrongReviewer,
            ];
            $digest = OrderDraft::digest((string) $aim['purpose'], $aim['input'], $aim['expects'], $aim['sources']);

            if ($problems !== [] || ($digest === $order->input_digest && $days === [] && ! $evenTheSame)) {
                return $problems === [] ? ['nothing_is_different'] : $problems;
            }

            $task = $this->taskOf($order);

            if (isset($changes['title']) && $changes['title'] !== $task->title) {
                $this->board->rename($task, $changes['title']);
            }

            $order->fill($aim + $days + (isset($changes['risk']) ? ['risk' => $changes['risk'], 'reviewer_user_id' => $reviewer?->person?->id, 'reviewer_deployment_id' => $reviewer?->employee?->id] : [])
                + (array_key_exists('playbook', $changes) ? ['playbook_key' => $changes['playbook']] : []) + ['input_digest' => $digest, 'plan_version' => $order->plan_version + 1, 'found_by' => self::foundBy((string) $task->title, (string) $aim['purpose'])]);
            $order->awaits = $order->awaits === OrderMoves::ANSWER ? null : $order->awaits;
            $order->lock_version++;
            $order->save();
            $this->keepAim($order, $by->actor(), $why);
            // Whoever said that they do it said so of the aim before.
            $this->keepNote($order, WorkforceOrderNote::REDIRECTED, $why, $by->actor());

            if (array_key_exists('due_on', $days)) {
                $this->board->setTarget($task, $days['due_on']);
            }

            $this->onTheTrail('workforce.order.redirected', $order, $office, $by->actor(), ['plan_version' => ['before' => $order->plan_version - 1, 'after' => $order->plan_version]]);

            // What was made for the aim before waits for nobody's word any more: no word on it could count.
            app(Deliverables::class)->calledOff($order);

            return match (true) {
                $order->stage === Stage::Running && ! $this->isWorkOfAPerson($order) => $this->halt($order, $office, $by, 'to_redirect'),
                in_array($order->stage, [Stage::InReview, Stage::NeedsAnswer], true) => $this->goOnWith($order, $office, $by),
                // What waits was asked of the aim before, and nobody could say yes to it any more: it is asked of this one.
                $order->stage === Stage::NeedsApproval => $this->put($order, $office, Stage::NeedsApproval, $by->actor(), self::CHANGED_SINCE_APPROVED, person: $by->isAnEmployee() ? null : $by->user),
                default => $this->askedAnew($order, $office, $by) ?? [],
            };
        });
    }

    /**
     * Hand it on to somebody else, a person or an employee, with what is done and what is still open. Whoever reviews
     * it goes with it, unless somebody else is named or the new holder has a reviewer of their own.
     */
    public function reassign(WorkforceOrder $order, ActingFor $by, Assignee $to, string $done, ?string $open = null, ?int $seen = null, ?Assignee $reviewer = null): array
    {
        // Asked in the name and the scope of whoever hands it on, before anything is held.
        $verdict = $this->rules->mayHandOn($by);

        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $to, $done, $open, $reviewer, $verdict): array {
            if ($this->isOfAnotherEmployee($order, $by) || (! $verdict->allowed && ! $verdict->needsAnApproval())) {
                return [$verdict->allowed || $verdict->needsAnApproval() ? 'this_is_not_your_work' : (string) $verdict->why];
            }

            $task = $this->taskOf($order);
            [$reviewer, $wrongReviewer] = $this->rules->reviewerOf($order, $reviewer, $to, $office);
            [$limits, $overLimits] = OrderLimits::within([], $to->employee?->version, $order->parent);
            $problems = [
                ...array_keys(array_filter([
                    'this_work_is_finished' => $order->stage->isSettled(),
                    'say_what_is_done' => trim($done) === '',
                    'they_have_it_already' => $to->has($task),
                    'handed_back_to_where_it_came_from' => $order->parent !== null && OrderGraph::handsBack($order->parent, $to, $by->isAnEmployee() && $to->employee?->id === $by->deployment->id),
                    'the_employee_has_not_this_skill' => $to->employee !== null && $order->skill_key !== null && ! in_array($order->skill_key, array_column($to->employee->version?->terms['skills'] ?? [], 'key'), true),
                ])),
                ...$this->rules->keepsFrom($to, $office, $order->needs), ...$overLimits, ...$wrongReviewer,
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

            $order->fill(['deployment_id' => $to->employee?->id, 'version_id' => $to->employee?->version_id, 'limits' => $limits, 'department_id' => $to->employee?->department_id ?? $order->department_id,
                'reviewer_user_id' => $reviewer?->person?->id, 'reviewer_deployment_id' => $reviewer?->employee?->id, 'approved_as' => $verdict->needsAnApproval() ? self::APPROVED_NOTHING : $order->approved_as]);

            // Whoever it was done for is gone: from here on it is done in the name of the person who hands it on.
            if (! $by->isAnEmployee() && OrderStanding::person($order->on_behalf_of, $office) === null) {
                $order->responsible_user_id = $order->responsible_user_id === $order->on_behalf_of ? (int) $by->user->id : $order->responsible_user_id;
                $order->on_behalf_of = (int) $by->user->id;
            }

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
            $by->isAnEmployee() => ['this_cannot_happen_now'],
            $order->stage === Stage::Running && ! $this->isWorkOfAPerson($order) => $this->halt($order, $office, $by, 'to_pause', $why),
            ! OrderMoves::may($order->stage, Stage::Paused, $by->actor()) => ['this_cannot_happen_now'],
            default => $this->put($order, $office, Stage::Paused, $by->actor(), 'paused_by_a_person', ['note' => $why], $by->user),
        });
    }

    /** Go on after a pause, a halt, a failure or a finish that was opened again; or begin what was planned. */
    public function goOn(WorkforceOrder $order, ActingFor $by, ?int $seen = null): array
    {
        return $this->act($order, $seen, fn (WorkforceOffice $office): array => $this->isOfAnotherEmployee($order, $by) ? ['this_is_not_your_work'] : $this->goOnWith($order, $office, $by));
    }

    /** Call it off, with everything under it that is still open or without. */
    public function cancel(WorkforceOrder $order, ActingFor $by, string $why, bool $withParts = true, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $why, $withParts): array {
            if (trim($why) === '') {
                return ['say_why'];
            }

            // An employee calls off what it asked for itself, with what came of it, and nothing else.
            if ($by->isAnEmployee() && $order->asked_by_deployment_id !== (int) $by->deployment->id && $order->parent?->deployment_id !== (int) $by->deployment->id) {
                return ['this_cannot_happen_now'];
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

    /** Whoever was given it says that they do it. It begins when they begin it. */
    public function accept(WorkforceOrder $order, ActingFor $by, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by): array {
            if (! $this->isInTheHandsOf($order, $by) || $order->acceptedAt() !== null) {
                return ['this_cannot_happen_now'];
            }

            $this->keepNote($order, WorkforceOrderNote::ACCEPTED, '', $by->actor());
            $this->onTheTrail('workforce.order.accepted', $order, $office, $by->actor());

            return [];
        });
    }

    /** Whoever was given it says that they do not do it, and why. It stays with them until it is given to another. */
    public function decline(WorkforceOrder $order, ActingFor $by, string $why, ?int $seen = null): array
    {
        return $this->act($order, $seen, fn (WorkforceOffice $office): array => match (true) {
            trim($why) === '' => ['say_why'],
            ! $this->isInTheHandsOf($order, $by) || ! OrderMoves::may($order->stage, Stage::Blocked, $by->actor()) => ['this_cannot_happen_now'],
            default => $this->put($order, $office, Stage::Blocked, $by->actor(), self::DECLINED, ['note' => $why], $by->user),
        });
    }

    /** Whoever has it with their own hands asks whoever gave it. */
    public function askBack(WorkforceOrder $order, ActingFor $by, string $question, ?int $seen = null): array
    {
        return $this->act($order, $seen, fn (WorkforceOffice $office): array => match (true) {
            trim($question) === '' => ['say_what_you_ask'],
            ! $this->isInTheHandsOf($order, $by) || ! OrderMoves::may($order->stage, Stage::NeedsAnswer, $by->actor()) => ['this_cannot_happen_now'],
            default => $this->put($order, $office, Stage::NeedsAnswer, $by->actor(), self::ASKED_BACK, ['note' => $question], $by->user),
        });
    }

    /**
     * What speaks for it, put beside it by a person. It moves nothing.
     *
     * @param  array{document_id?: int|null, reference?: string|null, happened_on?: string|null}  $shown
     */
    public function attach(WorkforceOrder $order, ActingFor $by, string $said, array $shown, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $said, $shown): array {
            if ($by->isAnEmployee() || $order->stage->isSettled() || trim($said) === '') {
                return [trim($said) === '' ? 'say_what_it_shows' : 'this_cannot_happen_now'];
            }

            $this->keepNote($order, WorkforceOrderNote::EVIDENCE, $said, $by->actor(), shown: $shown);
            $this->onTheTrail('workforce.order.evidence_added', $order, $office, $by->actor(), ['document_id' => $shown['document_id'] ?? null]);

            return [];
        });
    }

    /**
     * It was done outside the house: bought, filed, signed or paid. A person says so and shows it, whoever prepared
     * it; an employee never does.
     *
     * @param  array{document_id?: int|null, reference?: string|null, happened_on: string}  $shown
     */
    public function doneOutside(WorkforceOrder $order, ActingFor $by, string $said, array $shown, ?int $seen = null): array
    {
        return match (true) {
            $by->isAnEmployee() => ['this_cannot_happen_now'],
            trim((string) ($shown['reference'] ?? '')) === '' && ($shown['document_id'] ?? null) === null => ['show_that_it_happened'],
            default => $this->move($order, Stage::Closed, $by, 'done_outside', ['note' => $said, 'shown' => $shown], $seen),
        };
    }

    /**
     * Somebody goes, and another answers for it from now on. What an employee has goes on in the name of whoever
     * hands it over, with the rights they have, and is approved anew where it was; what runs begins again.
     */
    public function answersNow(WorkforceOrder $order, ActingFor $by, User $from, User $to, string $done, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $from, $to, $done): array {
            $isBehind = $order->on_behalf_of === (int) $from->id;
            $behalf = $order->deployment_id === null ? $to : $by->user;
            $problems = [
                ...array_keys(array_filter([
                    'this_work_is_finished' => $order->stage->isSettled(),
                    'say_what_is_done' => trim($done) === '',
                    'this_cannot_happen_now' => $by->isAnEmployee() || (int) $from->id === (int) $to->id || ($isBehind && (int) $behalf->id === (int) $from->id),
                    'this_is_not_your_work' => ! $isBehind && $order->responsible_user_id !== (int) $from->id,
                ])),
                ...$this->rules->keepsFrom(Assignee::person($to), $office, $order->needs),
                ...($isBehind ? $this->rules->keepsFrom(Assignee::person($behalf), $office, $order->needs) : []),
            ];

            if ($problems !== []) {
                return $problems;
            }

            $before = ['responsible_user_id' => $order->responsible_user_id, 'on_behalf_of' => $order->on_behalf_of];
            $order->fill([
                'responsible_user_id' => $order->responsible_user_id === (int) $from->id ? $to->id : $order->responsible_user_id, 'on_behalf_of' => $isBehind ? $behalf->id : $order->on_behalf_of,
                'approved_as' => $isBehind && $order->approved_as !== null ? self::APPROVED_NOTHING : $order->approved_as, 'lock_version' => $order->lock_version + 1,
            ])->save();
            $order->unsetRelations();
            $this->keepNote($order, WorkforceOrderNote::HANDOVER, $done, $by->actor());
            $this->onTheTrail('workforce.order.handed_on', $order, $office, $by->actor(), array_filter(array_map(
                static fn (?int $was, ?int $is): ?array => $was === $is ? null : ['before' => $was, 'after' => $is],
                array_combine(array_keys($before), $before), [$order->responsible_user_id, $order->on_behalf_of],
            )));
            $this->notices->answersNow($order, $this->taskOf($order), $office, $to, $by->user);

            if ($isBehind && $order->stage === Stage::Running && $order->deployment_id !== null) {
                return $this->halt($order, $office, $by, 'to_hand_on');
            }

            // It stood still for whoever went, and goes on with whoever is there now.
            return $this->holdsNoMore($order, $office) ? array_values(array_diff($this->release($order, $office, by: $by), ['nothing_to_do'])) : [];
        });
    }

    /**
     * The word on work that was laid by while it waited for one. A yes is kept with it, and it goes on once whoever
     * laid it by lets it; after a no it stands still for that, as it would have.
     */
    public function answeredWhileItRests(WorkforceOrder $order, User $by, bool $yes, string $why, ?string $note): array
    {
        return $this->act($order, null, function (WorkforceOffice $office) use ($order, $by, $yes, $why, $note): array {
            if ($order->awaits !== OrderMoves::APPROVAL || $order->stage->isSettled()) {
                return ['this_cannot_happen_now'];
            }

            if (! $yes) {
                return $this->put($order, $office, Stage::Blocked, Actor::platform(), $why, ['note' => $note], $by);
            }

            $order->fill(['awaits' => null, 'approved_as' => self::asItStands($order), 'lock_version' => $order->lock_version + 1])->save();

            return [];
        });
    }

    /**
     * Whoever reviews it goes, and another reviews it from now on, by the rules a reviewer is chosen by. Everything
     * else stays as it is: what was handed in waits for the word of the new one.
     */
    public function reviewsNow(WorkforceOrder $order, ActingFor $by, User|WorkforceDeployment $from, Assignee $to, string $done, ?int $seen = null): array
    {
        return $this->act($order, $seen, function (WorkforceOffice $office) use ($order, $by, $from, $to, $done): array {
            $task = $this->taskOf($order);
            $was = $order->only(['reviewer_user_id', 'reviewer_deployment_id']);
            $holder = match (true) {
                $order->deployment_id !== null => Assignee::employee(WorkforceDeployment::query()->findOrFail($order->deployment_id)),
                $task->assignee !== null => Assignee::person($task->assignee),
                default => null,
            };
            [$reviewer, $wrong] = $this->rules->reviewerOf($order, $to, $holder, $office);
            $problems = [
                ...array_keys(array_filter([
                    'this_work_is_finished' => $order->stage->isSettled(),
                    'say_what_is_done' => trim($done) === '',
                    'this_cannot_happen_now' => $by->isAnEmployee(),
                    'this_is_not_your_work' => ($from instanceof User ? $was['reviewer_user_id'] : $was['reviewer_deployment_id']) !== (int) $from->id,
                ])),
                ...$this->rules->keepsFrom($to, $office, $order->needs), ...$wrong,
            ];

            if ($problems !== []) {
                return $problems;
            }

            $order->fill(['reviewer_user_id' => $reviewer?->person?->id, 'reviewer_deployment_id' => $reviewer?->employee?->id, 'lock_version' => $order->lock_version + 1])->save();
            $order->unsetRelations();
            $this->keepNote($order, WorkforceOrderNote::REASON, $done, $by->actor());
            $this->onTheTrail('workforce.order.handed_on', $order, $office, $by->actor(), array_map(static fn (string $key): array => ['before' => $was[$key], 'after' => $order->{$key}], array_combine(array_keys($was), array_keys($was))));
            $this->notices->reviewsNow($order, $task, $office, $by->user);

            return [];
        });
    }

    /** Whether whoever acts is the person who has it, before it is handed in. */
    private function isInTheHandsOf(WorkforceOrder $order, ActingFor $by): bool
    {
        return ! $by->isAnEmployee() && $order->deployment_id === null && ! $order->stage->isSettled() && $order->stage !== Stage::InReview
            && (int) $this->taskOf($order)->assigned_to === (int) $by->user->id;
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
                Stage::Blocked => $this->put($order, $office, $for, Actor::platform(), 'stopped_on_the_board', ['note' => $order->stage_note]),
                Stage::Planned => $this->put($order, $office, $for, Actor::platform(), 'put_back_on_the_board'),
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
            $this->act($order, null, fn (WorkforceOffice $held): array => $this->holdsNoMore($order, $held) ? $this->release($order, $held) : ['nothing_to_do']) === [] && $changed++;
        }

        // Changed while something that knows no orders wrote on the board, as an older release does.
        foreach ($this->offices->upkeep(static fn (): array => Task::query()->withoutGlobalScopes()->whereIn('id', self::apart($office))->get()->all(), $office) as $task) {
            $this->inOrder($office, fn (): array => $this->follow($task, null, mayRefuse: false), static fn (): bool => true);
            $changed++;
        }

        foreach ($live([Stage::Queued->value, Stage::Waiting->value, Stage::Running->value, Stage::InReview->value, Stage::RetryScheduled->value]) as $one) {
            // What runs asks for itself at each of its steps. Nobody asks for a person who has it in hand.
            if ($one->stage === Stage::Running && $one->deployment_id !== null) {
                continue;
            }

            $order = $this->offices->upkeep(static fn (): WorkforceOrder => self::alone($one), $office);
            $isPutDown = $this->act($order, null, function (WorkforceOffice $held) use ($order): array {
                $why = $order->stage->isSettled() ? null : $this->standing->whyNot($order, $held);

                return $why !== null && OrderStanding::stops($why) && OrderMoves::may($order->stage, Stage::Blocked, Actor::platform())
                    ? $this->put($order, $held, Stage::Blocked, Actor::platform(), $why) : ['nothing_to_do'];
            }) === [];
            $changed += (int) $isPutDown;

            // Its run was asked for while nothing could begin. Asked for twice, it is one.
            if ($order->stage === Stage::Queued && $order->deployment_id !== null && in_array($this->offices->upkeep(static fn (): ?string => app(Runner::class)->seen($order)?->state, $office), [null, 'ended'], true)) {
                $this->beginAfterwards($order);
            }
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
     * somebody else there. The order follows, in the same transaction, or the page is told why it cannot. What an
     * older release wrote stands already: there the order follows, and the task goes back where nothing happened.
     *
     * @return list<string> what stands in the way, and then nothing of the change stays
     */
    public function follow(Task $task, ?User $by, bool $mayRefuse = true): array
    {
        return $this->offices->upkeep(function () use ($task, $by, $mayRefuse): array {
            $order = WorkforceOrder::query()->where('task_id', $task->id)->first();

            if ($order === null) {
                return [];
            }

            if ($mayRefuse && ! $task->isSettled() && $task->wasChanged('assigned_to') && $task->assigned_to !== null && (int) $task->assigned_to === $order->reviewer_user_id) {
                return ['the_reviewer_did_the_work'];
            }

            $order->setRelation('task', $task);
            $has = $task->assigned_deployment_id === null ? null : (int) $task->assigned_deployment_id;
            $changed = $order->deployment_id !== $has;

            // Written from here, the two agree already.
            if (! $changed && $order->stage->task() === $task->state) {
                return [];
            }

            if (($why = $order->stage->task() === $task->state ? null : $this->keepsFromFollowing($order, $task, $by)) !== null) {
                if ($mayRefuse) {
                    return [$why];
                }

                // What was finished there is finished. That somebody begins what an employee has, or what waits for an approval, did not happen.
                if (! $task->isSettled()) {
                    $changed && $this->nowWith($order, $task, null);

                    return $order->stage->isSettled() ? [] : $this->board->move($task, $order->stage->task(), null, $this->inWords($order))[1];
                }
            }

            $office = WorkforceOffice::query()->findOrFail($order->office_id);
            $actor = $by === null ? Actor::platform() : Actor::person($by);
            $leaves = $changed || $order->stage->task() !== $task->state;
            $stopping = $leaves && $order->stage === Stage::Running && $order->deployment_id !== null
                && app(Runner::class)->stop($order, ActingFor::employee($order->deployment, $order->behalf, $office, [], $order), self::CHANGED_THERE);

            if ($changed) {
                $this->nowWith($order, $task, $by);
                $this->notices->given($order, $task, $office, $by);
            }

            if ($order->stage->task() === $task->state) {
                return match (true) {
                    $order->deployment_id === null => [],
                    in_array($order->stage, [Stage::Running, Stage::InReview], true) => $stopping ? $this->put($order, $office, Stage::Stopping, $actor, 'to_hand_on', person: $by) : $this->release($order, $office, true),
                    default => $this->handedOver($order, $office, ActingFor::person($by ?? $order->behalf, $office)),
                };
            }

            if ($task->isSettled()) {
                $this->endTheParts($order, $office, $actor, $by);
            }

            [$stage, $why] = match ($task->state) {
                Task::DONE => [Stage::Closed, 'done_on_the_board'],
                Task::CANCELLED => [Stage::Cancelled, 'called_off_on_the_board'],
                Task::BLOCKED => $stopping ? [Stage::Stopping, 'to_hold_up'] : [Stage::Blocked, 'stopped_on_the_board'],
                Task::IN_PROGRESS => [Stage::Running, 'begun_on_the_board'],
                default => $stopping ? [Stage::Stopping, 'to_put_back'] : [Stage::Planned, 'put_back_on_the_board'],
            };

            return $this->put($order, $office, $stage, $actor, $why, ['note' => $task->state === Task::BLOCKED ? $task->blocked_reason : null], $by, $task);
        });
    }

    /** Why the state somebody set on the page of the task is none the work can have. */
    private function keepsFromFollowing(WorkforceOrder $order, Task $task, ?User $by): ?string
    {
        $begins = $task->state === Task::IN_PROGRESS;
        $ends = $task->state === Task::DONE;

        return match (true) {
            $begins && $task->assigned_deployment_id !== null => 'an_employee_has_this_work',
            ($begins || $ends) && $order->awaits === OrderMoves::APPROVAL => 'it_waits_for_an_approval',
            $ends && OrderGraph::openUnder($order) !== [] => 'its_parts_are_still_open',
            $ends && $order->reviewer_user_id !== null && ($by === null || ! $this->isReviewedBy($order, Actor::person($by))) => 'the_reviewer_says_whether_it_is_finished',
            default => null,
        };
    }

    /** Whoever the board says has it has the order too. */
    private function nowWith(WorkforceOrder $order, Task $task, ?User $by): void
    {
        $before = $order->deployment_id;
        $employee = $task->assigned_deployment_id === null ? null : WorkforceDeployment::query()->findOrFail($task->assigned_deployment_id);
        $order->fill(['deployment_id' => $employee?->id, 'version_id' => $employee?->version_id])->save();
        $order->unsetRelation('deployment')->unsetRelation('version');
        $this->onTheTrail('workforce.order.handed_on', $order, WorkforceOffice::query()->findOrFail($order->office_id), $by === null ? Actor::platform() : Actor::person($by), ['deployment_id' => ['before' => $before, 'after' => $order->deployment_id]]);
    }

    /** What is still open under a whole that ended elsewhere ends with it. */
    private function endTheParts(WorkforceOrder $order, WorkforceOffice $office, Actor $actor, ?User $by): void
    {
        foreach (array_reverse(OrderGraph::openUnder($order)) as $one) {
            $part = self::alone($one);
            $stopping = $part->stage === Stage::Stopping || ($part->stage === Stage::Running && $part->deployment_id !== null
                && app(Runner::class)->stop($part, ActingFor::employee($part->deployment, $part->behalf, $office, [], $part), 'to_cancel'));
            $this->put($part, $office, $stopping ? Stage::Stopping : Stage::Cancelled, $actor, $stopping ? 'to_cancel' : 'the_whole_was_called_off', person: $by);
        }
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

    private function stoodThere(OrderDraft $draft, ActingFor $by, ?Assignee $to): ?WorkforceOrder
    {
        $all = static fn () => WorkforceOrder::query()->whateverItNeeds()->where('office_id', $by->office->id);
        $key = $draft->onceAs();

        return ($key === null ? null : $all()->where('dedupe_key', $key)->first())
            // Its evidence is new, and what was made of the former one is not finished: that is where it belongs.
            ?? ($draft->about === null ? null : $all()->where('about', $draft->about)->whereNotIn('stage', Stage::settled())->orderByDesc('id')->first())
            ?? ($key !== null ? null : $all()->where('asked_by_user_id', $by->isAnEmployee() ? null : $by->user->id)->where('asked_by_deployment_id', $by->deployment?->id)->where('parent_id', $draft->parent?->id)
                ->where('deployment_id', $to?->employee?->id)->where('input_digest', OrderDraft::digest($draft->purpose, $draft->input, $draft->expects, $draft->sources))
                ->where(['priority' => $draft->priority, 'risk' => $draft->risk, 'project_id' => $draft->project, 'skill_key' => $draft->skill])
                // As words: a day that is none of the calendar is said to be one below, and not by the database.
                ->whereRaw('due_on::text is not distinct from ?', [$draft->dueOn])
                ->when($draft->department !== null, static fn ($some) => $some->where('department_id', $draft->department))
                ->whereNotIn('stage', Stage::settled())->where('created_at', '>=', now()->subSeconds(self::DOUBLE_CLICK))
                ->whereHas('task', static fn ($task) => $task->withoutGlobalScopes()->where('title', trim($draft->title))->where('assigned_to', $to?->person?->id))->first());
    }

    /** The same matter comes up once more by itself, and it presses more than before: what has not begun begins as soon as that asks for. */
    private function pressMore(WorkforceOrder $there, OrderDraft $draft, ActingFor $by, WorkforceOffice $office): void
    {
        $rank = static fn (string $priority): int => (int) array_search($priority, WorkforceOrder::PRIORITIES, true);

        if ($draft->cameFrom === null || $draft->about === null || $there->about !== $draft->about || $rank($draft->priority) <= $rank($there->priority)
            || ! in_array($there->stage, [Stage::Requested, Stage::Draft, Stage::Planned, Stage::Queued, Stage::Waiting, Stage::RetryScheduled], true)) {
            return;
        }

        $before = $there->priority;
        $there->fill(['priority' => $draft->priority, 'lock_version' => $there->lock_version + 1])->save();
        $this->onTheTrail('workforce.order.presses_more', $there, $office, Actor::platform(), ['priority' => ['before' => $before, 'after' => $draft->priority]]);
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

        foreach (OrderMoves::asks($from, $to, $order->awaits ?? ($this->isChangedSinceApproved($order) ? OrderMoves::APPROVAL : null)) as $asked) {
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

        return $given !== null && $asked !== null && $given->decided_at->startOfSecond() >= CarbonImmutable::parse($asked)->startOfSecond() && (string) $given->subject_version === (string) $order->plan_version && $this->approvals->stillGivenBy($given);
    }

    /** Whether it is the work of this employee; with `above`, or came out of work of theirs, or was asked for by them. */
    private function isTheirs(WorkforceOrder $order, int $deployment, bool $above = false): bool
    {
        return $order->deployment_id === $deployment || $order->reviewer_deployment_id === $deployment || $order->asked_by_deployment_id === $deployment
            || ($above && $order->parent?->deployment_id === $deployment);
    }

    private function isOfAnotherEmployee(WorkforceOrder $order, ActingFor $by): bool
    {
        return $by->isAnEmployee() && ! $this->isTheirs($order, (int) $by->deployment->id, above: true);
    }

    /** Whether this is the person who reviews it, and it was not done by them. */
    private function isReviewedBy(WorkforceOrder $order, Actor $actor): bool
    {
        return $actor->isPerson() && (int) $actor->id === $order->reviewer_user_id && (int) $this->taskOf($order)->assigned_to !== $order->reviewer_user_id;
    }

    /** What an approval is given for: this aim, in the hands of this employee. */
    private static function asItStands(WorkforceOrder $order): string
    {
        return $order->input_digest.':'.$order->deployment_id;
    }

    /** Whether it was approved with another aim, or for another employee. A person who takes it over acts by their own rights. */
    private function isChangedSinceApproved(WorkforceOrder $order): bool
    {
        return $order->approved_as !== null && $order->approved_as !== self::asItStands($order) && ($order->deployment_id !== null || explode(':', $order->approved_as)[0] !== $order->input_digest);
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
        $note = Redactor::string(trim((string) ($facts['note'] ?? '')));
        $said = $order->stage_note;
        $task ??= $this->taskOf($order);
        $brought = isset($facts[(string) $order->awaits]);

        if ($to === Stage::NeedsApproval || ($brought && $order->awaits === OrderMoves::APPROVAL)) {
            $order->approved_as = $to === Stage::NeedsApproval ? null : self::asItStands($order);
        }

        $order->fill([
            'stage' => $to, 'stage_reason' => $reason, 'stage_note' => $note === '' ? null : mb_substr($note, 0, 2000), 'stage_at' => now(),
            'retry_at' => $to === Stage::RetryScheduled ? $facts['retry_at'] : null,
            'awaits' => match (true) {
                $to === Stage::NeedsAnswer => OrderMoves::ANSWER,
                $to === Stage::NeedsApproval => OrderMoves::APPROVAL,
                $brought => null,
                // A question of the employee is over with its work, or once a person does it. An approval stays open until
                // it is given, whoever moves the work and wherever to: the table lets nothing go on with one open.
                $order->awaits === OrderMoves::ANSWER && ($to->isSettled() || $this->isWorkOfAPerson($order)) => null,
                default => $order->awaits,
            },
            'lock_version' => $order->lock_version + 1,
        ])->save();

        if ($note !== '' && ($note !== $said || $to === Stage::Reopened)) {
            $this->keepNote($order, match (true) {
                isset($facts['shown']) => WorkforceOrderNote::OUTSIDE,
                $reason === self::DECLINED => WorkforceOrderNote::DECLINED,
                $to === Stage::Reopened => WorkforceOrderNote::REOPENED,
                $to === Stage::NeedsAnswer => WorkforceOrderNote::QUESTION,
                $to === Stage::Closed, $reason === self::REVIEWED => WorkforceOrderNote::DONE,
                default => WorkforceOrderNote::REASON,
            }, $note, $actor, shown: $facts['shown'] ?? []);
        }

        if ($task->state !== $to->task()) {
            $before = $this->tasksTrail->of($task);
            // Looked at by its reviewer, it stays the work of whoever did it, in the words they handed it in with.
            $isReviewed = $to === Stage::Closed && $from === Stage::InReview && $this->isReviewedBy($order, $actor);
            [, $problems] = $from->isSettled()
                ? $this->board->reopen($task, $person)
                : $this->board->move($task, $to->task(), $this->whoFinished($order, $task, $isReviewed ? null : $person), $this->inWords($order), $to->task() === Task::DONE ? ['note' => $this->whatWasDone($isReviewed ? (string) $said : $note, $note, $facts)] : []);

            if ($problems !== []) {
                return $problems;
            }

            $this->trailOfOlderWork($task, $before, $person);
        }

        $this->events->tell($office, new OfficeEvent(EventType::OrderStage, $actor, deployment: $order->deployment_id, order: (int) $order->id, department: $order->department_id, facts: ['from' => $from->value, 'to' => $to->value, 'why' => $reason]));
        $this->onTheTrail('workforce.order.moved', $order, $office, $actor, ['stage' => ['before' => $from->value, 'after' => $to->value]], $reason);
        $this->notices->moved($order, $task, $office, $person);
        $this->requests->follow($office, $order, $person, $facts['acts'] ?? null, $facts['approval'] ?? null);

        if ($to === Stage::Queued) {
            $this->beginAfterwards($order);
        }

        // With the work ends the wait for every result of it that did not count.
        $to->isSettled() && app(Deliverables::class)->calledOff($order);
        $this->whatFollows($order, $office);

        // The plan it is a step of is carried on once this stands in the database.
        if ($order->project_id !== null && ! in_array($to, [Stage::Running, Stage::Waiting, Stage::Planned], true)) {
            FollowAProject::dispatch((int) $order->project_id)->afterCommit();
        }

        return [];
    }

    /** What waited for it goes on, or is told what failed before it, and the next part of the same whole gets its turn. */
    private function whatFollows(WorkforceOrder $order, WorkforceOffice $office): void
    {
        if (in_array($order->stage, [Stage::Completed, Stage::Closed, Stage::Cancelled, Stage::Failed], true)) {
            $waiting = WorkforceOrder::query()->whereIn('id', WorkforceOrderNeed::query()->where('needs_order_id', $order->id)->select('order_id'))->whereIn('stage', [Stage::Waiting->value, Stage::Blocked->value])->orderBy('id')->get();

            foreach ($waiting as $one) {
                $this->holdsNoMore($one, $office) && $this->release(self::alone($one), $office);
            }
        }

        if ($order->parent_id !== null && ! in_array($order->stage->value, Stage::underway(), true) && $order->parent?->stage->isSettled() === false) {
            $next = WorkforceOrder::query()->where('parent_id', $order->parent_id)->whereKeyNot($order->id)->where('stage', Stage::Waiting->value)->where('stage_reason', self::ITS_TURN)->orderBy('id')->first();
            $next !== null && $this->release($next, $office);
        }
    }

    /** Whether it stands only because of what it needs, for its turn, or for somebody who was gone and is there now. */
    private function holdsNoMore(WorkforceOrder $order, WorkforceOffice $office): bool
    {
        if ($order->stage === Stage::Blocked && in_array($order->stage_reason, OrderStanding::ENDS_WITH_WHO_IS_THERE, true)) {
            return $this->standing->whyNot($order, $office) === null;
        }

        return $order->awaits === null && ($order->stage === Stage::Waiting ? in_array($order->stage_reason, [self::AFTER_ANOTHER, self::ITS_TURN, OrderStanding::OFFICE_RESTS, OrderStanding::HELD], true)
            : $order->stage === Stage::Blocked && in_array($order->stage_reason, self::ENDS_WITH_WHAT_IT_NEEDS, true));
    }

    /**
     * To work with it, or to where it has to wait, by what it needs as that stands now.
     *
     * @return list<string>
     */
    private function release(WorkforceOrder $order, WorkforceOffice $office, bool $evenRunning = false, ?ActingFor $by = null, array $facts = []): array
    {
        [$to, $why] = $order->awaits !== null && ! isset($facts[$order->awaits])
            ? [$order->awaits === OrderMoves::ANSWER ? Stage::NeedsAnswer : Stage::NeedsApproval, 'still_open'] : $this->whereTo($order, $office);
        [$to, $why, $facts] = $to === Stage::Queued && ($made = $this->madeBefore($order)) !== null ? [$made[0], $made[1], $facts + $made[2]] : [$to, $why, $facts];

        if (! $evenRunning && $order->stage === $to && $order->stage_reason === $why) {
            return ['nothing_to_do'];
        }

        return $this->put($order, $office, $to, $by?->actor() ?? Actor::platform(), $why, $facts, $by === null || $by->isAnEmployee() ? null : $by->user);
    }

    /** @return array{0: Stage, 1: string|null} */
    private function whereTo(WorkforceOrder $order, WorkforceOffice $office): array
    {
        $needs = $order->waitsFor()->wherePivot('kind', '<>', WorkforceOrderNeed::WITHOUT)->get();
        $any = static fn (Closure $of): bool => $needs->contains($of);
        $isOver = static fn (WorkforceOrder $one): bool => in_array($one->stage, [Stage::Completed, Stage::Closed], true);

        return match (true) {
            $this->isChangedSinceApproved($order) => [Stage::NeedsApproval, self::CHANGED_SINCE_APPROVED],
            $any(static fn (WorkforceOrder $one): bool => $one->stage === Stage::Failed) => [Stage::Blocked, self::FAILED_BEFORE],
            $any(static fn (WorkforceOrder $one): bool => $one->stage === Stage::Cancelled) => [Stage::Blocked, self::CANCELLED_BEFORE],
            // What a person closed by hand is finished, and nothing came out of it that could be handed on.
            $any(static fn (WorkforceOrder $one): bool => $one->stage === Stage::Closed && $one->pivot->kind === 'result' && app(Deliverables::class)->passed($one) === null) => [Stage::Blocked, self::NO_RESULT_BEFORE],
            $any(static fn (WorkforceOrder $one): bool => ! $isOver($one)) => [Stage::Waiting, self::AFTER_ANOTHER],
            ($holds = $this->holdsBack($order, $office)) !== null => [Stage::Waiting, $holds],
            default => [Stage::Queued, null],
        };
    }

    /**
     * Work that was laid by with its result made is not done a second time: it goes back to whoever looks at the
     * result, and where they said yes to it meanwhile, it is finished.
     *
     * @return array{0: Stage, 1: string|null, 2: array<string, int>}|null
     */
    private function madeBefore(WorkforceOrder $order): ?array
    {
        if (! in_array($order->stage, [Stage::Paused, Stage::Blocked], true) || $order->deployment_id === null) {
            return null;
        }

        $made = WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $order->id)->orderByDesc('number')->first();

        // Of somebody else, of another aim, or before a run that came after it, it is not what this work waits for.
        if ($made === null || $made->deployment_id !== $order->deployment_id || $made->plan_version !== $order->plan_version || WorkforceRun::query()->where('order_id', $order->id)->where('id', '>', $made->run_id)->exists()) {
            return null;
        }

        return match (true) {
            $made->state === WorkforceDeliverable::IN_REVIEW => [Stage::InReview, $this->standing->wasStoppedSince($order, $made->created_at) ? self::AFTER_A_STOP : self::LOOKED_AT, []],
            // What counted before somebody opened the work again finishes nothing.
            $made->state === WorkforceDeliverable::PASSED && $made->settled_at >= $order->stage_at => [Stage::Completed, null, [OrderMoves::DELIVERABLE => (int) $made->id]],
            default => null,
        };
    }

    /** What keeps it from the queue although nothing it needs is open: its office rests, or the other parts of its whole go first. */
    private function holdsBack(WorkforceOrder $order, WorkforceOffice $office): ?string
    {
        return match (true) {
            ($rests = $this->standing->whyItRests($order, $office)) !== null => $rests,
            ! $this->hasItsTurn($order) => self::ITS_TURN,
            default => null,
        };
    }

    /** @return list<string> */
    private function goOnWith(WorkforceOrder $order, WorkforceOffice $office, ActingFor $by, array $facts = []): array
    {
        [$to, $why] = $this->whereTo($order, $office);

        // Laid by with a question or an approval still open, it comes back to where that is asked.
        if ($order->awaits !== null && $facts === []) {
            $asks = $order->awaits === OrderMoves::ANSWER ? Stage::NeedsAnswer : Stage::NeedsApproval;

            return $order->stage === $asks || ! OrderMoves::may($order->stage, $asks, $by->actor())
                ? [$order->awaits === OrderMoves::ANSWER ? 'it_waits_for_an_answer' : 'it_waits_for_an_approval']
                : $this->put($order, $office, $asks, $by->actor(), 'still_open', [], $by->user);
        }

        $made = $to === Stage::Queued ? $this->madeBefore($order) : null;

        if ($made !== null && ($standing = $this->standing->whyNot($order, $office)) !== null) {
            return [$standing];
        }

        [$to, $why, $facts] = $made === null ? [$to, $why, $facts] : [$made[0], $made[1], $facts + $made[2]];

        if (! OrderMoves::may($order->stage, $to, $by->actor()) && ! ($order->stage === Stage::Running && $to === Stage::Queued)) {
            return ['this_cannot_happen_now'];
        }

        if (($to === Stage::Queued || OrderStanding::waits($why)) && ($standing = $this->standing->whyNot($order, $office)) !== null) {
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
        // An approval that was asked for one employee is not given for another.
        if ($order->stage === Stage::NeedsApproval && $order->deployment_id !== null) {
            return $this->put($order, $office, Stage::NeedsApproval, $by->actor(), self::CHANGED_SINCE_APPROVED, person: $by->isAnEmployee() ? null : $by->user);
        }

        if (($asked = $this->askedAnew($order, $office, $by)) !== null) {
            return $asked;
        }

        $order->stage === Stage::Queued && $this->beginAfterwards($order);

        return [];
    }

    /** What was about to go on with an approval of something else waits for one of what it is now. What rests is asked when it goes on. */
    private function askedAnew(WorkforceOrder $order, WorkforceOffice $office, ActingFor $by): ?array
    {
        return $this->isChangedSinceApproved($order) && OrderMoves::goesOn($order->stage)
            ? $this->put($order, $office, Stage::NeedsApproval, $by->actor(), self::CHANGED_SINCE_APPROVED, person: $by->isAnEmployee() ? null : $by->user) : null;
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
            ! OrderMoves::may($order->stage, Stage::Cancelled, $by->actor()) => ['this_cannot_happen_now'],
            default => $this->put($order, $office, Stage::Cancelled, $by->actor(), $reason, ['note' => $note], $by->user),
        };
    }

    private function whoFinished(WorkforceOrder $order, Task $task, ?User $person): User|Assignee|null
    {
        return $order->deployment_id !== null && $order->stage === Stage::Completed ? Assignee::employee(WorkforceDeployment::query()->findOrFail($order->deployment_id))
            : $person ?? $task->assignee ?? User::query()->find($order->on_behalf_of);
    }

    /** What the board keeps of a finished piece of work: what a person said, or that a result is there. Never what was asked for. */
    private function whatWasDone(string $handedIn, string $note, array $facts): string
    {
        $result = static fn (string $locale): string => (string) __('workforce_board.result_is_there', ['number' => $facts['deliverable']], $locale);

        return match (true) {
            $handedIn !== '' => $handedIn,
            $note !== '' => $note,
            default => isset($facts['deliverable']) ? $result('ar')."\n".$result('en') : '',
        };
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
            'office_id' => $order->office_id, 'order_id' => $order->id, 'number' => $order->plan_version, 'due_on' => $order->due_on, 'why' => $why === null ? null : Redactor::string($why), ...self::by($actor),
            ...$order->only(['purpose', 'input', 'expects', 'sources', 'limits', 'input_digest']),
        ]);
    }

    /** @param  array{document_id?: int|null, reference?: string|null, happened_on?: string|null}  $shown */
    private function keepNote(WorkforceOrder $order, string $kind, string $said, Actor $actor, ?string $open = null, array $shown = []): WorkforceOrderNote
    {
        return WorkforceOrderNote::query()->create([
            'office_id' => $order->office_id, 'order_id' => $order->id, 'kind' => $kind, 'said' => mb_substr(Redactor::string(trim($said)), 0, 4000), 'open' => trim((string) $open) === '' ? null : mb_substr(Redactor::string(trim((string) $open)), 0, 4000), ...self::by($actor), ...$shown,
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

    /** Whether a reason to stop is one of the board, which moves the work itself. Any other is of somebody who holds it. */
    public static function endsIt(string $why): bool
    {
        return isset(self::HALTS[$why]) || $why === self::CHANGED_THERE;
    }

    /** Whether somebody may give work in this office, asked where a page offers it. */
    public static function mayBeGivenBy(User $person, WorkforceOffice $office): bool
    {
        return OfficesInReach::holdsFor($person, Permissions::WORKFORCE_ASSIGN, $office);
    }
}
