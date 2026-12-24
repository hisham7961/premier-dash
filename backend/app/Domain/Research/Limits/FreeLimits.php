<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\AuditLogger;
use App\Domain\Research\Allowance;
use App\Models\AppSetting;
use App\Models\User;

/** What every company may read for nothing until somebody sets a budget of its own. An administrator changes it. */
final readonly class FreeLimits
{
    public const SETTING = 'research.free_limits';

    /** Enough to follow a few dozen pages a day, and too little to be a burden to anybody's site. */
    public const AS_SHIPPED = [
        Allowance::PAGES => [Unit::RUN => 60, Unit::DAY => 400, Unit::MONTH => 6_000],
        Allowance::BYTES => [Unit::RUN => 150_000_000, Unit::DAY => 1_000_000_000, Unit::MONTH => 15_000_000_000],
        Allowance::SECONDS => [Unit::RUN => 1_800, Unit::DAY => 14_400, Unit::MONTH => 220_000],
        Allowance::RENDERS => [Unit::RUN => 10, Unit::DAY => 60, Unit::MONTH => 900],
        Allowance::SEARCHES => [Unit::RUN => 20, Unit::DAY => 120, Unit::MONTH => 1_800],
    ];

    public function __construct(private AuditLogger $audit) {}

    /** @return array<string, array<string, int>> unit => window => how much */
    public function now(): array
    {
        $set = (array) AppSetting::get(self::SETTING, []);

        $now = [];

        foreach (self::AS_SHIPPED as $unit => $windows) {
            $now[$unit] = [...$windows, ...array_map(intval(...), array_intersect_key((array) ($set[$unit] ?? []), $windows))];
        }

        return $now;
    }

    /** @param  array<string, array<string, int>>  $limits */
    public function set(array $limits, User $by): void
    {
        $before = $this->now();
        AppSetting::set(self::SETTING, $limits, 'research', userId: (int) $by->id);
        $this->audit->log('research.free_limits_changed', null, ['before' => $before, 'after' => $this->now()], [], $by);
    }
}
