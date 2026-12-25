<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Board;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\OrderRights;
use App\Domain\Workforce\Orders\WhoIsMeant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Board\GiveOrderRequest;
use App\Http\Requests\Workforce\Board\OrderActRequest;
use App\Http\Requests\Workforce\Board\OrdersRequest;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceOrderView;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The work of one office: the list, one of them whole, giving some, and every act on it. */
final class OrdersController extends Controller
{
    public const WORDS = 'workforce_board';

    public function __construct(private readonly OrderBoard $board, private readonly EntityClock $clock) {}

    public function index(OrdersRequest $request, WorkforceOffice $office): JsonResponse
    {
        $page = OrderList::page($office, $request->user(), $request->validated(), $office->isOfAGroup() ? BusinessTime::zone() : $this->clock->zoneOf($office->legalEntity)['zone']);

        return response()->json([
            'data' => WorkforceOrderView::lines($page->items(), $request->user()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'may' => OrderBoard::mayBeGivenBy($request->user(), $office) ? ['give'] : []],
        ]);
    }

    public function show(Request $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->told($request, $office, $this->found($office, $order, $request->user()));
    }

    /** Give work. 201 where it is new, 200 with `stood_there` where the same was given already. */
    public function store(GiveOrderRequest $request, WorkforceOffice $office): JsonResponse
    {
        $said = $request->validated();
        $to = WhoIsMeant::by($said['to'] ?? null, $office);
        $reviewer = WhoIsMeant::by($said['reviewer'] ?? null, $office);
        $task = isset($said['task']) ? Task::query()->find($said['task']) : null;
        $parent = isset($said['parent']) ? WorkforceOrder::query()->seenBy($request->user())->where('office_id', $office->id)->find($said['parent']) : null;
        // What is not there and what is not open to them are told in the same words.
        $problems = array_keys(array_filter([
            'this_person_cannot_have_it' => isset($said['to']) && $to === null,
            'the_reviewer_cannot_review' => isset($said['reviewer']) && $reviewer === null,
            'this_work_is_not_there' => isset($said['task']) && $task === null,
            'order_not_found' => isset($said['parent']) && $parent === null,
            'too_many_companies' => array_diff($said['input']['companies'] ?? [], $office->companyIds()) !== [],
        ]));

        if ($problems !== []) {
            return Refusal::because($problems, self::WORDS);
        }

        $given = $this->board->give(new OrderDraft(
            title: (string) ($said['title'] ?? $task?->title), purpose: $said['purpose'], to: $to, kind: $said['kind'] ?? 'direct', detail: $said['detail'] ?? null, task: $task, parent: $parent,
            project: $said['project'] ?? null, department: $said['department'] ?? null, responsible: $said['responsible'] ?? null, reviewer: $reviewer, skill: $said['skill'] ?? null, playbook: $said['playbook'] ?? null,
            input: $said['input'] ?? [], expects: $said['expects'], sources: $said['sources'] ?? [], limits: $said['limits'] ?? [], after: $said['after'] ?? [], resultsOf: $said['results_of'] ?? [],
            priority: $said['priority'] ?? 'normal', dueOn: $said['due_on'] ?? null, risk: $said['risk'] ?? 'routine', expectedOutcome: $said['expected_outcome'] ?? null, lookOn: $said['look_on'] ?? null,
            needs: $said['needs_permissions'] ?? [], key: isset($said['key']) ? 'person:'.$request->user()->id.':'.$said['key'] : null, begins: $said['begins'] ?? true,
        ), ActingFor::person($request->user(), $office));

        return $given->order === null ? Refusal::because($given->problems, self::WORDS) : $this->told($request, $office, $this->found($office, (int) $given->order->id, $request->user()), $given->created ? 201 : 200, ['stood_there' => ! $given->created]);
    }

