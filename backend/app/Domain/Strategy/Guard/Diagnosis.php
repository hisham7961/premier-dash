<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Watch\Clue;
use App\Domain\Intelligence\Insights\Watch\WhyItMoved;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;

/**
 * What speaks for a finding, what against it, and what else would look the same.
 *
 * None of it is called a cause: two figures that moved together are only that. How sure the center is
 * follows from what was found here and from nothing a model said.
 */
final readonly class Diagnosis
{
    public function __construct(private WhyItMoved $why) {}

    /**
     * @param  list<string>  $notRead  figures whose books were not read well enough
     * @return list<array<string, mixed>> each with the permissions its own figure needs
     */
    public function of(Question $question, MetricContext $context, array $notRead = []): array
    {
        return $question->why === null ? [] : array_map(static fn (Clue $one): array => [
            'key' => $one->key, 'role' => $one->role, 'metric' => $one->metric,
            'now' => $one->now->toKept(), 'before' => $one->before->toKept(), 'change' => $one->change, 'in_points' => $one->inPoints,
            'days' => [$one->days->startDate(), $one->days->endDate()], 'days_before' => [$one->daysBefore->startDate(), $one->daysBefore->endDate()],
            'needs' => array_values(array_unique([Permissions::STRATEGY_VIEW_FINANCE, ...MetricRegistry::permissionsBehind([$one->metric])])),
        ], $this->why->clues($question->why, $context, $notRead));
    }

    /** @param  list<array<string, mixed>>  $clues */
    public function confidence(Finding $finding, array $clues, int $detectors): Confidence
    {
        $count = static fn (string $role): int => count(array_filter($clues, static fn (array $one): bool => $one['role'] === $role));
        [$for, $against, $other, $unknown] = array_map($count, [Clue::SUPPORTS, Clue::CONTRADICTS, Clue::ALTERNATIVE, Clue::UNKNOWN]);
        $because = array_values(array_filter([
            $detectors > 1 ? Said::of('strategy_guard.sure.several_questions', ['count' => (string) $detectors]) : null,
            $for > 0 ? Said::of('strategy_guard.sure.for', ['count' => (string) $for]) : null,
            $against > 0 ? Said::of('strategy_guard.sure.against', ['count' => (string) $against]) : null,
            $other > 0 ? Said::of('strategy_guard.sure.other', ['count' => (string) $other]) : null,
            $unknown > 0 ? Said::of('strategy_guard.sure.unknown', ['count' => (string) $unknown]) : null,
            $finding->limitations !== [] ? Said::of('strategy_guard.sure.limited') : null,
        ]));
        $weight = min($for, 2) + ($detectors > 1 ? 1 : 0) - $against - $other - ($finding->limitations !== [] ? 1 : 0);

        return Confidence::of(match (true) {
            $weight >= 2 => Confidence::HIGH,
            $weight >= 0 => Confidence::MEDIUM,
            default => Confidence::LOW,
        }, ...$because === [] ? [Said::of('strategy_guard.sure.counted')] : $because);
    }
}
