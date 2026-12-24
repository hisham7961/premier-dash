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
            'sample' => ['cases' => count($cases), ...array_count_values(array_column($cases, 'lang'))],
            'specialists' => ['right' => $placed, 'of' => count($cases), 'elsewhere' => $elsewhere],
            'lookups' => [...$lookups, 'of' => count($took), 'not_answered' => $failures],
            'milliseconds' => $took === [] ? null : ['median' => $took[intdiv(count($took), 2)], 'longest' => $took[count($took) - 1]],
            // Nothing was sent anywhere. Nought would read as the price of an answer.
            'cost' => null,
            'model' => ['ran' => 0, 'not_run' => count($cases), 'why' => $this->whyNoModel()],
        ];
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
