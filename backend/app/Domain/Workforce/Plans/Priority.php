<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Models\WorkforceProject;
use Carbon\CarbonImmutable;

/**
 * Which project comes first, and why: the day it is wanted by, how much somebody pressed for it, what waits for it and
 * its risk. Each reason has its own weight and is told, so that the order can be followed by whoever reads it.
 */
final class Priority
{
    private const PRESSES = ['urgent' => 40, 'high' => 25, 'normal' => 10, 'low' => 0];

    private const WAITS = [WorkforceProject::TO_DECIDE => 20, WorkforceProject::STUCK => 20, WorkforceProject::PROPOSED => 10, WorkforceProject::PLANNING => 5];

    private const RISK = ['sensitive' => 10, 'moderate' => 5, 'routine' => 0];

    /** As much as a day that is over weighs, and what a day takes from it. */
    private const DUE = 50;

    private const EACH_DAY = 3;

    /**
     * @param  int  $waiting  how many pieces of work wait for something here
     * @return array{weight: int, because: list<array{key: string, weight: int, with: array<string, int|string>}>}
     */
    public static function of(WorkforceProject $project, CarbonImmutable $today, int $waiting = 0): array
    {
        $days = $project->due_on === null ? null : (int) CarbonImmutable::parse($today->toDateString())->diffInDays(CarbonImmutable::parse($project->due_on->toDateString()));
        $because = $project->isOpen() ? [
            ['key' => $days !== null && $days < 0 ? 'late' : 'due', 'weight' => $days === null ? 0 : max(0, self::DUE - max(0, $days) * self::EACH_DAY), 'with' => ['days' => abs($days ?? 0)]],
            ['key' => 'pressed', 'weight' => self::PRESSES[$project->priority], 'with' => ['priority' => $project->priority]],
            ['key' => 'waits_for_a_person', 'weight' => self::WAITS[$project->state] ?? 0, 'with' => ['state' => $project->state]],
            ['key' => 'others_wait', 'weight' => min(15, $waiting * 3), 'with' => ['count' => $waiting]],
            ['key' => 'risk', 'weight' => self::RISK[$project->risk], 'with' => ['risk' => $project->risk]],
        ] : [];
        $because = array_values(array_filter($because, static fn (array $one): bool => $one['weight'] > 0));
        usort($because, static fn (array $one, array $other): int => $other['weight'] <=> $one['weight']);

        return ['weight' => array_sum(array_column($because, 'weight')), 'because' => $because];
    }
}
