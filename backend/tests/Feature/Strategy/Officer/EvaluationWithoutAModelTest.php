<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Officer;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use App\Domain\Ai\Benchmark\WithoutAModel;
use App\Domain\Ai\Tools\ToolRefused;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** With no provider the evaluation runs what needs none, and says that the rest was not run. */
final class EvaluationWithoutAModelTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        Http::fake();
    }

    #[Test]
    public function it_reports_the_sample_the_time_and_what_was_not_run(): void
    {
        $many = count(BenchmarkCorpus::forCategories([BenchmarkCategory::STRATEGY]));
        $told = app(WithoutAModel::class)->run(BenchmarkCategory::STRATEGY, $this->owner, (int) $this->ours->id);

        self::assertSame($many, $told['sample']['cases']);
        self::assertSame($many, $told['sample']['en'] + $told['sample']['ar']);
        self::assertSame([$many, []], [$told['specialists']['right'], $told['specialists']['elsewhere']]);
        self::assertGreaterThanOrEqual(40, $told['sample']['own']);
        self::assertLessThan($many, $told['sample']['own'], 'The same question in the other language is no case of its own.');
        // The words of a search are held against a rule, and no lookup stands behind them.
        $looked = count(array_filter(BenchmarkCorpus::forCategories([BenchmarkCategory::STRATEGY]), static fn (array $case): bool => $case['tool'] !== null));
        self::assertSame(['answered' => $looked, 'refused' => 0, 'failed' => 0, 'of' => $looked, 'not_answered' => []], $told['lookups']);
        self::assertSame([], $told['measured']);
        self::assertSame([0, $many, null], [$told['model']['ran'], $told['model']['not_run'], $told['cost']]);
        self::assertNotSame('', $told['model']['why']['ar']);
        Http::assertNothingSent();

        $this->artisan('premier:ai-evaluation', ['--user' => $this->owner->id, '--company' => $this->ours->id])
            ->expectsOutputToContain("Cases of their own: {$told['sample']['own']}")
            ->expectsOutputToContain("Answers of a model: not run ({$many} questions)")
            ->expectsOutputToContain('Quality of the answers: nothing was measured')->assertSuccessful();
    }

    #[Test]
    public function what_a_model_was_measured_at_is_told_by_kind_with_what_was_not_tried(): void
    {
        $cases = BenchmarkCorpus::forCategories([BenchmarkCategory::STRATEGY]);
        $provider = AiProvider::query()->create(['key' => 'told', 'name' => 'Invented provider', 'name_ar' => 'مزوّد مفترض', 'kind' => 'openai', 'is_local' => true, 'max_classification' => 'confidential', 'is_enabled' => true]);
        $model = AiModel::query()->create(['ai_provider_id' => $provider->id, 'gateway_name' => 'invented-model', 'name' => 'Invented model', 'name_ar' => 'نموذج مفترض', 'is_enabled' => true]);
        $run = AiBenchmarkRun::query()->create([
            'batch_key' => Str::uuid()->toString(), 'ai_model_id' => $model->id, 'model_identifier' => 'invented-model', 'provider_key' => 'told', 'corpus_version' => BenchmarkCorpus::version(),
            'categories' => [BenchmarkCategory::STRATEGY], 'company_ids' => [], 'started_by_user_id' => $this->owner->id, 'state' => AiBenchmarkRun::STOPPED, 'finished_at' => '2026-12-01 10:00:00',
        ]);

        // One that held up in 200 ms, one that did not in 400, one that gave no answer in 900, and the run was stopped after them.
        foreach ([['passed', 200, []], ['failed', 400, ['numerical_accuracy' => false, 'tool_selection' => true]], ['errored', 900, []], ['queued', null, null]] as $at => [$state, $ms, $scores]) {
            AiBenchmarkCase::query()->create([
                'ai_benchmark_run_id' => $run->id, 'case_id' => $cases[$at]['id'], 'category' => BenchmarkCategory::STRATEGY, 'lang' => $cases[$at]['lang'], 'state' => $state, 'latency_ms' => $ms,
                'cost_micros' => $ms === null ? 0 : 1500, 'scores' => $scores,
            ]);
        }

        [$told] = app(WithoutAModel::class)->run(BenchmarkCategory::STRATEGY, $this->owner, (int) $this->ours->id)['measured'];

        self::assertSame(['invented-model', '2026-12-01', 3, 1, 1, 1, 0.5], [$told['model'], $told['on'], $told['tried'], $told['held_up'], $told['fell_short'], $told['failed'], $told['share_held_up']]);
        self::assertSame([['median' => 400, 'longest' => 900], '0.004500'], [$told['milliseconds'], $told['cost_usd']]);
        self::assertSame(['numerical_accuracy', null], array_column($told['failures'], 'why'));
        self::assertCount(count($cases) - 3, $told['not_tried']);
        self::assertSame(count($cases), array_sum(array_column($told['kinds'], 'cases')));
        // An answer that is wrong can hold up to all of it, so nothing here is called right or wrong.
        self::assertSame([['lookup', 'figures', 'language', 'reach'], 0], [$told['held_to'], preg_match('/right|wrong/', (string) json_encode(array_diff_key($told, ['failures' => null])))]);
        self::assertContains($cases[0]['kind'], array_column($told['kinds'], 'kind'));

        $this->artisan('premier:ai-evaluation', ['--user' => $this->owner->id, '--company' => $this->ours->id])
            ->expectsOutputToContain('Nobody judged whether they were right')
            ->expectsOutputToContain('invented-model, measured on 2026-12-01: 1 held up and 1 did not, of 3 asked, no answer to 1')
            ->expectsOutputToContain('Time: 400 ms in the middle, 900 ms at most. Cost: 0.004500 USD')->assertSuccessful();
        Http::assertNothingSent();

        $run->cases()->where('state', 'failed')->update(['cost_micros' => 0]);
        self::assertNull(app(WithoutAModel::class)->run(BenchmarkCategory::STRATEGY, $this->owner, (int) $this->ours->id)['measured'][0]['cost_usd'], 'One price is missing, so the sum of the others is not the cost.');
    }

    #[Test]
    public function a_refusal_is_reported_as_one_and_not_as_an_answer(): void
    {
        $without = $this->userWith([P::STRATEGY_VIEW, P::AI_USE], [(int) $this->books['ours']->id]);
        $told = app(WithoutAModel::class)->run(BenchmarkCategory::STRATEGY, $without, (int) $this->ours->id);

        self::assertSame([0, $told['lookups']['of']], [$told['lookups']['answered'], $told['lookups']['refused']]);
        self::assertSame([ToolRefused::NOT_PERMITTED], array_values(array_unique(array_column($told['lookups']['not_answered'], 'why'))));

        $this->artisan('premier:ai-evaluation', ['--user' => 0])->assertExitCode(2);
    }
}
