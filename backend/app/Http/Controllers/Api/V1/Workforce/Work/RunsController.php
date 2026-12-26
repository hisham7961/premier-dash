<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Work;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderRights;
use App\Domain\Workforce\Work\WhatWasAsked;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Work\DetailsRequest;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceOrderView;
use App\Http\Support\WorkforceWorkView;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** How a piece of work is carried out: its runs, the steps of each, and what the last one asked. */
final class RunsController extends Controller
{
    public const WORDS = 'workforce_work';

    /** So many of the last. An order is not tried more often without somebody looking at it. */
    private const MOST = 50;

    public function index(Request $request, WorkforceOffice $office, int $order): JsonResponse
    {
        $order = $this->order($office, $order);
        $isClosed = self::isClosed($order, $request);
        $runs = WorkforceRun::query()->with(['deployment.employee', 'deployment.department', 'version'])->where('order_id', $order->id)->orderByDesc('number')->limit(self::MOST)->get();

        return response()->json(['data' => $runs->map(static fn (WorkforceRun $one): array => WorkforceWorkView::run($one, $office, $request->user(), isClosed: $isClosed))->all(), 'meta' => $this->asked($order, $office, $request, $isClosed)]);
    }

    public function show(Request $request, WorkforceOffice $office, int $order, int $run): JsonResponse
    {
        $order = $this->order($office, $order);
        $run = WorkforceRun::query()->with(['deployment.employee', 'deployment.department', 'version', 'steps'])->where('order_id', $order->id)->find($run);

        return $run === null ? Refusal::notFound(self::WORDS, 'run_not_found') : response()->json(['data' => WorkforceWorkView::run($run, $office, $request->user(), withSteps: true, isClosed: self::isClosed($order, $request))]);
    }

    /** Answer what the last run asked, field by field. The work goes on by it. */
    public function details(DetailsRequest $request, WorkforceOffice $office, int $order, WhatWasAsked $asked): JsonResponse
    {
        $order = $this->order($office, $order);
        $seen = (int) $request->validated('seen');
        $why = OrderRights::of($order, $request->user(), $office)->whyNot('answer');

        if ($why !== null) {
            $why = $why === OrderRights::NOT_NOW && $seen !== $order->lock_version ? OrderBoard::CHANGED : $why;

            return Refusal::because([$why], 'workforce_board', match ($why) {
                OrderRights::NOT_YOURS => 403,
                OrderBoard::CHANGED => 409,
                default => 422,
            });
        }

        [$problems, $wrong] = $asked->give($order, ActingFor::person($request->user(), $office), $request->validated('answers'), $seen);

        if ($problems === []) {
            return $this->index($request, $office, (int) $order->id);
        }

        $answer = in_array($problems[0], ['no_question_is_open', 'answers_do_not_fit'], true) ? Refusal::because($problems, self::WORDS) : Refusal::because($problems, 'workforce_board', $problems === [OrderBoard::CHANGED] ? 409 : 422);

        return $wrong === [] ? $answer : $answer->setData([...$answer->getData(true), 'fields' => $wrong]);
    }

    /** @return array{asks: array<string, mixed>|null, may: list<string>, seen: int} */
    private function asked(WorkforceOrder $order, WorkforceOffice $office, Request $request, bool $isClosed): array
    {
        return [
            'asks' => $isClosed ? null : WhatWasAsked::open($order)?->asks, 'may' => array_values(array_intersect(OrderRights::of($order, $request->user(), $office)->acts(), ['answer'])), 'seen' => $order->lock_version,
        ];
    }

    /** Whether the work is about a record of the law that this reader may not open. Then its page tells that it runs, and nothing of what about. */
    private static function isClosed(WorkforceOrder $order, Request $request): bool
    {
        return WorkforceOrderView::closed([$order], $request->user()) !== [];
    }

    private function order(WorkforceOffice $office, int $order): WorkforceOrder
    {
        return WorkforceOrder::query()->seenBy(request()->user())->where('office_id', $office->id)->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->findOrFail($order);
    }
}
