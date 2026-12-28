<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Intelligence\Told\Lives;
use App\Domain\Strategy\Said;

/**
 * What a source told of the days before it came to a company counts where it was on those days. A page about such days
 * says so beside the source: the nought of a company that did not have it yet is not a quiet month.
 */
final class HeldElsewhere
{
    /**
     * @param  list<Covered>  $lines
     * @return list<Covered>
     */
    public static function told(array $lines, Ask $ask): array
    {
        $sources = array_values(array_unique(array_map(static fn (Covered $one): int => (int) $one->source, array_filter($lines, self::hasDays(...)))));

        if ($sources === []) {
            return $lines;
        }

        $lives = Lives::of($sources);
        $start = $ask->days->startDate();

        return array_map(static function (Covered $one) use ($lives, $ask, $start): Covered {
            $since = self::hasDays($one) && $lives->company((int) $one->source) === $one->company ? $lives->since((int) $one->source) : null;

            if ($since === null || $since <= $start || ! $lives->wasElsewhere((int) $one->source, $ask->companies, $start, min($since, $ask->days->end->addDay()->toDateString()))) {
                return $one;
            }

            $isLess = in_array($one->state, [Covered::COMPLETE, Covered::VERIFIED, Covered::STALE], true);

            return new Covered(
                $one->company, $one->dataset, $one->source, $one->name, $isLess ? Covered::PARTIAL : $one->state, max($one->from ?? $since, $since), $one->to, $one->seenAt, null,
                $isLess ? Said::of('enterprise_ground.came_later', ['day' => $since]) : $one->why,
            );
        }, $lines);
    }

    /** Whether it tells of the days that are asked about. What only stands belongs to whoever has the source now. */
    private static function hasDays(Covered $one): bool
    {
        return $one->source !== null && isset(Datasets::all()[$one->dataset]) && ! Datasets::all()[$one->dataset]->isStanding() && ! in_array($one->dataset, ['stock', 'balances'], true);
    }
}
