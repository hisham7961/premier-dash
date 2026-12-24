<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Scoring;

use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyScoreModel;
use InvalidArgumentException;

/**
 * The one way something is scored in the center.
 *
 * Nothing is weighed yet: every score comes back with its parts as they were given and without a value.
 */
final readonly class ScoreDesk
{
    public function __construct(private ScoreModels $models) {}

    /**
     * @param  string  $model  a key somebody declared to {@see ScoreModels}
     * @param  array<string, string|Said|null>  $inputs  by the key of the part: 0 to 100 as a decimal, or why it is not known
     * @param  list<Said>  $blockers
     */
    public function work(string $model, array $inputs, LegalEntity $company, array $blockers = []): Score
    {
        [$declared, $version] = $this->inForce($model, $company);
        $strange = array_diff(array_keys($inputs), array_keys($declared->weights));

        if ($strange !== []) {
            throw new InvalidArgumentException("The score '{$model}' has no part called ".implode(', ', $strange));
        }

        $parts = [];

        foreach ($declared->weights as $key => $weight) {
            $given = $inputs[$key] ?? null;
            $parts[] = new ScorePart($key, $weight, is_string($given) ? $given : null, null,
                is_string($given) ? null : $given ?? Said::of('strategy_core.score.nobody_said'));
        }

        return new Score($model, $version, null, '0', $parts, $blockers, Said::of('strategy_core.score.not_weighed_yet'));
    }

    /**
     * The weights that hold for a company, and their version: its own last ones, or the declared ones as 1.
     *
     * @return array{0: ScoreModel, 1: int}
     */
    public function inForce(string $model, LegalEntity $company): array
    {
        $declared = $this->models->get($model);
        $own = StrategyScoreModel::query()->where('legal_entity_id', $company->id)->where('model', $model)->orderByDesc('version')->first();

        return $own === null
            ? [$declared, 1]
            : [new ScoreModel($model, $own->weights, (string) $own->least_coverage, $declared->words), $own->version];
    }
}
