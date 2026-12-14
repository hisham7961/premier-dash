<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * How wrong a method was, measured on history it had not seen.
 *
 * Section 15 asks for *"historical backtesting"* and *"forecast error measurement"*, and the
 * reason both are mandatory is that a forecast with no stated error is a number with no way
 * of judging it. These three are reported together because each hides something the others
 * show:
 *
 * - **MAE** is in the figure's own unit: dinars wrong, on average.
 * - **MAPE** is comparable across metrics, but is undefined where the actual was zero and
 *   explodes where it was near zero, so `skipped` says how many buckets it could not score.
 * - **RMSE** punishes a single large miss far more than several small ones, which is what a
 *   prediction interval has to be built from.
 */
final class Accuracy implements JsonSerializable
{
    private function __construct(
        public readonly ?BigDecimal $mae,
        public readonly ?BigDecimal $mape,
        public readonly ?BigDecimal $rmse,
        public readonly int $folds,
        public readonly int $scored,
        public readonly int $skipped,
    ) {}

    public static function none(): self
    {
        return new self(null, null, null, 0, 0, 0);
    }

    /**
     * @param  list<array{actual: BigDecimal, predicted: BigDecimal}>  $pairs
     */
    public static function of(array $pairs, int $folds): self
    {
        if ($pairs === []) {
            return self::none();
        }

        $absolute = BigDecimal::zero();
        $squared = BigDecimal::zero();
        $percentage = BigDecimal::zero();
        $scored = 0;

        foreach ($pairs as $pair) {
            $error = $pair['predicted']->minus($pair['actual']);
            $absolute = $absolute->plus($error->abs());
            $squared = $squared->plus($error->multipliedBy($error));

            if (! $pair['actual']->isZero()) {
                $percentage = $percentage->plus(
                    $error->abs()
                        ->dividedBy($pair['actual']->abs(), ForecastMethod::SCALE, RoundingMode::HalfUp)
                        ->multipliedBy(100),
                );
                $scored++;
            }
        }

        $count = count($pairs);

        return new self(
            mae: $absolute->dividedBy($count, 4, RoundingMode::HalfUp),
            mape: $scored === 0 ? null : $percentage->dividedBy($scored, 2, RoundingMode::HalfUp),
            rmse: $squared->dividedBy($count, ForecastMethod::SCALE, RoundingMode::HalfUp)
                ->sqrt(4, RoundingMode::HalfUp),
            folds: $folds,
            scored: $count,
            skipped: $count - $scored,
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'mae' => $this->mae?->__toString(),
            'mape' => $this->mape?->__toString(),
            'rmse' => $this->rmse?->__toString(),
            'folds' => $this->folds,
            'buckets_scored' => $this->scored,
            // Named rather than silently dropped: a MAPE over 40 of 48 buckets is a different
            // claim from a MAPE over all 48, and the reader is owed the difference.
            'buckets_without_percentage' => $this->skipped,
        ];
    }
}
