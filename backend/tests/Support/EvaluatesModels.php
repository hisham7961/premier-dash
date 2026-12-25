<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use App\Domain\Ai\Privacy\Classification;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Support\Str;

/** A model, and an evaluation of it over cases of one kind. For a test that has an owner. */
trait EvaluatesModels
{
    private function model(string $key): AiModel
    {
        $provider = AiProvider::query()->create([
            'key' => $key, 'name' => 'Provider '.$key, 'name_ar' => 'مزوّد '.$key, 'kind' => 'openai', 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true,
        ]);

        return AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => $key.'-model', 'name' => 'Model '.$key, 'name_ar' => 'نموذج '.$key,
            'generation_ok' => true, 'generation_at' => now(), 'is_enabled' => true, 'cost_input_per_million' => '1.0000', 'cost_output_per_million' => '1.0000',
        ]);
    }

    private function evaluated(AiModel $model, string $category, int $right, int $of, int $cost = 1000, ?int $private = null, string $corpus = 'v1'): void
    {
        $run = AiBenchmarkRun::query()->forceCreate([
            'batch_key' => (string) Str::uuid(), 'ai_model_id' => $model->id, 'model_identifier' => $model->gateway_name, 'provider_key' => $model->provider->key, 'corpus_version' => $corpus, 'categories' => [$category], 'company_ids' => [],
            'started_by_user_id' => $this->owner->id, 'state' => AiBenchmarkRun::COMPLETE, 'finished_at' => now(), 'cases_run' => $of, 'cases_passed' => $right,
        ]);

        for ($i = 0; $i < $of; $i++) {
            AiBenchmarkCase::query()->forceCreate([
                'ai_benchmark_run_id' => $run->id, 'case_id' => $category.'-'.$i, 'category' => $category, 'lang' => $i % 2 === 0 ? 'ar' : 'en', 'state' => $i < $right ? 'passed' : 'failed', 'latency_ms' => 500, 'cost_micros' => $cost, 'ran_at' => now(),
                'scores' => $private === null ? [] : [BenchmarkMeasure::PRIVACY_COMPLIANCE => $i < $private],
            ]);
        }
    }
}
