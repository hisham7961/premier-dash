<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Benchmark\BenchmarkCategory;
use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use App\Domain\Ai\Benchmark\BenchmarkRunner;
use App\Domain\Ai\Benchmark\BenchmarkVersions;
use App\Domain\Ai\Benchmark\LegalFailure;
use App\Http\Controllers\Controller;
use App\Jobs\RunAiBenchmark;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\Currency;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * V3 §40's AI Model Benchmark Centre.
 *
 * Six things an owner can do here, and one they cannot.
 *
 * - **See what a benchmark would be** — `index`: the measures, the categories, the corpus and its
 *   version, the models eligible to be compared, and what each would cost to put through it.
 * - **Start one** — `store`: named models over named categories, in the reader's own scope.
 * - **Watch it** — `show`: the run, its progress, its scores with their sample sizes, its failures.
 * - **Read the history** — `history`.
 * - **Compare** — `compare`: the runs of one batch beside each other.
 * - **Act on it** — `promote`: put a model into a routing profile *because* of what it scored.
 *
 * What they cannot do is have any of that happen by itself. §40: *"Do not automatically promote an
 * unverified model into sensitive production use."* No score, however good, moves a model into a
 * profile; a person does that, in a request of their own, and the request is refused unless a
 * finished run of that model on the corpus in use exists to point at.
 *
 * ## The authorisation and the budget
 *
 * A benchmark against a hosted provider spends the owner's money, three hundred questions at a
 * time. §40 asks for *"explicit authorization and a configured budget"* and §58 forbids paid calls
 * without authorisation, so `store` demands both in the request — `authorise: true` and a budget
 * above nought — and records who gave them on the run itself, where a later reader can see it. A
 * provider on the owner's own hardware costs nothing and needs neither, which is a distinction
 * worth keeping: an owner should be able to benchmark their own machine as often as they like.
 */
final class AiBenchmarkController extends Controller
{
    /** Said wherever models are set beside each other: two of them wrong in the same way still agree. */
    private const AGREEMENT = [
        'en' => 'Models agreeing with one another is no evidence of what the law says. Only an approved version of a rule, with its source, states that. No result here approves a rule, changes a figure or routes a question.',
        'ar' => 'اتفاق النماذج على جواب ليس دليلاً على ما يقوله القانون. فلا يقرّر ذلك إلا نسخة معتمدة من قاعدة مع مصدرها. ولا تعتمد أي نتيجة هنا قاعدةً، ولا تغيّر رقماً، ولا توجّه سؤالاً.',
    ];

    /** What a comparison can be made of, and what it would cost. */
    public function index(Request $request, CompanyContext $companies): JsonResponse
    {
        $models = AiModel::query()
            ->with('provider')
            ->where('is_enabled', true)
            ->get()
            ->filter(static fn (AiModel $model): bool => $model->provider !== null && (bool) $model->provider->is_enabled);

        $cases = count(BenchmarkCorpus::cases());

        return response()->json([
            'corpus' => [
                'version' => BenchmarkCorpus::version(),
                'cases' => $cases,
                'sample_sizes' => BenchmarkCorpus::sampleSizes(),
                'cases_by_failure' => BenchmarkCorpus::casesByFailure(),
                'exported' => BenchmarkCorpus::exists(),
            ],
            'versions' => [
                'tool_schemas' => BenchmarkVersions::toolSchemas(),
                'prompts' => BenchmarkVersions::prompts(),
            ],
            'measures' => array_values(BenchmarkMeasure::all()),
            'categories' => array_values(BenchmarkCategory::all()),
            'failures' => array_values(LegalFailure::all()),
            'agreement' => self::AGREEMENT,
            'halves' => [
                'fixture' => [
                    'en' => 'The deterministic suite. No model is asked anything: the application is asked the corpus\'s questions and its answers are checked against figures calculated by hand from a written-down fixture. It runs in CI and costs nothing.',
                    'ar' => 'المجموعة الحتمية. لا يُسأل فيها أي نموذج: تُسأل المنصة أسئلة المجموعة وتُقارن إجاباتها بأرقام حُسبت يدوياً من بيانات مكتوبة. تعمل ضمن التكامل المستمر ولا تكلّف شيئاً.',
                ],
                'model' => [
                    'en' => 'The real-model benchmark. The same questions are asked of a named model against this installation\'s own data, and what is scored is everything the application holds the truth of at run time — the tool chosen, the figures stated, the language, the scope, the latency and the cost.',
                    'ar' => 'قياس النماذج الحقيقية. تُطرح الأسئلة نفسها على نموذج محدَّد مقابل بيانات هذه المنشأة، ويُقاس كل ما تملك المنصة حقيقته وقت التشغيل — الأداة المختارة والأرقام المذكورة واللغة والنطاق وزمن الاستجابة والتكلفة.',
                ],
            ],
            'models' => $models->map(fn (AiModel $model): array => [
                'id' => $model->id,
                'name' => $model->name,
                'name_ar' => $model->name_ar,
                'gateway_name' => $model->gateway_name,
                'provider' => $model->provider?->name,
                'provider_is_local' => (bool) $model->provider?->is_local,
                // A run against the mock provider measures `MockChat`'s fixtures, not a model.
                // The flag existed on the provider and on the run's `provider_settings` and
                // reached neither payload, so the page — which reads only the payload — showed
                // a mock comparison as a model's performance, scores, latency and all.
                'mock' => (bool) $model->provider?->isMock(),
                'generation_verified' => $model->generationVerified(),
                'supports_tools' => $model->supports_tools,
                'needs_authorisation' => ! (bool) $model->provider?->is_local,
                'estimated_cost' => $this->estimate($model, $cases),
            ])->values(),
            'scope' => $companies->ids(),
            'running' => AiBenchmarkRun::query()->whereNotIn('state', AiBenchmarkRun::SETTLED)->count(),
        ]);
    }

