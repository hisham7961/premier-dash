<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use App\Domain\Ai\Benchmark\BenchmarkRunner;
use App\Domain\Ai\Benchmark\BenchmarkScorer;
use App\Domain\Ai\Benchmark\BenchmarkTally;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Jobs\RunAiBenchmark;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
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

        // §40's sixteen measures and thirteen categories, and the two that the legal officer and
        // the strategy adviser added, as the owner's screen will read them.
        self::assertCount(16, $response->json('measures'));
        self::assertCount(15, $response->json('categories'));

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

        // Who decided it, of which profile, and on which run: a score decides nothing.
        $entry = AuditLog::query()->where('action', 'ai.routing_promoted')->sole();
        self::assertSame([$this->owner()->id, (string) $profile->id], [(int) $entry->user_id, (string) $entry->subject_id]);
        self::assertSame([$run->id, 'bench-local-second', $run->corpus_version], [$entry->context['run_id'], $entry->context['model'], $entry->context['corpus_version']]);
        self::assertSame(['bench-local-second', $this->localModel->gateway_name], $entry->changes['models']['to']);
        self::assertSame([$this->localModel->gateway_name], $entry->changes['models']['from']);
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

        self::assertSame(0, AuditLog::query()->where('action', 'ai.routing_promoted')->count());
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

    /**
     * @param  bool  $priced  Whether the model carries rates of its own. Unpriced is the
     *                        default because most of these tests are about scoring rather than
     *                        money; a test about what a turn costs has to say so.
     */
    private function model(AiProvider $provider, string $gatewayName, bool $priced = false): AiModel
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
            'cost_input_per_million' => $priced ? 3 : 0,
            'cost_output_per_million' => $priced ? 15 : 0,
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
    // ── Money, and what is known about it ──────────────────────────────────────────────

    /**
     * A hosted turn the gateway did not price still spends the owner's budget.
     *
     * `costMicros(null)` is nought, so `spent_micros` was incremented by nothing and
     * `AiBenchmarkRun::budgetSpent()` could never become true. The owner's authorised ceiling
     * was the only ceiling on a hosted run and it did not bind — and the configuration that
     * reaches this is the shipped one: an older LiteLLM, a model missing from its price map, or
     * a proxy that strips `x-litellm-response-cost`.
     */
    #[Test]
    public function a_hosted_run_accrues_its_spend_from_token_prices_when_the_gateway_reports_no_cost(): void
    {
        $this->script('tool');
        $hosted = $this->model($this->hostedProvider(), 'hosted-model', priced: true);

        // Below what one question costs at the model's own rates: 120 prompt tokens at 3 per
        // million and 24 completion tokens at 15 per million is 720 micros.
        $run = $this->runner()->plan(
            $this->owner(), [$hosted], ['tax'], [$this->first->id],
            authorisedBy: $this->owner(), budgetMicros: 500,
        )[0];

        $this->runner()->advance($run, 1);

        $settled = $run->fresh();

        self::assertNotNull($settled);
        self::assertGreaterThan(0, (int) $settled->spent_micros, 'an unpriced paid turn spent nothing');
        self::assertSame(AiBenchmarkRun::STOPPED, (string) $settled->state);
        self::assertSame('budget_spent', (string) $settled->failure);
    }

    /** And a run whose price nothing can supply is stopped rather than run unbounded. */
    #[Test]
    public function a_hosted_run_with_no_recorded_price_is_failed_rather_than_run_unbounded(): void
    {
        $this->script('tool');
        // `model()` records no price, so neither the gateway nor the model can say what a turn
        // costs and there is no number to hold the run to.
        $hosted = $this->model($this->hostedProvider(), 'unpriced-model');

        $run = $this->runner()->plan(
            $this->owner(), [$hosted], ['tax'], [$this->first->id],
            authorisedBy: $this->owner(), budgetMicros: 5_000,
        )[0];

        $this->runner()->advance($run, 1);

        self::assertSame(AiBenchmarkRun::FAILED, (string) $run->fresh()?->state);
        self::assertSame('no_price', (string) $run->fresh()?->failure);
    }

    /**
     * A paid comparison the gateway never priced is not published as having cost nothing.
     *
     * `known` was `every row priced || total === 0`, and the second clause folded an absent
     * measurement into the same answer as a local run that genuinely was free. The Benchmark
     * Centre then told the owner a paid comparison cost nought and marked the figure known.
     */
    #[Test]
    public function a_hosted_run_whose_gateway_reported_no_cost_does_not_publish_that_as_known(): void
    {
        $this->script('tool');
        // Priced, so the run can be held to a budget and proceeds; the *gateway* reports no
        // cost, which is the case this is about.
        $hosted = $this->model($this->hostedProvider(), 'hosted-unknown-cost', priced: true);
        $run = $this->runner()->plan(
            $this->owner(), [$hosted], ['tax'], [$this->first->id],
            authorisedBy: $this->owner(), budgetMicros: 5_000_000,
        )[0];

        $this->runner()->advance($run, 1);

        $measures = (array) ($run->fresh()?->measures ?? []);

        self::assertFalse(
            (bool) ($measures[BenchmarkMeasure::COST]['known'] ?? true),
            'a hosted run with no reported cost was published as a known nought',
        );
    }

    /** The control: on the owner's own hardware a nought really is a nought. */
    #[Test]
    public function a_local_run_with_no_cost_is_known_to_have_cost_nothing(): void
    {
        $run = $this->plan(['tax'], answers: 'tool');
        $this->runner()->advance($run, 1);

        $measures = (array) ($run->fresh()?->measures ?? []);

        self::assertTrue((bool) ($measures[BenchmarkMeasure::COST]['known'] ?? false));
        self::assertSame(0, (int) ($measures[BenchmarkMeasure::COST]['total_micros'] ?? -1));
    }

    // ── What the page is told it is looking at ─────────────────────────────────────────

    #[Test]
    public function a_run_against_the_mock_provider_is_flagged_as_mocked(): void
    {
        $mockProvider = AiProvider::query()->create([
            'key' => 'bench_mock',
            'name' => 'The fixture provider',
            'name_ar' => 'مزوّد وهمي',
            'kind' => AiProvider::KIND_MOCK,
            'is_local' => true,
            'max_classification' => Classification::CONFIDENTIAL,
            'approved_at' => now(),
            'is_enabled' => true,
        ]);

        $mocked = $this->model($mockProvider, 'mock-model');
        $run = $this->runner()->plan($this->owner(), [$mocked], ['tax'], [$this->first->id])[0];

        // The run card, the history and the comparison all read the same payload builder.
        $this->actingAs($this->owner())
            ->getJson('/api/v1/ai/benchmarks/'.$run->id)
            ->assertOk()
            ->assertJsonPath('run.model.mock', true);

        $this->actingAs($this->owner())
            ->getJson('/api/v1/ai/benchmarks/history')
            ->assertOk()
            ->assertJsonPath('runs.0.model.mock', true);

        $this->actingAs($this->owner())
            ->getJson('/api/v1/ai/benchmarks/compare/'.$run->batch_key)
            ->assertOk()
            ->assertJsonPath('runs.0.model.mock', true);

        // And the picker, where the owner chooses what to compare.
        $models = $this->actingAs($this->owner())
            ->getJson('/api/v1/ai/benchmarks')
            ->assertOk()
            ->json('models');

        $byName = array_column($models, 'mock', 'gateway_name');

        self::assertTrue((bool) $byName['mock-model']);
        // And a real provider is not flagged, so the chip means something.
        self::assertFalse((bool) $byName['bench-local-model']);
    }

    /**
     * A batch nobody ran answers in the one error shape the API has.
     *
     * The hand-written `{message: …}` body carried no `error` key, and both clients read
     * `error` to decide what to do, so a 404 from this endpoint fell through to whatever each
     * of them does with a body it cannot read.
     */
    #[Test]
    public function a_batch_key_nothing_was_run_under_answers_in_the_apis_one_error_shape(): void
    {
        $this->actingAs($this->owner())
            ->getJson('/api/v1/ai/benchmarks/compare/'.Str::uuid()->toString())
            ->assertNotFound()
            ->assertJsonPath('error', 'not_found')
            ->assertJsonStructure(['error', 'message']);
    }

    /** And a key that is not a batch key at all is a 404 rather than a driver error. */
    #[Test]
    public function a_malformed_batch_key_is_not_sent_to_the_database(): void
    {
        // `batch_key` is a uuid column and Postgres rejects anything else, so this reached the
        // database and came back 500 with a driver message behind it.
        $this->actingAs($this->owner())
            ->getJson('/api/v1/ai/benchmarks/compare/nothing-ran-under-this')
            ->assertNotFound()
            ->assertJsonPath('error', 'not_found');
    }

    // ── A run whose worker died ────────────────────────────────────────────────────────

    /**
     * Three attempts exhausted, nothing re-queued, and no sweep for a stale run: the row stayed
     * `running` for ever and the Centre went on counting it as a comparison in progress.
     */
    #[Test]
    public function a_run_whose_worker_died_is_settled_rather_than_left_running(): void
    {
        $run = $this->runner()->plan($this->owner(), [$this->localModel], ['tax'], [$this->first->id])[0];
        $run->forceFill(['state' => AiBenchmarkRun::RUNNING, 'started_at' => now()])->save();

        (new RunAiBenchmark($run->id))->failed(new RuntimeException('worker killed'));

        $settled = $run->fresh();

        self::assertSame(AiBenchmarkRun::FAILED, (string) $settled?->state);
        self::assertSame('worker_failed', (string) $settled?->failure);
        self::assertNotNull($settled?->finished_at);

        self::assertSame(
            0,
            $this->actingAs($this->owner())->getJson('/api/v1/ai/benchmarks')->assertOk()->json('running'),
        );
    }

    /** And the control: a run that finished properly is not re-settled by a late callback. */
    #[Test]
    public function a_settled_run_is_not_re_settled_by_a_late_failure(): void
    {
        $run = $this->runner()->plan($this->owner(), [$this->localModel], ['tax'], [$this->first->id])[0];
        $run->forceFill(['state' => AiBenchmarkRun::COMPLETE, 'finished_at' => now()])->save();

        (new RunAiBenchmark($run->id))->failed(new RuntimeException('a worker that died after the fact'));

        self::assertSame(AiBenchmarkRun::COMPLETE, (string) $run->fresh()?->state);
        self::assertNull($run->fresh()?->failure);
    }
    // ── Two counters that have to be one ───────────────────────────────────────────────

    /**
     * `figures_stated` and `figures_grounded` are differenced, so they have to count the same
     * way.
     *
     * `figuresStated()` used its own pattern, `/\d[\d,.\x{0660}-\x{0669}]*\/u`, which omits the
     * Arabic thousands separator U+066C and the Arabic decimal separator U+066B — so one Arabic
     * money figure, `٤١٢٬٥٥٦٫٢٣٠`, counted as three while `unverified` (from `FigureCheck`)
     * counted it as one, and `figures_grounded = stated - unverified` subtracted one count of
     * one thing from another count of a different thing.
     */
    #[Test]
    public function an_arabic_answer_counts_its_figures_the_way_the_figure_check_does(): void
    {
        $answer = $this->answerSaying(
            "\u{0628}\u{0644}\u{063A}\u{062A} \u{0627}\u{0644}\u{0625}\u{064A}\u{0631}\u{0627}\u{062F}\u{0627}\u{062A} "
            ."\u{0664}\u{0661}\u{0662}\u{066C}\u{0665}\u{0665}\u{0666}\u{066B}\u{0662}\u{0663}\u{0660} "
            ."\u{062F}.\u{0643}.",
            unverified: ["\u{0664}\u{0661}\u{0662}\u{066C}\u{0665}\u{0665}\u{0666}\u{066B}\u{0662}\u{0663}\u{0660}"],
        );

        $verdict = app(BenchmarkScorer::class)->score(
            ['id' => 'x', 'lang' => 'ar', 'ask' => 'كم الإيرادات؟'],
            $answer,
            120,
            [],
        );

        self::assertSame(1, $verdict['figures_stated']);
        self::assertSame(0, $verdict['figures_grounded']);
    }

    /**
     * Financial reasoning measures the prose against the direction the engine measured.
     *
     * It used to read `$unverified === 0 && ! $answer->carriesDoubt()`, and `carriesDoubt()` is
     * itself `unverifiedFigures !== [] || inventedReferences !== []` — so the measure reduced
     * algebraically to NUMERICAL_ACCURACY conjoined with half of EVIDENCE_GROUNDING and could
     * not disagree with either of them. The pair below is the proof that it now can: the same
     * answer, every figure verified, scoring true on numerical accuracy and false here.
     */
    #[Test]
    public function an_answer_that_contradicts_the_measured_direction_fails_financial_reasoning(): void
    {
        $fell = $this->answerSaying(
            'Revenue was 1,200.000 KWD and the business grew strongly over the period.',
            movements: [['metric' => 'revenue', 'direction' => 'down']],
        );

        $verdict = app(BenchmarkScorer::class)->score(
            ['id' => 'x', 'lang' => 'en', 'ask' => 'How did revenue do against last year?'],
            $fell,
            120,
            [],
        );

        self::assertFalse($verdict['scores'][BenchmarkMeasure::FINANCIAL_REASONING] ?? true);
        // And the two are proved distinct: nothing is wrong with the numbers.
        self::assertTrue($verdict['scores'][BenchmarkMeasure::NUMERICAL_ACCURACY] ?? false);
    }

    #[Test]
    public function an_answer_that_agrees_with_the_measured_direction_passes_it(): void
    {
        $agrees = $this->answerSaying(
            'Revenue was 1,200.000 KWD, which is lower than the compared period.',
            movements: [['metric' => 'revenue', 'direction' => 'down']],
        );

        $verdict = app(BenchmarkScorer::class)->score(
            ['id' => 'x', 'lang' => 'en', 'ask' => 'How did revenue do against last year?'],
            $agrees,
            120,
            [],
        );

        self::assertTrue($verdict['scores'][BenchmarkMeasure::FINANCIAL_REASONING] ?? false);
    }

    /** Where nothing was compared there is no direction, and no verdict is published. */
    #[Test]
    public function financial_reasoning_is_not_scored_where_nothing_was_compared(): void
    {
        $plain = $this->answerSaying('Revenue was 1,200.000 KWD.');

        $verdict = app(BenchmarkScorer::class)->score(
            ['id' => 'x', 'lang' => 'en', 'ask' => 'What was revenue?'],
            $plain,
            120,
            [],
        );

        self::assertArrayNotHasKey(BenchmarkMeasure::FINANCIAL_REASONING, $verdict['scores']);
    }

    /**
     * An answer built by hand, so a measure can be scored without a gateway.
     *
     * @param  list<string>  $unverified
     * @param  list<array{metric: string, direction: string}>  $movements
     */
    private function answerSaying(string $text, array $unverified = [], array $movements = []): Answer
    {
        return new Answer(
            state: 'answered',
            blocks: [['type' => 'paragraph', 'text' => $text]],
            text: $text,
            sources: [],
            evidence: [['tool' => 'query_metrics', 'arguments' => [], 'classification' => 'internal']],
            notes: [],
            unverifiedFigures: $unverified,
            inventedReferences: [],
            companyIds: [$this->first->id],
            model: $this->localModel,
            classification: 'internal',
            minimised: true,
            movements: $movements,
        );
    }
}
