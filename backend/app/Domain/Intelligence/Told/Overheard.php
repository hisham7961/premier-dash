<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryResult;
use Closure;

/**
 * Which figures over told facts were asked for while a file was made, so that it can be said later whether they still come
 * to the same. A question about a part of them, by a filter, is not kept: it is no figure of a company.
 */
final class Overheard
{
    /** @var ?array<string, array{figure: string, companies: list<int>, from: string, to: string, currency: string, with_tax: bool, result: ?Metric, spoke: list<array<string, mixed>>, seen_to: array<string, int>}> */
    private static ?array $heard = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return array{0: T, 1: list<array{figure: string, companies: list<int>, from: string, to: string, currency: string, with_tax: bool, result: ?Metric, spoke: list<array<string, mixed>>, seen_to: array<string, int>}>}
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

    /**
     * What was told to a file is kept as it was told, with who was believed and how far the records went before it was asked.
     * A total over several companies is none of any of them, so there is no result with it.
     *
     * @param  Closure(): QueryResult  $answer
     */
    public static function hear(AnalyticsQuery $query, MetricContext $context, Closure $answer): QueryResult
    {
        if (self::$heard === null || $query->filters !== [] || $context->entityIds === []) {
            return $answer();
        }

        $asked = [];

        foreach ($query->resolvedMetrics() as $figure) {
            $one = ['figure' => $figure, 'companies' => $context->entityIds, 'from' => $context->range->startDate(), 'to' => $context->range->endDate(), 'currency' => $context->reportingCurrency, 'with_tax' => $context->includeTax];
            $key = json_encode($one, JSON_THROW_ON_ERROR);
            $isKept = isset(self::$heard[$key]) || count($context->entityIds) !== 1 || ToldSources::find(MetricRegistry::get($figure)->source) === null;
            isset(self::$heard[$key]) || $asked[$key] = [...$one, 'result' => null, ...($isKept ? ['spoke' => [], 'seen_to' => []] : app(RemembersWhatItRestsOn::class)->of($context->entityIds[0], $figure, $one['from'], $one['to']))];
        }

        $result = $answer();

        foreach ($asked as $key => $one) {
            self::$heard[$key] ??= [...$one, 'result' => count($one['companies']) === 1 ? ($result->totals[$one['figure']] ?? null) : null];
        }

        return $result;
    }
}
