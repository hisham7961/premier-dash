<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\AnalyticsQuery;
use Closure;

/**
 * Which figures over told facts were asked for while a file was made, so that it can be said later whether they still come
 * to the same. A question about a part of them, by a filter, is not kept: it is no figure of a company.
 */
final class Overheard
{
    /** @var ?array<string, array{figure: string, companies: list<int>, from: string, to: string, currency: string, with_tax: bool}> */
    private static ?array $heard = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return array{0: T, 1: list<array{figure: string, companies: list<int>, from: string, to: string, currency: string, with_tax: bool}>}
     */
    public static function during(Closure $work): array
    {
        [$before, self::$heard] = [self::$heard, []];

        try {
            return [$work(), array_values(self::$heard)];
        } finally {
            self::$heard = $before;
        }
    }

    public static function isListening(): bool
    {
        return self::$heard !== null;
    }

    public static function note(AnalyticsQuery $query, MetricContext $context): void
    {
        if (self::$heard === null || $query->filters !== [] || $context->entityIds === []) {
            return;
        }

        foreach ($query->resolvedMetrics() as $figure) {
            $one = ['figure' => $figure, 'companies' => $context->entityIds, 'from' => $context->range->startDate(), 'to' => $context->range->endDate(), 'currency' => $context->reportingCurrency, 'with_tax' => $context->includeTax];
            self::$heard[json_encode($one, JSON_THROW_ON_ERROR)] = $one;
        }
    }
}
