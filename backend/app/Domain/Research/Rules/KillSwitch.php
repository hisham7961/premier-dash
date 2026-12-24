<?php

declare(strict_types=1);

namespace App\Domain\Research\Rules;

use App\Domain\Access\AuditLogger;
use App\Domain\Research\Why;
use App\Models\AppSetting;
use App\Models\User;

/**
 * One switch that stops all reading of the public web at once.
 *
 * Asked before every request that goes out, also between two hops of one page, and read from the
 * database each time: a switch that works in ten minutes is not one.
 */
final class KillSwitch
{
    private const KEY = 'research.paused';

    public function __construct(private readonly AuditLogger $audit) {}

    public function whyNot(): ?string
    {
        return match (true) {
            ! config('premier.research.enabled') => Why::TURNED_OFF,
            $this->isPaused() => Why::ALL_PAUSED,
            default => null,
        };
    }

    public function isPaused(): bool
    {
        return (bool) (AppSetting::query()->where('key', self::KEY)->first()?->value['v'] ?? false);
    }

    public function pause(User $by): void
    {
        $this->turn(true, $by);
    }

    public function resume(User $by): void
    {
        $this->turn(false, $by);
    }

    private function turn(bool $paused, User $by): void
    {
        $before = $this->isPaused();
        AppSetting::set(self::KEY, $paused, 'research', userId: $by->id);

        if ($before !== $paused) {
            $this->audit->log($paused ? 'research.paused' : 'research.resumed', null, [], [], $by);
        }
    }
}
