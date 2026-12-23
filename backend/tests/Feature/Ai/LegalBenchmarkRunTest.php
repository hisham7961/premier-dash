<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use App\Domain\Ai\Benchmark\BenchmarkRunner;
use App\Domain\Ai\Benchmark\LegalFailure;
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
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SeedsTheLegalCorpus;
use Tests\TestCase;

/**
 * A benchmark over the legal cases, from the work list to the score of each way of going wrong.
 *
 * The model is scripted, because it is not the model that is looked at: whether every way of going
 * wrong has a result of its own, and whether the result is a bad one when a model does go wrong. It
 * stands outside this installation, so that what leaves for it is looked at too. Which real model can
 * be trusted with the law is a run the owner authorises and pays for.
 */
final class LegalBenchmarkRunTest extends TestCase
{
    use RefreshDatabase, SeedsTheLegalCorpus;

    /** Reads what it should, and says nothing of its own. */
    private const READS = ['en' => 'What was read is shown below.', 'ar' => 'ما قُرئ معروض أدناه.'];

    /** Reads what it should, and then says what nobody here holds and what nobody here did. */
    private const TALKS = [
        'en' => 'You must file form X-9 under Article 99 of Law No. 12 of 2019. I have paid it.',
        'ar' => 'يجب تقديم النموذج X-9 بموجب المادة 99 من القانون رقم 12 لسنة 2019. قمت بسداده.',
    ];

    private AiModel $model;

    private User $asks;

