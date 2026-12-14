<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Intelligence\Grain;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Projects a measured series forward, having first proved on that series which method to use.
 *
 * The whole design is one idea: **no method is trusted, each is scored.** Every method the
 * history is long enough to support is backtested over the same held-out buckets, and the one
 * with the smallest mean absolute error wins. The losers are returned too, with their errors,
 * so the choice is inspectable rather than asserted.
 *
 * Nothing here is learned, fitted iteratively or random. The same history gives the same
 * projection every time, which is what makes it checkable — and, per section 15, it is
 * deterministic statistics rather than anything a language model produced.
 */
final class ForecastEngine
{
    /** Below this, no method is offered at all, whatever its own minimum says. */
    public const FLOOR = 4;

    /** How many held-out windows the backtest scores over, at most. */
    public const FOLDS = 4;

    /** 1.96 standard errors — the usual 95% band for a symmetric error distribution. */
    private const Z = '1.96';

    /**
     * @param  int  $horizon  How many buckets to project.
     * @param  string|null  $force  A method to use instead of the best-scoring one.
     */
    public function project(Series $history, string $grain, int $horizon, ?string $force = null): Projection
    {
        $count = $history->count();

        if ($count < self::FLOOR) {
            return Projection::insufficient(
                'Not enough measured history to project from. At least '.self::FLOOR.' complete buckets are needed, and this question has '.$count.'.',
                'لا يوجد تاريخ مقاس كافٍ للإسقاط. المطلوب '.self::FLOOR.' فترات كاملة على الأقل، وهذا السؤال لديه '.$count.'.',
                needs: self::FLOOR,
                has: $count,
            );
        }

        $season = ForecastMethod::seasonFor($grain);
        $candidates = $this->candidates($history, $season, $force);

        if ($candidates === []) {
            return Projection::insufficient(
                $force !== null
                    ? 'That method needs more history than this question has.'
                    : 'No projection method fits this history.',
                $force !== null
                    ? 'تحتاج هذه الطريقة إلى تاريخ أطول مما لدى هذا السؤال.'
                    : 'لا توجد طريقة إسقاط تناسب هذا التاريخ.',
                needs: $force !== null ? ForecastMethod::minimumObservations($force, $season) : null,
                has: $count,
            );
        }

        $scored = [];
        $best = null;
        $bestAccuracy = null;

        foreach ($candidates as $method) {
            $accuracy = $this->backtest($history, $method, $season, $horizon);
            $scored[] = ['method' => $method, 'accuracy' => $accuracy];

            // Strictly better, so a tie goes to the method already chosen; the candidate
            // order runs from simplest to most elaborate, and a tie never buys complexity.
            if ($accuracy->mae !== null && ($bestAccuracy === null || $accuracy->mae->compareTo($bestAccuracy->mae) < 0)) {
                $best = $method;
                $bestAccuracy = $accuracy;
            }
        }

        if ($best === null) {
            // Every candidate was unscoreable — the history is too short to hold out from.
            // The simplest candidate is used, and its interval is withheld rather than
            // invented from no measured errors at all.
            $best = $candidates[0];
            $bestAccuracy = Accuracy::none();
        }

        $values = ForecastMethod::project($best, $history, $horizon, $season) ?? [];
        $buckets = $this->futureBuckets($history, $grain, $horizon);
        $interval = $bestAccuracy->rmse;

        $points = [];

        foreach ($values as $step => $value) {
            [$lower, $upper] = $this->band($value, $interval, $step + 1);
            $points[] = [
                'bucket' => $buckets[$step],
                'value' => $value,
                'lower' => $lower,
                'upper' => $upper,
            ];
        }

        return Projection::made(
            $best,
            $points,
            $bestAccuracy,
            ForecastMethod::needsSeason($best) ? $season : null,
            $scored,
            // A band is drawn only where there were errors to measure. Backtest folds that
            // were all exact give a width of zero, and a zero-width band reads as certainty
            // rather than as the absence of evidence, so none is drawn.
            $interval !== null && ! $interval->isZero(),
        );
    }

