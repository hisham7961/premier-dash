<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Board;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderRights;
use App\Http\Requests\Workforce\Board\OrderActRequest;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceOrderView;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One act on a piece of work, asked of {@see OrderRights} again and told as the work stands afterwards. */
trait ActsOnOrders
{
    /** @param  Closure(WorkforceOrder, ActingFor, int): list<string>  $act */
    private function act(OrderActRequest $request, WorkforceOffice $office, int $number, string $name, Closure $act): JsonResponse
    {
        $order = $this->found($office, $number, $request->user());
        $seen = (int) $request->validated('seen');
        $why = OrderRights::of($order, $request->user(), $office)->whyNot($name);

        if ($why !== null) {
            // Whoever looked at an older state is told that first: it says why the act is not offered any more.
            $why = $why === OrderRights::NOT_NOW && $seen !== $order->lock_version ? OrderBoard::CHANGED : $why;

            return Refusal::because([$why], 'workforce_board', match ($why) {
                OrderRights::NOT_YOURS => 403,
                OrderBoard::CHANGED => 409,
                default => 422,
            });
        }

        $problems = $act($order, ActingFor::person($request->user(), $office), $seen);

        return $problems === [] ? $this->told($request, $office, $this->found($office, $number, $request->user())) : Refusal::because($problems, 'workforce_board', $problems === [OrderBoard::CHANGED] ? 409 : 422);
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
