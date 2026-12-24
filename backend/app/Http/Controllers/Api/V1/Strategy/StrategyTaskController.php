<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy;

use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\Task;
use App\Models\User;
use App\Providers\Strategy\WorkOfTheCenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The work of the center in one company, for whoever does it or gives it out.
 *
 * It is the one task board, seen without the permission of the compliance center, which its own pages ask
 * for. Whoever holds a task says how it goes; everything else takes what giving that kind takes.
 */
final class StrategyTaskController extends Controller
{
    private const WORDS = 'strategy_bridges';

    public function __construct(private readonly TaskBoard $board, private readonly TaskTrail $trail) {}

    public function index(Request $request, int $entity): JsonResponse
    {
        $asked = $request->validate([
            'whose' => ['sometimes', Rule::in(['mine', 'nobody', 'all'])],
            'state' => ['sometimes', Rule::in(['live', 'settled', 'all'])],
        ]);
        $reader = $this->reader($request);
        $page = $this->of($entity, $reader)->with(['assignee', 'subject'])
            ->when(($asked['whose'] ?? 'all') === 'mine', static fn (Builder $some): Builder => $some->where('assigned_to', $reader->id))
            ->when(($asked['whose'] ?? 'all') === 'nobody', static fn (Builder $some): Builder => $some->whereNull('assigned_to'))
            ->when(($asked['state'] ?? 'live') === 'live', static fn (Builder $some): Builder => $some->whereIn('state', Task::LIVE))
            ->when(($asked['state'] ?? 'live') === 'settled', static fn (Builder $some): Builder => $some->whereIn('state', Task::SETTLED))
            ->orderByRaw('target_on nulls last')->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => array_map(static fn (Task $task): array => self::told($task, $reader), $page->items()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()],
        ]);
    }

    /** Say how the work goes: begun, held up and why, done and with what, or no longer needed. */
    public function update(Request $request, int $entity, int $task): JsonResponse
    {
        $reader = $this->reader($request);
        $held = $this->found($entity, $task, $reader);
        $gives = $this->gives($held, $reader);
        abort_unless($gives || (int) $held->assigned_to === (int) $reader->id, 403, 'This work is somebody else\'s.');

        $said = $request->validate([
            'state' => ['required_without:target_on', Rule::in(Task::STATES)],
            'reason' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:2000'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        // Calling work off, or moving the day it was promised for, is for whoever gave it.
        if (! $gives && (($said['state'] ?? null) === Task::CANCELLED || array_key_exists('target_on', $said))) {
            return Refusal::because(['only_whoever_gives_it_may'], self::WORDS);
        }

        $before = $this->trail->of($held);
        $problems = [];

        if (isset($said['state'])) {
            [$moved, $problems] = $this->board->move($held, $said['state'], $reader, $said['reason'] ?? null, isset($said['note']) ? ['note' => $said['note']] : []);
            $held = $moved ?? $held;
        }

        if ($problems === [] && array_key_exists('target_on', $said)) {
            [$moved, $problems] = $this->board->setTarget($held, $said['target_on']);
            $held = $moved ?? $held;
        }

        if ($problems !== []) {
            return Refusal::because($problems, self::WORDS);
        }

        $this->trail->changed($held, $before, $reader);

        return response()->json(['data' => self::told($held->fresh(['assignee']) ?? $held, $reader)]);
    }

    /** Who could do it: people who reach this company and may see work of its kind. */
    public function people(Request $request, int $entity, int $task): JsonResponse
    {
        $held = $this->found($entity, $task, $this->reader($request));
        abort_unless($this->gives($held, $this->reader($request)), 403, 'You do not have permission to give this work to somebody.');

        return response()->json(['data' => WorkHolder::listed(WorkHolder::people($entity, null, (string) $held->kind))]);
    }

    public function assign(Request $request, int $entity, int $task): JsonResponse
    {
        $reader = $this->reader($request);
        $held = $this->found($entity, $task, $reader);
        abort_unless($this->gives($held, $reader), 403, 'You do not have permission to give this work to somebody.');
        $to = User::query()->find((int) $request->validate(['assigned_to' => ['required', 'integer']])['assigned_to']);

        // Somebody who could not hold it and somebody who is not there are told in the same words.
        if (! $to instanceof User || WorkHolder::problems($to, $entity, null, (string) $held->kind) !== []) {
            return Refusal::because(['this_person_cannot_hold_it'], self::WORDS);
        }

        $before = $this->trail->of($held);
        [$given, $problems] = $this->board->assign($held, $to, $reader);

        if ($problems !== [] || ! $given instanceof Task) {
            return Refusal::because($problems, self::WORDS);
        }

        $this->trail->changed($given, $before, $reader, 'legal.task.assigned');

        return response()->json(['data' => self::told($given->fresh(['assignee']) ?? $given, $reader)]);
    }

    /** @return Builder<Task> */
    private function of(int $entity, User $reader): Builder
    {
        return WorkOfTheCenter::readableTo(Task::query(), $reader)->where('legal_entity_id', $entity);
    }

    private function found(int $entity, int $task, User $reader): Task
    {
        return $this->of($entity, $reader)->findOrFail($task);
    }

    private function gives(Task $task, User $reader): bool
    {
        return $reader->hasPermission(WorkHolder::givenWith((string) $task->kind));
    }

    private function reader(Request $request): User
    {
        $reader = $request->user();
        abort_unless($reader instanceof User, 401);

        return $reader;
    }

    /** @return array<string, mixed> */
    private static function told(Task $task, User $reader): array
    {
        $kind = TaskSubjects::called((string) $task->kind);
        $gives = $reader->hasPermission(WorkHolder::givenWith((string) $task->kind));
        $isMine = (int) $task->assigned_to === (int) $reader->id;

        return [
            'id' => (int) $task->id,
            'kind' => (string) $task->kind, 'kind_label' => $kind['en'], 'kind_label_ar' => $kind['ar'],
            'title' => (string) $task->title, 'detail' => $task->detail,
            'state' => (string) $task->state, 'blocked_reason' => $task->blocked_reason,
            'record_id' => (int) $task->subject_id, 'link' => WorkOfTheCenter::pageOf($task),
            'assigned_to' => $task->assigned_to === null ? null : (int) $task->assigned_to, 'assignee_name' => $task->assignee?->name,
            'is_mine' => $isMine, 'target_on' => $task->target_on?->toDateString(),
            'completed_at' => $task->completed_at?->toIso8601String(), 'completion_note' => $task->completion_note,
            // What finishing it will ask for, so that a client asks first.
            'closes_on_evidence' => TaskBoard::closesOnEvidence($task),
            'may_say_how_it_goes' => ! $task->isSettled() && ($isMine || $gives), 'may_give' => ! $task->isSettled() && $gives,
        ];
    }
}
