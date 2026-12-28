<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;

/**
 * One line for each area: the figure that says most of it, as the registry works it out, and what it did since the same
 * number of days before. Of several figures of an area it is the first that somebody tells, so that a company without
 * shops is told by its invoices. An area this reader may not open has no line.
 */
final readonly class AreaLines
{
    /** By area: the right to it, where it opens, and the figures it can be told by. */
    private const AREAS = [
        'commerce' => [P::ENTERPRISE_VIEW_COMMERCE, '/enterprise/commerce', ['store_sales']],
        'finance' => [null, '/finance', ['revenue']],
        'treasury' => [P::ENTERPRISE_VIEW_TREASURY, '/enterprise/treasury', ['received']],
        'marketing' => [P::ENTERPRISE_VIEW_MARKETING, '/enterprise/marketing', ['ad_spend']],
        'supply' => [P::ENTERPRISE_VIEW_SUPPLY, '/enterprise/supply', ['parcel_delivery_rate']],
        'technology' => [P::ENTERPRISE_VIEW_TECHNOLOGY, '/enterprise/technology', ['service_uptime']],
    ];

    /** @return list<array{area: string, title: Said, value: Metric, before: Metric, isMoreBetter: ?bool, link: string}> */
    public function of(Ask $ask): array
    {
        return ReadOnce::of('the areas for '.$ask->reader->id.' of '.implode(',', $ask->companies).' in '.$ask->days->key().$ask->currency, function () use ($ask): array {
            $wanted = [];

            foreach (self::AREAS as $area => [$right, $link, $figures]) {
                if ($right === null || $ask->has($right)) {
                    $wanted[$area] = MetricRegistry::readableBy($ask->reader, $figures);
                }
            }

            $all = array_values(array_unique(array_merge(...array_values($wanted))));

            if ($all === []) {
                return [];
            }

            $now = AdFigures::for($ask)->totals($all);
            $told = array_filter(array_map(static fn (array $some): ?string => array_find($some, static fn (string $one): bool => $now[$one]->isAvailable()), $wanted));
            $before = $told === [] ? [] : AdFigures::for($ask)->during(self::before($ask))->totals(array_values(array_unique($told)));
            $lines = [];

            foreach ($told as $area => $figure) {
                $its = MetricRegistry::get($figure);
                $lines[] = [
                    'area' => $area, 'title' => Said::of('enterprise_tower.lines.of', ['area' => Said::of('enterprise_tower.lines.'.$area), 'figure' => ['en' => $its->label, 'ar' => $its->labelAr]]),
                    'value' => $now[$figure], 'before' => $before[$figure], 'isMoreBetter' => $its->higherIsBetter, 'link' => self::AREAS[$area][1].(str_starts_with(self::AREAS[$area][1], TowerPages::HOME) ? '?'.TowerPages::of($ask->companies) : ''),
                ];
            }

            return $lines;
        });
    }

    /** The days it is held against: the ones that were asked for, else as many just before. */
    private static function before(Ask $ask): DateRange
    {
        return $ask->against ?? $ask->days->previous();
    }
}