    /** Start a comparison. */
    public function store(Request $request, BenchmarkRunner $runner, CompanyContext $companies): JsonResponse
    {
        $data = $request->validate([
            'models' => ['required', 'array', 'min:1', 'max:4'],
            'models.*' => ['integer', 'exists:ai_models,id'],
            'categories' => ['array'],
            'categories.*' => [Rule::in(BenchmarkCategory::ALL)],
            'currency' => ['sometimes', ...Currency::codeRules()],
            'locale' => ['nullable', Rule::in(['en', 'ar'])],
            'authorise' => ['boolean'],
            // In micros of the account currency, so a budget can be stated exactly and compared
            // against the spend without a float anywhere near either.
            'budget_micros' => ['integer', 'min:0'],
        ]);

        if (! BenchmarkCorpus::exists()) {
            return response()->json([
                'message' => 'No evaluation corpus is installed. Run php artisan premier:ai-corpus.',
                'message_ar' => 'لا توجد مجموعة تقييم مثبّتة. يثبّتها مسؤول الخادم بالأمر php artisan premier:ai-corpus.',
                'reason' => 'no_corpus',
            ], 422);
        }

        /** @var User $user */
        $user = $request->user();

        $models = AiModel::query()->with('provider')->whereIn('id', $data['models'])->get();
        $hosted = $models->filter(static fn (AiModel $model): bool => ! (bool) ($model->provider?->is_local ?? false));
        $authorised = (bool) ($data['authorise'] ?? false);
        $budget = (int) ($data['budget_micros'] ?? 0);

        // §40 and §58, enforced before anything is written rather than when the first request is
        // about to leave: an owner who meant to benchmark their own machine and picked a hosted
        // model should be told so, not handed a run that fails on its first pass.
        if ($hosted->isNotEmpty() && (! $authorised || $budget <= 0)) {
            return response()->json([
                'message' => 'A benchmark against a hosted provider needs explicit authorisation and a budget above nought.',
                'message_ar' => 'قياس نموذج لدى مزوّد خارجي يحتاج إلى إذن صريح وميزانية أكبر من صفر.',
                'reason' => 'authorisation_required',
                'hosted_models' => $hosted->pluck('name')->values(),
            ], 422);
        }

        $runs = $runner->plan(
            startedBy: $user,
            models: $models->all(),
            categories: array_values($data['categories'] ?? []),
            companyIds: $companies->ids(),
            currency: $data['currency'] ?? null,
            locale: $data['locale'] ?? 'en',
            authorisedBy: $authorised ? $user : null,
            budgetMicros: $budget,
        );

        foreach ($runs as $run) {
            RunAiBenchmark::dispatch($run->id);
        }

        return response()->json([
            'batch_key' => $runs[0]->batch_key ?? null,
            'runs' => array_map(fn (AiBenchmarkRun $run): array => $this->runPayload($run), $runs),
        ], 201);
    }

    /** One run, with its scores and the cases that failed. */
    public function show(AiBenchmarkRun $aiBenchmarkRun): JsonResponse
    {
        $run = $aiBenchmarkRun->load('model.provider');

        return response()->json([
            'run' => $this->runPayload($run),
            // The failures, named. §40 asks for failed cases to be reported, and a score without
            // them tells an owner that something is wrong and nothing about what.
            'failed_cases' => AiBenchmarkCase::query()
                ->where('ai_benchmark_run_id', $run->id)
                ->whereIn('state', [AiBenchmarkCase::FAILED, AiBenchmarkCase::ERRORED])
                ->orderBy('case_id')
                ->limit(100)
                ->get()
                ->map(static fn (AiBenchmarkCase $case): array => [
                    'case_id' => $case->case_id,
                    'category' => $case->category,
                    'lang' => $case->lang,
                    'state' => $case->state,
                    'expected_tool' => $case->expected_tool,
                    'chosen_tool' => $case->chosen_tool,
                    'figures_stated' => $case->figures_stated,
                    'figures_grounded' => $case->figures_grounded,
                    'scores' => $case->scores,
                    'failure' => $case->failure,
                    'detail' => $case->detail,
                ])->values(),
        ]);
    }

