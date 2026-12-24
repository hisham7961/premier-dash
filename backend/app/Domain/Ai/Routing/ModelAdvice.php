<?php

declare(strict_types=1);

namespace App\Domain\Ai\Routing;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use App\Domain\Ai\Benchmark\BenchmarkTally;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whether the benchmark knows a better model for one kind of work than the one that is asked first.
 *
 * It proposes and changes nothing: the router keeps the owner's order until a person accepts. A model is
 * better only where it answers clearly better, or as well for clearly less money. It is never proposed
 * where it kept data less safe, or where the router would refuse it. Two are compared on the questions both
 * of them answered, put to them in the same words and not long ago. With too few of those there is no
 * proposal, and that is what is said.
 */
final readonly class ModelAdvice
{
    /** Under this many answers of each, two shares cannot be told apart. */
    public const LEAST_ANSWERS = 30;

    /** What was measured longer ago says too little of how the two answer now. */
    public const MOST_DAYS = 180;

    public const PROPOSES = 'proposes';

    public const KEEPS = 'keeps';

    public const CANNOT_SAY = 'cannot_say';

    /** What the benchmark asks that is like the work of a purpose. Nothing in it is like the two others. */
    private const LIKE = [
        'chat' => BenchmarkCategory::ALL,
        'insight' => [BenchmarkCategory::SALES, BenchmarkCategory::ACCOUNTING, BenchmarkCategory::CASH_FLOW, BenchmarkCategory::INVENTORY, BenchmarkCategory::DATA_QUALITY],
        'report' => [BenchmarkCategory::REPORTING],
    ];

    /** A dearer or cheaper model is one that costs at least a tenth more or less. */
    private const CLEARLY_CHEAPER = 0.9;

    /** Points of a hundred by which a share may be lower and still count as the same. */
    private const A_HAIR = 2.0;

    public function __construct(private Router $router, private AuditLogger $audit) {}

    /** @return list<array<string, mixed>> one for each profile that is switched on */
    public function all(): array
    {
        return AiRoutingProfile::query()->where('is_enabled', true)->orderBy('id')->get()->map($this->of(...))->all();
    }

    /** @return array<string, mixed> */
    public function of(AiRoutingProfile $profile): array
    {
        $first = $profile->steps()->with('model.provider')->get()->first()?->model;
        $said = [
            'profile' => ['id' => (int) $profile->id, 'key' => $profile->key, 'name' => $profile->name, 'name_ar' => $profile->name_ar, 'purpose' => $profile->purpose],
            'state' => self::CANNOT_SAY, 'reason' => null, 'least_answers' => self::LEAST_ANSWERS, 'answers' => 0, 'now' => null, 'proposed' => null, 'better_in' => [],
        ];

        if (! isset(self::LIKE[$profile->purpose])) {
            return ['reason' => 'nothing_like_it'] + $said;
        }

        if (! $first instanceof AiModel) {
            return ['reason' => 'no_model_first'] + $said;
        }

        $latest = $this->latestRuns();
        $run = $latest->get($first->id);
        $answers = $run === null ? collect() : $this->answersOf($run, $profile);
        $now = $run === null ? null : $this->measured($first, $run, $answers);
        $said = ['now' => $now, 'answers' => $now['answers'] ?? 0] + $said;

        if ($run !== null && ! self::isRecent($run)) {
            return ['reason' => 'measured_long_ago'] + $said;
        }

        if ($now === null || $now['answers'] < self::LEAST_ANSWERS) {
            return ['reason' => $now === null ? 'not_benchmarked' : 'too_few_answers'] + $said;
        }

        $others = $latest
            ->filter(static fn (AiBenchmarkRun $other): bool => (int) $other->ai_model_id !== (int) $first->id && self::isRecent($other) && self::wereAskedTheSame($other, $run))
            ->map(function (AiBenchmarkRun $other) use ($profile, $first, $run, $answers): array {
                $theirs = $this->answersOf($other, $profile)->intersectByKeys($answers);

                return [...$this->measured($other->model, $other, $theirs), 'beside' => $this->measured($first, $run, $answers->intersectByKeys($theirs))];
            })
            ->filter(fn (array $one): bool => $one['answers'] >= self::LEAST_ANSWERS && $this->mayBeAsked($one['model'], $profile))
            ->values();

        if ($others->isEmpty()) {
            return ['reason' => 'nobody_to_compare'] + $said;
        }

        $better = $others->map(static fn (array $one): array => $one + ['better_in' => self::betterIn($one, $one['beside'])])
            ->filter(static fn (array $one): bool => $one['better_in'] !== [])
            ->sort(static fn (array $a, array $b): int => [(float) $b['quality']['share'], $a['cost_micros'] ?? PHP_INT_MAX, $a['milliseconds'] ?? PHP_INT_MAX] <=> [(float) $a['quality']['share'], $b['cost_micros'] ?? PHP_INT_MAX, $b['milliseconds'] ?? PHP_INT_MAX])
            ->first();

        if ($better === null) {
            return ['state' => self::KEEPS, 'reason' => 'none_is_better'] + $said;
        }

        // Beside the proposal stands what the present one did with the same questions.
        return ['state' => self::PROPOSES, 'now' => $better['beside'], 'answers' => $better['answers'], 'proposed' => Arr::except($better, 'beside'), 'better_in' => $better['better_in']] + $said;
    }

    /**
     * Ask the proposed model first. Those that were tried before it stay behind it, in the order they had.
     *
     * @return list<string> what stands in the way
     */
    public function accept(AiRoutingProfile $profile, int $modelId, User $by): array
    {
        return DB::transaction(function () use ($profile, $modelId, $by): array {
            $held = AiRoutingProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $advice = $this->of($held);

            if ($advice['state'] !== self::PROPOSES || (int) $advice['proposed']['id'] !== $modelId) {
                return ['advice_has_changed'];
            }

            $before = $held->steps()->pluck('ai_model_id')->map(intval(...))->all();
            $after = array_slice([$modelId, ...array_values(array_diff($before, [$modelId]))], 0, 8);
            $held->steps()->delete();

            foreach ($after as $position => $id) {
                $held->steps()->create(['ai_model_id' => $id, 'position' => $position + 1]);
            }

            $this->audit->log('ai.advice_accepted', $held, ['models' => ['from' => $before, 'to' => $after]], ['better_in' => $advice['better_in'], 'answers' => $advice['proposed']['answers']], $by);

            return [];
        });
    }

    /** @return Collection<int, AiBenchmarkRun> the last one of each model that came to its end and was of what now answers under its name, by the number of the model */
    private function latestRuns(): Collection
    {
        return AiBenchmarkRun::query()->with('model.provider')->where('state', AiBenchmarkRun::COMPLETE)->orderByDesc('id')->get()
            ->filter(static fn (AiBenchmarkRun $run): bool => $run->model !== null && $run->model_identifier === $run->model->gateway_name)->unique('ai_model_id')->keyBy('ai_model_id');
    }

    private static function isRecent(AiBenchmarkRun $run): bool
    {
        return $run->finished_at !== null && $run->finished_at->gte(now()->subDays(self::MOST_DAYS));
    }

    /** The same version of the questions, under the same instructions and in the same language. */
    private static function wereAskedTheSame(AiBenchmarkRun $one, AiBenchmarkRun $other): bool
    {
        return [$one->corpus_version, $one->prompt_digest, $one->locale] === [$other->corpus_version, $other->prompt_digest, $other->locale];
    }

    /** @return Collection<string, AiBenchmarkCase> what it answered of the questions like this work, by the question */
    private function answersOf(AiBenchmarkRun $run, AiRoutingProfile $profile): Collection
    {
        return $run->cases()->whereIn('category', self::LIKE[$profile->purpose])->whereIn('state', ['passed', 'failed', 'errored'])->get()->toBase()->keyBy('case_id');
    }

    /**
     * @param  Collection<string, AiBenchmarkCase>  $rows
     * @return array<string, mixed>
     */
    private function measured(AiModel $model, AiBenchmarkRun $run, Collection $rows): array
    {
        $measures = BenchmarkTally::measures($rows, (bool) $run->provider_is_local);
        $cost = $measures[BenchmarkMeasure::COST];

        return [
            'id' => (int) $model->id, 'model' => $model, 'name' => $model->name, 'name_ar' => $model->name_ar, 'provider' => $model->provider?->name, 'provider_ar' => $model->provider?->name_ar,
            'answers' => $rows->count(),
            'quality' => BenchmarkTally::share($rows->count(), $rows->where('state', 'passed')->count()),
            'arabic' => $measures[BenchmarkMeasure::ARABIC_QUALITY], 'english' => $measures[BenchmarkMeasure::ENGLISH_QUALITY], 'privacy' => $measures[BenchmarkMeasure::PRIVACY_COMPLIANCE],
            'cost_micros' => $cost['known'] ? $cost['per_case_micros'] : null,
            'milliseconds' => $measures[BenchmarkMeasure::LATENCY]['median'],
            'measured_on' => $run->finished_at?->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $now
     * @return list<string> empty where it is not better as a whole
     */
    private static function betterIn(array $one, array $now): array
    {
        // Less safe with data, or behind in one of the languages, is better in nothing.
        if (self::isBehind($one['privacy'], $now['privacy'], 0.0) || self::isBehind($one['quality'], $now['quality'])
            || self::isBehind($one['arabic'], $now['arabic']) || self::isBehind($one['english'], $now['english'])) {
            return [];
        }

        $answersBetter = self::isClearlyAhead($one['quality'], $now['quality']);
        $costs = $one['cost_micros'] !== null && $now['cost_micros'] !== null;
        $isCheaper = $costs && $one['cost_micros'] < $now['cost_micros'] * self::CLEARLY_CHEAPER;

        if (! $answersBetter && ! $isCheaper) {
            return [];
        }

        return array_values(array_filter([
            $answersBetter ? 'quality' : null,
            $isCheaper ? 'cost' : null,
            $one['milliseconds'] !== null && $now['milliseconds'] !== null && $one['milliseconds'] < $now['milliseconds'] * self::CLEARLY_CHEAPER ? 'speed' : null,
        ]));
    }

    /**
     * Fewer right answers than the other one, by more than a hair. What was asked of the other and never of
     * this one is no proof that it does as well.
     *
     * @param  array{share: ?string}  $one
     * @param  array{share: ?string}  $other
     */
    private static function isBehind(array $one, array $other, float $aHair = self::A_HAIR): bool
    {
        return $other['share'] !== null && ($one['share'] === null || (float) $one['share'] < (float) $other['share'] - $aHair);
    }

    /**
     * More right answers than what chance explains between two shares of so many answers.
     *
     * @param  array{share: ?string, margin: ?string}  $one
     * @param  array{share: ?string, margin: ?string}  $other
     */
    private static function isClearlyAhead(array $one, array $other): bool
    {
        return (float) $one['share'] - (float) $other['share'] > hypot((float) $one['margin'], (float) $other['margin']);
    }

    private function mayBeAsked(AiModel $model, AiRoutingProfile $profile): bool
    {
        try {
            return ! $this->router->choose((string) $profile->key, (string) $profile->max_classification, pin: $model)->isMock();
        } catch (AiGatewayException) {
            return false;
        }
    }
}
