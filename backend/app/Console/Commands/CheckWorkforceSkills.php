<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Models\WorkforceHeard;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSkillUse;
use Illuminate\Console\Command;

/** Holds every skill to its contract, turns off what no longer keeps it, and forgets uses that are long past. */
final class CheckWorkforceSkills extends Command
{
    protected $signature = 'premier:workforce-skills';

    protected $description = 'Hold every skill of the workforce to its contract, and forget old uses';

    private const AT_ONCE = 1000;

    public function handle(SkillRegister $register, OfficeContext $offices, WorkforceSwitch $switch): int
    {
        if (! $switch->isOn()) {
            return self::SUCCESS;
        }

        $off = $register->settle();
        $days = (int) config('premier.workforce.skill_uses_keep_days');
        $gone = $days <= 0 ? 0 : $offices->upkeep(static function () use ($days): int {
            $gone = 0;

            do {
                $some = WorkforceSkillUse::query()->where('used_at', '<', now()->subDays($days))->orderBy('id')->limit(self::AT_ONCE)->pluck('id');
                $gone += $some->isEmpty() ? 0 : WorkforceSkillUse::query()->whereKey($some->all())->delete();
            } while ($some->count() === self::AT_ONCE);

            return $gone;
        });
        // What was heard is a reason for work, and the work keeps its own. What still waits stays.
        $heard = (int) config('premier.workforce.heard.keep_days');
        $gone += $heard <= 0 ? 0 : $offices->upkeep(static fn (): int => WorkforceHeard::query()->where('state', '<>', WorkforceHeard::WAITING)->where('heard_at', '<', now()->subDays($heard)->utc())
            ->whereNotIn('id', WorkforceOrder::query()->whateverItNeeds()->where('came_from', 'heard')->whereNotIn('stage', Stage::settled())->select('came_from_id'))->delete());
        $this->info("{$off} skill(s) went off, {$gone} old line(s) forgotten.");

        return self::SUCCESS;
    }
}
