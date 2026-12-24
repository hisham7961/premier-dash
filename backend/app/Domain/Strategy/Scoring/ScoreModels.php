<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Scoring;

use InvalidArgumentException;

/** Every way to score there is. A piece adds its own in its provider, on `afterResolving`. */
final class ScoreModels
{
    /** @var array<string, ScoreModel> */
    private array $models = [];

    public function register(ScoreModel $model): void
    {
        $this->models[$model->key] = $model;
    }

    public function get(string $key): ScoreModel
    {
        return $this->models[$key] ?? throw new InvalidArgumentException("Nobody declared a score called '{$key}'.");
    }

    /** @return array<string, ScoreModel> */
    public function all(): array
    {
        // In the same order whichever piece was loaded first.
        ksort($this->models);

        return $this->models;
    }
}
