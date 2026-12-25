<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\Governance\ApprovalCenter;
use App\Domain\Workforce\Who;
use App\Models\Approval;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * All the work of an office as one: what was given here, and what the law and the strategy of its company ask for.
 * Every order stands on a task, so the board of tasks is the whole of it, and nothing is listed twice.
 *
 * Where a task has an order here, the order says how it stands; where it has none, the task itself does.
 */
final readonly class WorkOfAnOffice
{
    /** What a reader wants to know of work: the stages of an order, and the states of a task without one. */
    public const PARTS = [
        'now' => [['running', 'in_review', 'stopping'], [Task::IN_PROGRESS]],
        'held_up' => [['needs_answer', 'needs_approval', 'blocked', 'paused', 'failed'], [Task::BLOCKED]],
        'next' => [['requested', 'draft', 'planned', 'queued', 'waiting', 'retry_scheduled', 'reopened'], [Task::OPEN]],
        'done' => [['completed', 'closed'], [Task::DONE]],
    ];

    /** Together: whatever is not at its end. */
    public const OPEN = ['now', 'held_up', 'next'];

    public function __construct(private ApprovalCenter $approvals) {}

    /**
     * What the reader may see on the board of the company of this office. A group has only what was given in it.
     *
     * @return Builder<Task>
     */
    public function of(WorkforceOffice $office, User $reader): Builder
    {
        $every = static fn (): Builder => WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds();

        return Task::query()->where(static fn (Builder $any): Builder => $any->where('workforce_office_id', $office->id)
            ->when(! $office->isOfAGroup(), static fn (Builder $or): Builder => $or->orWhere('legal_entity_id', $office->legal_entity_id)))
            ->whereNotIn('kind', app(TaskSubjects::class)->closedTo($reader))
            // Work of a personal assistant and of a meeting is seen by whom it is told to and counted for nobody else.
            ->whereNotIn('tasks.id', $every()->where(static fn (Builder $some): Builder => $some->whereNotNull('private_to')->orWhereNotNull('meeting_id'))->whereNotIn('id', $every()->seenBy($reader)->select('id'))->select('task_id'))
            ->when(! $reader->hasPermission(Permissions::LEGAL_VIEW), static fn (Builder $some): Builder => $some->where('kind', 'like', '%.%'));
    }

    /**
     * @param  Builder<Task>  $work
     * @param  list<string>  $parts  of {@see PARTS}
     * @return Builder<Task>
     */
    public function standing(Builder $work, WorkforceOffice $office, array $parts): Builder
    {
        $stages = array_merge(...array_map(static fn (string $one): array => self::PARTS[$one][0], $parts));
        $states = array_merge(...array_map(static fn (string $one): array => self::PARTS[$one][1], $parts));

        return $work->where(static fn (Builder $any): Builder => $any->whereIn('tasks.id', self::orders($office)->whereIn('stage', $stages)->select('task_id'))
            ->orWhere(static fn (Builder $older): Builder => $older->whereIn('tasks.state', $states)->whereNotIn('tasks.id', self::orders($office)->select('task_id'))));
    }

    /**
     * @param  Builder<Task>  $work
     * @param  array<string, mixed>  $by  `from, given, who, department, role, entity, words`, as the request checked it
     * @return Builder<Task>
     */
    public function narrowed(Builder $work, WorkforceOffice $office, User $reader, array $by): Builder
    {
        $given = static fn (\Closure $of): Builder => $work->whereIn('tasks.id', $of(self::orders($office))->select('task_id'));

        match ($by['from'] ?? null) {
            'law' => $work->where(static fn (Builder $any): Builder => $any->whereNull('kind')->orWhere('kind', 'not like', '%.%')),
            null => null,
            default => $work->where('kind', 'like', $by['from'].'.%'),
        };
        match ($by['given'] ?? null) {
            'yes' => $work->whereNotNull('workforce_office_id'),
            'no' => $work->whereNull('workforce_office_id'),
            default => null,
        };
        isset($by['department']) && $given(static fn (Builder $one): Builder => $one->where('department_id', $by['department']));
        isset($by['role']) && $given(static fn (Builder $one): Builder => $one->whereHas('deployment.employee', static fn (Builder $who): Builder => $who->where('template_key', $by['role'])));
        isset($by['entity']) && $work->where(static fn (Builder $any): Builder => $any->where('legal_entity_id', $by['entity'])
            ->orWhereIn('tasks.id', self::orders($office)->whereJsonContains('input->companies', (int) $by['entity'])->select('task_id')));
        isset($by['who']) && self::whoHasIt($work, $office, $by['who'], $reader);

        $words = trim((string) ($by['words'] ?? ''));

        return $words === '' ? $work : $work->where(static fn (Builder $any): Builder => $any
            ->whereIn('tasks.id', OrderList::saying(self::orders($office), mb_strtolower(Folded::text($words)), $reader)->select('task_id'))
            // What another center calls it. A record kept from this reader is not found by its words.
            ->orWhere(static fn (Builder $older): Builder => WorkIsAbout::to($reader)->among($older->where('title', 'ilike', '%'.addcslashes($words, '%_\\').'%'))));
    }

    /**
     * What waits for this reader here, by what is asked of them. One piece of work stands in one of them.
     *
     * @return array<string, Builder<Task>>
     */
    public function waitingFor(User $reader, WorkforceOffice $office): array
    {
        $asked = OrderList::waitingFor($reader);
        $ids = static fn (string $what): array => (clone $asked[$what])->where('workforce_orders.office_id', $office->id)->pluck('task_id')->all();
        $order = (new WorkforceOrder)->getMorphClass();
        $approvals = array_map(static fn (Approval $one): int => (int) $one->subject_id, array_filter($this->approvals->waitingFor($reader, $office, true), static fn (Approval $one): bool => $one->subject_type === $order));
        $found = ['asks_you' => $ids('asks_you'), 'to_approve' => self::orders($office)->whereKey($approvals)->pluck('task_id')->all(), 'to_review' => $ids('to_review'), 'stands_still' => $ids('stands_still')];
        $theirs = $this->standing($this->of($office, $reader), $office, self::OPEN)->where('assigned_to', $reader->id)
            // Asked of somebody else, it is not with them now.
            ->whereNotIn('tasks.id', self::orders($office)->whereIn('stage', [Stage::NeedsAnswer->value, Stage::InReview->value])->select('task_id'))
            ->whereNotIn('tasks.id', array_merge(...array_values($found)));
        $told = [];
        $before = [];

        foreach ($found as $what => $tasks) {
            $told[$what] = $this->of($office, $reader)->whereIn('tasks.id', array_diff($tasks, $before));
            $before = [...$before, ...$tasks];
        }

        return array_slice($told, 0, 3, true) + ['yours' => $theirs] + $told;
    }

    /**
     * @param  Builder<Task>  $work
     * @return Builder<Task>
     */
    public static function inOrder(Builder $work, string $sort = 'due'): Builder
    {
        return match ($sort) {
            'newest' => $work->orderByDesc('tasks.id'),
            'ended' => $work->orderByRaw('coalesce(completed_at, tasks.updated_at) desc')->orderByDesc('tasks.id'),
            default => $work->orderByRaw('target_on nulls last')->orderByDesc('tasks.id'),
        };
    }

    /** @return Builder<WorkforceOrder> */
    private static function orders(WorkforceOffice $office): Builder
    {
        return WorkforceOrder::query()->where('workforce_orders.office_id', $office->id);
    }

    /** @param  Builder<Task>  $work */
    private static function whoHasIt(Builder $work, WorkforceOffice $office, string $who, User $reader): void
    {
        $named = Who::read($who === 'me' ? 'u'.$reader->id : $who);

        match (true) {
            $who === 'nobody' => $work->whereNull('assigned_to')->whereNotIn('tasks.id', self::orders($office)->whereNotNull('deployment_id')->select('task_id')),
            $named === null => $work->whereRaw('1 = 0'),
            $named[0] === 'employee' => $work->whereIn('tasks.id', self::orders($office)->where('deployment_id', $named[1])->select('task_id')),
            default => $work->where('assigned_to', $named[1]),
        };
    }
}
