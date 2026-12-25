<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Models\WorkforceSkillUse;
use Illuminate\Console\Command;

/** Holds every skill to its contract, turns off what no longer keeps it, and forgets uses that are long past. */
final class CheckWorkforceSkills extends Command
{
    protected $signature = 'premier:workforce-skills';

    protected $description = 'Hold every skill of the workforce to its contract, and forget old uses';

    private const AT_ONCE = 1000;

    public function handle(SkillRegister $register, OfficeContext $offices): int
    {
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
        $this->info("{$off} skill(s) went off, {$gone} old use(s) forgotten.");

        return self::SUCCESS;
    }
}
