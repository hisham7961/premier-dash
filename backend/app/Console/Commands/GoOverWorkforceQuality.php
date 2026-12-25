<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Quality\Auditing;
use App\Domain\Workforce\Quality\Measures;
use App\Models\WorkforceOffice;
use Illuminate\Console\Command;
use Throwable;

/** Draws finished work for a second look, takes back what nobody needs any more and keeps the month that is over. */
final class GoOverWorkforceQuality extends Command
{
    protected $signature = 'premier:workforce-quality';

    protected $description = 'Have a share of the finished work of every office looked at, and keep the measures of the last month';

    public function handle(WorkforceSwitch $switch, OfficeContext $offices, Auditing $auditing, Measures $measures): int
    {
        if (! $switch->isOn()) {
            return self::SUCCESS;
        }

        foreach ($offices->upkeep(static fn () => WorkforceOffice::query()->with(['members', 'legalEntity'])->orderBy('id')->get()) as $office) {
            try {
                $offices->upkeep(function () use ($office, $auditing, $measures): void {
                    $kept = $measures->keepTheMonth($office);
                    $did = $auditing->goOver($office);
                    $this->line("office {$office->id}: {$did['drawn']} drawn, {$did['contradictions']} contradict, {$did['taken_back']} taken back, {$did['asked_again']} asked again, {$kept} measures kept");
                }, $office);
            } catch (Throwable $broken) {
                // One office does not keep the others from their turn.
                report($broken);
            }
        }

        return self::SUCCESS;
    }
}
