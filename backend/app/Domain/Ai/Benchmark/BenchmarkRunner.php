<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Support\Redactor;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Running the corpus against a real model, a few questions at a time — V3 §40.
 *
 * ## Bounded and resumable, for the same reason the reconciliation is
 *
 * Three hundred questions through a hosted model is minutes of wall clock and real money. A single
 * long-running pass would hold a worker for all of it, lose everything to one timeout, and spend
 * the whole budget before anybody could look at the first result. So the work list is written to
 * the database before any of it is done — one `ai_benchmark_cases` row per question, queued — and
 * `advance()` takes a bounded bite of it. A worker that dies mid-run leaves the remaining questions
 * exactly where they were, and the next pass picks them up.
 *
 * ## What stops a run
 *
 * The budget, first and always. §40: *"Actual paid benchmark execution requires explicit
 * authorization and a configured budget"*, and §58: *"Never incur paid AI charges without
 * authorization."* A run that reaches its budget stops with `budget_spent` and keeps the scores it
 * earned; it does not finish the corpus and apologise afterwards. A run against a provider on the
 * owner's own hardware costs nothing and is allowed to proceed without a budget, which is both
 * honest and the configuration an owner should be able to benchmark freely.
 *
 * ## Why the answers go through `Answerer`
 *
 * Because the thing being measured is this application answering a question, not a model
 * completing a prompt. The specialist, the tools, the figure check, the minimiser, the privacy
 * policy and the budget keeper are all part of what the owner is choosing between — a model that
 * is excellent at prose and cannot call a tool is a bad model *for this platform*, and a benchmark
 * that bypassed the orchestration would score it well. §41's rule against duplicate engines is the
 * same rule.
 */
final class BenchmarkRunner
{
    /** Questions per pass. Small enough that one pass is seconds, not minutes. */
    public const CASES_PER_PASS = 10;

    /** No run may be planned larger than this, however many categories are asked for. */
    public const MAX_CASES = 400;

    public function __construct(
        private readonly Answerer $answerer,
        private readonly BenchmarkScorer $scorer,
        private readonly CompanyContext $companies,
        // For pricing a turn the gateway did not price: the same arithmetic the chat budget
        // uses, so a benchmark's figures and the ledger's cannot disagree about a rate.
        private readonly BudgetKeeper $budgets,
        private readonly LegalEntityContext $entities,
    ) {}

