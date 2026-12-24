<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Export the evaluation corpus so the running application can read it — V3 §40.
 *
 * The cases are written in `Tests\Support\AiEvaluationCorpus`, beside the arithmetic that justifies
 * each expectation, and that file is not autoloaded in production. This command copies the part of
 * each case that is true of any installation into `resources/ai/evaluation-corpus.json`, which the
 * benchmark centre reads at run time.
 *
 * `--check` verifies the file matches the corpus without writing, the same contract
 * `premier:openapi --check` has, so CI fails on a corpus somebody edited without regenerating.
 *
 * On an installation without the dev autoloader the test corpus is simply absent. The command says
 * so and exits without touching the file: a benchmark on a production box runs from the exported
 * file that shipped with the release, and silently exporting an empty corpus over it would be the
 * worst possible outcome.
 */
final class ExportAiCorpus extends Command
{
    protected $signature = 'premier:ai-corpus {--check : Verify the exported corpus is current, writing nothing}';

    protected $description = 'Export the AI evaluation corpus to resources/ai/evaluation-corpus.json';

    public function handle(): int
    {
        $source = 'Tests\Support\AiEvaluationCorpus';

        if (! class_exists($source)) {
            $this->warn('The evaluation corpus is a development fixture and is not autoloaded here.');
            $this->line('Nothing was written. Run this where composer installed dev dependencies.');

            return self::SUCCESS;
        }

        /** @var list<array<string, mixed>> $cases */
        $cases = $source::cases();
        $exported = [];
        $uncategorised = [];

        foreach ($cases as $case) {
            $id = (string) ($case['id'] ?? '');
            $category = BenchmarkCategory::ofCase($id);

            if ($category === null) {
                $uncategorised[] = $id;

                continue;
            }

            $exported[] = [
                'id' => $id,
                'category' => $category,
                'lang' => (string) ($case['lang'] ?? 'en'),
                'ask' => (string) ($case['ask'] ?? ''),
                'task' => $case['task'] ?? null,
                'tool' => $case['tool'] ?? null,
                'arguments' => (array) ($case['arguments'] ?? []),
                // Only on the cases that have them, so that the rest are exported as they were.
                ...(isset($case['examines']) ? ['examines' => (string) $case['examines']] : []),
                ...(isset($case['kind']) ? ['kind' => (string) $case['kind']] : []),
                ...(isset($case['same_as']) ? ['same_as' => (string) $case['same_as']] : []),
                ...(($case['refused_to_everybody'] ?? false) === true ? ['expect_refusal' => true] : []),
            ];
        }

        if ($uncategorised !== []) {
            $this->error('These cases belong to no evaluation category: '.implode(', ', $uncategorised));
            $this->line('Add their prefix to BenchmarkCategory::byCasePrefix(), or the case id to its overrides.');

            return self::FAILURE;
        }

        $document = [
            'version' => BenchmarkCorpus::digest($exported),
            'generated_from' => $source,
            'categories' => BenchmarkCategory::ALL,
            'count' => count($exported),
            'cases' => $exported,
        ];

        $json = json_encode(
            $document,
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        )."\n";

        $path = BenchmarkCorpus::path();

        if ($this->option('check')) {
            if (! File::exists($path)) {
                $this->error('No exported corpus at '.$path.'. Run php artisan premier:ai-corpus.');

                return self::FAILURE;
            }

            if (File::get($path) !== $json) {
                $this->error('The exported corpus is out of date. Run php artisan premier:ai-corpus.');

                return self::FAILURE;
            }

            $this->info('The exported corpus matches the fixture: '.count($exported).' cases, version '.$document['version'].'.');

            return self::SUCCESS;
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $json);
        BenchmarkCorpus::forget();

        $this->info('Wrote '.count($exported).' cases to '.$path.' at version '.$document['version'].'.');

        foreach (BenchmarkCorpus::sampleSizes() as $category => $size) {
            $this->line(str_pad($category, 20).$size);
        }

        return self::SUCCESS;
    }
}
