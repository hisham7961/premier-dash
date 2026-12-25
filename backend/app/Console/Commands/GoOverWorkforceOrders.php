<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\OrderNotices;
use App\Domain\Workforce\Recovery\Alarm;
use App\Domain\Workforce\Recovery\LateWork;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Rhythm\WhatIsLookedFor;
use App\Domain\Workforce\Tower\HealthOfRunning;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Console\Command;
use Throwable;

final class GoOverWorkforceOrders extends Command
{
    protected $signature = 'premier:workforce-orders';

    protected $description = 'Release what waits for nothing any more, put down what nobody can do, tell of what is overdue or goes wrong, and look for what an employee is set to hear of';

    public function handle(OfficeContext $offices, WorkforceSwitch $switch, OrderBoard $board, OrderNotices $notices, WhatIsLookedFor $looks, LateWork $late, Alarm $alarm, OfficeHours $hours): int
    {
        $changed = 0;

        foreach ($offices->upkeep(static fn (): array => WorkforceOffice::query()->orderBy('id')->pluck('id')->all()) as $id) {
            // What is wrong with one office keeps no other from its turn. One that rests keeps its work as it is.
            try {
                $office = $offices->upkeep(static fn (): WorkforceOffice => WorkforceOffice::query()->findOrFail($id));

                // Where its companies are, by which clock and with which weekend may have been recorded anew.
                $offices->upkeep(static fn (): int => $hours->reckonAnew($office), $office);

                if ($offices->upkeep(static fn (): bool => $switch->worksFor($office), $office)) {
                    $changed += $board->tidy($office);
                    $offices->upkeep(fn () => $this->tellOfTheOverdue($office, $notices), $office);
                    $offices->upkeep(static fn (): int => $looks->in($office), $office);
                    $offices->upkeep(static function () use ($office, $late, $alarm): void {
                        $late->tell($office);
                        $alarm->look($office);
                    }, $office);
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info($changed.' pieces of work changed.');
        HealthOfRunning::looked('premier:workforce-orders');

        return self::SUCCESS;
    }

    private function tellOfTheOverdue(WorkforceOffice $office, OrderNotices $notices): void
    {
        // Each day is told once: the notice of a day that was told before is not made again.
        OrderList::overdue(WorkforceOrder::query()->where('office_id', $office->id))->where('due_at', '>=', now()->subDays(7)->utc())
            ->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])
            ->lazyById(100)->each(static fn (WorkforceOrder $order) => $order->task === null ? null : $notices->overdue($order, $order->task, $office));
    }
}
