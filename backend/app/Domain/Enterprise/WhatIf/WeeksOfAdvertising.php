<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Response\Response;
use App\Domain\Intelligence\Response\ResponseTold;
use App\Domain\Intelligence\Response\Week;
use App\Domain\Support\ReadOnce;

/** The whole weeks of the last year, the spend of an account or a campaign beside all that the shops sold, handed to `Response`. */
final class WeeksOfAdvertising
{
    private const int WEEKS = 52;

    /**
     * @param  list<string>  $keys  as the figures name them
     * @return array<string, ResponseTold>
     */
    public function learnedOf(Asked $ask, string $by, array $keys): array
    {
        if ($keys === [] || MetricRegistry::readableBy($ask->reader, ['store_sales_net', 'ad_spend']) !== ['store_sales_net', 'ad_spend']) {
            return [];
        }

        $end = Grain::bucketStart('week', min(BusinessTime::today(), $ask->days->end->addDay()))->subDay();
        $figures = new FiguresOfTheGround($ask->over(DateRange::of($end->subWeeks(self::WEEKS)->addDay()->toDateString(), $end->toDateString())));

        return ReadOnce::of('how sales follow '.$by.' '.$figures->figures->context()->fingerprint(implode(',', $keys)), static function () use ($figures, $by, $keys): array {
            // A week in which not every shop is known would look like one that sold less.
            $sales = array_filter(array_map(static fn (array $one): Metric => $one['store_sales_net'], $figures->figures->course(['store_sales_net'], 'week')), static fn (Metric $one): bool => $one->isAvailable() && ! $one->isEstimated());
            $found = [];

            foreach ($keys as $key) {
                $spend = $figures->figures->course(['ad_spend'], 'week', [$by => [$key]]);
                $weeks = [];

                foreach ($sales as $on => $sold) {
                    $its = $spend[$on]['ad_spend'] ?? null;
                    // A week without a word of an account is not one in which it spent nothing.
                    $its === null || ! $its->isAvailable() || $its->isEstimated() || $weeks[] = new Week((string) $on, (string) $its->decimal(), (string) $sold->decimal());
                }

                $found[$key] = Response::of($weeks);
            }

            return $found;
        });
    }
}
