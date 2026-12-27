<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Fabric\Authority\Speaks;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Told\ToldSources;
use App\Models\User;

/** The figures of one month as they are and as they would be if somebody else were believed. Worked out, and nothing of it kept. */
final readonly class WhatItWouldChange
{
    private const int MOST = 12;

    public function __construct(private FigureNow $figures) {}

    /**
     * @param  string  $month  `2026-05`
     * @return list<array{figure: string, before: array<string, mixed>, after: array<string, mixed>, is_other: bool}>
     */
    public function in(Speaks $asked, string $month, string $currency): array
    {
        $figures = array_slice(array_keys(self::restingOn($asked->fact)), 0, self::MOST);

        if ($figures === []) {
            return [];
        }

        [$from, $to] = [$month.'-01', date('Y-m-t', (int) strtotime($month.'-01 12:00:00 UTC'))];
        $before = $this->figures->of($asked->company, $figures, $from, $to, $currency);
        $after = ApprovedVoices::asIf($asked, fn (): array => $this->figures->of($asked->company, $figures, $from, $to, $currency));
        $kept = static fn (Metric $one): array => $one->toKept();

        return array_map(static fn (string $id): array => ['figure' => $id, 'before' => $kept($before[$id]), 'after' => $kept($after[$id]), 'is_other' => $before[$id]->decimal() !== $after[$id]->decimal()], $figures);
    }

    /**
     * What was compared, for this reader: a figure they may not read is left out, and how many those are is said.
     *
     * @param  list<array{figure: string, before: array<string, mixed>, after: array<string, mixed>, is_other: bool}>  $compared
     * @return array{rows: list<array<string, mixed>>, left_out: int}
     */
    public static function shownTo(User $reader, array $compared): array
    {
        $rows = [];

        foreach ($compared as $one) {
            $metric = MetricRegistry::all()[$one['figure']] ?? null;

            if ($metric !== null && array_all($metric->needs(), static fn (string $needed): bool => $reader->firstMissing(Permissions::figuresNeed($needed)) === null)) {
                $rows[] = ['figure' => $metric->id, 'name' => ['en' => $metric->label, 'ar' => $metric->labelAr], 'before' => Metric::fromKept($one['before']), 'after' => Metric::fromKept($one['after']), 'is_other' => $one['is_other']];
            }
        }

        return ['rows' => $rows, 'left_out' => count($compared) - count($rows)];
    }

    /** @return array<string, MetricDefinition> figures over told facts of this kind, those that are read and not worked out first */
    public static function restingOn(string $fact): array
    {
        $found = array_filter(MetricRegistry::all(), static fn (MetricDefinition $one): bool => ToldSources::find($one->source)?->fact === $fact);
        uasort($found, static fn (MetricDefinition $one, MetricDefinition $other): int => (int) $one->isDerived() <=> (int) $other->isDerived());

        return $found;
    }
}
