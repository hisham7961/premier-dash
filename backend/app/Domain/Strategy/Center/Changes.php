<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Models\LegalEntity;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tells every part of the center that something changed which its conclusions may rest on.
 *
 * Whoever changed it calls {@see self::tell()} once. The parts are told after the change is written, and one
 * that fails keeps nobody else from hearing of it. For a company the center is off or paused for, nobody is
 * told: what became old meanwhile is found when somebody looks, by its digest and its days.
 */
final readonly class Changes
{
    public function __construct(private Container $parts, private StrategySwitch $switch) {}

    public function tell(LegalEntity $company, Change $change): void
    {
        DB::afterCommit(function () use ($company, $change): void {
            if (! $this->switch->worksFor($company)) {
                return;
            }

            foreach ($this->parts->tagged(HearsOfAChange::class) as $part) {
                try {
                    $part->changed($company, $change);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });
    }
}
