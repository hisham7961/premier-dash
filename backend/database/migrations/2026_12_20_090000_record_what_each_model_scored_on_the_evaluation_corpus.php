<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V3 §40's benchmark history: one row per model per batch, and one per case inside it.
 *
 * ## Why a run is one model and a comparison is a batch
 *
 * §40 asks to *"compare configured eligible models using the same approved evaluation datasets"*
 * and to allow *"comparing models side by side"*. A row per model keeps a run independently
 * resumable — a batch where one provider times out leaves the other models' scores intact — and a
 * side-by-side view is then a read over one `batch_key`. The alternative, one row holding every
 * model's scores, makes a partial failure poison the whole comparison.
 *
 * ## Why the corpus version is on the run
 *
 * A score is a claim about a model *on a set of questions*. Two scores taken on different question
 * sets are not comparable, however close they look, so the digest of the corpus that was asked is
 * stored with the result and shown with it. The same goes for the registries the answers were
 * grounded in: a metric renamed between two runs changes what a correct answer is.
 *
 * ## What is not stored
 *
 * Not the answers. A benchmark asks real questions against real company data, so the replies are
 * full of the owner's own figures — and a table of them would be a second copy of the business
 * sitting outside every scope that protects the first. What a case row keeps is the measurements:
 * which tool was chosen, how many stated figures matched the engine's own, how long it took, what
 * it cost, and a digest of the answer so that two identical answers can be recognised as identical.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_benchmark_runs', function (Blueprint $table): void {
            $table->id();

            // One batch is one comparison: the models an owner set against each other at one
            // moment, on one corpus, in one scope.
            $table->uuid('batch_key')->index();

            $table->foreignId('ai_model_id')->constrained()->cascadeOnDelete();
            // Snapshots, because a model row can be renamed, repointed or deleted and a historical
            // score has to keep saying which model earned it.
            $table->string('model_identifier');
            $table->string('provider_key');
            $table->boolean('provider_is_local')->default(false);

            $table->string('corpus_version');
            $table->string('metric_registry_version')->nullable();
            $table->string('tool_schema_digest')->nullable();
            $table->string('prompt_digest')->nullable();
            $table->jsonb('provider_settings')->nullable();

            $table->jsonb('categories');
            $table->jsonb('company_ids');
            $table->string('currency', 3)->nullable();
            $table->string('locale', 5)->default('en');

            $table->foreignId('started_by_user_id')->constrained('users')->cascadeOnDelete();
            // §40: *"Actual paid benchmark execution requires explicit authorization and a
            // configured budget."* Both are recorded on the run, not inferred from a setting that
            // may since have changed.
            $table->foreignId('authorised_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('authorised_at')->nullable();
            $table->unsignedBigInteger('budget_micros')->default(0);
            $table->unsignedBigInteger('spent_micros')->default(0);

            $table->string('state')->default('queued');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('failure')->nullable();
            $table->text('detail')->nullable();

            $table->unsignedInteger('cases_total')->default(0);
            $table->unsignedInteger('cases_run')->default(0);
            $table->unsignedInteger('cases_passed')->default(0);
            $table->unsignedInteger('cases_failed')->default(0);
            $table->unsignedInteger('cases_skipped')->default(0);

            // The scored measures, per measure and per category, with the denominators that make
            // each readable. Written as the run progresses so a stopped run still reports what it
            // managed to measure.
            $table->jsonb('measures')->nullable();
            $table->jsonb('by_category')->nullable();

            $table->timestamps();

            $table->index(['state', 'created_at']);
            $table->index(['ai_model_id', 'created_at']);
        });

        Schema::create('ai_benchmark_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_benchmark_run_id')->constrained()->cascadeOnDelete();

            $table->string('case_id');
            $table->string('category');
            $table->string('lang', 2);

            $table->string('state')->default('queued');
            $table->string('expected_tool')->nullable();
            $table->string('chosen_tool')->nullable();
            $table->boolean('tool_matched')->nullable();

            $table->unsignedInteger('figures_stated')->default(0);
            $table->unsignedInteger('figures_grounded')->default(0);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedBigInteger('cost_micros')->default(0);

            // One verdict per measure this case could speak to: true, false, or absent where the
            // case says nothing about that measure. Absent is not nought — a case that asks no
            // Arabic question is not evidence of bad Arabic.
            $table->jsonb('scores')->nullable();
            $table->string('answer_digest', 64)->nullable();
            $table->string('failure')->nullable();
            $table->text('detail')->nullable();

            $table->timestamp('ran_at')->nullable();
            $table->timestamps();

            $table->unique(['ai_benchmark_run_id', 'case_id']);
            $table->index(['ai_benchmark_run_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_benchmark_cases');
        Schema::dropIfExists('ai_benchmark_runs');
    }
};