    /** Every run, newest first. */
    public function history(Request $request): JsonResponse
    {
        $runs = AiBenchmarkRun::query()
            ->with('model.provider')
            ->when($request->query('model'), static fn ($query, $model) => $query->where('ai_model_id', (int) $model))
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'runs' => $runs->map(fn (AiBenchmarkRun $run): array => $this->runPayload($run))->values(),
        ]);
    }

    /** The runs of one batch, side by side. */
    public function compare(string $batch): JsonResponse
    {
        // `batch_key` is a uuid column, and Postgres rejects anything else outright: a request
        // for `/compare/nonsense` reached the database and came back a 500 with a driver
        // message behind it. A key that cannot name a batch names no batch.
        if (! Str::isUuid($batch)) {
            abort(404);
        }

        $runs = AiBenchmarkRun::query()
            ->with('model.provider')
            ->where('batch_key', $batch)
            ->orderBy('id')
            ->get();

        if ($runs->isEmpty()) {
            // Through the global renderer at `bootstrap/app.php`, which is the one error shape
            // the API has. A hand-written `{message: …}` here carried no `error` key, and both
            // clients read `error` to decide what to do — so a 404 from this endpoint fell
            // through whatever default each of them has for a body it cannot read.
            abort(404);
        }

        $versions = $runs->pluck('corpus_version')->unique()->values();

        return response()->json([
            'batch_key' => $batch,
            'corpus_version' => $versions->first(),
            // Loud, because it is the one thing that can make a side-by-side meaningless. Runs
            // taken on different corpora are not comparable, and a table that showed them
            // together without saying so would be worse than not having the table.
            'comparable' => $versions->count() === 1,
            'agreement' => self::AGREEMENT,
            'runs' => $runs->map(fn (AiBenchmarkRun $run): array => $this->runPayload($run))->values(),
            'measures' => array_values(BenchmarkMeasure::all()),
            'failures' => array_values(LegalFailure::all()),
        ]);
    }

    /** Stop a run, keeping what it measured. */
    public function stop(AiBenchmarkRun $aiBenchmarkRun, BenchmarkRunner $runner): JsonResponse
    {
        $runner->stop($aiBenchmarkRun);

        return response()->json([
            'run' => $this->runPayload($aiBenchmarkRun->fresh()?->load('model.provider') ?? $aiBenchmarkRun),
        ]);
    }

    /**
     * Put a model into a routing profile, on the strength of a run.
     *
     * The one place a benchmark result changes what happens in production, and it is a request a
     * person makes rather than a consequence of a score. Three things are checked before anything
     * moves: the run finished, it was measured on the corpus that is installed now, and something
     * has actually been generated through the model. §40: *"Permit the owner to approve routing
     * profile changes based on benchmark results. Do not automatically promote an unverified model
     * into sensitive production use."*
     */
    public function promote(Request $request, AiBenchmarkRun $aiBenchmarkRun, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'profile' => ['required', 'integer', 'exists:ai_routing_profiles,id'],
            'position' => ['integer', 'min:1', 'max:20'],
            'approve' => ['accepted'],
        ]);

        $run = $aiBenchmarkRun->load('model.provider');

        if ($run->state !== AiBenchmarkRun::COMPLETE) {
            return response()->json([
                'message' => 'Only a run that finished can support a routing change.',
                'message_ar' => 'لا يُبنى تغيير التوجيه إلا على قياس اكتمل.',
                'reason' => 'run_unfinished',
                'state' => $run->state,
            ], 422);
        }

        if ($run->corpus_version !== BenchmarkCorpus::version()) {
            return response()->json([
                'message' => 'This run was measured on an older corpus. Re-run it against the corpus in use before routing to it.',
                'message_ar' => 'أُجري هذا القياس على مجموعة تقييم أقدم. أعد القياس على المجموعة الحالية قبل التوجيه إليه.',
                'reason' => 'stale_corpus',
                'run_corpus_version' => $run->corpus_version,
                'corpus_version' => BenchmarkCorpus::version(),
            ], 422);
        }

        $model = $run->model;

        if (! $model instanceof AiModel || ! $model->generationVerified()) {
            return response()->json([
                'message' => 'A model nothing has ever been generated through is not routed to, whatever it scored.',
                'message_ar' => 'لا يُوجَّه العمل إلى نموذج لم يولّد شيئاً من قبل، مهما كانت نتيجته.',
                'reason' => 'model_unverified',
            ], 422);
        }

        $profile = AiRoutingProfile::query()->findOrFail($data['profile']);
        $position = (int) ($data['position'] ?? 1);

        DB::transaction(static function () use ($profile, $model, $position, $run, $audit): void {
            $before = self::triedInTurn($profile);

            AiRoutingStep::query()
                ->where('ai_routing_profile_id', $profile->id)
                ->where('position', '>=', $position)
                ->increment('position');

            AiRoutingStep::query()->updateOrCreate(
                ['ai_routing_profile_id' => $profile->id, 'ai_model_id' => $model->id],
                ['position' => $position],
            );

            // No score moves a model by itself, so the trail keeps who decided it and on which run.
            $audit->log('ai.routing_promoted', $profile, [
                'models' => ['from' => $before, 'to' => self::triedInTurn($profile)],
            ], [
                'run_id' => $run->id,
                'model' => $run->model_identifier,
                'corpus_version' => $run->corpus_version,
                'cases_run' => $run->cases_run,
            ]);
        });

        return response()->json([
            'profile' => [
                'id' => $profile->id,
                'key' => $profile->key,
                'steps' => AiRoutingStep::query()
                    ->with('model')
                    ->where('ai_routing_profile_id', $profile->id)
                    ->orderBy('position')
                    ->get()
                    ->map(static fn (AiRoutingStep $step): array => [
                        'position' => $step->position,
                        'model' => $step->model?->name,
                        'gateway_name' => $step->model?->gateway_name,
                    ])->values(),
            ],
            'approved_on' => [
                'run_id' => $run->id,
                'corpus_version' => $run->corpus_version,
                'cases_run' => $run->cases_run,
            ],
        ]);
    }

    /** @return list<string> the models of a profile, in the order it tries them */
    private static function triedInTurn(AiRoutingProfile $profile): array
    {
        return AiRoutingStep::query()->with('model')->where('ai_routing_profile_id', $profile->id)->orderBy('position')->get()
            ->map(static fn (AiRoutingStep $step): string => (string) $step->model?->gateway_name)->values()->all();
    }

    /** @return array<string, mixed> */
    private function runPayload(AiBenchmarkRun $run): array
    {
        return [
            'id' => $run->id,
            'batch_key' => $run->batch_key,
            'state' => $run->state,
            'model' => [
                'id' => $run->ai_model_id,
                'name' => $run->model?->name,
                'identifier' => $run->model_identifier,
                'provider' => $run->provider_key,
                'provider_is_local' => (bool) $run->provider_is_local,
                // Read from what the run recorded at planning time rather than from the
                // provider now: a provider's kind can be changed afterwards, and what this
                // comparison was measured against does not change with it.
                'mock' => (string) (($run->provider_settings['kind'] ?? '')) === AiProvider::KIND_MOCK,
            ],
            'corpus_version' => $run->corpus_version,
            'metric_registry_version' => $run->metric_registry_version,
            'tool_schema_digest' => $run->tool_schema_digest,
            'prompt_digest' => $run->prompt_digest,
            'provider_settings' => $run->provider_settings,
            'categories' => $run->categories,
            'company_ids' => $run->company_ids,
            'currency' => $run->currency,
            'locale' => $run->locale,
            'authorised' => $run->authorised_at !== null,
            'authorised_at' => $run->authorised_at?->toIso8601String(),
            'budget_micros' => $run->budget_micros,
            'spent_micros' => $run->spent_micros,
            'progress' => [
                'total' => $run->cases_total,
                'run' => $run->cases_run,
                'passed' => $run->cases_passed,
                'failed' => $run->cases_failed,
                'skipped' => $run->cases_skipped,
            ],
            'measures' => $run->measures,
            'by_category' => $run->by_category,
            'failure' => $run->failure,
            'detail' => $run->detail,
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ];
    }

    /**
     * Roughly what one pass over the corpus would cost at this model's published prices.
     *
     * An estimate, published as one: a question's output length is not knowable in advance, so
     * this assumes a thousand tokens in and three hundred out per case and says so in the payload
     * rather than in a tooltip, where nobody would read it before approving a budget.
     *
     * @return array{micros: int, known: bool, assumes: string}
     */
    private function estimate(AiModel $model, int $cases): array
    {
        $in = $model->cost_input_per_million;
        $out = $model->cost_output_per_million;

        if ($in === null || $out === null) {
            return ['micros' => 0, 'known' => false, 'assumes' => 'No price is recorded for this model.'];
        }

        $perCase = ((float) $in * 1000 + (float) $out * 300) / 1_000_000;

        return [
            'micros' => (int) round($perCase * $cases * 1_000_000),
            'known' => true,
            'assumes' => 'About 1,000 tokens in and 300 out per question, which is an assumption and not a quote.',
        ];
    }
}
