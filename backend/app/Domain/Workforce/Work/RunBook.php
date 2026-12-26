<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Purse;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Costs\PaidAnswers;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use App\Models\WorkforceRunStep;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of runs and their steps. Everything is written by whoever holds the lease and by nobody else, and
 * what happened is told in the same transaction. The work of the office is held first, as {@see OrderBoard} does, so
 * that the two never wait for each other.
 */
final readonly class RunBook
{
    public function __construct(private OfficeEvents $events) {}

    /** A new run for an order, or the one that is alive. */
    public function open(WorkforceOrder $order): WorkforceRun
    {
        $alive = WorkforceRun::query()->where('order_id', $order->id)->where('state', '<>', WorkforceRun::ENDED)->lockForUpdate()->first();
        $now = ['deployment_id' => $order->deployment_id, 'version_id' => $order->version_id, 'on_behalf_of' => $order->on_behalf_of, 'plan_version' => $order->plan_version, 'input_digest' => $order->input_digest];

        if ($alive !== null && $alive->state === WorkforceRun::QUEUED && $alive->began_at === null) {
            // Nobody has begun with it, so it is for whoever has the work now.
            $alive->fill([...$now, 'not_before' => null])->save();
        } elseif ($alive !== null && $alive->state === WorkforceRun::QUEUED && ($alive->why === 'held' || OrderStanding::waits($alive->why))) {
            // What held it is over, or it would not be given again: it goes on now, and not after the rest it was sent to.
            $alive->fill(['not_before' => null, 'why' => null])->save();
        }

        if ($alive !== null && ($alive->state !== WorkforceRun::QUEUED || ($alive->plan_version === $order->plan_version && $alive->deployment_id === $order->deployment_id))) {
            return $alive;
        }

        // Laid by with another aim or in other hands. What it made is found by the next one, where it still fits.
        $alive === null || $this->close($alive, RunEnd::stopped('the_work_went_on_without_it'));

        $before = WorkforceRun::query()->where('order_id', $order->id)->orderByDesc('number')->first();

        return WorkforceRun::query()->create([
            ...$now, 'office_id' => $order->office_id, 'order_id' => $order->id, 'number' => ($before?->number ?? 0) + 1, 'attempt' => $order->attempts + 1, 'queued_at' => now(),
            // What was said to the run before holds for this one, as long as the aim is the same.
            'said' => (object) ($before?->plan_version === $order->plan_version ? $before->said : []),
        ])->refresh();
    }

    /**
     * One change of a run by whoever holds it, whole or not at all.
     *
     * @template T
     *
     * @param  Closure(WorkforceRun): T  $write
     * @return T
     *
     * @throws LeaseIsGone
     */
    public function write(WorkforceRun $run, Closure $write): mixed
    {
        return DB::transaction(function () use ($run, $write): mixed {
            OrderBoard::holdTheWorkOf($run->office_id);
            $lease = $run->lease;
            $now = WorkforceRun::query()->whereKey($run->id)->lockForUpdate()->first();

            if ($now === null || $lease === null || $now->lease !== $lease) {
                throw new LeaseIsGone;
            }

            $run->setRawAttributes($now->getAttributes(), true);

            return $write($run);
        });
    }

    /** @param  list<array<string, mixed>>  $steps  columns of `workforce_run_steps` */
    public function plan(WorkforceRun $run, array $steps): void
    {
        $at = (int) WorkforceRunStep::query()->where('run_id', $run->id)->max('position');

        foreach ($steps as $one) {
            WorkforceRunStep::query()->create(['office_id' => $run->office_id, 'run_id' => $run->id, 'position' => ++$at] + $one);
        }

        $run->steps_known = $at;
        $run->save();
    }

    public function begins(WorkforceRun $run, WorkforceRunStep $step, ?string $digest = null): void
    {
        $this->write($run, function (WorkforceRun $run) use ($step, $digest): void {
            $step->fill(['state' => WorkforceRunStep::RUNNING, 'why' => null, 'tries' => $step->tries + 1, 'digest' => $digest ?? $step->digest, 'began_at' => now(), 'ended_at' => null])->save();
            $run->fill(['step' => $step->key] + $this->heard())->save();
            $this->tellOfAStep($run, $step);
        });
    }

    /** @param  array<string, mixed>  $facts  columns of the step */
    public function ends(WorkforceRun $run, WorkforceRunStep $step, string $state, ?string $why = null, array $facts = []): void
    {
        $this->write($run, function (WorkforceRun $run) use ($step, $state, $why, $facts): void {
            $step->fill([...$facts, 'state' => $state, 'why' => $why, 'ended_at' => now()])->save();
            // What was paid for it is written down with it.
            PaidAnswers::forget($run);
            $run->fill(['steps_done' => $this->done($run)] + $this->heard())->save();
            $this->tellOfAStep($run, $step);
        });
    }

    /** What rests on something that changed is waiting again. */
    public function takesBack(WorkforceRun $run, WorkforceRunStep $step): void
    {
        $this->write($run, function (WorkforceRun $run) use ($step): void {
            $step->fill(['state' => WorkforceRunStep::WAITING, 'why' => null, 'result' => null, 'kept_from' => null, 'rests_on' => []])->save();
            $run->fill(['steps_done' => $this->done($run)])->save();
        });
    }

    public function tellThatItBegan(WorkforceRun $run, WorkforceOrder $order): void
    {
        $this->tell($run, $order->department_id, EventType::RunBegan, ['attempt' => $run->attempt, 'steps_known' => $run->steps_known]);
    }

    /** An answer to what a run asked, kept with it for the next one. */
    public function hears(WorkforceRun $run, array $said): void
    {
        $run->fill(['said' => (object) ($said + $run->said)])->save();
    }

    /** The end of a run, inside {@see write()} or a change of the board. */
    public function close(WorkforceRun $run, RunEnd $end, ?Purse $purse = null): void
    {
        $began = $run->began_at !== null;
        // What is asked for anew was not said yet, or did not fit. It is not carried into the next run.
        $run->said = (object) array_diff_key($run->said, array_column($end->asks['fields'] ?? [], null, 'name'));
        $run->fill([
            'state' => WorkforceRun::ENDED, 'outcome' => $end->outcome, 'why' => $end->why, 'asks' => $end->asks, 'ended_at' => now(), 'lease' => null, 'lease_until' => null, 'not_before' => null, ...self::spent($purse?->taken()),
        ])->save();
        WorkforceRunStep::query()->where('run_id', $run->id)->where('state', WorkforceRunStep::RUNNING)->update(['state' => WorkforceRunStep::STOPPED, 'why' => $end->why ?? 'ended', 'ended_at' => now(), 'updated_at' => now()]);

        PaidAnswers::forget($run);

        // It was called off, changed or taken elsewhere. What it made is kept, also where it had passed, and counts for nothing.
        in_array($end->outcome, [WorkforceRun::STOPPED, WorkforceRun::CANCELLED], true) && Results::keepBack('run_id', (int) $run->id);

        // One that never began is nothing that happened.
        $began && $this->tell($run, null, EventType::RunEnded, ['outcome' => $end->outcome, 'why' => $end->why, 'steps_done' => $run->steps_done, 'steps_known' => $run->steps_known]);
    }

    /** Laid by. It keeps what it made, and somebody takes it up when its moment has come. */
    public function rest(WorkforceRun $run, RunEnd $until): void
    {
        $run->fill(['state' => WorkforceRun::QUEUED, 'lease' => null, 'lease_until' => null, 'not_before' => $until->notBefore, 'why' => $until->why, 'step' => null])->save();
        WorkforceRunStep::query()->where('run_id', $run->id)->where('state', WorkforceRunStep::RUNNING)->update(['state' => WorkforceRunStep::WAITING, 'updated_at' => now()]);
    }

    /** @return array<string, mixed> columns for what was spent. Null stays null: nobody knows it */
    public static function spent(?Amounts $all, ?Amounts $before = null): array
    {
        if ($all === null) {
            return [];
        }

        $isMoney = $all->money !== null && ($before === null || $before->money === null || $before->currency === $all->currency);

        return [
            'cost' => ! $isMoney ? null : (string) BigDecimal::of($all->money)->minus($before?->money ?? 0)->toScale(6, RoundingMode::HalfUp), 'cost_currency' => $isMoney ? $all->currency : null,
            'tokens' => $all->tokens === null ? null : max(0, $all->tokens - ($before?->tokens ?? 0)), 'pages' => $all->pages === null ? null : max(0, $all->pages - ($before?->pages ?? 0)),
        ];
    }

    /** @return array<string, mixed> */
    private function heard(): array
    {
        return ['heard_at' => now(), 'lease_until' => RunPulse::leaseEnds()];
    }

    private function done(WorkforceRun $run): int
    {
        return WorkforceRunStep::query()->where('run_id', $run->id)->whereIn('state', WorkforceRunStep::BEHIND)->count();
    }

    private function tellOfAStep(WorkforceRun $run, WorkforceRunStep $step): void
    {
        $this->tell($run, null, EventType::RunStep, ['step' => $step->key, 'state' => $step->state, 'skill' => $step->skill_key, 'steps_done' => $run->steps_done, 'steps_known' => $run->steps_known]);
    }

    private function tell(WorkforceRun $run, ?int $department, EventType $type, array $facts): void
    {
        $this->events->tell(WorkforceOffice::query()->findOrFail($run->office_id), new OfficeEvent(
            $type, Actor::employee($run->deployment()->firstOrFail()), deployment: $run->deployment_id, order: $run->order_id, run: (int) $run->id, department: $department ?? $run->order()->withoutGlobalScopes()->value('department_id'), facts: $facts,
        ));
    }
}
