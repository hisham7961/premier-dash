<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Scoring;

use App\Domain\Strategy\Said;
use App\Models\StrategyScore;
use Brick\Math\BigDecimal;
use JsonSerializable;

/** One score over the days it was kept, and what it did since the time before, where the two can be compared. */
final readonly class ScoreTrend implements JsonSerializable
{
    /**
     * @param  list<StrategyScore>  $scores  one a day, oldest first
     * @param  string|null  $change  of the last against the one before, as a decimal with its sign
     * @param  bool  $withheld  the last score of some day is not open to this reader
     */
    private function __construct(public array $scores, public ?string $change, public ?Said $whyNotCompared, public bool $withheld) {}

    /** @param  list<StrategyScore|null>  $days  the last one of each day, oldest first, and null where it is not open to whoever is asking */
    public static function over(array $days): self
    {
        $scores = array_values(array_filter($days));
        $withheld = count($scores) !== count($days);
        [$before, $last] = array_slice([null, null, ...$days], -2);
        $why = match (true) {
            in_array(null, array_slice($days, -2), true) => 'withheld',
            count($days) < 2 => 'only_one',
            $last->value === null || $before->value === null => 'one_has_no_value',
            $last->model_version !== $before->model_version || self::weights($last) !== self::weights($before) => 'other_weights',
            self::known($last) !== self::known($before) => 'other_parts',
            default => null,
        };

        return $why === null
            ? new self($scores, (string) BigDecimal::of($last->value)->minus($before->value), null, $withheld)
            : new self($scores, null, Said::of('strategy_core.score.not_compared.'.$why), $withheld);
    }

    /**
     * What each part weighed. The declared weights are version 1 whatever a release makes of them, so the version
     * alone does not say that two are the same.
     *
     * @return array<string, string>
     */
    private static function weights(StrategyScore $score): array
    {
        $weights = array_map(static fn (string $one): string => (string) BigDecimal::of($one)->strippedOfTrailingZeros(), array_column($score->parts, 'weight', 'key'));
        $weights = array_filter($weights, static fn (string $one): bool => $one !== '0');
        ksort($weights);

        return $weights;
    }

    /** @return list<string> the parts that were known */
    private static function known(StrategyScore $score): array
    {
        $known = array_column(array_filter($score->parts, static fn (array $one): bool => $one['value'] !== null), 'key');
        sort($known);

        return $known;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'points' => array_map(static fn (StrategyScore $one): array => [
                'on' => $one->worked_on->toDateString(), 'value' => $one->value, 'coverage' => $one->coverage, 'model_version' => $one->model_version,
                // Two days of which other parts were known are not one line, also where those parts weigh the same.
                'known' => self::known($one),
            ], $this->scores),
            'change' => $this->change,
            'why_not_compared' => $this->whyNotCompared,
            'withheld' => $this->withheld,
        ];
    }
}
