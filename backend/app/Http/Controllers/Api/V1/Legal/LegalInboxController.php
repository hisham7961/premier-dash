<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Work\Inbox;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Notifications\NoticeAccess;
use App\Domain\Notifications\NotificationTypes;
use App\Http\Controllers\Api\V1\Legal\Concerns\ReachesWhatIsNamed;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalDocumentView;
use App\Http\Support\NoticeRows;
use App\Http\Support\OfficerTrace;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What waits for the person asking, what they may do about their own share of it, and everybody's work. */
final class LegalInboxController extends Controller
{
    use ReachesWhatIsNamed;
    use SaysWhyRefused;

    /** Starting, stopping and finishing are the holder's to say. Calling work off is not. */
    private const THE_HOLDER_MAY = [Task::IN_PROGRESS, Task::BLOCKED, Task::DONE];

    /** Alerts stand beside the work and never crowd it out. All of them are on the notifications page. */
    private const ALERTS_SHOWN = 5;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly CompanyContext $companies,
        private readonly CapabilityStates $parts,
    ) {}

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
        $waiting = $this->inbox->waiting($request->user());

        return response()->json([
            'data' => self::marked($inbox['items']),
            'meta' => [
                'counts' => $inbox['counts'],
                // Choosing one company narrows every legal page to it. On a list of a person's own work
                // that would read as having nothing to do, so the rest is counted and not described.
                'elsewhere' => max(0, $waiting - $inbox['in_view']),
                // What the menu shows from now on, so that it need not ask.
                'waiting' => $waiting,
                'limit' => Inbox::LIMIT,
                'alerts' => $this->alerts($request->user()),
                'kinds' => Worded::all('inbox_kind', Inbox::KINDS),
                'due_states' => Worded::all('due_state', Inbox::DUE),
                'states' => Worded::all('work_state', Inbox::STATES),
            ],
        ]);
    }

    /**
     * Everybody's work, for whoever gives it out: who has each piece and by when, and what nobody has.
     *
     * Costs what the board costs. A row says who may give it on, and giving it asks again.
     */
    public function everybodys(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'entity' => ['sometimes', 'nullable', 'integer'],
            'company' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'assigned_to' => ['sometimes', 'nullable', 'integer'],
            'unassigned' => ['sometimes', 'boolean'],
            'work' => ['sometimes', 'nullable', Rule::in(Task::KINDS)],
            'due' => ['sometimes', 'nullable', Rule::in(Inbox::DUE)],
            'state' => ['sometimes', 'nullable', Rule::in(Inbox::WORK_STATES)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $number = static fn (string $name): ?int => isset($asked[$name]) ? (int) $asked[$name] : null;

        if ($refusal = $this->outOfReach($number('entity'), $number('company'))) {
            return $refusal;
        }

        [$page, $perPage] = [$number('page') ?? 1, $number('per_page') ?? Inbox::PAGE];
        $work = $this->inbox->everybodys($request->user(), [
            'entity' => $number('entity'),
            'company' => $number('company'),
            'jurisdiction' => $number('jurisdiction_id'),
            'assigned_to' => $number('assigned_to'),
            'unassigned' => $request->boolean('unassigned'),
            'work' => $asked['work'] ?? null,
            'due' => $asked['due'] ?? null,
            'state' => $asked['state'] ?? null,
        ], $page, $perPage);

        return response()->json([
            'data' => self::marked($work['items']),
            'meta' => [
                'counts' => $work['counts'],
                'total' => $work['total'],
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($work['total'] / $perPage)),
                // Of what is over only the latest are listed, and whether there is more than those.
                'limit' => Inbox::LIMIT,
                'is_cut' => $work['is_cut'],
                // Whoever has something still to do, whether or not they still sign in.
                'people' => WorkHolder::listed(User::withTrashed()->whereKey($work['people'])->orderBy('name')->get()),
                'works' => Worded::all('task_kind', $work['works']),
                'due_states' => Worded::all('due_state', Inbox::DUE),
                'states' => Worded::all('work_state', Inbox::WORK_STATES),
            ],
        ]);
    }

    /**
     * Work the officer put on somebody's list says so, and in which run.
     *
     * @param  list<array<string, mixed>>  $items  as the list words them
     * @return list<array<string, mixed>>
     */
    private static function marked(array $items): array
    {
        $isWork = static fn (array $item): bool => $item['kind']['code'] === Inbox::TASK;
        $made = OfficerTrace::ofMany('task', array_column(array_filter($items, $isWork), 'id'));

        return array_map(static fn (array $item): array => $item + ['from_the_officer' => $isWork($item) ? ($made[$item['id']] ?? null) : null], $items);
    }

    /**
     * What this person was told about the centre and has not read, the latest first.
     *
     * Of every company they hold, as on the notifications page. That a request waits for their
     * decision is a row of the list itself, so the notice of it is not said a second time.
     *
     * @return array{unread: int, latest: list<array<string, mixed>>}
     */
    private function alerts(User $reader): array
    {
        $granted = $this->companies->grantedIds();
        $about = array_values(array_diff(
            CapabilityRegister::notices($this->parts->offForReader($reader)),
            [NotificationTypes::LEGAL_APPROVAL_PENDING],
        ));
        $unread = NoticeAccess::readableBy($reader, $granted)->whereIn('type', $about)->whereNull('read_at');

        return [
            'unread' => (clone $unread)->count(),
            'latest' => NoticeRows::of($unread->with('acknowledger:id,name')->orderByDesc('id')->limit(self::ALERTS_SHOWN)->get(), $granted, $reader),
        ];
    }

    /**
     * How far along the holder is with their own task. Everything else about it is the board's.
     *
     * A task given to somebody who may only read would otherwise be theirs to do and nobody's to
     * finish.
     */
    public function progress(Request $request, int $task, TaskBoard $board, TaskTrail $trail, LegalDocumentView $papers): JsonResponse
    {
        $mine = Task::query()->assignedTo((int) $request->user()->id)->find($task);

        if (! $mine instanceof Task) {
            return response()->json(['message' => __('legal.task_not_found')], 404);
        }

        $asked = $request->validate([
            'state' => ['required', Rule::in(self::THE_HOLDER_MAY)],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
            // What was done, and the paper that shows it: one the holder may open themselves.
            'completion_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'completion_document_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $paper = isset($asked['completion_document_id']) ? (int) $asked['completion_document_id'] : null;

        if ($paper !== null && ! $papers->opens($paper)) {
            return $this->refused(['unknown:completion_document']);
        }

        $before = $trail->of($mine);
        [$moved, $problems] = $board->move($mine, $asked['state'], $request->user(), $asked['reason'] ?? null, [
            'note' => $asked['completion_note'] ?? null,
            'document_id' => $paper,
        ]);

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
