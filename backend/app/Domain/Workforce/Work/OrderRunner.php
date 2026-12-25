<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Orders\Stage;
use App\Jobs\Workforce\CarryARun;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Illuminate\Support\Facades\DB;

/** Begins, stops and tells of runs. Who works on which and when is for {@see RunTurns}. */
final readonly class OrderRunner implements Runner
{
    public function __construct(private RunBook $book, private OfficeContext $offices) {}

    public function begin(WorkforceOrder $order, ActingFor $by): Started
    {
        return $this->inItsOffice($order, function () use ($order): Started {
            $now = WorkforceOrder::query()->find($order->id);

            if ($now === null || $now->stage !== Stage::Queued || $now->deployment_id === null || $now->on_behalf_of === null) {
                return Started::not('it_is_not_its_turn');
            }

            $run = $this->book->open($now);
            // Whoever comes takes the one whose turn it is, which need not be this one.
            DB::afterCommit(static fn () => CarryARun::dispatch());

            return Started::run((int) $run->id);
        });
    }

    public function stop(WorkforceOrder $order, ActingFor $by, string $why): bool
    {
        return $this->inItsOffice($order, function () use ($order, $why): bool {
            $run = WorkforceRun::query()->where('order_id', $order->id)->where('state', '<>', WorkforceRun::ENDED)->lockForUpdate()->first();

            if ($run === null) {
                return false;
            }

            $isLaidBy = ! OrderBoard::endsIt($why);

            // What is on its way to an end already comes to that end, whatever holds it besides.
            if ($isLaidBy && $run->state === WorkforceRun::STOPPING) {
                return true;
            }

            if ($run->state !== WorkforceRun::QUEUED && $run->isHeld()) {
                $run->fill(['state' => WorkforceRun::STOPPING, 'stop_why' => Results::key($why)])->save();

                return true;
            }

            if ($isLaidBy) {
                $this->book->rest($run, RunEnd::restsUntil(now(), OrderStanding::HELD));
                WorkforceOrder::query()->find($order->id)?->stage === Stage::Running && app(OrderBoard::class)->move($order, Stage::Queued, Actor::platform());

                return false;
            }

            // Nobody is at work on it, so there is nobody to wait for. A worker that comes back finds its lease gone.
            $this->book->close($run, RunEnd::stopped(Results::key($why)));

            return false;
        });
    }

    public function seen(WorkforceOrder $order): ?RunSeen
    {
        return $this->offices->upkeep(static fn (): ?RunSeen => WorkforceRun::query()->where('order_id', $order->id)->orderByDesc('number')->first()?->seen(), WorkforceOffice::query()->whateverTheOffice()->findOrFail($order->office_id));
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    private function inItsOffice(WorkforceOrder $order, \Closure $work): mixed
    {
        return $this->offices->upkeep(static fn (): mixed => DB::transaction(static function () use ($order, $work): mixed {
            OrderBoard::holdTheWorkOf((int) $order->office_id);

            return $work();
        }), WorkforceOffice::query()->whateverTheOffice()->findOrFail($order->office_id));
    }
}
