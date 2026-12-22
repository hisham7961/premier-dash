<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Worded;
use App\Domain\Legal\Work\Inbox;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Http\Controllers\Api\V1\Legal\Concerns\ReachesWhatIsNamed;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Http\Support\OfficerTrace;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What waits for the person asking, and what they may do about their own share of it. */
final class LegalInboxController extends Controller
{
    use ReachesWhatIsNamed;
    use SaysWhyRefused;

    /** Starting, stopping and finishing are the holder's to say. Calling work off is not. */
    private const THE_HOLDER_MAY = [Task::IN_PROGRESS, Task::BLOCKED, Task::DONE];

    public function __construct(private readonly Inbox $inbox) {}

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'entity' => ['sometimes', 'nullable', 'integer'],
            'company' => ['sometimes', 'nullable', 'integer'],
            'kind' => ['sometimes', 'nullable', Rule::in(Inbox::KINDS)],
            'due' => ['sometimes', 'nullable', Rule::in(Inbox::DUE)],
            'state' => ['sometimes', 'nullable', Rule::in(Inbox::STATES)],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $entity = isset($asked['entity']) ? (int) $asked['entity'] : null;
        $company = isset($asked['company']) ? (int) $asked['company'] : null;

        if ($refusal = $this->outOfReach($entity, $company)) {
            return $refusal;
        }

        $inbox = $this->inbox->of($request->user(), [
            'kind' => $asked['kind'] ?? null,
            'due' => $asked['due'] ?? null,
            'state' => $asked['state'] ?? null,
            'entity' => $entity,
            'company' => $company,
            'jurisdiction' => isset($asked['jurisdiction_id']) ? (int) $asked['jurisdiction_id'] : null,
        ]);

        // Work a run put on somebody's list says so, and which run it was.
        $made = OfficerTrace::ofMany('task', array_map(intval(...), array_column(array_filter(
            $inbox['items'], static fn (array $item): bool => $item['kind'] === Inbox::TASK,
        ), 'id')));

        return response()->json([
            'data' => array_map(static fn (array $item): array => $item + [
                'from_the_officer' => $item['kind'] === Inbox::TASK ? ($made[(int) $item['id']] ?? null) : null,
            ], $inbox['items']),
            'meta' => [
                'counts' => $inbox['counts'],
                'elsewhere' => $inbox['elsewhere'],
                'limit' => Inbox::LIMIT,
                'kinds' => Worded::all('inbox_kind', Inbox::KINDS),
                'due_states' => Worded::all('due_state', Inbox::DUE),
                'states' => Worded::all('work_state', Inbox::STATES),
            ],
        ]);
    }

    /**
     * How far along the holder is with their own task. Everything else about it is the board's.
     *
     * A task given to somebody who may only read would otherwise be theirs to do and nobody's to
     * finish.
     */
    public function progress(Request $request, int $task, TaskBoard $board, TaskTrail $trail): JsonResponse
    {
        $mine = Task::query()->assignedTo((int) $request->user()->id)->find($task);

        if (! $mine instanceof Task) {
            return response()->json(['message' => __('legal.task_not_found')], 404);
        }

        $asked = $request->validate([
            'state' => ['required', Rule::in(self::THE_HOLDER_MAY)],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $before = $trail->of($mine);
        [$moved, $problems] = $board->move($mine, $asked['state'], $request->user(), $asked['reason'] ?? null);

        if ($problems !== [] || ! $moved instanceof Task) {
            return $this->refused($problems);
        }

        $trail->changed($moved, $before, $request->user());

        return response()->json(['data' => [
            'id' => (int) $moved->id,
            'state' => Worded::of('work_state', (string) $moved->state),
            'completed_at' => $moved->completed_at?->toIso8601String(),
        ]]);
    }
}