    /**
     * Write the work list for one comparison: one run per model, every case queued.
     *
     * @param  list<AiModel>  $models
     * @param  list<string>  $categories  Empty for the whole corpus.
     * @param  list<int>  $companyIds  The scope every question will be asked in.
     * @return list<AiBenchmarkRun>
     */
    public function plan(
        User $startedBy,
        array $models,
        array $categories,
        array $companyIds,
        ?string $currency = null,
        string $locale = 'en',
        ?User $authorisedBy = null,
        int $budgetMicros = 0,
    ): array {
        $cases = array_slice(BenchmarkCorpus::forCategories($categories), 0, self::MAX_CASES);
        $batch = (string) Str::uuid();
        $runs = [];

        foreach ($models as $model) {
            $run = AiBenchmarkRun::query()->create([
                'batch_key' => $batch,
                'ai_model_id' => $model->id,
                'model_identifier' => (string) $model->gateway_name,
                'provider_key' => (string) ($model->provider?->key ?? 'unknown'),
                'provider_is_local' => (bool) ($model->provider?->is_local ?? false),
                'corpus_version' => (string) BenchmarkCorpus::version(),
                'metric_registry_version' => MetricRegistry::version(),
                'tool_schema_digest' => BenchmarkVersions::toolSchemas(),
                'prompt_digest' => BenchmarkVersions::prompts(),
                'provider_settings' => [
                    'kind' => $model->provider?->kind,
                    'max_classification' => $model->provider?->max_classification,
                    'supports_tools' => $model->supports_tools,
                    'supports_json' => $model->supports_json,
                    'cost_input_per_million' => $model->cost_input_per_million,
                    'cost_output_per_million' => $model->cost_output_per_million,
                ],
                'categories' => $categories === [] ? BenchmarkCategory::ALL : $categories,
                'company_ids' => $companyIds,
                'currency' => $currency,
                'locale' => $locale,
                'started_by_user_id' => $startedBy->id,
                'authorised_by_user_id' => $authorisedBy?->id,
                'authorised_at' => $authorisedBy === null ? null : now(),
                'budget_micros' => max(0, $budgetMicros),
                'state' => AiBenchmarkRun::QUEUED,
                'cases_total' => count($cases),
            ]);

            $rows = [];

            foreach ($cases as $case) {
                $rows[] = [
                    'ai_benchmark_run_id' => $run->id,
                    'case_id' => (string) $case['id'],
                    'category' => (string) $case['category'],
                    'lang' => (string) ($case['lang'] ?? 'en'),
                    'state' => AiBenchmarkCase::QUEUED,
                    'expected_tool' => $case['tool'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('ai_benchmark_cases')->insert($chunk);
            }

            $runs[] = $run;
        }

        return $runs;
    }

    /**
     * Ask the next few questions of this run's model.
     *
     * @return array{ran: int, left: int, state: string}
     */
    public function advance(AiBenchmarkRun $run, int $limit = self::CASES_PER_PASS): array
    {
        if ($run->isSettled()) {
            return ['ran' => 0, 'left' => 0, 'state' => (string) $run->state];
        }

        $model = $run->model;

        if (! $model instanceof AiModel) {
            return $this->settle($run, AiBenchmarkRun::FAILED, 'model_gone', 'The model this run was planned against is no longer on record.');
        }

        // Paid execution, unauthorised, stops here — before a single request leaves.
        if (! $run->provider_is_local && $run->authorised_at === null) {
            return $this->settle($run, AiBenchmarkRun::FAILED, 'not_authorised', 'A benchmark against a hosted provider needs the owner\'s explicit authorisation.');
        }

        if (! $run->provider_is_local && $run->budget_micros <= 0) {
            return $this->settle($run, AiBenchmarkRun::FAILED, 'no_budget', 'A benchmark against a hosted provider needs a configured budget.');
        }

        if ($run->budgetSpent()) {
            return $this->settle($run, AiBenchmarkRun::STOPPED, 'budget_spent', 'The run stopped at its budget. The scores are of the cases it reached.');
        }

        if ($run->started_at === null) {
            $run->forceFill(['state' => AiBenchmarkRun::RUNNING, 'started_at' => now()])->save();
        }

        $reader = User::query()->find($run->authorised_by_user_id ?? $run->started_by_user_id);

        if (! $reader instanceof User) {
            return $this->settle($run, AiBenchmarkRun::FAILED, 'reader_gone', 'The user this run was authorised by is no longer on record.');
        }

        $byId = [];

        foreach (BenchmarkCorpus::cases() as $case) {
            $byId[(string) $case['id']] = $case;
        }

        $queued = AiBenchmarkCase::query()
            ->where('ai_benchmark_run_id', $run->id)
            ->where('state', AiBenchmarkCase::QUEUED)
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        $permitted = array_keys(MetricRegistry::permitted($reader));
        $context = $this->companies->resolve($reader, $run->company_ids ?: null);
        // The legal lookups have a scope of their own, which a request resolves and a job does not. It is
        // the entities of these companies, or none: never whatever else this reader could open.
        $this->entities->resolve($reader, $this->entities->entityIdsForCompanies($context->ids()) ?: [-1]);
        $answerer = $this->answerer->pinnedTo($model);
        $ran = 0;

        foreach ($queued as $row) {
            $case = $byId[(string) $row->case_id] ?? null;

            if ($case === null) {
                // The corpus moved under a planned run. Skipped rather than guessed at: a case
                // that no longer exists cannot be scored, and scoring it as a failure would
                // blame the model for an export.
                $row->forceFill([
                    'state' => AiBenchmarkCase::SKIPPED,
                    'failure' => 'case_not_in_corpus',
                    'ran_at' => now(),
                ])->save();

                continue;
            }

            $started = microtime(true);

            try {
                $answer = $answerer->answer(
                    $reader,
                    $context,
                    (string) $case['ask'],
                    (array) ($case['history'] ?? []),
                    (string) ($case['lang'] ?? $run->locale),
                );
            } catch (\Throwable $e) {
                $row->forceFill([
                    'state' => AiBenchmarkCase::ERRORED,
                    'failure' => 'threw',
                    'detail' => Str::limit(Redactor::string($e->getMessage()), 400),
                    'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                    'ran_at' => now(),
                ])->save();

                $ran++;

                continue;
            }

            $latency = (int) round((microtime(true) - $started) * 1000);
            $verdict = $this->scorer->score($case, $answer, $latency, $permitted);
            $cost = $this->costMicros($answer->cost);

            /*
             * What the case cost the owner, as opposed to what the gateway said it cost.
             *
             * `costMicros(null)` is nought, so a paid answer the gateway did not price
             * incremented `spent_micros` by nothing and `budgetSpent()` could never become
             * true. The owner's authorised ceiling was the only ceiling on a hosted run and it
             * did not bind: an older LiteLLM, a model missing from its price map, or a proxy
             * that strips `x-litellm-response-cost` are all enough, and that is the shipped
             * state. So where the gateway reported no cost, the tokens it *did* report are
             * priced from the model's own rates and the run is charged for that.
             *
             * Two figures, deliberately: `cost_micros` on the case stays what was *measured*,
             * so `BenchmarkTally` can still tell an absent measurement from a measured nought
             * and report the total as unknown rather than as free. `spent_micros` on the run
             * is what the owner is held to, which has to include what was only estimated.
             */
            $charged = $cost;

            if ($cost === 0 && ! $this->freeToRun($run)) {
                $charged = $this->costMicros($this->budgets->estimate(
                    $model,
                    $answer->promptTokens ?? 0,
                    $answer->completionTokens ?? 0,
                    budgeted: false,
                ));

                if ($charged === 0 && (($answer->promptTokens ?? 0) + ($answer->completionTokens ?? 0)) > 0) {
                    /*
                     * Tokens were really used and nothing can say what they cost.
                     *
                     * Not `! $model->costKnown()`, which is true of a model whose rates are
                     * recorded as nought — and nought is what the price columns default to, so
                     * "nobody filled this in" and "this really is free" are the same row. The
                     * test that distinguishes them is the one that matters here: usage was
                     * reported, and pricing it produced nothing. Stopping is the only honest
                     * answer, because the alternative is running the rest of a paid comparison
                     * against a budget that cannot be decremented.
                     */
                    return $this->settle(
                        $run,
                        AiBenchmarkRun::FAILED,
                        'no_price',
                        'The gateway reported no cost for '.$model->name.' and no price is recorded for it, '
                        .'so this run cannot be held to its budget.',
                    );
                }
            }

            $row->forceFill([
                'state' => $verdict['state'],
                'chosen_tool' => $verdict['chosen_tool'],
                'tool_matched' => $verdict['tool_matched'],
                'figures_stated' => $verdict['figures_stated'],
                'figures_grounded' => $verdict['figures_grounded'],
                'latency_ms' => $latency,
                'input_tokens' => $answer->promptTokens,
                'output_tokens' => $answer->completionTokens,
                'cost_micros' => $cost,
                'scores' => $verdict['scores'],
                // The answer itself is never stored. Two identical answers are recognisable by
                // their digest, which is all a benchmark needs and none of what a second copy of
                // the owner's figures would be.
                'answer_digest' => hash('sha256', (string) ($answer->text ?? '')),
                'failure' => $verdict['failure'],
                'detail' => $verdict['detail'] === null ? null : Str::limit($verdict['detail'], 400),
                'ran_at' => now(),
            ])->save();

            $run->increment('spent_micros', $charged);
            $ran++;

            if ($run->fresh()?->budgetSpent() === true) {
                break;
            }
        }

        $this->tally($run);

        $left = AiBenchmarkCase::query()
            ->where('ai_benchmark_run_id', $run->id)
            ->where('state', AiBenchmarkCase::QUEUED)
            ->count();

        if ($left === 0) {
            $this->settle($run, AiBenchmarkRun::COMPLETE, null, null);
        } elseif ($run->fresh()?->budgetSpent() === true) {
            $this->settle($run, AiBenchmarkRun::STOPPED, 'budget_spent', 'The run stopped at its budget. The scores are of the cases it reached.');
        }

        return ['ran' => $ran, 'left' => $left, 'state' => (string) ($run->fresh()?->state ?? $run->state)];
    }

    /** Stop a run the owner asked to stop, keeping what it measured. */
    public function stop(AiBenchmarkRun $run): void
    {
        if (! $run->isSettled()) {
            $this->tally($run);
            $this->settle($run, AiBenchmarkRun::STOPPED, 'stopped_by_owner', null);
        }
    }

    /**
     * @return array{ran: int, left: int, state: string}
     */
    private function settle(AiBenchmarkRun $run, string $state, ?string $failure, ?string $detail): array
    {
        $run->forceFill([
            'state' => $state,
            'failure' => $failure,
            'detail' => $detail,
            'finished_at' => now(),
        ])->save();

        return ['ran' => 0, 'left' => 0, 'state' => $state];
    }

    /**
     * Re-read every scored case and write the run's totals.
     *
     * Recomputed from the rows rather than accumulated, so a resumed run and a run that went
     * straight through produce the same numbers, and a partial run's scores are the scores of the
     * part it did.
     */
    private function tally(AiBenchmarkRun $run): void
    {
        $rows = AiBenchmarkCase::query()
            ->where('ai_benchmark_run_id', $run->id)
            ->whereIn('state', [AiBenchmarkCase::PASSED, AiBenchmarkCase::FAILED, AiBenchmarkCase::ERRORED])
            ->get();

        $run->forceFill([
            'cases_run' => $rows->count(),
            'cases_passed' => $rows->where('state', AiBenchmarkCase::PASSED)->count(),
            'cases_failed' => $rows->whereIn('state', [AiBenchmarkCase::FAILED, AiBenchmarkCase::ERRORED])->count(),
            'cases_skipped' => AiBenchmarkCase::query()
                ->where('ai_benchmark_run_id', $run->id)
                ->where('state', AiBenchmarkCase::SKIPPED)
                ->count(),
            // The provider's locality decides whether a nought is a fact or an absence.
            'measures' => BenchmarkTally::measures($rows, $this->freeToRun($run)),
            'by_category' => BenchmarkTally::byCategory($rows),
        ])->save();
    }

    /**
     * Does this run cost real money?
     *
     * A provider on the owner's own hardware does not, and neither does the mock, whose
     * answers come out of `MockChat` without a request leaving. For either, a cost of nought
     * is a fact rather than an absent measurement — which is the distinction
     * `BenchmarkTally::cost()` folded away and reported as `known`.
     */
    private function freeToRun(AiBenchmarkRun $run): bool
    {
        return (bool) $run->provider_is_local
            || (string) ($run->provider_settings['kind'] ?? '') === AiProvider::KIND_MOCK;
    }

    /** The cost of one answer in micros of the account currency, or nought when it is unknown. */
    private function costMicros(?string $cost): int
    {
        if ($cost === null || $cost === '') {
            return 0;
        }

        try {
            return BigDecimal::of($cost)->multipliedBy(1_000_000)->toScale(0, RoundingMode::HalfUp)->toInt();
        } catch (\Throwable) {
            return 0;
        }
    }
}
