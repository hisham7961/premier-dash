<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy;

use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WhoHasIt;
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
        $isNobodys = ($asked['whose'] ?? 'all') === 'nobody';
        // Work in the name of somebody who can no longer do it is nobody's, whatever name stands on it.
        $left = $isNobodys ? WorkOfTheCenter::leftBehind($this->of($entity, $reader)) : [];
        $page = $this->of($entity, $reader)->with(['assignee', 'subject'])
            ->when(($asked['whose'] ?? 'all') === 'mine', static fn (Builder $some): Builder => $some->where('assigned_to', $reader->id))
            ->when($isNobodys, static fn (Builder $some): Builder => $some->where(static fn (Builder $either): Builder => $either->where(static fn (Builder $free): Builder => $free->heldByNobody())->orWhereIn('id', $left)))
            ->when(($asked['state'] ?? 'live') === 'live', static fn (Builder $some): Builder => $some->whereIn('state', Task::LIVE))
            ->when(($asked['state'] ?? 'live') === 'settled', static fn (Builder $some): Builder => $some->whereIn('state', Task::SETTLED))
            ->orderByRaw('target_on nulls last')->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => self::toldAll($page->items(), $reader),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()],
        ]);
    }

    /** Say how the work goes: begun, held up and why, done and with what, or no longer needed. */
    public function update(Request $request, int $entity, int $task): JsonResponse
    {
        $reader = $this->reader($request);
        $held = $this->found($entity, $task, $reader);
        $this->whoSays($held, $reader);
        $said = $request->validate([
            'state' => ['required_without:target_on', Rule::in(Task::STATES)],
            'reason' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:2000'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $problems = $this->board->together($held, function (Task $held) use ($said, $reader): array {
            // Asked of the row as it stands: it can have been handed on since it was looked up.
            $gives = $this->whoSays($held, $reader);

            // Calling work off, or moving the day it was promised for, is for whoever gave it.
            if (! $gives && (($said['state'] ?? null) === Task::CANCELLED || array_key_exists('target_on', $said))) {
                return ['only_whoever_gives_it_may'];
            }

            $before = $this->trail->of($held);
            $problems = [];

            // The day before the state, because finished work takes no other day.
            if (array_key_exists('target_on', $said)) {
                [, $problems] = $this->board->setTarget($held, $said['target_on']);
            }

            if ($problems === [] && isset($said['state'])) {
                [, $problems] = $this->board->move($held, $said['state'], $reader, $said['reason'] ?? null, isset($said['note']) ? ['note' => $said['note']] : []);
            }

            if ($problems === []) {
                $this->trail->changed($held, $before, $reader);
            }

            return $problems;
        });

        return $this->answer($held, $problems, $reader);
    }

    /** Who could do it: people who reach this company and may see work of its kind. */
    public function people(Request $request, int $entity, int $task): JsonResponse
    {
        $held = $this->found($entity, $task, $this->reader($request));
        abort_unless($this->gives($held, $this->reader($request)), 403, 'You do not have permission to give this work to somebody.');

        return response()->json(['data' => WorkHolder::listed(WorkHolder::people($entity, null, (string) $held->kind, $held->subject))]);
    }

    public function assign(Request $request, int $entity, int $task): JsonResponse
    {
        $reader = $this->reader($request);
        $held = $this->found($entity, $task, $reader);
        abort_unless($this->gives($held, $reader), 403, 'You do not have permission to give this work to somebody.');
        $to = User::query()->find((int) $request->validate(['assigned_to' => ['required', 'integer']])['assigned_to']);

        // Somebody who could not hold it and somebody who is not there are told in the same words.
        if (! $to instanceof User || TaskBoard::keepsFrom($held, $to) !== []) {
            return Refusal::because(['this_person_cannot_hold_it'], self::WORDS);
        }

        $problems = $this->board->together($held, function (Task $held) use ($to, $reader): array {
            $before = $this->trail->of($held);
            [, $problems] = $this->board->assign($held, $to, $reader);

            if ($problems === []) {
                $this->trail->changed($held, $before, $reader, 'legal.task.assigned');
            }

            return $problems;
        });

        return $this->answer($held, $problems, $reader);
    }

    /** @param  list<string>  $problems */
    private function answer(Task $held, array $problems, User $reader): JsonResponse
    {
        return $problems === []
            ? response()->json(['data' => self::toldAll([$held->fresh(['assignee', 'subject']) ?? $held], $reader)[0]])
            : Refusal::because($problems, self::WORDS);
    }

    /** Whoever holds it or may give it out, and whether it is the second. Everybody else is refused. */
    private function whoSays(Task $task, User $reader): bool
    {
        $gives = $this->gives($task, $reader);
        abort_unless($gives || (int) $task->assigned_to === (int) $reader->id, 403, 'This work is somebody else\'s.');

        return $gives;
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

    /**
     * @param  array<int, Task>  $tasks
     * @return list<array<string, mixed>>
     */
    private static function toldAll(array $tasks, User $reader): array
    {
        $left = WorkHolder::leftBehind($tasks);

        return array_values(array_map(static fn (Task $task): array => self::told($task, $reader, isset($left[(int) $task->id])), $tasks));
    }

    /** @return array<string, mixed> */
    private static function told(Task $task, User $reader, bool $isLeftBehind): array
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
            'assigned_to' => $task->assigned_to === null ? null : (int) $task->assigned_to, 'assignee_name' => WhoHasIt::named($task, $reader), 'who_has_it' => WhoHasIt::of($task, $reader),
            // False where the account was closed, or the company or the right was taken from whoever has it.
            'holder_can_do_it' => $task->assigned_to === null || $task->isSettled() ? null : ! $isLeftBehind,
            'is_mine' => $isMine, 'target_on' => $task->target_on?->toDateString(),
            'completed_at' => $task->completed_at?->toIso8601String(), 'completion_note' => $task->completion_note,
            // What finishing it will ask for, so that a client asks first.
            'closes_on_evidence' => TaskBoard::closesOnEvidence($task),
            'may_say_how_it_goes' => ! $task->isSettled() && ($isMine || $gives), 'may_give' => ! $task->isSettled() && $gives,
        ];
    }
}