    public function answer(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'answer', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->answer($one, $by, $request->validated('answer'), $seen));
    }

    public function redirect(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        $changes = $request->safe()->only(['purpose', 'input', 'expects', 'sources', 'due_on']);

        if (array_diff($changes['input']['companies'] ?? [], $office->companyIds()) !== []) {
            return Refusal::because(['too_many_companies'], self::WORDS);
        }

        return $this->act($request, $office, $order, 'redirect', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->redirect($one, $by, $changes, $request->validated('why'), $seen));
    }

    public function reassign(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'reassign', function (WorkforceOrder $one, ActingFor $by, int $seen) use ($request, $office): array {
            $to = WhoIsMeant::by($request->validated('to'), $office);

            $reviewer = WhoIsMeant::by($request->validated('reviewer'), $office);

            return match (true) {
                $to === null => ['this_person_cannot_have_it'],
                $request->validated('reviewer') !== null && $reviewer === null => ['the_reviewer_cannot_review'],
                default => $this->board->reassign($one, $by, $to, $request->validated('done'), $request->validated('open'), $seen, $reviewer),
            };
        });
    }

    public function pause(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'pause', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->pause($one, $by, $request->validated('why'), $seen));
    }

    public function goOn(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'go_on', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->goOn($one, $by, $seen));
    }

    /** Whoever has it with their own hands begins. */
    public function start(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'start', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->start($one, $by, $seen));
    }

    /** Whoever has it with their own hands says what is done. */
    public function finish(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'finish', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->close($one, $by, $request->validated('done'), $seen));
    }

    public function cancel(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'cancel', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->cancel($one, $by, $request->validated('why'), $request->boolean('with_parts', true), $seen));
    }

    public function reopen(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'reopen', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->reopen($one, $by, $request->validated('why'), $seen));
    }

    public function close(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'close', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->close($one, $by, null, $seen));
    }

    public function needs(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'needs', function (WorkforceOrder $one, ActingFor $by, int $seen) use ($request, $office): array {
            $other = WorkforceOrder::query()->seenBy($request->user())->where('office_id', $office->id)->find($request->validated('order'));

            return $other === null ? ['order_not_found'] : $this->board->needs($one, $other, $by, $request->validated('kind') ?? 'finished', $seen);
        });
    }

    /** @param  Closure(WorkforceOrder, ActingFor, int): list<string>  $act */
    private function act(OrderActRequest $request, WorkforceOffice $office, int $number, string $name, Closure $act): JsonResponse
    {
        $order = $this->found($office, $number, $request->user());
        $seen = (int) $request->validated('seen');
        $why = OrderRights::of($order, $request->user(), $office)->whyNot($name);

        if ($why !== null) {
            // Whoever looked at an older state is told that first: it says why the act is not offered any more.
            $why = $why === OrderRights::NOT_NOW && $seen !== $order->lock_version ? OrderBoard::CHANGED : $why;

            return Refusal::because([$why], self::WORDS, match ($why) {
                OrderRights::NOT_YOURS => 403,
                OrderBoard::CHANGED => 409,
                default => 422,
            });
        }

        $problems = $act($order, ActingFor::person($request->user(), $office), $seen);

        return $problems === [] ? $this->told($request, $office, $this->found($office, $number, $request->user())) : Refusal::because($problems, self::WORDS, $problems === [OrderBoard::CHANGED] ? 409 : 422);
    }

    private function found(WorkforceOffice $office, int $order, User $reader): WorkforceOrder
    {
        return WorkforceOrder::query()->seenBy($reader)->where('office_id', $office->id)->with(['task' => static fn ($task) => $task->withoutGlobalScopes()->with('assignee:id,name')])->findOrFail($order);
    }

    /** @param  array<string, mixed>  $meta */
    private function told(Request $request, WorkforceOffice $office, WorkforceOrder $order, int $status = 200, array $meta = []): JsonResponse
    {
        return response()->json(['data' => WorkforceOrderView::whole($order, $office, $request->user())] + ($meta === [] ? [] : ['meta' => $meta]), $status);
    }
}
