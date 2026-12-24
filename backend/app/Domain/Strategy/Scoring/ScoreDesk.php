<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Scoring;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyScore;
use App\Models\StrategyScoreModel;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * The one way something is scored in the center: the known parts by their weights, out of 100.
 *
 * A part that is not known stays unknown. It takes its weight out of the sum and lowers the coverage, and
 * under the least coverage of the model there is no value. A blocker is told beside any value and never
 * folded into it.
 */
final readonly class ScoreDesk
{
    public function __construct(private ScoreModels $models, private EntityClock $clock) {}

    /**
     * @param  string  $model  a key somebody declared to {@see ScoreModels}
     * @param  array<string, string|Said|null>  $inputs  by the key of the part: 0 to 100 as a decimal, or why it is not known
     * @param  list<Said>  $blockers
     */
    public function work(string $model, array $inputs, LegalEntity $company, array $blockers = []): Score
    {
        self::knowsAllOf($this->models->get($model), $inputs);
        [$by, $version] = $this->inForce($model, $company);

        $score = self::weigh($by, $version, array_intersect_key($inputs, $by->weights), $blockers);

        // A part that was declared after somebody approved these weights has none in them yet, and that is said.
        return $score->beside(array_map(
            static fn (string $part): ScorePart => new ScorePart($part, '0', null, null, Said::of('strategy_core.score.no_weight_yet')),
            array_keys(array_diff_key($this->models->get($model)->weights, $by->weights)),
        ));
    }

    /**
     * The same by other weights, to lay beside it before anybody changes them. It is no score of the company
     * and is not kept.
     *
     * @param  array<string, string|Said|null>  $inputs
     * @param  list<Said>  $blockers
     */
    public static function weigh(ScoreModel $by, int $version, array $inputs, array $blockers = []): Score
    {
        self::knowsAllOf($by, $inputs);
        $values = array_map(self::outOfAHundred(...), array_filter($inputs, is_string(...)));
        $all = self::sum($by->weights);
        $known = self::sum(array_intersect_key($by->weights, $values));
        $coverage = $known->multipliedBy(100)->dividedBy($all);
        $isEnough = $values !== [] && $coverage->isGreaterThanOrEqualTo($by->leastCoverage);
        [$parts, $total] = [[], BigRational::zero()];

        foreach ($by->weights as $key => $weight) {
            $value = $values[$key] ?? null;
            $adds = $value === null || ! $isEnough ? null : BigRational::of($value)->multipliedBy($weight)->dividedBy($known);
            $total = $total->plus($adds ?? 0);
            $why = $inputs[$key] ?? null;
            $parts[] = new ScorePart(
                $key, $weight, $value === null ? null : (string) $value, $adds === null ? null : self::rounded($adds, 4),
                $value !== null ? null : ($why instanceof Said ? $why : Said::of('strategy_core.score.nobody_said')),
            );
        }

        return new Score(
            $by->key, $version, $isEnough ? self::rounded($total, 2) : null, self::rounded($coverage, 2), $parts, $blockers,
            $isEnough ? null : Said::of('strategy_core.score.too_little_known', ['coverage' => self::rounded($coverage, 0), 'least' => self::plain($by->leastCoverage)]),
        );
    }

    /**
     * Keep a score as it stood today, of a record of the company or of the company itself. The same score of
     * the same thing on the same day is one row.
     *
     * @param  list<string>  $needs  permissions its reader has to hold, because of what its parts rest on
     */
    public function keep(Score $score, Knowledge $who, ?Model $subject = null, array $needs = []): StrategyScore
    {
        if ($subject !== null && (int) $subject->getAttribute('legal_entity_id') !== (int) $who->company->id) {
            throw new LogicException('A score of one company says nothing about a record of another.');
        }

        $of = [
            'legal_entity_id' => $who->company->id, 'model' => $score->model, 'model_version' => $score->modelVersion,
            'subject_type' => $subject?->getTable(), 'subject_id' => $subject?->getKey(),
            'worked_on' => $this->clock->today($who->company)->toDateString(),
        ];
        sort($needs);
        $kept = [
            'value' => $score->value, 'coverage' => $score->coverage,
            'parts' => array_map(static fn (ScorePart $one): array => $one->toKept(), $score->parts),
            'blockers' => Said::allToKept($score->blockers), 'profile_version_id' => $who->versionId, 'needs' => $needs,
        ];
        $digest = hash('sha256', json_encode([$of, $kept], JSON_THROW_ON_ERROR));
        $newest = StrategyScore::query()->whateverItNeeds()->where($of)->orderByDesc('id')->first();

        return $newest?->digest === $digest ? $newest : StrategyScore::query()->create([...$of, ...$kept, 'digest' => $digest]);
    }

    /**
     * How a score went, the last one kept of each day. Two of them are compared only where the same weights
     * were put to the same parts. A day whose last one is not open to whoever is asking is left out, and that
     * something was is said.
     */
    public function trend(string $model, LegalEntity $company, ?Model $subject = null, int $days = 90): ScoreTrend
    {
        $since = $this->clock->today($company)->subDays($days)->toDateString();

        $ofADay = StrategyScore::query()->whateverItNeeds()
            ->where('legal_entity_id', $company->id)->where('model', $model)
            ->where('subject_type', $subject?->getTable())->where('subject_id', $subject?->getKey())
            ->where('worked_on', '>=', $since)->orderBy('worked_on')->orderBy('id')->get()
            ->keyBy(static fn (StrategyScore $one): string => $one->worked_on->toDateString())->values();
        $open = StrategyScore::query()->whereKey($ofADay->modelKeys())->pluck('id')->flip();

        return ScoreTrend::over($ofADay->map(static fn (StrategyScore $one): ?StrategyScore => $open->has($one->id) ? $one : null)->all());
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

        if ($own === null) {
            return [$declared, 1];
        }

        // In the order the parts were declared in, which the database does not keep.
        $weights = array_intersect_key($own->weights, $declared->weights);

        return [new ScoreModel($model, [...array_intersect_key($declared->weights, $weights), ...$weights], (string) $own->least_coverage, $declared->words, $declared->name), $own->version];
    }

    /** @param  array<string, mixed>  $inputs */
    private static function knowsAllOf(ScoreModel $model, array $inputs): void
    {
        $strange = array_diff(array_keys($inputs), array_keys($model->weights));

        if ($strange !== []) {
            throw new InvalidArgumentException("The score '{$model->key}' has no part called ".implode(', ', $strange));
        }
    }

    private static function outOfAHundred(string $value): BigDecimal
    {
        $number = BigDecimal::of($value);

        if ($number->isNegative() || $number->isGreaterThan(100)) {
            throw new InvalidArgumentException("A part of a score is told from 0 to 100, and '{$value}' is not.");
        }

        return $number;
    }

    /** @param  array<string, string>  $weights */
    private static function sum(array $weights): BigRational
    {
        return array_reduce($weights, static fn (BigRational $sum, string $one): BigRational => $sum->plus($one), BigRational::zero());
    }

    private static function rounded(BigRational $number, int $places): string
    {
        return (string) $number->toScale($places, RoundingMode::HalfUp);
    }

    private static function plain(string $number): string
    {
        return (string) BigDecimal::of($number)->strippedOfTrailingZeros()->toBigDecimal();
    }
}
