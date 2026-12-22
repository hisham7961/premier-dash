<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What one run of a legal scenario started from, so that its answer can be worked out again.
 *
 * `what_if_scenarios` keeps a question and no figure, which is what makes sharing one safe. A run is
 * the other thing: the figures one person's question was answered from, on one day, under named rule
 * versions. It belongs to the person who ran it and to nobody else, the author of the scenario
 * included, because the figures in it are the ones *they* were allowed to see.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('what_if_scenario_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('what_if_scenario_id')->constrained('what_if_scenarios')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // The question as it stood, because the scenario may be edited afterwards.
            $table->jsonb('question');

            // The rule versions read, by jurisdiction and date, each with its pack and a digest.
            $table->jsonb('rules');

            // Every figure, recorded fact and researched schedule the answer rested on.
            $table->jsonb('readings');

            // The permissions the runner held. A run is reproduced only for somebody who still does.
            $table->jsonb('grants');

            $table->char('fingerprint', 64);
            $table->char('answer_digest', 64);
            $table->unsignedInteger('times')->default(1);
            $table->timestampTz('first_ran_at');
            $table->timestampTz('last_ran_at');
            $table->timestamps();

            // The same question answered from the same things is the same run.
            $table->unique(['what_if_scenario_id', 'user_id', 'fingerprint'], 'what_if_scenario_runs_once');
            $table->index(['user_id', 'last_ran_at']);
        });

        DB::statement("ALTER TABLE what_if_scenario_runs ADD CONSTRAINT what_if_scenario_runs_digests_are_hex
            CHECK (fingerprint ~ '^[0-9a-f]{64}$' AND answer_digest ~ '^[0-9a-f]{64}$')");
        DB::statement('ALTER TABLE what_if_scenario_runs ADD CONSTRAINT what_if_scenario_runs_ran_in_order
            CHECK (last_ran_at >= first_ran_at AND times >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('what_if_scenario_runs');
    }
};