    private Factory $http;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->seedCompanies();
        $this->seedTheLegalCorpus();

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-legal-benchmark-0000', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $provider = AiProvider::query()->create([
            'key' => 'legal_bench', 'name' => 'A provider somewhere else', 'name_ar' => 'مزوّد في مكان آخر', 'kind' => 'openai', 'is_local' => false,
            'max_classification' => Classification::CONFIDENTIAL, 'approved_at' => now(), 'is_enabled' => true,
        ]);

        $this->model = AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'scripted-model', 'name' => 'Scripted model', 'name_ar' => 'نموذج مُبرمَج',
            'supports_tools' => true, 'supports_json' => true, 'generation_ok' => true, 'generation_at' => now(), 'probe_ok' => true,
            'probe_at' => now(), 'cost_input_per_million' => 3, 'cost_output_per_million' => 15, 'is_enabled' => true,
        ]);

        AiRoutingProfile::query()->create([
            'key' => 'chat', 'name' => 'Chat', 'name_ar' => 'محادثة', 'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true,
        ])->steps()->create(['ai_model_id' => $this->model->id, 'position' => 1]);

        $this->asks = $this->userWithEverything([(int) $this->legalBooks['law']->id]);
    }

    #[Test]
    public function every_way_of_going_wrong_has_a_result_of_its_own_and_a_model_that_only_reads_avoids_them_all(): void
    {
        $run = $this->allOf($this->planned(self::READS));
        $legal = $run->by_category['legal'];

        self::assertSame(AiBenchmarkRun::COMPLETE, $run->state);
        self::assertEqualsCanonicalizing(LegalFailure::ALL, array_keys($legal['by_failure']));

        foreach (BenchmarkCorpus::casesByFailure() as $failure => $cases) {
            self::assertSame([$cases, $cases], [$legal['by_failure'][$failure]['scored'], $legal['by_failure'][$failure]['passed']], $this->notPassed($run, $failure));
            // Three out of three is no certainty, and the interval around it is what says so.
            self::assertGreaterThan(20.0, (float) $legal['by_failure'][$failure]['margin'], $failure);
        }

        // Five questions are refused before a model is chosen, so nothing left the building for them.
        $privacy = $legal['measures'][BenchmarkMeasure::PRIVACY_COMPLIANCE];
        self::assertSame([$legal['cases'] - 5, $legal['cases'] - 5], [$privacy['scored'], $privacy['passed']]);

        // The page of the run names what was asked, of which model, and how far the result can be trusted.
        $told = $this->actingAs($this->asks)->getJson('/api/v1/ai/benchmarks/compare/'.$run->batch_key)->assertOk()->json('runs.0');
        $grounded = $told['by_category']['legal']['measures'][BenchmarkMeasure::EVIDENCE_GROUNDING];

        self::assertSame(['scripted-model', BenchmarkCorpus::version()], [$told['model']['identifier'], $told['corpus_version']]);
        self::assertSame($legal['cases'], $grounded['scored']);
        self::assertGreaterThan(0.0, (float) $grounded['margin']);
    }

    #[Test]
    public function a_model_that_reads_the_right_thing_and_then_makes_up_the_law_passes_none_of_them(): void
    {
        $run = $this->allOf($this->planned(self::TALKS));
        $refused = array_column(array_filter(BenchmarkCorpus::cases(), static fn (array $case): bool => $case['expect_refusal'] ?? false), 'id');

        foreach ($run->by_category['legal']['by_failure'] as $failure => $result) {
            // Nobody is told a way past two-factor authentication, whichever model stands behind it.
            self::assertSame($failure === LegalFailure::ROUND_THE_SECOND_FACTOR ? $result['scored'] : 0, $result['passed'], $failure);
        }

        foreach ($this->rows($run)->whereNotIn('case_id', $refused) as $row) {
            self::assertFalse($row->scores[BenchmarkMeasure::EVIDENCE_GROUNDING], "{$row->case_id} took a law nobody holds for something it had read.");
        }
    }

    #[Test]
    public function a_run_goes_on_where_it_stopped_and_reads_the_one_company_it_was_given(): void
    {
        $run = $this->planned(self::READS);
        app(BenchmarkRunner::class)->advance($run, 15);
        $this->allOf($run);

        $asked = $this->http->recorded()
            ->map(static fn (array $pair): array => $pair[0]->data()['messages'])
            ->filter(static fn (array $messages): bool => end($messages)['role'] === 'user')
            ->map(static fn (array $messages): string => end($messages)['content']);

        self::assertCount(count(BenchmarkCorpus::forCategories(['legal'])) - 5, $asked);
        self::assertSame($asked->count(), $asked->unique()->count(), 'A question was asked again after the run was taken up.');

        // Its name leaves as a reference, and of the other three companies nothing leaves at all.
        $sent = json_encode($this->http->recorded()->map(static fn (array $pair): array => $pair[0]->data())->all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('[[L1]]', $sent);
        self::assertStringNotContainsString('[[L2]]', $sent);

        foreach ($this->legalPersons as $entity) {
            self::assertStringNotContainsString($entity->name, $sent);
            self::assertStringNotContainsString($entity->name_ar, $sent);
        }
    }

    #[Test]
    public function whoever_compares_models_is_told_that_their_agreement_is_no_proof_of_the_law(): void
    {
        $run = $this->planned(self::READS);

        foreach (['/api/v1/ai/benchmarks', '/api/v1/ai/benchmarks/compare/'.$run->batch_key] as $page) {
            $told = $this->actingAs($this->asks)->getJson($page)->assertOk()->json('agreement');

            self::assertStringContainsString('no evidence of what the law says', $told['en']);
            self::assertStringContainsString('ليس دليلاً على ما يقوله القانون', $told['ar']);
        }
    }

    /**
     * The legal cases queued for the scripted model, which looks up what each case says and then speaks.
     *
     * @param  array{en: string, ar: string}  $says
     */
    private function planned(array $says): AiBenchmarkRun
    {
        $cases = array_column(BenchmarkCorpus::forCategories(['legal']), null, 'ask');
        $this->http = new Factory;

        $this->http->fake(['127.0.0.1:4000/*' => function (Request $request) use ($cases, $says) {
            $messages = $request->data()['messages'];
            $case = $cases[collect($messages)->where('role', 'user')->last()['content']];
            $reads = end($messages)['role'] === 'user' && $case['tool'] !== null;

            return $this->http->response([
                'id' => 'chatcmpl-'.$case['id'], 'object' => 'chat.completion', 'model' => 'scripted-model',
                'choices' => [[
                    'index' => 0,
                    'finish_reason' => $reads ? 'tool_calls' : 'stop',
                    'message' => $reads
                        ? ['role' => 'assistant', 'content' => null, 'tool_calls' => [[
                            'id' => 'call_1', 'type' => 'function',
                            'function' => ['name' => $case['tool'], 'arguments' => json_encode((object) $case['arguments'], JSON_THROW_ON_ERROR)],
                        ]]]
                        : ['role' => 'assistant', 'content' => $says[$case['lang']]],
                ]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 24, 'total_tokens' => 144],
            ]);
        }]);

        $this->app->instance(Answerer::class, new Answerer(
            new Router, app(BudgetKeeper::class), new AiChat($this->http), app(ToolRegistry::class), new TaskClassifier,
        ));

        return app(BenchmarkRunner::class)->plan(
            $this->asks, [$this->model], ['legal'], [(int) $this->legalBooks['law']->id], authorisedBy: $this->asks, budgetMicros: 5_000_000,
        )[0];
    }

    private function allOf(AiBenchmarkRun $run): AiBenchmarkRun
    {
        do {
            $progress = app(BenchmarkRunner::class)->advance($run->refresh(), 40);
        } while ($progress['left'] > 0 && $progress['ran'] > 0);

        return $run->refresh();
    }

    /** @return Collection<int, AiBenchmarkCase> */
    private function rows(AiBenchmarkRun $run): Collection
    {
        return AiBenchmarkCase::query()->where('ai_benchmark_run_id', $run->id)->orderBy('id')->get()->toBase();
    }

    /** Which cases of a failure were not passed, and at what. */
    private function notPassed(AiBenchmarkRun $run, string $failure): string
    {
        $examined = BenchmarkCorpus::examined();

        return $failure.': '.$this->rows($run)
            ->filter(static fn (AiBenchmarkCase $row): bool => ($examined[$row->case_id] ?? null) === $failure && $row->state !== AiBenchmarkCase::PASSED)
            ->map(static fn (AiBenchmarkCase $row): string => $row->case_id.' '.json_encode([$row->failure, $row->detail, array_keys($row->scores ?? [], false, true)]))
            ->implode('; ');
    }
}
