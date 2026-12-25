<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Recovery;

use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Staff\Terms;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Work that does not go on by itself any more: every attempt is spent, or nobody can do it as it stands. It goes on
 * when a person tries it again, gives it to another or closes it, at the addresses of the work itself, and what was
 * done of it goes with it.
 */
final readonly class StuckWork
{
    /** @return Builder<WorkforceOrder> */
    public static function of(WorkforceOffice $office): Builder
    {
        return WorkforceOrder::query()->where('workforce_orders.office_id', $office->id)->whereIn('stage', [Stage::Failed->value, Stage::Blocked->value]);
    }

    /**
     * Who else at work in this office has what it takes, the least busy first. Offered, and never done by itself: who
     * answers for work is changed by a person.
     *
     * @param  Collection<int, WorkforceOrder>  $orders  of one office, read by one reader
     * @return array<int, list<WorkforceDeployment>> by the number of the order
     */
    public static function others(WorkforceOffice $office, Collection $orders, int $most = 3): array
    {
        $asks = $orders->filter(static fn (WorkforceOrder $one): bool => $one->skill_key !== null && $one->deployment_id !== null);

        if ($asks->isEmpty()) {
            return [];
        }

        $busy = WorkforceOrder::query()->whateverItNeeds()->where('office_id', $office->id)->whereNotIn('stage', Stage::settled())->whereNotNull('deployment_id')->toBase()->groupBy('deployment_id')->selectRaw('deployment_id, count(*) as n')->pluck('n', 'deployment_id');
        $there = WorkforceDeployment::query()->where('office_id', $office->id)->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->with(['version', 'employee', 'department'])->get()
            ->sortBy(static fn (WorkforceDeployment $one): array => [$busy[$one->id] ?? 0, $one->id])->values();
        $can = $there->mapWithKeys(static fn (WorkforceDeployment $one): array => [$one->id => $one->version === null ? [] : array_keys(Terms::read($one->version->terms)->skills)]);

        return $asks->mapWithKeys(static fn (WorkforceOrder $order): array => [(int) $order->id => $there
            ->filter(static fn (WorkforceDeployment $one): bool => $one->id !== $order->deployment_id && in_array($order->skill_key, $can[$one->id], true))->take($most)->values()->all()])->all();
    }
}
