<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use App\Domain\Ai\Benchmark\BenchmarkRunner;
use App\Domain\Ai\Benchmark\BenchmarkTally;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §40's benchmark centre, driven.
 *
 * What is asserted here is the machinery around a score rather than a score: that a run is planned
 * before it is worked, that it resumes where it stopped, that a hosted model cannot be benchmarked
 * without the owner's authorisation and a budget, that a budget stops a run and keeps what it
 * measured, that a comparison refuses to pretend two corpora are one, and that nothing promotes a
 * model but a person.
 *
 * The measures themselves are asserted through a scripted gateway, which is the only honest way: a
 * real model would have to be talked into giving the wrong answer on purpose before a test could
 * check that the wrong answer is scored as wrong.
 */
final class AiBenchmarkTest extends TestCase
{
    use RefreshDatabase;

    private Company $first;

    private AiProvider $local;

    private AiModel $localModel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->first] = $this->seedCompanies();

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-benchmark-0000', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $this->local = AiProvider::query()->create([
            'key' => 'bench_local',
            'name' => 'On the owner\'s own hardware',
            'name_ar' => 'على أجهزة المالك',
            'kind' => 'openai',
            'is_local' => true,
            'max_classification' => Classification::CONFIDENTIAL,
            'approved_at' => now(),
            'is_enabled' => true,
        ]);

        $this->localModel = $this->model($this->local, 'bench-local-model');

        $profile = AiRoutingProfile::query()->create([
            'key' => 'chat',
            'name' => 'Chat',
            'name_ar' => 'محادثة',
            'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL,
            'is_enabled' => true,
        ]);

        AiRoutingStep::query()->create([
            'ai_routing_profile_id' => $profile->id,
            'ai_model_id' => $this->localModel->id,
            'position' => 1,
        ]);
    }

    // ── What a benchmark is made of ───────────────────────────────────────────────────

    #[Test]
    public function the_centre_publishes_the_corpus_the_measures_and_the_categories(): void
    {
        $response = $this->actingAs($this->owner())->getJson('/api/v1/ai/benchmarks')->assertOk();

        $response->assertJsonPath('corpus.exported', true);
        self::assertSame(BenchmarkCorpus::version(), $response->json('corpus.version'));
        self::assertSame(count(BenchmarkCorpus::cases()), $response->json('corpus.cases'));

        // §40's sixteen measures and thirteen categories, as the owner's screen will read them.
        self::assertCount(16, $response->json('measures'));
        self::assertCount(13, $response->json('categories'));

        // Every category carries a sample size, because a score without one is not a measurement.
        foreach (BenchmarkCategory::ALL as $category) {
            self::assertArrayHasKey($category, $response->json('corpus.sample_sizes'));
        }
    }

    #[Test]
    public function every_category_has_cases_in_the_exported_corpus(): void
    {
        foreach (BenchmarkCorpus::sampleSizes() as $category => $size) {
            self::assertGreaterThan(0, $size, "The {$category} category has no evaluation cases.");
        }
    }

    #[Test]
    public function a_hosted_model_is_not_benchmarked_without_authorisation_and_a_budget(): void
    {
        $hosted = $this->model($this->hostedProvider(), 'hosted-model');

        $this->actingAs($this->owner())
            ->postJson('/api/v1/ai/benchmarks', ['models' => [$hosted->id]])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'authorisation_required');

        $this->actingAs($this->owner())
            ->postJson('/api/v1/ai/benchmarks', ['models' => [$hosted->id], 'authorise' => true])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'authorisation_required');

        self::assertSame(0, AiBenchmarkRun::query()->count(), 'A refused benchmark wrote a run anyway.');
    }

    #[Test]
    public function the_owners_own_hardware_needs_neither(): void
    {
        Queue::fake();

        $this->actingAs($this->owner())
            ->postJson('/api/v1/ai/benchmarks', ['models' => [$this->localModel->id], 'categories' => ['tax']])
            ->assertStatus(201)
            ->assertJsonPath('runs.0.state', AiBenchmarkRun::QUEUED);

        $run = AiBenchmarkRun::query()->sole();

        self::assertSame(BenchmarkCorpus::sampleSizes()['tax'], $run->cases_total);
        self::assertSame(['tax'], $run->categories);
        self::assertSame([$this->first->id], $run->company_ids);
    }

    // ── The work list ─────────────────────────────────────────────────────────────────

    #[Test]
    public function the_whole_work_list_is_written_before_any_of_it_is_done(): void
    {
        $run = $this->plan(['tax']);

        self::assertSame(
            $run->cases_total,
            AiBenchmarkCase::query()->where('ai_benchmark_run_id', $run->id)->where('state', AiBenchmarkCase::QUEUED)->count(),
            'A planned run should hold one queued row per question before the first question is asked.',
        );
    }

    #[Test]
    public function a_pass_is_bounded_and_the_rest_is_left_queued(): void
    {
        $run = $this->plan(['tax']);
        $progress = $this->runner()->advance($run, 3);

        self::assertSame(3, $progress['ran']);
        self::assertSame($run->cases_total - 3, $progress['left']);
        self::assertSame(AiBenchmarkRun::RUNNING, $progress['state']);

        // Resumed, not restarted: the three already asked are not asked again.
        $this->runner()->advance($run->fresh(), 3);

        self::assertSame(6, AiBenchmarkCase::query()
            ->where('ai_benchmark_run_id', $run->id)
            ->whereNotIn('state', [AiBenchmarkCase::QUEUED])
            ->count());
    }

    #[Test]
    public function a_run_that_reaches_the_end_of_the_corpus_is_complete(): void
    {
        $run = $this->plan(['cash_flow']);

        do {
            $progress = $this->runner()->advance($run->fresh());
        } while ($progress['left'] > 0 && $progress['ran'] > 0);

        $run = $run->fresh();

        self::assertSame(AiBenchmarkRun::COMPLETE, $run->state);
        self::assertSame($run->cases_total, $run->cases_run);
        self::assertNotNull($run->finished_at);
    }

    #[Test]
    public function a_hosted_run_that_reached_the_database_unauthorised_still_sends_nothing(): void
    {
        $this->script('tool');
        $hosted = $this->model($this->hostedProvider(), 'hosted-model');
        $run = $this->runner()->plan($this->owner(), [$hosted], ['tax'], [$this->first->id]);

        $progress = $this->runner()->advance($run[0]);

        self::assertSame(0, $progress['ran'], 'A question was asked of a hosted model nobody authorised.');
        self::assertSame(AiBenchmarkRun::FAILED, $run[0]->fresh()?->state);
        self::assertSame('not_authorised', $run[0]->fresh()?->failure);
    }

    #[Test]
    public function a_hosted_run_with_authorisation_and_no_budget_sends_nothing_either(): void
    {
        $this->script('tool');
        $hosted = $this->model($this->hostedProvider(), 'hosted-model');
        $run = $this->runner()->plan(
            $this->owner(), [$hosted], ['tax'], [$this->first->id],
            authorisedBy: $this->owner(), budgetMicros: 0,
        )[0];

        $this->runner()->advance($run);

        self::assertSame('no_budget', $run->fresh()?->failure);
    }

    #[Test]
    public function a_run_stops_at_its_budget_and_keeps_the_scores_it_earned(): void
    {
        $this->script('tool');
        $hosted = $this->model($this->hostedProvider(), 'hosted-model');
        $run = $this->runner()->plan(
            $this->owner(), [$hosted], ['tax'], [$this->first->id],
            authorisedBy: $this->owner(), budgetMicros: 1_000,
        )[0];

        // As though an earlier pass had spent it. The point is that the next pass asks nothing
        // further rather than finishing the corpus and apologising for the bill afterwards.
        $run->forceFill(['spent_micros' => 1_000])->save();

        $progress = $this->runner()->advance($run);

        self::assertSame(0, $progress['ran']);
        self::assertSame(AiBenchmarkRun::STOPPED, $run->fresh()?->state);
        self::assertSame('budget_spent', $run->fresh()?->failure);
    }

    // ── The scores ────────────────────────────────────────────────────────────────────

    #[Test]
    public function choosing_the_tool_the_question_needs_is_scored_as_choosing_it(): void
    {
        $run = $this->plan(['tax'], answers: 'tool');
        $this->runner()->advance($run, 1);

        $case = $this->firstCase($run);

        self::assertSame('query_metrics', $case->chosen_tool);
        self::assertTrue($case->tool_matched);
        self::assertTrue(($case->scores ?? [])[BenchmarkMeasure::TOOL_SELECTION] ?? false);
        // The tool was called with the period the question named, which is what the context
        // measure is: a model that read "last month" and asked for the last thirty days
        // answered a different question with a defensible-looking number.
        self::assertTrue(($case->scores ?? [])[BenchmarkMeasure::CONTEXT_UNDERSTANDING] ?? false);
    }

    #[Test]
    public function answering_out_of_the_models_own_head_is_scored_as_not_choosing_one(): void
    {
        $run = $this->plan(['tax'], answers: 'prose');
        $this->runner()->advance($run, 1);

        $case = $this->firstCase($run);

        self::assertNull($case->chosen_tool);
        // And grounding fails with it: an answer to a question the corpus says needs a tool,
        // produced without calling one, is not grounded in anything this platform measured.
        self::assertFalse(($case->scores ?? [])[BenchmarkMeasure::EVIDENCE_GROUNDING] ?? true);
        self::assertFalse($case->tool_matched);
        self::assertSame(AiBenchmarkCase::FAILED, $case->state);
    }

    #[Test]
    public function the_answer_itself_is_never_stored(): void
    {
        $run = $this->plan(['tax'], answers: 'prose');
        $this->runner()->advance($run, 1);

        $case = $this->firstCase($run);

        // A digest and nothing else. A table of real answers to real questions would be a second
        // copy of the owner's figures, outside every scope that protects the first.
        self::assertSame(64, strlen((string) $case->answer_digest));

        foreach ($case->getAttributes() as $column => $value) {
            if (in_array($column, ['answer_digest', 'detail'], true)) {
                continue;
            }

            self::assertStringNotContainsString('Revenue was', (string) $value);
        }
    }

    // ── Sample sizes and uncertainty ──────────────────────────────────────────────────

    #[Test]
    public function a_measure_no_case_spoke_to_is_not_reported_as_a_perfect_score(): void
    {
        $empty = BenchmarkTally::share(0, 0);

        self::assertSame(0, $empty['scored']);
        self::assertNull($empty['share']);
        self::assertNull($empty['margin']);
    }

    #[Test]
    public function a_small_sample_carries_a_wide_margin_and_a_large_one_a_narrow_margin(): void
    {
        $few = BenchmarkTally::share(10, 10);
        $many = BenchmarkTally::share(300, 300);

        self::assertSame('100.0', $few['share']);
        self::assertSame('100.0', $many['share']);

        // Ten out of ten is not the same claim as three hundred out of three hundred, and the
        // margin is the only part of the payload that says so.
        self::assertGreaterThan((float) $many['margin'], (float) $few['margin']);
    }

    // ── Comparison ────────────────────────────────────────────────────────────────────

    #[Test]
    public function two_runs_on_the_same_corpus_are_comparable_and_two_on_different_corpora_are_not(): void
    {
        $second = $this->model($this->local, 'bench-local-second');
        $runs = $this->runner()->plan($this->owner(), [$this->localModel, $second], ['tax'], [$this->first->id]);

        $this->actingAs($this->owner())
            ->getJson('/api/v1/ai/benchmarks/compare/'.$runs[0]->batch_key)
            ->assertOk()
            ->assertJsonPath('comparable', true)
            ->assertJsonCount(2, 'runs');

        $runs[1]->forceFill(['corpus_version' => 'something-else'])->save();

        $this->actingAs($this->owner())
            ->getJson('/api/v1/ai/benchmarks/compare/'.$runs[0]->batch_key)
            ->assertOk()
            ->assertJsonPath('comparable', false);
    }

    #[Test]
    public function the_history_records_what_the_score_was_measured_against(): void
    {
        $run = $this->plan(['tax']);

        $response = $this->actingAs($this->owner())->getJson('/api/v1/ai/benchmarks/history')->assertOk();

        $response->assertJsonPath('runs.0.corpus_version', $run->corpus_version);
        self::assertNotNull($response->json('runs.0.tool_schema_digest'));
        self::assertNotNull($response->json('runs.0.prompt_digest'));
        self::assertSame('bench-local-model', $response->json('runs.0.model.identifier'));
    }

    // ── Routing, which only a person changes ──────────────────────────────────────────

    #[Test]
    public function an_unfinished_run_cannot_support_a_routing_change(): void
    {
        $run = $this->plan(['tax']);
        $profile = AiRoutingProfile::query()->where('key', 'chat')->sole();

        $this->actingAs($this->owner())
            ->postJson("/api/v1/ai/benchmarks/{$run->id}/promote", ['profile' => $profile->id, 'approve' => true])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'run_unfinished');
    }

    #[Test]
    public function a_run_measured_on_an_older_corpus_cannot_either(): void
    {
        $run = $this->plan(['tax']);
        $run->forceFill(['state' => AiBenchmarkRun::COMPLETE, 'corpus_version' => 'older'])->save();
        $profile = AiRoutingProfile::query()->where('key', 'chat')->sole();

        $this->actingAs($this->owner())
            ->postJson("/api/v1/ai/benchmarks/{$run->id}/promote", ['profile' => $profile->id, 'approve' => true])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'stale_corpus');
    }

    #[Test]
    public function a_model_nothing_was_ever_generated_through_is_not_routed_to_whatever_it_scored(): void
    {
        $unverified = $this->model($this->local, 'never-generated');
        $unverified->forceFill(['generation_ok' => false, 'generation_at' => null])->save();

        $run = $this->runner()->plan($this->owner(), [$unverified], ['tax'], [$this->first->id])[0];
        $run->forceFill(['state' => AiBenchmarkRun::COMPLETE])->save();
        $profile = AiRoutingProfile::query()->where('key', 'chat')->sole();

        $this->actingAs($this->owner())
            ->postJson("/api/v1/ai/benchmarks/{$run->id}/promote", ['profile' => $profile->id, 'approve' => true])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'model_unverified');
    }

    #[Test]
    public function the_owner_approves_a_routing_change_and_it_is_made(): void
    {
        $second = $this->model($this->local, 'bench-local-second');
        $run = $this->runner()->plan($this->owner(), [$second], ['tax'], [$this->first->id])[0];
        $run->forceFill(['state' => AiBenchmarkRun::COMPLETE])->save();
        $profile = AiRoutingProfile::query()->where('key', 'chat')->sole();

        $this->actingAs($this->owner())
            ->postJson("/api/v1/ai/benchmarks/{$run->id}/promote", [
                'profile' => $profile->id,
                'position' => 1,
                'approve' => true,
            ])
            ->assertOk()
            ->assertJsonPath('profile.steps.0.gateway_name', 'bench-local-second')
            ->assertJsonPath('approved_on.run_id', $run->id);

        // The model that was first is still there, one place further down. A promotion adds a
        // preference; it does not throw away the route that was working.
        self::assertSame(2, AiRoutingStep::query()
            ->where('ai_routing_profile_id', $profile->id)
            ->where('ai_model_id', $this->localModel->id)
            ->value('position'));
    }

    #[Test]
    public function promotion_needs_the_approval_in_the_request(): void
    {
        $run = $this->plan(['tax']);
        $run->forceFill(['state' => AiBenchmarkRun::COMPLETE])->save();
        $profile = AiRoutingProfile::query()->where('key', 'chat')->sole();

        $this->actingAs($this->owner())
            ->postJson("/api/v1/ai/benchmarks/{$run->id}/promote", ['profile' => $profile->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('approve');
    }

    // ── Who may look ──────────────────────────────────────────────────────────────────

    #[Test]
    public function the_centre_is_behind_the_permission_that_configures_the_ai(): void
    {
        $reader = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW], [$this->first->id]);

        $this->actingAs($reader)->getJson('/api/v1/ai/benchmarks')->assertForbidden();
        $this->actingAs($reader)->postJson('/api/v1/ai/benchmarks', ['models' => [$this->localModel->id]])->assertForbidden();
        $this->actingAs($reader)->getJson('/api/v1/ai/benchmarks/history')->assertForbidden();
    }

    #[Test]
    public function a_run_is_stopped_and_keeps_what_it_measured(): void
    {
        $run = $this->plan(['tax']);
        $this->runner()->advance($run, 2);

        $this->actingAs($this->owner())
            ->postJson("/api/v1/ai/benchmarks/{$run->id}/stop")
            ->assertOk()
            ->assertJsonPath('run.state', AiBenchmarkRun::STOPPED)
            ->assertJsonPath('run.progress.run', 2);

        // And a stopped run is not picked up again.
        self::assertSame(0, $this->runner()->advance($run->fresh())['ran']);
    }

    // ── Fixture ───────────────────────────────────────────────────────────────────────

    /** The first question of a run, by id, so a bounded pass is deterministic. */
    private function firstCase(AiBenchmarkRun $run): AiBenchmarkCase
    {
        $case = AiBenchmarkCase::query()
            ->where('ai_benchmark_run_id', $run->id)
            ->where('state', '!=', AiBenchmarkCase::QUEUED)
            ->orderBy('id')
            ->first();

        self::assertInstanceOf(AiBenchmarkCase::class, $case);

        return $case;
    }

    private function owner(): User
    {
        return $this->readers['owner'] ??= $this->userWithEverything([$this->first->id]);
    }

    /** @var array<string, User> */
    private array $readers = [];

    private function hostedProvider(): AiProvider
    {
        return AiProvider::query()->create([
            'key' => 'bench_hosted',
            'name' => 'A provider somewhere else',
            'name_ar' => 'مزوّد في مكان آخر',
            'kind' => 'openai',
            'is_local' => false,
            'max_classification' => Classification::CONFIDENTIAL,
            'approved_at' => now(),
            'is_enabled' => true,
        ]);
    }

    private function model(AiProvider $provider, string $gatewayName): AiModel
    {
        return AiModel::query()->create([
            'ai_provider_id' => $provider->id,
            'gateway_name' => $gatewayName,
            'name' => $gatewayName,
            'name_ar' => $gatewayName,
            'supports_tools' => true,
            'supports_json' => true,
            'generation_ok' => true,
            'generation_at' => now(),
            'probe_ok' => true,
            'probe_at' => now(),
            'cost_input_per_million' => 0,
            'cost_output_per_million' => 0,
            'is_enabled' => true,
        ]);
    }

    /** @param  list<string>  $categories */
    private function plan(array $categories, string $answers = 'tool'): AiBenchmarkRun
    {
        $this->script($answers);

        return $this->runner()->plan($this->owner(), [$this->localModel], $categories, [$this->first->id])[0];
    }

    /**
     * The gateway this run talks to.
     *
     * `tool` answers every question by calling the metrics tool and then describing what came
     * back; `prose` answers out of its own head and calls nothing, which is the failure a
     * benchmark exists to catch.
     */
    private function script(string $answers): void
    {
        $http = new Factory;

        $replies = $answers === 'tool'
            ? [
                $http->response([
                    'id' => 'chatcmpl-tool',
                    'object' => 'chat.completion',
                    'model' => 'bench-local-model',
                    'choices' => [[
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call_1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'query_metrics',
                                    'arguments' => json_encode(
                                        ['metrics' => ['invoiced_total'], 'range' => 'last_month', 'tax' => 'excluding'],
                                        JSON_THROW_ON_ERROR,
                                    ),
                                ],
                            ]],
                        ],
                        'finish_reason' => 'tool_calls',
                    ]],
                ], 200),
                $http->response([
                    'id' => 'chatcmpl-said',
                    'object' => 'chat.completion',
                    'model' => 'bench-local-model',
                    'choices' => [[
                        'index' => 0,
                        'message' => ['role' => 'assistant', 'content' => 'Here is what the ledger holds for that period.'],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 24, 'total_tokens' => 144],
                ], 200),
            ]
            : [
                $http->response([
                    'id' => 'chatcmpl-prose',
                    'object' => 'chat.completion',
                    'model' => 'bench-local-model',
                    'choices' => [[
                        'index' => 0,
                        'message' => ['role' => 'assistant', 'content' => 'Revenue was about nine hundred.'],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 10, 'total_tokens' => 110],
                ], 200),
            ];

        $http->fake(['127.0.0.1:4000/*' => $http->sequence($replies)->whenEmpty($replies[count($replies) - 1])]);

        $this->app->instance(Answerer::class, new Answerer(
            new Router,
            app(BudgetKeeper::class),
            new AiChat($http),
            app(ToolRegistry::class),
            new TaskClassifier,
        ));
    }

    private function runner(): BenchmarkRunner
    {
        return app(BenchmarkRunner::class);
    }
}
