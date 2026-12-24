<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Watch\WhyItMoved;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyIncident;
use Carbon\CarbonImmutable;

/**
 * How the figure behind an incident went, month after month up to the day it was last found.
 *
 * It is the figure of the whole company, as the clues beside it are, also where the incident is about one
 * product or one customer; `of_all` says so. A month that is not over is told as the days it is.
 */
final readonly class Course
{
    private const MONTHS = 13;

    public function __construct(private Questions $questions, private CompanyFigures $figures) {}

    /** @return array{metric: string, of_all: bool, points: list<Figure>}|null */
    public function of(Knowledge $who, StrategyIncident $incident): ?array
    {
        $latest = $incident->findings()->orderByDesc('id')->first();
        $kind = $latest === null ? null : $this->questions->get($latest->detector)?->why;
        $metric = $kind === null ? null : WhyItMoved::mainOf($kind);

        if ($metric === null) {
            return null;
        }

        $to = CarbonImmutable::parse((string) $incident->findings()->max('days_to'))->startOfDay();
        $points = $this->figures->series($who->company, $metric, 'month', DateRange::of($to->startOfMonth()->subMonths(self::MONTHS - 1), $to));

        return $points === [] ? null : ['metric' => $metric, 'of_all' => ($incident->impact['key'] ?? null) !== null, 'points' => $points];
    }
}
