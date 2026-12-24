<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Officer;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use App\Domain\Ai\Benchmark\WithoutAModel;
use App\Domain\Ai\Tools\ToolRefused;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
        self::assertSame(['answered' => $many, 'refused' => 0, 'failed' => 0, 'of' => $many, 'not_answered' => []], $told['lookups']);
        self::assertSame([0, $many, null], [$told['model']['ran'], $told['model']['not_run'], $told['cost']]);
        self::assertNotSame('', $told['model']['why']['ar']);
        Http::assertNothingSent();

        $this->artisan('premier:ai-evaluation', ['--user' => $this->owner->id, '--company' => $this->ours->id])
            ->expectsOutputToContain("Answers of a model: not run ({$many} questions)")->assertSuccessful();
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
