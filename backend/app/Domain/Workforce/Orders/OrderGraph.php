<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Legal\Work\Assignee;
use App\Models\WorkforceOrder;
use Illuminate\Support\Facades\DB;

/**
 * What hangs on what in one office: parts on the whole, and one piece of work on another. A whole waits for its
 * parts, so a part that needed its whole would be waited for by what it waits for.
 */
final class OrderGraph
{
    /** Whether the first would, over any number of steps, wait for the second. */
    public static function waitsFor(int $office, int $order, int $other): bool
    {
        return $order === $other || DB::selectOne('
            with recursive ahead(id) as (
                select ?::bigint
                union
                select step.next from ahead join (
                    select order_id as id, needs_order_id as next, office_id from workforce_order_needs
                    union all
                    select parent_id, id, office_id from workforce_orders where parent_id is not null
                ) step on step.id = ahead.id and step.office_id = ?
            ) select 1 as found from ahead where id = ?', [$order, $office, $other]) !== null;
    }

    /** @return list<WorkforceOrder> what it is a part of, the nearest first */
    public static function above(WorkforceOrder $order): array
    {
        $above = [];

        for ($one = $order->parent; $one !== null && count($above) < 20; $one = $one->parent) {
            $above[] = $one;
        }

        return $above;
    }

    /**
     * Whether giving a part of this work to somebody hands it back to whoever has the work it came from. One who
     * splits their own work and keeps a part of it hands nothing back.
     */
    public static function handsBack(WorkforceOrder $parent, Assignee $to, bool $isTheirOwn): bool
    {
        foreach ([$parent, ...self::above($parent)] as $step => $one) {
            if ($to->has($one->task()->withoutGlobalScopes()->firstOrFail()) && ! ($step === 0 && $isTheirOwn)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<WorkforceOrder> everything under it that is not finished, the nearest first */
    public static function openUnder(WorkforceOrder $order): array
    {
        $under = [];
        $ids = [(int) $order->id];

        while ($ids !== []) {
            $next = WorkforceOrder::query()->whereIn('parent_id', $ids)->orderBy('id')->get();
            $ids = $next->modelKeys();
            array_push($under, ...$next->reject(static fn (WorkforceOrder $one): bool => $one->stage->isSettled())->all());
        }

        return $under;
    }
}
