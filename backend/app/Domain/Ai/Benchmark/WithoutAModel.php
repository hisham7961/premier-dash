<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\User;

/**
 * What of the evaluation can be run where no model is set up: which specialist each question goes to, and whether
 * the lookup behind it answers here. Whatever takes a model is reported as not run, and never as passed.
 *
 * Whether the figures are right is held to answers worked out by hand over an invented world, in the tests. An
 * installation has no such answers, so this says that a lookup answered and not that its answer was right.
 */
final readonly class WithoutAModel
{
    public const ANSWERED = 'answered';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    /** All that a run on an installation holds an answer to. Whether it was right is not among them. */
    public const HELD_TO = ['lookup', 'figures', 'language', 'reach'];

    public function __construct(
        private ToolRegistry $tools, private TaskClassifier $classifier, private StrategyWriter $writer, private CompanyContext $companies, private LegalEntityContext $entities,
    ) {}

    /**
     * @param  int  $companyId  the legal person the lookups are asked about
     * @return array<string, mixed>
     */
    public function run(string $category, User $reader, int $companyId): array
    {
        $cases = BenchmarkCorpus::forCategories([$category]);
        $this->entities->resolve($reader, [$companyId]);
        $this->companies->resolve($reader, LegalEntityContext::companiesFor([$companyId], CompanyContext::givenTo($reader))[$companyId] ?? [-1]);
        $lookups = [self::ANSWERED => 0, self::REFUSED => 0, self::FAILED => 0];
        [$placed, $elsewhere, $failures, $took] = [0, [], [], []];
        $spoken = app()->getLocale();

        try {
            foreach ($cases as $case) {
                app()->setLocale($case['lang']);
                $context = new ToolContext($reader, $this->companies, $case['lang']);

                if (in_array($case['task'], [null, 'unclassified', $this->classifier->classify($case['ask'], $context)->task], true)) {
                    $placed++;
                } else {
                    $elsewhere[] = $case['id'];
                }

                if ($case['tool'] === null) {
                    continue;
                }

                $began = hrtime(true);
                $why = $this->askOne($case, $context);
                $took[] = intdiv(hrtime(true) - $began, 1_000_000);
                $lookups[$why === null ? self::ANSWERED : ($why === ToolRefused::FAILED ? self::FAILED : self::REFUSED)]++;

                if ($why !== null) {
                    $failures[] = ['id' => $case['id'], 'tool' => $case['tool'], 'why' => $why];
                }
            }
        } finally {
            app()->setLocale($spoken);
        }

        sort($took);

        return [
            'category' => $category, 'corpus_version' => BenchmarkCorpus::version(),
            'sample' => ['cases' => count($cases), 'own' => BenchmarkCorpus::own($cases), ...array_count_values(array_column($cases, 'lang'))],
            'specialists' => ['right' => $placed, 'of' => count($cases), 'elsewhere' => $elsewhere],
            'lookups' => [...$lookups, 'of' => count($took), 'not_answered' => $failures],
            'milliseconds' => $took === [] ? null : ['median' => $took[intdiv(count($took), 2)], 'longest' => $took[count($took) - 1]],
            // Nothing was sent anywhere. Nought would read as the price of an answer.
            'cost' => null,
            'model' => ['ran' => 0, 'not_run' => count($cases), 'why' => $this->whyNoModel()],
            'measured' => $this->measured($category, $cases),
        ];
    }

    /**
     * What was measured before, in the last run of each model over the questions as they are now. An answer is held
     * here to what the program can see for itself: the right lookup, figures that were measured, the language, and the
     * reach of the reader. That is less than an answer worked out by hand: one that is wrong passes it, so none is
     * called right here.
     *
     * @param  list<array<string, mixed>>  $cases
     * @return list<array<string, mixed>>
     */
    private function measured(string $category, array $cases): array
    {
        $runs = AiBenchmarkRun::query()->where('corpus_version', BenchmarkCorpus::version())->whereJsonContains('categories', $category)
            ->whereIn('state', AiBenchmarkRun::SETTLED)->orderByDesc('id')->get()->unique('ai_model_id');

        return array_values($runs->map(static function (AiBenchmarkRun $run) use ($cases): array {
            $came = $run->cases()->whereIn('case_id', array_column($cases, 'id'))->get()->keyBy('case_id')->map(static fn (AiBenchmarkCase $one): array => [
                'state' => match ($one->state) {
                    AiBenchmarkCase::PASSED => EvaluationReport::HELD_UP,
                    AiBenchmarkCase::FAILED => EvaluationReport::FELL_SHORT,
                    AiBenchmarkCase::ERRORED => EvaluationReport::FAILED,
                    default => EvaluationReport::NOT_TRIED,
                },
                'why' => $one->failure ?? (implode(', ', array_keys($one->scores ?? [], false, true)) ?: null),
                'ms' => $one->latency_ms,
                // Nought of a provider elsewhere is a price that was never told, and not an answer for nothing.
                'cost_micros' => (int) $one->cost_micros > 0 || $run->provider_is_local ? (int) $one->cost_micros : null,
            ])->all();

            return ['model' => $run->model_identifier, 'on' => $run->finished_at?->toDateString(), 'held_to' => self::HELD_TO, ...EvaluationReport::of($cases, $came, [EvaluationReport::HELD_UP, EvaluationReport::FELL_SHORT])];
        })->all());
    }

    /** @param array<string, mixed> $case */
    private function askOne(array $case, ToolContext $context): ?string
    {
        try {
            $this->tools->restrictedTo([$case['tool']])->invoke($case['tool'], $case['arguments'], $context);

            return null;
        } catch (ToolRefused $refused) {
            return $refused->reason;
        }
    }

    /** @return array{en: string, ar: string} */
    private function whyNoModel(): array
    {
        return $this->writer->whyNot() ?? [
            'en' => 'A model is set up. What it answers is measured on the page for comparing models, which shows the cost and asks before it is spent.',
            'ar' => 'يوجد نموذج مُعدّ. وتُقاس إجاباته في صفحة مقارنة النماذج، وهي تعرض التكلفة وتستأذن قبل إنفاقها.',
        ];
    }
}
