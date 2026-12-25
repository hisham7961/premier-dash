<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Search;

use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Contracts\Searched;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\OrderWork;
use App\Domain\Workforce\Who;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;

/** Work by its title, its purpose or its number. */
final readonly class FindsOrders implements Searched
{
    public function find(WorkforceOffice $office, User $reader, string $words, int $most): array
    {
        $found = WorkforceOrder::query()->seenBy($reader)->where('office_id', $office->id)->where(static fn ($any) => $any
            ->where(static fn (Builder $said): Builder => OrderList::saying($said, $words, $reader))
            ->when(preg_match('/^#?([1-9]\d{0,14})$/D', $words, $number) === 1, static fn ($or) => $or->orWhere('workforce_orders.id', (int) $number[1])));
        $total = $found->count();

        $closed = static fn (WorkforceOrder $order): bool => $order->task !== null && $order->task->kind !== OrderWork::KIND && WorkIsAbout::to($reader)->isClosed($order->task);

        return $total === 0 ? [] : [new FoundGroup('orders', ['en' => (string) __('workforce_board.found.orders', locale: 'en'), 'ar' => (string) __('workforce_board.found.orders', locale: 'ar')], $total,
            $found->with(['task' => static fn ($task) => $task->withoutGlobalScopes(), 'deployment.employee'])->orderByRaw('case when stage in (?, ?, ?) then 1 else 0 end', ['completed', 'closed', 'cancelled'])->orderByDesc('id')->limit($most)->get()
                ->map(static fn (WorkforceOrder $order): array => [
                    'id' => (int) $order->id, 'title' => $closed($order) ? '#'.$order->id : (string) $order->task?->title, 'to' => Who::pageOfOrder($order),
                    'subtitle' => (string) __('workforce_base.words.stage.'.$order->stage->value),
                ])->all())];
    }
}
