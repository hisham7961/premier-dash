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
     */
    private function __construct(public array $scores, public ?string $change, public ?Said $whyNotCompared) {}

    /** @param  list<StrategyScore>  $scores */
    public static function over(array $scores): self
    {
        [$before, $last] = count($scores) < 2 ? [null, null] : array_slice($scores, -2);
        $why = match (true) {
            $last === null => 'only_one',
            $last->value === null || $before->value === null => 'one_has_no_value',
            $last->model_version !== $before->model_version => 'other_weights',
            self::known($last) !== self::known($before) => 'other_parts',
            default => null,
        };

        return $why === null
            ? new self($scores, (string) BigDecimal::of($last->value)->minus($before->value), null)
            : new self($scores, null, Said::of('strategy_core.score.not_compared.'.$why));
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
            ], $this->scores),
            'change' => $this->change,
            'why_not_compared' => $this->whyNotCompared,
        ];
    }
}
