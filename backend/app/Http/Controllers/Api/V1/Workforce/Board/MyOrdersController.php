<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Board;

use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\OrderRights;
use App\Http\Controllers\Controller;
use App\Http\Support\WorkforceOrderView;
use App\Models\User;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Collection;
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
                'orders' => self::withActs($orders->with(['office.members', 'office.legalEntity'])->orderByRaw('due_at nulls last')->orderBy('id')->limit($most)->get(), $request->user()),
            ];
        }

        return response()->json(['data' => ['groups' => $groups]]);
    }

    /**
     * With the office each belongs to and what this person may do with it there: here somebody works, and does not
     * only look.
     *
     * @param  Collection<int, WorkforceOrder>  $orders
     * @return list<array<string, mixed>>
     */
    private static function withActs(Collection $orders, User $reader): array
    {
        return array_map(static function (array $line) use ($orders, $reader): array {
            $order = $orders->find($line['id']);

            return [...$line, 'accepted_at' => $order->acceptedAt()?->toIso8601String(), 'may' => OrderRights::of($order, $reader, $order->office)->acts(),
                'office' => ['id' => (int) $order->office_id, 'name' => $order->office->displayName('en'), 'name_ar' => $order->office->displayName('ar')]];
        }, WorkforceOrderView::lines($orders, $reader));
    }
}