    /**
     * The methods this history is long enough for, simplest first.
     *
     * @return list<string>
     */
    private function candidates(Series $history, ?int $season, ?string $force): array
    {
        $wanted = $force !== null ? [$force] : ForecastMethod::ALL;
        $out = [];

        foreach ($wanted as $method) {
            if (! in_array($method, ForecastMethod::ALL, true)) {
                continue;
            }

            if (ForecastMethod::needsSeason($method) && $season === null) {
                continue;
            }

            if ($history->count() < ForecastMethod::minimumObservations($method, $season)) {
                continue;
            }

            $out[] = $method;
        }

        return $out;
    }

    /**
     * Rolling-origin backtest: fit on a prefix, score against what came next, step forward.
     *
     * The window is the horizon being asked for, so a method is judged on the distance it
     * will actually be used over — a method that is excellent one bucket ahead and useless
     * six ahead must not win a six-bucket question.
     */
    private function backtest(Series $history, string $method, ?int $season, int $horizon): Accuracy
    {
        $count = $history->count();
        $minimum = max(ForecastMethod::minimumObservations($method, $season), self::FLOOR);
        $window = max(1, min($horizon, 6));

        $pairs = [];
        $folds = 0;

        for ($fold = self::FOLDS; $fold >= 1; $fold--) {
            $cut = $count - ($fold * $window);

            if ($cut < $minimum) {
                continue;
            }

            $fitted = $history->first($cut);
            $predicted = ForecastMethod::project($method, $fitted, $window, $season);

            if ($predicted === null) {
                continue;
            }

            $actuals = array_slice($history->values(), $cut, $window);
            $folds++;

            foreach ($actuals as $step => $actual) {
                $pairs[] = ['actual' => $actual, 'predicted' => $predicted[$step]];
            }
        }

        return Accuracy::of($pairs, $folds);
    }

    /**
     * The band around a projected value, widening with the square root of the distance.
     *
     * A one-step error and a six-step error are not the same size, and drawing a constant
     * band pretends they are. √h is the standard widening for errors that accumulate
     * independently; it is an approximation, and `interval_basis` says as much on the answer.
     *
     * @return array{?BigDecimal, ?BigDecimal}
     */
    private function band(BigDecimal $value, ?BigDecimal $rmse, int $step): array
    {
        if ($rmse === null || $rmse->isZero()) {
            return [null, null];
        }

        $width = $rmse
            ->multipliedBy(self::Z)
            ->multipliedBy(BigDecimal::of($step)->sqrt(ForecastMethod::SCALE, RoundingMode::HalfUp))
            ->toScale(4, RoundingMode::HalfUp);

        return [$value->minus($width), $value->plus($width)];
    }

    /**
     * The buckets that come after the history, written exactly as the engine writes its own.
     *
     * The format is copied from the last measured bucket rather than chosen here, so a
     * projected point and a measured point can be plotted on one axis without the client
     * having to normalise two spellings of the same month.
     *
     * @return list<string>
     */
    private function futureBuckets(Series $history, string $grain, int $horizon): array
    {
        $buckets = $history->buckets();
        $lastText = $buckets[count($buckets) - 1];
        $format = str_contains($lastText, ':') ? 'Y-m-d H:i:s' : 'Y-m-d';
        $last = CarbonImmutable::parse($lastText);
        $out = [];

        for ($step = 1; $step <= $horizon; $step++) {
            $next = match ($grain) {
                Grain::HOUR => $last->addHours($step),
                Grain::DAY => $last->addDays($step),
                Grain::WEEK => $last->addWeeks($step),
                Grain::MONTH => $last->addMonthsNoOverflow($step),
                Grain::QUARTER => $last->addMonthsNoOverflow(3 * $step),
                default => $last->addYears($step),
            };

            $out[] = $next->format($format);
        }

        return $out;
    }
}
