<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\ReviewDesk as Contract;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Work\Results;
use App\Jobs\Workforce\LookAsAReviewer;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The only writer of reviews. It asks somebody who neither made a result nor stands over or under whoever did, takes
 * what they say, and moves the work by it. A disagreement is kept as it is. What a sample finds becomes work on the
 * one board.
 *
 * An employee that looks is an AI that looked: its word is a second look and never a certificate, it ends no
 * sensitive work, and it answers to a person who is told what it saw.
 */
final readonly class ReviewDesk implements Contract
{
    /** What a review can be given with, by who gives it and how they looked. */
    private const BY_READING = 'read_by_a_person';

    public const BY_CHECKS = 'checked_again_by_an_ai';

    /** Why a look is asked for that a person wanted. */
    private const BY_HAND = 'asked_by_hand';

    public function __construct(private WhoMayReview $who, private Inspection $inspection, private OfficeEvents $events, private OfficeTrail $trail, private ReviewNotices $notices) {}

    public function ask(int $deliverable, ActingFor $by, string $kind = 'person'): array
    {
        $made = WorkforceDeliverable::query()->whateverItNeeds()->where('office_id', $by->office->id)->find($deliverable);
        $order = $made === null ? null : WorkforceOrder::query()->whateverItNeeds()->find($made->order_id);

        if ($made === null || $order === null) {
            return [null, ['result_not_found']];
        }

        $result = $this->inspection->ofResult($made, $order, $by->office, askAgain: false);
        $level = WhoLooks::stricter($this->inspection->level($made, $order, $result), $kind === 'qualified' ? 'qualified' : 'reviewer');
        $hasAFault = array_any($made->checks, static fn (array $one): bool => ! $one['passed']);

        return $this->open($made, $order, $by->office, WorkforceReview::DUE, $hasAFault ? WhoLooks::stricter($level, 'person') : $level, $hasAFault ? 'a_check_did_not_hold' : 'asked_by_its_risk', $by, $result->about);
    }

    /** Somebody looks at what is finished, because it was drawn. @return array{0: int|null, 1: list<string>} */
    public function draw(WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $kind, ?WorkforceDeployment $auditor = null): array
    {
        return $this->open($made, $order, $office, WorkforceReview::SAMPLE, 'reviewer', 'it_was_drawn', null, $kind, auditor: $auditor);
    }

    /** A person wants a second look at what counts already. Whoever asks is not the one who looks. @return array{0: int|null, 1: list<string>} */
    public function lookAgain(WorkforceDeliverable $made, WorkforceOrder $order, ActingFor $by): array
    {
        $result = $this->inspection->ofResult($made, $order, $by->office, askAgain: false);

        [$id, $problems] = $this->open($made, $order, $by->office, WorkforceReview::SAMPLE, WhoLooks::stricter($this->inspection->level($made, $order, $result), 'person'), self::BY_HAND, $by, $result->about);
        $id === null || $this->trail->write('workforce.review.asked', $by->office, WorkforceReview::query()->whateverItNeeds()->findOrFail($id), $by->user, ['deliverable' => ['before' => null, 'after' => (int) $made->id]]);

        return [$id, $problems];
    }

    /** Two results that contradict each other are laid side by side for a person. @return array{0: int|null, 1: list<string>} */
    public function thirdLook(WorkforceDeliverable $made, WorkforceDeliverable $beside, WorkforceOrder $order, WorkforceOffice $office, string $kind): array
    {
        return $this->open($made, $order, $office, WorkforceReview::THIRD_LOOK, 'person', 'two_results_contradict', null, $kind, $beside);
    }

    /**
     * What one reviewer says. Everything is asked again at this moment: who they are, what the result is by now, and
     * whether anything is in the way of their word.
     *
     * @param  array{findings?: list<array{issue: string, severity: string, said?: string|null, evidence?: list<array{kind: string, id: int|string}>, task?: bool}>, note?: string|null, qualification?: string|null, digest?: string|null}  $said
     * @return list<string> what stood in the way
     */
    public function give(WorkforceReview $review, ActingFor $by, string $verdict, array $said, int $seen, string $method = self::BY_READING): array
    {
        // Every review of an office is given one after the other, and before anything else of that work is held.
        DB::beginTransaction();

        try {
            $problems = $this->given($review, $by, $verdict, $said, $seen, $method);
        } catch (Throwable $broken) {
            DB::rollBack();

            throw $broken;
        }

        $problems === [] ? DB::commit() : DB::rollBack();
        $problems === [] && $verdict === 'cannot_say' && $this->handOn($review->refresh(), $by);

        return $problems;
    }

    /** @return list<string> */
    private function given(WorkforceReview $review, ActingFor $by, string $verdict, array $said, int $seen, string $method): array
    {
        OrderBoard::holdTheWorkOf((int) $by->office->id);
        $held = WorkforceReview::query()->where('office_id', $by->office->id)->lockForUpdate()->find($review->id);
        $made = $held === null ? null : WorkforceDeliverable::query()->whateverItNeeds()->find($held->deliverable_id);
        $order = $held === null ? null : WorkforceOrder::query()->whateverItNeeds()->find($held->order_id);

        if ($held === null || $made === null || $order === null) {
            return ['review_not_found'];
        }

        $findings = array_values(array_map(static fn (array $one): array => [
            'issue' => $one['issue'], 'severity' => $one['severity'], 'said' => trim((string) ($one['said'] ?? '')) ?: null, 'evidence' => $one['evidence'] ?? [], 'task' => $one['task'] ?? false, 'order' => null,
        ], $said['findings'] ?? []));
        $heaviest = Severity::heaviest(...array_map(static fn (array $one): Severity => Severity::from($one['severity']), $findings));
        $note = trim((string) ($said['note'] ?? '')) ?: null;
        $open = $this->faultsNotSetAside($made, $held);
        $accepts = $verdict === 'accepted';
        $kind = $by->isAnEmployee() ? KindOfWork::OTHER : $this->inspection->ofResult($made, $order, $by->office, askAgain: false)->about;

        $problems = [
            ...array_keys(array_filter([
                'it_was_given_already' => $held->state !== WorkforceReview::WAITING,
                'changed_meanwhile' => $held->lock_version !== $seen,
                'verdict_not_known' => ! in_array($verdict, WorkforceReview::VERDICTS[$held->kind], true),
                'the_result_is_another_by_now' => ($said['digest'] ?? $held->digest) !== $held->digest || $made->digest !== $held->digest,
                'the_aim_is_another_by_now' => $held->kind === WorkforceReview::DUE && $order->plan_version !== $held->plan_version,
                'it_is_still_being_handed_over' => $held->kind === WorkforceReview::DUE && $order->stage === Stage::Running,
                'issue_not_known' => array_diff(array_column($findings, 'issue'), Issues::ALL) !== [],
                'say_what_is_wrong' => in_array($verdict, ['returned', 'refused'], true) && $findings === [] && $note === null,
                'say_why' => in_array($verdict, ['this_one_holds', 'the_other_holds', 'both_stand', 'did_not', 'partly', 'cannot_say'], true) && $note === null && ! $by->isAnEmployee(),
                'accepted_with_a_heavy_fault' => $accepts && $heaviest?->sendsBack() === true,
                'a_check_still_does_not_hold' => $accepts && $open !== [],
                'say_your_qualification' => $held->level === 'qualified' && $held->kind === WorkforceReview::DUE && trim((string) ($said['qualification'] ?? '')) === '',
            ])),
            ...($held->kind === WorkforceReview::OUTCOME ? $this->keepsFromTheOutcome($by, $made, $order) : ($by->isAnEmployee()
                ? $this->who->keepsEmployee($by->deployment, $made, $order, $by->office, $held->level)
                : $this->who->keepsFrom($held, $by->user, $made, $order, $by->office, $kind))),
        ];

        if ($problems !== []) {
            return array_values(array_unique($problems));
        }

        $findings = $this->intoWork($findings, $held, $made, $order, $by);
        $held->fill([
            'state' => WorkforceReview::GIVEN, 'verdict' => $verdict, 'severity' => $heaviest?->value, 'findings' => $findings, 'said' => $note, 'method' => $method, 'given_at' => now(),
            'reviewer_user_id' => $by->isAnEmployee() ? null : $by->user->id, 'reviewer_deployment_id' => $by->deployment?->id, 'reviewer_version_id' => $by->deployment?->version_id,
            'answers_to' => $by->isAnEmployee() ? ($held->answers_to ?? $by->user->id) : null, 'qualification' => $held->level === 'qualified' ? trim((string) ($said['qualification'] ?? '')) ?: null : null,
            'asked_for_it' => ! $by->isAnEmployee() && $this->who->tooNear($by->user, $made, $order, WhoMayReview::besideIn($held)) !== [], 'lock_version' => $held->lock_version + 1,
        ])->save();

        $this->events->tell($by->office, new OfficeEvent(EventType::ReviewGiven, $by->actor(), deployment: $made->deployment_id, order: $order->id, run: $made->run_id, facts: ['review' => (int) $held->id, 'deliverable' => (int) $made->id, 'verdict' => $verdict]));
        $by->isAnEmployee() || $this->trail->write('workforce.review.given', $by->office, $held, $by->user, ['verdict' => ['before' => null, 'after' => $verdict], 'severity' => ['before' => null, 'after' => $heaviest?->value]]);

        $settles = $held->kind === WorkforceReview::DUE && $verdict !== 'cannot_say';

        return $settles ? app(Results::class)->settle((int) $made->id, ['accepted' => 'passed', 'returned' => 'sent_back', 'refused' => 'refused'][$verdict], $by, $note ?? self::inOneLine($findings)) : [];
    }

    /**
     * Put a fault aside with a reason, so that the result can be accepted all the same. It lets a result count inside
     * the platform and opens nothing else; what guards a company, a right, the law or a figure nobody puts aside.
     *
     * @param  list<string>  $checks
     * @return list<string>
     */
    public function setAside(WorkforceReview $review, User $by, array $checks, string $why, int $seen): array
    {
        return DB::transaction(function () use ($review, $by, $checks, $why, $seen): array {
            $held = WorkforceReview::query()->lockForUpdate()->findOrFail($review->id);
            $office = WorkforceOffice::query()->findOrFail($held->office_id);
            $made = WorkforceDeliverable::query()->findOrFail($held->deliverable_id);
            $order = WorkforceOrder::query()->whateverItNeeds()->findOrFail($held->order_id);
            $faults = array_column(array_filter($made->checks, static fn (array $one): bool => ! $one['passed']), 'key');
            $problems = [
                ...array_keys(array_filter([
                    'it_was_given_already' => $held->state !== WorkforceReview::WAITING || $held->kind !== WorkforceReview::DUE,
                    'changed_meanwhile' => $held->lock_version !== $seen,
                    'not_yours_to_set_aside' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_GOVERN, $office),
                    'this_check_holds' => $checks === [] || array_diff($checks, $faults) !== [],
                    'this_is_never_set_aside' => array_any($checks, static fn (string $one): bool => ! CheckList::mayBeSetAside($one)),
                    'say_why' => trim($why) === '',
                ])),
                ...$this->who->keepsPerson($by, $made, $order, $office, evenIfAlone: true),
            ];

            if ($problems !== []) {
                return array_values(array_unique($problems));
            }

            $held->fill(['set_aside' => array_values(array_unique([...$held->set_aside, ...$checks])), 'set_aside_why' => trim($why), 'set_aside_by' => $by->id, 'set_aside_at' => now(), 'lock_version' => $held->lock_version + 1])->save();
            $this->trail->write('workforce.review.set_aside', $office, $held, $by, ['checks' => ['before' => null, 'after' => implode(', ', $held->set_aside)]]);

            return [];
        });
    }

    /**
     * What came of finished work, as a person says it. It says what happened and not that the work was the reason.
     *
     * @return array{0: WorkforceReview|null, 1: list<string>}
     */
    public function outcome(WorkforceOrder $order, ActingFor $by, string $verdict, string $note, array $evidence = []): array
    {
        $made = WorkforceDeliverable::query()->where('order_id', $order->id)->where('state', WorkforceDeliverable::PASSED)->orderByDesc('number')->first();

        if ($made === null) {
            return [null, ['no_result_counts_yet']];
        }

        DB::beginTransaction();

        try {
            [$id, $problems] = $this->open($made, $order, $by->office, WorkforceReview::OUTCOME, 'person', 'what_came_of_it', $by, KindOfWork::OTHER, reviewer: $by->user);
            $review = $id === null ? null : WorkforceReview::query()->find($id);
            $findings = $evidence === [] ? [] : [['issue' => Issues::UNCLEAR, 'severity' => 'note', 'evidence' => $evidence]];
            $problems = $review === null ? ($problems ?: ['review_not_found']) : $this->given($review, $by, $verdict, ['note' => $note, 'findings' => $findings], $review->lock_version, self::BY_READING);
        } catch (Throwable $broken) {
            DB::rollBack();

            throw $broken;
        }

        // Said whole or not at all: nothing waits for somebody who was refused.
        $problems === [] ? DB::commit() : DB::rollBack();

        return $problems === [] ? [$review->refresh(), []] : [null, $problems];
    }

    /** The faults of a result nobody put aside. @return list<string> */
    public function faultsNotSetAside(WorkforceDeliverable $made, WorkforceReview $review): array
    {
        $faults = array_column(array_filter($made->checks, static fn (array $one): bool => ! $one['passed']), 'key');

        return $review->kind === WorkforceReview::DUE ? array_values(array_diff($faults, $review->set_aside)) : [];
    }

    public function withdraw(array $deliverables): int
    {
        return $deliverables === [] ? 0 : WorkforceReview::query()->whateverItNeeds()->whereIn('deliverable_id', $deliverables)->where('state', WorkforceReview::WAITING)->where('kind', WorkforceReview::DUE)
            ->update(['state' => WorkforceReview::WITHDRAWN, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
    }

    /** What is waiting for a result that was replaced, called off or decided otherwise is taken back. */
    public function tidy(WorkforceOffice $office): int
    {
        $stale = WorkforceReview::query()->whateverItNeeds()->where('office_id', $office->id)->where('state', WorkforceReview::WAITING)->where('kind', WorkforceReview::DUE)
            ->whereHas('deliverable', static fn ($made) => $made->whateverItNeeds()->where('state', '<>', WorkforceDeliverable::IN_REVIEW)->where('state', '<>', WorkforceDeliverable::MADE))->get();

        return $stale->each(static fn (WorkforceReview $one) => $one->fill(['state' => WorkforceReview::WITHDRAWN, 'lock_version' => $one->lock_version + 1])->save())->count();
    }

    /**
     * A look that waits for somebody who is gone, holds the right no more, or is an employee that did not come to it,
     * is asked of a person who may.
     */
    public function handOver(WorkforceReview $review, WorkforceOffice $office): bool
    {
        return DB::transaction(function () use ($review, $office): bool {
            OrderBoard::holdTheWorkOf((int) $office->id);
            $held = WorkforceReview::query()->whateverItNeeds()->where('state', WorkforceReview::WAITING)->lockForUpdate()->find($review->id);
            $made = $held === null ? null : WorkforceDeliverable::query()->whateverItNeeds()->find($held->deliverable_id);
            $order = $held === null ? null : WorkforceOrder::query()->whateverItNeeds()->find($held->order_id);

            if ($made === null || $order === null) {
                return false;
            }

            $kind = $this->inspection->ofResult($made, $order, $office, askAgain: false)->about;
            $now = $held->reviewer_user_id === null ? null : OfficesInReach::person($held->reviewer_user_id, (int) $office->id);

            if ($now !== null && $this->who->keepsFrom($held, $now, $made, $order, $office, $kind) === []) {
                return false;
            }

            [$person, , $alone] = $this->who->choose($made, $order, $office, WhoLooks::stricter($held->level, 'person'), $kind, WhoMayReview::besideIn($held), self::whoCouldNotSay($made, $held->kind, $held->beside_id));

            if ($person === null) {
                return false;
            }

            $held->fill(['reviewer_user_id' => $person->id, 'reviewer_deployment_id' => null, 'answers_to' => null, 'asked_for_it' => $alone, 'lock_version' => $held->lock_version + 1])->save();
            $this->notices->waits($held, $order, $office, null);

            return true;
        });
    }

    /** @return array{0: int|null, 1: list<string>} */
    private function open(WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, string $as, string $level, string $why, ?ActingFor $by, string $kind, ?WorkforceDeliverable $beside = null, ?User $reviewer = null, ?WorkforceDeployment $auditor = null): array
    {
        return DB::transaction(function () use ($made, $order, $office, $as, $level, $why, $by, $kind, $beside, $reviewer, $auditor): array {
            OrderBoard::holdTheWorkOf((int) $office->id);
            $there = WorkforceReview::query()->whateverItNeeds()->where('deliverable_id', $made->id)->where('kind', $as)->where('beside_id', $beside?->id)->where('state', WorkforceReview::WAITING)->value('id');

            if ($there !== null) {
                return [(int) $there, []];
            }

            $mayLook = $auditor !== null && $auditor->responsible_user_id !== null && $this->who->keepsEmployee($auditor, $made, $order, $office, $level) === [];
            [$person, $employee, $alone] = match (true) {
                $reviewer !== null => [$reviewer, null, false],
                $mayLook => [null, $auditor, false],
                default => $this->who->choose($made, $order, $office, $level, $kind, $beside, [...self::whoCouldNotSay($made, $as, $beside?->id), ...($why === self::BY_HAND ? [(int) $by?->user->id] : [])]),
            };

            if ($person === null && $employee === null) {
                return [null, [$level === 'qualified' ? 'nobody_qualified_can_look_at_it' : 'nobody_can_look_at_it']];
            }

            $review = WorkforceReview::query()->create([
                'office_id' => $office->id, 'order_id' => $order->id, 'deliverable_id' => $made->id, 'beside_id' => $beside?->id, 'kind' => $as, 'level' => $level, 'why' => $why,
                'asked_by_user_id' => $by === null || $by->isAnEmployee() ? null : $by->user->id, 'asked_by_deployment_id' => $by?->deployment?->id,
                'reviewer_user_id' => $person?->id, 'reviewer_deployment_id' => $employee?->id, 'answers_to' => $employee === null ? null : $this->answersTo($employee, $made, $order, $office), 'asked_for_it' => $alone,
                'needs' => array_values(array_unique([...$made->needs, ...($beside->needs ?? [])])), 'digest' => $made->digest, 'plan_version' => $made->plan_version, 'worker_id' => $made->deployment_id, 'worker_version_id' => $made->version_id,
            ]);
            $this->events->tell($office, new OfficeEvent(EventType::ReviewAsked, $by?->actor() ?? Actor::platform(), deployment: $made->deployment_id, order: $order->id, run: $made->run_id,
                facts: ['review' => (int) $review->id, 'deliverable' => (int) $made->id, 'kind' => $as]));

            if ($employee !== null) {
                LookAsAReviewer::dispatch((int) $review->id)->afterCommit();
            } elseif ($as !== WorkforceReview::OUTCOME) {
                $this->notices->waits($review, $order, $office, $by === null || $by->isAnEmployee() ? null : $by->user);
            }

            return [(int) $review->id, []];
        });
    }

    /** What an AI could not say, or a person did not want to, is asked of a person who has not looked yet. */
    private function handOn(WorkforceReview $review, ActingFor $by): void
    {
        if ($review->kind === WorkforceReview::OUTCOME) {
            return;
        }

        $made = WorkforceDeliverable::query()->whateverItNeeds()->findOrFail($review->deliverable_id);
        $order = WorkforceOrder::query()->whateverItNeeds()->findOrFail($review->order_id);
        $beside = WhoMayReview::besideIn($review);
        $kind = $this->inspection->ofResult($made, $order, $by->office, askAgain: false)->about;
        [$next, $problems] = $this->open($made, $order, $by->office, $review->kind, WhoLooks::stricter($review->level, 'person'), 'the_one_before_could_not_say', $by, $kind, $beside);

        if ($next !== null && $review->kind === WorkforceReview::DUE) {
            $made->fill(['review_id' => $next])->save();
        } elseif ($problems !== []) {
            // Nobody else is there: it waits on the page of the office, and work that needs it says so.
            $order->stage === Stage::InReview && app(OrderBoard::class)->move($order, Stage::Blocked, Actor::platform(), $problems[0]);
        }
    }

    /** @return list<int> people who looked at this result for the same reason and could not say */
    private static function whoCouldNotSay(WorkforceDeliverable $made, string $as, ?int $beside): array
    {
        return WorkforceReview::query()->whateverItNeeds()->where('deliverable_id', $made->id)->where('kind', $as)->where('beside_id', $beside)->where('verdict', 'cannot_say')->whereNotNull('reviewer_user_id')->pluck('reviewer_user_id')->map(intval(...))->all();
    }

    /**
     * Each finding that is to be followed up becomes a piece of work on the board, once for the same thing. It is given
     * by whoever looked, and where they may not give work, by somebody who answers for it and may; that person is told.
     * Where nobody may, the finding says so.
     *
     * @param  list<array<string, mixed>>  $findings
     * @return list<array<string, mixed>>
     */
    private function intoWork(array $findings, WorkforceReview $review, WorkforceDeliverable $made, WorkforceOrder $order, ActingFor $by): array
    {
        return array_map(function (array $one) use ($review, $made, $order, $by): array {
            $heavy = Severity::from($one['severity'])->sendsBack();

            // What goes back is mended where it was made. Only what was finished needs work of its own.
            if (($review->kind !== WorkforceReview::DUE && ($heavy || $one['task'])) === false) {
                return $one;
            }

            $worker = $made->deployment;
            $person = $this->whoGivesWork($review, $made, $order, $by);
            $foundBy = $person !== null && ! $by->isAnEmployee() && (int) $person->id !== (int) $by->user->id ? (string) __('workforce_quality.finding_task.found_by', ['who' => $by->user->name], $person->locale ?? 'ar') : null;
            $title = __('workforce_quality.finding_task.title', ['issue' => __('workforce_quality.issues.'.$one['issue'], locale: $person->locale ?? 'ar'), 'title' => (string) $order->task()->withoutGlobalScopes()->value('title')], $person->locale ?? 'ar');
            $given = $person === null ? null : app(OrderBoard::class)->give(new OrderDraft(
                title: mb_substr((string) $title, 0, 255), purpose: (string) __('workforce_quality.finding_task.purpose', locale: $person->locale ?? 'ar'),
                to: $worker !== null && $worker->isAtWork() ? Assignee::employee($worker) : null, kind: 'follow_up', detail: implode("\n", array_filter([$one['said'], $foundBy])) ?: null,
                responsible: $worker?->responsible_user_id, expects: ['result' => (string) __('workforce_quality.finding_task.result', locale: $person->locale ?? 'ar')],
                sources: [['type' => 'workforce_deliverable', 'id' => (int) $made->id, 'version' => (string) $made->number], ['type' => 'workforce_review', 'id' => (int) $review->id]], priority: $one['severity'] === Severity::Critical->value ? 'urgent' : ($heavy ? 'high' : 'normal'),
                risk: 'routine', needs: $made->needs, about: 'finding:'.$made->id.':'.$one['issue'], evidence: hash('sha256', $made->digest.$one['issue'].($one['said'] ?? '')), begins: false,
            ), ActingFor::person($person, $by->office));

            $isGiven = $given?->order !== null;
            // Whoever looked knows it. Whoever it was given in the name of, or answers for the worker, does not yet.
            $this->notices->found($review, $order, $by->office, $isGiven ? (int) $person->id : $worker?->responsible_user_id, $by->isAnEmployee() ? null : $by->user);

            return ['order' => $isGiven ? (int) $given->order->id : null, 'not_given' => $isGiven ? null : ($given->problems[0] ?? 'nobody_to_give_it')] + $one;
        }, $findings);
    }

    /** Whoever looked or an employee that looked reports to, or else whoever answers for the worker or the work. */
    private function whoGivesWork(WorkforceReview $review, WorkforceDeliverable $made, WorkforceOrder $order, ActingFor $by): ?User
    {
        $people = array_unique(array_filter([$by->isAnEmployee() ? $review->answers_to : (int) $by->user->id, $made->deployment?->responsible_user_id, $order->responsible_user_id]));

        foreach ($people as $one) {
            $person = OfficesInReach::person((int) $one, (int) $by->office->id);

            if ($person !== null && array_all([Permissions::WORKFORCE_ASSIGN, ...$made->needs], static fn (string $right): bool => OfficesInReach::holdsFor($person, $right, $by->office))) {
                return $person;
            }
        }

        return null;
    }

    /**
     * To whom an employee that looks reports: whoever answers for it, unless they gave the work or lead whoever made
     * it, and then the first person who may look at it in their place.
     */
    private function answersTo(WorkforceDeployment $reviewer, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office): ?int
    {
        $own = OfficesInReach::person($reviewer->responsible_user_id, (int) $office->id);

        if ($own !== null && $this->who->keepsPerson($own, $made, $order, $office) === []) {
            return (int) $own->id;
        }

        [$person] = $this->who->choose($made, $order, $office, 'person');

        return $person === null ? $reviewer->responsible_user_id : (int) $person->id;
    }

    /** @return list<string> */
    private function keepsFromTheOutcome(ActingFor $by, WorkforceDeliverable $made, WorkforceOrder $order): array
    {
        $isTheirs = $this->who->askedForIt($by->user, $order) || (int) $order->responsible_user_id === (int) $by->user->id || OfficesInReach::holdsFor($by->user, Permissions::WORKFORCE_REVIEW, $by->office);

        return array_keys(array_filter([
            'only_a_person_may' => $by->isAnEmployee(),
            'may_not_review' => ! $isTheirs,
            'it_is_not_finished' => ! in_array($order->stage, [Stage::Completed, Stage::Closed], true),
        ]));
    }

    private static function inOneLine(array $findings): ?string
    {
        $said = array_filter(array_map(static fn (array $one): string => (string) ($one['said'] ?? __('workforce_quality.issues.'.$one['issue'], locale: 'ar')), $findings));

        return $said === [] ? null : mb_substr(implode("\n", $said), 0, 4000);
    }
}
