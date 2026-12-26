<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Support\ReadOnce;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;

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

    /**
     * The schedules a piece of work goes back to: its own, or the one its project began by.
     *
     * @param  list<WorkforceOrder>  $chain  as {@see self::of()} gives it
     * @return list<int>
     */
    public static function schedules(array $chain): array
    {
        $own = array_map(static fn (WorkforceOrder $one): int => $one->came_from === 'schedule' ? (int) $one->came_from_id : 0, $chain);
        $projects = array_filter(array_map(static fn (WorkforceOrder $one): int => (int) $one->project_id, $chain));

        return array_values(array_unique(array_filter([...$own, ...($projects === [] ? [] : WorkforceProject::query()->whateverTheOffice()->whereKey(array_unique($projects))->where('came_from', 'schedule')->pluck('came_from_id')->map(intval(...))->all())])));
    }

    /** @return list<int> a department and those it belongs to */
    public static function departments(?int $department, int $office): array
    {
        $above = $department === null ? [] : ReadOnce::of('departments over the departments of the office '.$office, static fn (): array => WorkforceDepartment::query()->whateverTheOffice()->where('office_id', $office)->pluck('parent_id', 'id')->all());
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
