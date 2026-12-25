<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Board;

use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\WorkOfAnOffice;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Board\OfficeWorkRequest;
use App\Http\Support\WorkforceOrderView;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * The one board of tasks as this office stands on it: a duty of the law, an action of a plan, a chance and what was
 * given here are the same tasks their own pages show, with the state they have there. What has no order yet can be
 * given to somebody of the office.
 */
final class OfficeTasksController extends Controller
{
    /** So many of each part stand on the board. The rest is a list. */
    private const MOST = 8;

    public function __construct(private readonly WorkOfAnOffice $work) {}

    public function index(OfficeWorkRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$by, $reader] = [$request->validated(), $request->user()];
        $state = $by['state'] ?? (isset($by['part']) ? 'all' : 'live');
        $work = $this->work->narrowed($this->work->of($office, $reader), $office, $reader, $by)->when($state !== 'all', static fn (Builder $some): Builder => $some->whereIn('state', match ($state) {
            'live' => Task::LIVE,
            'settled' => Task::SETTLED,
            default => [$state],
        }));
        $part = $by['part'] ?? 'all';
        $part === 'all' || $work = $this->work->standing($work, $office, $part === 'open' ? WorkOfAnOffice::OPEN : [$part]);
        $page = WorkOfAnOffice::inOrder($work, $by['sort'] ?? ($part === 'done' ? 'ended' : 'due'))->with(['assignee:id,name', 'subject'])->paginate((int) ($by['per_page'] ?? 25));

        return response()->json([
            'data' => self::rows(new Collection($page->items()), $office, $reader),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'may' => self::may($office, $reader)],
        ]);
    }

    /** What waits for the reader, what goes on, what is held up, what comes next and what was done: a count and the first of each. */
    public function board(OfficeWorkRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$by, $reader] = [$request->safe()->only(OfficeWorkRequest::NARROWS), $request->user()];
        $told = static fn (Builder $work, string $sort): array => [
            'total' => (clone $work)->toBase()->getCountForPagination(), 'rows' => self::rows(WorkOfAnOffice::inOrder($work, $sort)->with(['assignee:id,name', 'subject'])->limit(self::MOST)->get(), $office, $reader),
        ];
        $yours = $parts = [];

        foreach ($this->work->waitingFor($reader, $office) as $what => $work) {
            $yours[] = ['what' => $what, 'label' => __('workforce_board.waiting.'.$what, locale: 'en'), 'label_ar' => __('workforce_board.waiting.'.$what, locale: 'ar'), ...$told($work, 'due')];
        }

        foreach (array_keys(WorkOfAnOffice::PARTS) as $part) {
            $parts[] = ['part' => $part, ...$told($this->work->standing($this->work->narrowed($this->work->of($office, $reader), $office, $reader, $by), $office, [$part]), $part === 'done' ? 'ended' : 'due')];
        }

        return response()->json(['data' => ['yours' => $yours, 'parts' => $parts], 'meta' => ['most' => self::MOST, 'may' => self::may($office, $reader), 'as_of' => now()->toIso8601String()]]);
    }

    /** @return list<string> */
    private static function may(WorkforceOffice $office, User $reader): array
    {
        return OrderBoard::mayBeGivenBy($reader, $office) ? ['give'] : [];
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return list<array<string, mixed>>
     */
    private static function rows(Collection $tasks, WorkforceOffice $office, User $reader): array
    {
        $closed = WorkIsAbout::to($reader)->closedAmong($tasks);
        $orders = WorkforceOrder::query()->where('office_id', $office->id)->whereIn('task_id', $tasks->modelKeys())->with([...OrderList::WITH, 'task' => static fn ($task) => $task->withoutGlobalScopes()->with('assignee:id,name')])->get();
        $lines = array_column(WorkforceOrderView::lines($orders, $reader), null, 'task_id');

        return $tasks->map(static fn (Task $task): array => self::told($task, isset($closed[(int) $task->id]), $lines[$task->id] ?? null, $reader))->values()->all();
    }

    /**
     * @param  array<string, mixed>|null  $order  how it stands in this office, as every list of orders tells it
     * @return array<string, mixed>
     */
    private static function told(Task $task, bool $isClosed, ?array $order, User $reader): array
    {
        $kind = (string) $task->kind;

        return [
            'id' => (int) $task->id, 'from' => match (true) {
                str_starts_with($kind, 'workforce.') => 'workforce',
                str_contains($kind, '.') => 'strategy',
                default => 'law',
            },
            'kind' => $kind, 'title' => $isClosed ? null : $task->title, 'is_closed_to_you' => $isClosed, 'state' => $task->state, 'reason' => $isClosed ? null : $task->blocked_reason,
            'due' => $task->target_on?->toDateString(), 'holder' => WhoHasIt::of($task, $reader), 'who' => $order['who'] ?? Who::person($task->assignee),
            'order_id' => $order['id'] ?? null, 'order' => $order, 'to' => $isClosed ? null : RecordPage::ofWork($task),
        ];
    }
}
