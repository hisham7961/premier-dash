<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Coming;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\CountriesSoldTo;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Forecast\Ahead;
use App\Domain\Intelligence\Forecast\AheadTold;
use App\Domain\Intelligence\Forecast\DatedNumbers;
use App\Domain\Intelligence\Forecast\Outlook;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Seasons\Seasons;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What may come of a figure: the forecast that exists, over the figure the registry tells, and judged by {@see Ahead}
 * against saying "as last time". What does no better than that is not told as a forecast.
 */
final readonly class MayCome
{
    /** As many periods behind and ahead, by the grain. */
    private const array SPANS = ['week' => [104, 4], 'month' => [24, 3]];

    public function __construct(private Outlook $outlook, private DatedNumbers $dated, private SubscribedFigures $subscribed) {}

    /**
     * @param  AdFigures  $of  the companies, the currency and whoever reads
     * @param  array<string, list<scalar>>  $only
     */
    public function of(ForecastFigure $figure, AdFigures $of, array $only = []): Coming
    {
        [$behind, $ahead] = self::SPANS[$figure->grain];
        $start = Grain::bucketStart($figure->grain, BusinessTime::today());
        $days = DateRange::of(($figure->grain === 'week' ? $start->subWeeks($behind) : $start->subMonthsNoOverflow($behind))->toDateString(), $start->subDay()->toDateString());

        return ReadOnce::of('what may come '.$figure->key.' '.$of->during($days)->context()->fingerprint((string) json_encode($only)), function () use ($figure, $of, $only, $days, $ahead): Coming {
            [$history, $projection] = $figure->isFromTheRegistry ? $this->fromTheRegistry($figure, $of->during($days), $only, $ahead) : $this->subscribed($figure, $of, $days, $ahead);
            ksort($history);
            $end = $figure->grain === 'week' ? $days->end->addWeeks($ahead) : $days->end->addMonthsNoOverflow($ahead);
            $companies = $of->companies();

            return new Coming($figure, $figure->unit === ForecastFigure::MONEY ? $of->currency() : null, $history, $history === [] ? new AheadTold(AheadTold::TOO_SHORT, needs: Ahead::LEAST[$figure->grain]) : Ahead::of(
                $projection, $history, $figure->grain, Seasons::between((string) array_key_first($history), $end->toDateString(), $companies === [] ? null : CountriesSoldTo::in($companies)),
            ));
        });
    }

    /** @param  list<array{on: string, value: string}>  $numbers  one for each finished month that is known, the oldest first */
    public function ofNumbers(ForecastFigure $figure, array $numbers): Coming
    {
        $told = $this->dated->project($numbers, $figure->grain, self::SPANS[$figure->grain][1], BusinessTime::today()->toDateString());
        $history = array_combine(array_column($numbers, 'on'), array_column($numbers, 'value'));

        return new Coming($figure, null, $history, $history === [] ? new AheadTold(AheadTold::TOO_SHORT, needs: Ahead::LEAST[$figure->grain]) : Ahead::of($told->projection, $history, $figure->grain, []));
    }

    /** @return array{0: array<string, string>, 1: mixed} */
    private function fromTheRegistry(ForecastFigure $figure, AdFigures $of, array $only, int $ahead): array
    {
        $told = $this->outlook->project(AnalyticsQuery::asked(array_filter(['metrics' => [$figure->metric], 'grain' => $figure->grain, 'filters' => $only, 'limit' => AnalyticsQuery::MAX_LIMIT]), $of->reader(), $of->context()), $of->context(), $figure->grain, $ahead);
        $history = [];

        foreach ($told['history'] as $one) {
            $history[substr($one['bucket'], 0, 10)] = $one['value'];
        }

        return [$history, $told['projection']];
    }

    /**
     * Who subscribes is told by the day and not summed up: the close of each month stands for it.
     *
     * @return array{0: array<string, string>, 1: mixed}
     */
    private function subscribed(ForecastFigure $figure, AdFigures $of, DateRange $days, int $ahead): array
    {
        $numbers = [];
        $company = count($of->companies()) === 1 ? LegalEntity::query()->find($of->companies()[0]) : null;

        for ($month = CarbonImmutable::parse($days->startDate()); $company !== null && $month->lessThan($days->end); $month = $month->addMonthNoOverflow()) {
            $its = $this->subscribed->figures($company, DateRange::of($month->toDateString(), $month->endOfMonth()->toDateString()), $of->currency())[$figure->key === 'revenue' ? 'monthly' : 'subscribers'];
            $its->isAvailable() && $numbers[] = ['on' => $month->toDateString(), 'value' => $its->decimal()];
        }

        $told = $this->dated->project($numbers, $figure->grain, $ahead, BusinessTime::today()->toDateString());

        return [array_combine(array_column($numbers, 'on'), array_column($numbers, 'value')), $told->projection];
    }
}
