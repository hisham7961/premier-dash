<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Board;

use App\Domain\Workforce\Orders\OrderList;
use App\Http\Controllers\Controller;
use App\Http\Support\WorkforceOrderView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What waits for one person, over every office that is open to them. */
final class MyOrdersController extends Controller
{
    private const MOST = 50;

    public function __invoke(Request $request): JsonResponse
    {
        $most = (int) ($request->validate(['most' => ['sometimes', 'integer', 'min:1', 'max:'.self::MOST]])['most'] ?? 20);
        $groups = [];

        foreach (OrderList::waitingFor($request->user()) as $what => $orders) {
            $groups[] = [
                'what' => $what, 'label' => __('workforce_board.waiting.'.$what, locale: 'en'), 'label_ar' => __('workforce_board.waiting.'.$what, locale: 'ar'), 'total' => (clone $orders)->count(),
                'orders' => WorkforceOrderView::lines($orders->orderByRaw('due_at nulls last')->orderBy('id')->limit($most)->get(), $request->user()),
            ];
        }

        return response()->json(['data' => ['groups' => $groups]]);
    }
}
