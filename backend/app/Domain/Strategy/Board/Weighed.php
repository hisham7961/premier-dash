<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;

/** One option with what it is worth on every criterion. */
final readonly class Weighed
{
    /** @param  array<string, Mark>  $marks  by criterion */
    public function __construct(public string $key, public string $name, public bool $isNothing, public array $marks) {}

    /** @param  list<string>|null  $only  the criteria one voice answers for */
    public function score(ScoreModel $by, int $version, ?array $only = null): Score
    {
        $model = $only === null ? $by : new ScoreModel($by->key, array_intersect_key($by->weights, array_flip($only)), $by->leastCoverage, $by->words, $by->name);
        $marks = array_intersect_key($this->marks, $model->weights);

        return ScoreDesk::weigh($model, $version, array_map(static fn (Mark $one): string|Said => $one->value ?? $one->why, $marks), self::blockersOf($marks));
    }

    /** What it would come to where everything unknown turned out to be nought, or a hundred. */
    public function ifUnknownWere(string $value, ScoreModel $by, int $version): string
    {
        return (string) ScoreDesk::weigh($by, $version, array_map(static fn (Mark $one): string => $one->value ?? $value, array_intersect_key($this->marks, $by->weights)))->value;
    }

    /** @return list<Said> */
    public function blockers(): array
    {
        return self::blockersOf($this->marks);
    }

    /**
     * @param  list<string>|null  $only
     * @return list<string> keys of the packet
     */
    public function restsOn(?array $only = null): array
    {
        $marks = $only === null ? $this->marks : array_intersect_key($this->marks, array_flip($only));

        return array_values(array_unique(array_merge([], ...array_values(array_map(static fn (Mark $one): array => $one->restsOn, $marks)))));
    }

    /**
     * @param  array<string, Mark>  $marks
     * @return list<Said>
     */
    private static function blockersOf(array $marks): array
    {
        return array_values(array_filter(array_map(static fn (Mark $one): ?Said => $one->blocks, $marks)));
    }
}
