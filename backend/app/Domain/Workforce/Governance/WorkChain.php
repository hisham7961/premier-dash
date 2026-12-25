<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Models\WorkforceDepartment;
use App\Models\WorkforceOrder;

/** What stands above a piece of work and above an employee, from the nearest up. A circle ends it. */
final class WorkChain
{
    /** @return list<WorkforceOrder> the work and all it is a part of, whatever its reader holds: a stop above it holds as well where that is not open to them */
    public static function of(?WorkforceOrder $order): array
    {
        $chain = [];

        while ($order !== null && ! isset($chain[(int) $order->id])) {
            $chain[(int) $order->id] = $order;
            $order = $order->parent_id === null ? null : WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds()->where('office_id', $order->office_id)->find($order->parent_id);
        }

        return array_values($chain);
    }

    /** @return list<int> a department and those it belongs to */
    public static function departments(?int $department, int $office): array
    {
        $above = $department === null ? [] : WorkforceDepartment::query()->whateverTheOffice()->where('office_id', $office)->pluck('parent_id', 'id')->all();
        $over = [];

        while ($department !== null && ! in_array($department, $over, true)) {
            $over[] = $department;
            $department = isset($above[$department]) ? (int) $above[$department] : null;
        }

        return $over;
    }

    /** @return list<int> a department and all below it */
    public static function below(int $department, int $office): array
    {
        $all = WorkforceDepartment::query()->whateverTheOffice()->where('office_id', $office)->pluck('parent_id', 'id')->all();
        $under = [$department];

        for ($at = 0; $at < count($under); $at++) {
            $under = [...$under, ...array_diff(array_keys($all, $under[$at], false), $under)];
        }

        return array_map(intval(...), $under);
    }
}
