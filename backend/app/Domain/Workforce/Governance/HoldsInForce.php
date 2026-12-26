<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Holds;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which hold stands over a piece of work: over everything, its office, its department or one above that, its
 * employee, the schedule it came from, the work itself or the work it is a part of. Read at each asking and kept
 * nowhere, since it is asked between two steps.
 */
final readonly class HoldsInForce implements Holds
{
    public function on(ActingFor $acting): ?Hold
    {
        return $this->nearestToTheWhole($this->over($acting)->standing())?->told();
    }

    /** The same of a piece of work of an employee, whoever asks. What somebody does with their own hands is under no hold. */
    public function onTheWork(WorkforceOrder $order): ?Hold
    {
        return $this->overTheWork($order)?->told();
    }

    /** The same as it is kept, for a page that says who asked for it and where it is lifted. */
    public function overTheWork(WorkforceOrder $order): ?WorkforceHold
    {
        return $order->deployment_id === null ? null : $this->nearestToTheWhole(self::above((int) $order->office_id, $order, (int) $order->deployment_id)->standing());
    }

    /** The money of the office was stopped: what is free goes on. */
    public function onTheMoneyOf(WorkforceOffice $office): ?Hold
    {
        return WorkforceHold::query()->whateverTheOffice()->standing()->where(['office_id' => $office->id, 'scope' => WorkforceHold::BUDGET])->first()?->told();
    }

    /**
     * What stopped this work since a moment, also where it was lifted again: a result that was begun before is not
     * handed over as if nothing had been.
     */
    public function since(ActingFor $acting, DateTimeInterface $moment): ?Hold
    {
        return $this->on($acting) ?? $this->nearestToTheWhole($this->over($acting)->where('kind', WorkforceHold::STOP)->where('asked_at', '>=', $moment))?->told();
    }

    /** An emergency stop over this work, standing or lifted again, that was pressed after a moment. */
    public function stoppedSince(WorkforceOrder $order, DateTimeInterface $moment): ?Hold
    {
        return $order->deployment_id === null ? null : $this->nearestToTheWhole(self::above((int) $order->office_id, $order, (int) $order->deployment_id)->where('kind', WorkforceHold::STOP)
            ->where(static fn (Builder $either): Builder => $either->whereNull('lifted_at')->orWhere('asked_at', '>=', $moment)))?->told();
    }

    /** @return Builder<WorkforceHold> */
    private function over(ActingFor $acting): Builder
    {
        return self::above((int) $acting->office->id, $acting->order, $acting->deployment === null ? null : (int) $acting->deployment->id);
    }

    /** @return Builder<WorkforceHold> */
    private static function above(int $office, ?WorkforceOrder $order, ?int $deployment): Builder
    {
        $chain = WorkChain::of($order);
        $orders = array_map(static fn (WorkforceOrder $one): int => (int) $one->id, $chain);
        $schedules = WorkChain::schedules($chain);
        $at = $deployment === null ? null : ReadOnce::of('department of '.$deployment.' in the office '.$office, static fn (): mixed => WorkforceDeployment::query()->whateverTheOffice()->where('office_id', $office)->whereKey($deployment)->value('department_id'));
        $departments = WorkChain::departments($at === null ? null : (int) $at, $office);

        return WorkforceHold::query()->whateverTheOffice()->where(static fn (Builder $either): Builder => $either
            ->where('scope', WorkforceHold::EVERYTHING)
            ->orWhere(static fn (Builder $here): Builder => $here->where('office_id', $office)->where(static fn (Builder $any): Builder => $any
                ->where('scope', WorkforceHold::OFFICE)->orWhereIn('order_id', $orders)->orWhereIn('schedule_id', $schedules)
                ->orWhereIn('deployment_id', array_filter([$deployment]))->orWhereIn('department_id', $departments))));
    }

    /** @param  Builder<WorkforceHold>  $holds */
    private function nearestToTheWhole(Builder $holds): ?WorkforceHold
    {
        return $holds->orderByRaw("array_position(array['".implode("','", WorkforceHold::SCOPES)."'], scope::text), id")->first();
    }
}
