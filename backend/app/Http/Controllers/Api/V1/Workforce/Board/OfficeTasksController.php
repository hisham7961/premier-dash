<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Board;

use App\Domain\Access\Permissions;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The one board of tasks as this office stands on it: a duty of the law, an action of a plan, a chance and what was
 * given here are the same tasks their own pages show, with the state they have there. What has no order yet can be
 * given to somebody of the office.
 */
final class OfficeTasksController extends Controller
{
    public function __invoke(Request $request, WorkforceOffice $office): JsonResponse
    {
        $by = $request->validate([
            'state' => ['sometimes', Rule::in(['live', 'settled', 'all', ...Task::STATES])],
            'from' => ['sometimes', Rule::in(['law', 'strategy', 'workforce'])],
            'given' => ['sometimes', Rule::in(['yes', 'no'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $reader = $request->user();
        $state = $by['state'] ?? 'live';
        $page = self::of($office, $reader)->with(['assignee:id,name', 'subject'])
            ->when($state !== 'all', static fn (Builder $some): Builder => $some->whereIn('state', match ($state) {
                'live' => Task::LIVE,
                'settled' => Task::SETTLED,
                default => [$state],
            }))
            ->when($by['from'] ?? null, static fn (Builder $some, string $from): Builder => $from === 'law'
                ? $some->where(static fn (Builder $any): Builder => $any->whereNull('kind')->orWhere('kind', 'not like', '%.%')) : $some->where('kind', 'like', $from.'.%'))
            ->when($by['given'] ?? null, static fn (Builder $some, string $given): Builder => $given === 'yes' ? $some->whereNotNull('workforce_office_id') : $some->whereNull('workforce_office_id'))
            ->orderByRaw('target_on nulls last')->orderByDesc('id')->paginate((int) ($by['per_page'] ?? 25));
        $tasks = new Collection($page->items());
        $closed = WorkIsAbout::to($reader)->closedAmong($tasks);
        $orders = WorkforceOrder::query()->seenBy($reader)->where('office_id', $office->id)->whereIn('task_id', $tasks->modelKeys())->toBase()->pluck('id', 'task_id');

        return response()->json([
            'data' => $tasks->map(static fn (Task $task): array => self::told($task, isset($closed[(int) $task->id]), $orders->get($task->id), $office, $reader))->all(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()],
        ]);
    }

    /**
     * What the reader may see on the board of the company of this office. A group has only what was given in it.
     *
     * @return Builder<Task>
     */
    private static function of(WorkforceOffice $office, User $reader): Builder
    {
        return Task::query()->where(static fn (Builder $any): Builder => $any->where('workforce_office_id', $office->id)
            ->when(! $office->isOfAGroup(), static fn (Builder $or): Builder => $or->orWhere('legal_entity_id', $office->legal_entity_id)))
            ->whereNotIn('kind', app(TaskSubjects::class)->closedTo($reader))
            ->when(! $reader->hasPermission(Permissions::LEGAL_VIEW), static fn (Builder $some): Builder => $some->where('kind', 'like', '%.%'));
    }

    /** @return array<string, mixed> */
    private static function told(Task $task, bool $isClosed, mixed $order, WorkforceOffice $office, User $reader): array
    {
        $kind = (string) $task->kind;

        return [
            'id' => (int) $task->id, 'from' => match (true) {
                str_starts_with($kind, 'workforce.') => 'workforce',
                str_contains($kind, '.') => 'strategy',
                default => 'law',
            },
            'kind' => $kind, 'title' => $isClosed ? null : $task->title, 'is_closed_to_you' => $isClosed, 'state' => $task->state, 'reason' => $isClosed ? null : $task->blocked_reason,
            'due' => $task->target_on?->toDateString(), 'holder' => WhoHasIt::of($task, $reader),
            'order_id' => $order === null ? null : (int) $order, 'to' => $isClosed ? null : RecordPage::ofWork($task),
        ];
    }
}
