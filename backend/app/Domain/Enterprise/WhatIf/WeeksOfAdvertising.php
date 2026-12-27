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
use App\Domain\Intelligence\WhatIf\Models\Number;
use App\Domain\Support\ReadOnce;

/**
 * The whole weeks of the last year, the spend of an account or a campaign beside all that the shops sold, handed to
 * `Response` with what all other advertising cost in the same week. What is learned of all of them together is held
 * against what was sold: a sale is never credited to two of them.
 */
final class WeeksOfAdvertising
{
    private const int WEEKS = 52;

    /** The curves together may say so much of all that was sold, out of a hundred: weeks lie around a curve and not on it. */
    public const int MOST_OF_WHAT_WAS_SOLD = 105;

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
            $all = $figures->figures->course(['ad_spend'], 'week');
            $found = $averages = [];

            foreach ($keys as $key) {
                $spend = $figures->figures->course(['ad_spend'], 'week', [$by => [$key]]);
                $weeks = [];

                foreach ($sales as $on => $sold) {
                    [$its, $of] = [$spend[$on]['ad_spend'] ?? null, $all[$on]['ad_spend'] ?? null];
                    // A week without a word of an account is not one in which it spent nothing, nor is one in which the others are not known.
                    if (array_all([$its, $of], static fn (?Metric $one): bool => $one !== null && $one->isAvailable() && ! $one->isEstimated())) {
                        $weeks[] = new Week((string) $on, (string) $its->decimal(), (string) $sold->decimal(), bcsub((string) $of->decimal(), (string) $its->decimal(), 6));
                    }
                }

                $found[$key] = Response::of($weeks);
                $averages[$key] = $weeks === [] ? null : Number::sum(array_map(static fn (Week $one): Number => Number::of($one->spend), $weeks))->over(count($weeks));
            }

            return self::heldAgainst($sales, $found, $averages);
        });
    }

    /**
     * @param  array<string, Metric>  $sales  by the week
     * @param  array<string, ResponseTold>  $found
     * @param  array<string, ?Number>  $averages  what each spends in a week
     * @return array<string, ResponseTold>
     */
    private static function heldAgainst(array $sales, array $found, array $averages): array
    {
        $learned = array_filter($found, static fn (ResponseTold $one): bool => $one->isLearned());
        $bring = Number::sum(array_map(static fn (int|string $key): Number => $learned[$key]->curve->brings($averages[$key]), array_keys($learned)));
        $sold = Number::sum(array_map(static fn (Metric $one): Number => Number::of($one->decimal()), $sales));

        if ($learned === [] || ! $bring->times(count($sales) * 100)->isAbove($sold->times(self::MOST_OF_WHAT_WAS_SOLD))) {
            return $found;
        }

        return array_map(static fn (ResponseTold $one): ResponseTold => $one->isLearned() ? new ResponseTold(ResponseTold::MORE_THAN_WAS_SOLD, $one->weeks, null, $one->error, $one->without, $one->seenLeast, $one->seenMost) : $one, $found);
    }
}
