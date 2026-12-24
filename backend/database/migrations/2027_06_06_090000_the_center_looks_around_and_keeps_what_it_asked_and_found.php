<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KINDS = "'competitor', 'supplier', 'manufacturer', 'distributor', 'partner', 'marketplace', 'product', 'market', 'report', 'app', 'trend', 'source'";

    public function up(): void
    {
        Schema::create('strategy_research_runs', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->string('kind', 16);
            // What was wanted, as it was asked: places, languages, seeds, typed words, statements of the profile.
            $table->jsonb('aim');
            $table->char('aim_digest', 64);
            $table->date('asked_on');
            $table->string('state', 16)->default('waiting');
            $table->string('reason', 64)->nullable();
            $table->timestampTz('again_at')->nullable();
            $table->boolean('is_exploratory')->default(false);
            $table->jsonb('gaps')->default('[]');
            $table->jsonb('limits')->default('{}');
            $table->jsonb('taken')->default('{}');
            $table->foreignId('asked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('stopped_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'aim_digest', 'asked_on'], 'strategy_research_runs_once_a_day');
            $table->index(['legal_entity_id', 'state']);
            $table->index('profile_version_id');
            $table->index('asked_by');
            $table->index('stopped_by');
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE strategy_research_runs ADD CONSTRAINT strategy_research_runs_kind_known CHECK (kind IN ('.self::KINDS.'))');
        DB::statement("ALTER TABLE strategy_research_runs ADD CONSTRAINT strategy_research_runs_state_known CHECK (state IN ('waiting', 'running', 'paused', 'finished', 'stopped', 'failed'))");
        DB::statement("ALTER TABLE strategy_research_runs ADD CONSTRAINT strategy_research_runs_end_is_told CHECK ((state IN ('finished', 'stopped', 'failed')) = (ended_at IS NOT NULL) AND (state NOT IN ('paused', 'failed') OR reason IS NOT NULL))");

        Schema::create('strategy_searches', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_research_run_id')->nullable();
            // Filled where it was asked for a watched subject. That table comes after this one.
            $table->unsignedBigInteger('strategy_watch_item_id')->nullable();
            // The words as they left, and where each of them came from. Null where they were held back.
            $table->string('words', 400)->nullable();
            $table->jsonb('origin')->default('[]');
            $table->string('kind', 16);
            $table->char('language', 2);
            $table->char('country', 2)->nullable();
            $table->string('state', 16)->default('waiting');
            $table->string('reason', 64)->nullable();
            $table->string('adapter', 32)->nullable();
            $table->jsonb('asked')->default('[]');
            $table->jsonb('hits')->default('[]');
            $table->decimal('cost', 14, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->timestampTz('asked_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'asked_at']);
            $table->index('strategy_research_run_id');
            $table->index('strategy_watch_item_id');
            $table->foreign(['strategy_research_run_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_research_runs')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE strategy_searches ADD CONSTRAINT strategy_searches_state_known CHECK (state IN ('waiting', 'answered', 'no_provider', 'failed', 'paused', 'over_budget', 'withheld', 'not_asked'))");
        DB::statement("ALTER TABLE strategy_searches ADD CONSTRAINT strategy_searches_withheld_says_nothing CHECK ((state = 'withheld') = (words IS NULL))");
        DB::statement('ALTER TABLE strategy_searches ADD CONSTRAINT strategy_searches_a_cost_has_a_currency CHECK ((cost IS NULL) = (currency IS NULL))');
        DB::statement("ALTER TABLE strategy_searches ADD CONSTRAINT strategy_searches_kind_known CHECK (kind IN ('pages', 'news', 'shops'))");

        Schema::create('strategy_research_steps', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_research_run_id');
            $table->unsignedInteger('position');
            $table->string('kind', 16);
            $table->unsignedBigInteger('strategy_search_id')->nullable();
            $table->string('address', 2048)->nullable();
            // One address is read once in a run, and one search asked once.
            $table->char('digest', 64);
            $table->string('state', 16)->default('waiting');
            // The state of the read, and why: both in the words of the research.
            $table->string('came_to', 32)->nullable();
            $table->string('reason', 64)->nullable();
            // Numbers of `research_page_versions`. They are let go of one day, so nothing holds on to them.
            $table->jsonb('versions')->default('[]');
            $table->jsonb('told')->default('{}');
            $table->unsignedSmallInteger('takes')->default(0);
            $table->timestampTz('taken_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['strategy_research_run_id', 'digest']);
            $table->index(['strategy_research_run_id', 'state', 'position']);
            $table->index('legal_entity_id');
            $table->index('strategy_search_id');
            $table->foreign(['strategy_research_run_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_research_runs')->cascadeOnDelete();
            $table->foreign(['strategy_search_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_searches')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE strategy_research_steps ADD CONSTRAINT strategy_research_steps_kind_known CHECK (kind IN ('search', 'read') AND (kind = 'search') = (strategy_search_id IS NOT NULL) AND (kind = 'read') = (address IS NOT NULL))");
        DB::statement("ALTER TABLE strategy_research_steps ADD CONSTRAINT strategy_research_steps_state_known CHECK (state IN ('waiting', 'running', 'done', 'not_done'))");

        Schema::create('strategy_finds', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('first_run_id');
            $table->unsignedBigInteger('last_run_id');
            $table->string('kind', 16);
            $table->string('name', 300);
            $table->string('name_from', 16);
            $table->string('language', 16)->nullable();
            $table->string('address', 2048)->nullable();
            $table->string('host', 255)->nullable();
            $table->char('digest', 64);
            // Somebody outside has a row in the one book of parties, and what is decided about them stands there.
            $table->unsignedBigInteger('strategy_party_id')->nullable();
            $table->string('strength', 16);
            $table->string('closeness', 16)->nullable();
            $table->decimal('relevance', 5, 2)->nullable();
            $table->decimal('coverage', 5, 2);
            $table->unsignedBigInteger('strategy_score_id')->nullable();
            $table->jsonb('why')->default('[]');
            $table->jsonb('against')->default('[]');
            $table->jsonb('confidence');
            $table->jsonb('matched')->default('[]');
            $table->jsonb('claims')->default('[]');
            $table->jsonb('versions')->default('[]');
            $table->jsonb('places')->default('[]');
            $table->boolean('is_exploratory')->default(false);
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->string('state', 16)->default('suggested');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            $table->date('found_on');
            $table->date('seen_on');
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'kind', 'digest']);
            $table->index(['legal_entity_id', 'strength', 'state']);
            $table->index('first_run_id');
            $table->index('last_run_id');
            $table->index('strategy_party_id');
            $table->index('strategy_score_id');
            $table->index('profile_version_id');
            $table->index('decided_by');
            $table->foreign(['first_run_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_research_runs')->restrictOnDelete();
            $table->foreign(['last_run_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_research_runs')->restrictOnDelete();
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['strategy_score_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_scores')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE strategy_finds ADD CONSTRAINT strategy_finds_kind_known CHECK (kind IN ('.self::KINDS.'))');
        DB::statement("ALTER TABLE strategy_finds ADD CONSTRAINT strategy_finds_strength_known CHECK (strength IN ('strong', 'weak', 'set_aside'))");
        DB::statement("ALTER TABLE strategy_finds ADD CONSTRAINT strategy_finds_closeness_known CHECK (closeness IN ('direct', 'indirect', 'aspirational', 'unknown'))");
        DB::statement("ALTER TABLE strategy_finds ADD CONSTRAINT strategy_finds_state_known CHECK (state IN ('suggested', 'confirmed', 'excluded', 'rejected') AND (state = 'suggested' OR (decided_by IS NOT NULL AND decided_at IS NOT NULL)))");

        Schema::create('strategy_research_exclusions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('name', 255);
            // The name as it is compared: a host without www, a word folded.
            $table->string('compared', 255);
            $table->text('because');
            $table->foreignId('added_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('lifted_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->index('legal_entity_id');
            $table->index('added_by');
            $table->index('lifted_by');
        });
        DB::statement("ALTER TABLE strategy_research_exclusions ADD CONSTRAINT strategy_research_exclusions_kind_known CHECK (kind IN ('domain', 'party', 'word') AND (lifted_by IS NULL) = (lifted_at IS NULL))");
        DB::statement('CREATE UNIQUE INDEX strategy_research_exclusions_once ON strategy_research_exclusions (legal_entity_id, kind, compared) WHERE lifted_at IS NULL');
    }

    public function down(): void
    {
        foreach (['strategy_research_exclusions', 'strategy_finds', 'strategy_research_steps', 'strategy_searches', 'strategy_research_runs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
