<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One of our offers and one of theirs, whether they are the same, and who looked.
        Schema::create('strategy_item_matches', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // The key of the offer in the profile of the company, and its name on the day of the match.
            $table->string('offer_key', 191);
            $table->string('offer_name', 500);
            $table->unsignedBigInteger('strategy_rival_item_id');
            $table->string('verdict', 16);
            $table->jsonb('basis')->default('[]');
            $table->jsonb('against')->default('[]');
            $table->jsonb('confidence');
            $table->string('state', 16)->default('suggested');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'offer_key', 'strategy_rival_item_id']);
            $table->index(['strategy_rival_item_id', 'state']);
            $table->index('decided_by');
            $table->index('profile_version_id');
            $table->foreign(['strategy_rival_item_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_rival_items')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_item_matches ADD CONSTRAINT strategy_item_matches_known CHECK (verdict IN ('exact', 'substitute', 'refused') AND state IN ('suggested', 'confirmed', 'refused'))");
        DB::statement("ALTER TABLE strategy_item_matches ADD CONSTRAINT strategy_item_matches_decided_by_somebody CHECK (state = 'suggested' OR (decided_by IS NOT NULL AND decided_at IS NOT NULL))");
        DB::statement("ALTER TABLE strategy_item_matches ADD CONSTRAINT strategy_item_matches_refused_is_refused CHECK (state = 'suggested' OR (state = 'refused') = (verdict = 'refused'))");

        Schema::create('strategy_rival_changes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            $table->unsignedBigInteger('strategy_rival_item_id')->nullable();
            $table->string('dimension', 16);
            $table->string('kind', 24);
            $table->string('nature', 16);
            $table->jsonb('was')->nullable();
            $table->jsonb('is')->nullable();
            $table->decimal('percent', 12, 2)->nullable();
            $table->string('weight', 16);
            $table->jsonb('because')->default('[]');
            $table->jsonb('said');
            $table->date('was_seen_on')->nullable();
            $table->date('seen_on');
            $table->timestampTz('told_at')->nullable();
            $table->char('digest', 64);
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'digest']);
            $table->index(['legal_entity_id', 'seen_on']);
            $table->index(['strategy_party_id', 'seen_on']);
            $table->index('strategy_rival_item_id');
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['strategy_rival_item_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_rival_items')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_rival_changes ADD CONSTRAINT strategy_rival_changes_known CHECK (nature IN ('observed_change', 'anomaly') AND weight IN ('material', 'notable', 'minor'))");

        Schema::create('strategy_rival_outlooks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            $table->unsignedBigInteger('strategy_rival_item_id')->nullable();
            // What kind of sentence it is. The four are never told in the same word.
            $table->string('kind', 16);
            $table->string('subject', 24);
            $table->jsonb('said');
            $table->jsonb('basis')->default('{}');
            $table->jsonb('forecast')->nullable();
            $table->jsonb('limits')->default('[]');
            // What else would explain the same.
            $table->jsonb('instead')->default('[]');
            $table->jsonb('confidence');
            $table->date('expected_from')->nullable();
            $table->date('expected_to')->nullable();
            $table->date('worked_on');
            $table->string('state', 16)->default('current');
            $table->jsonb('came_to')->nullable();
            $table->date('settled_on')->nullable();
            $table->char('digest', 64);
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'digest']);
            $table->index(['strategy_party_id', 'state']);
            $table->index('strategy_rival_item_id');
            $table->index(['legal_entity_id', 'state', 'expected_to']);
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['strategy_rival_item_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_rival_items')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_rival_outlooks ADD CONSTRAINT strategy_rival_outlooks_known CHECK (kind IN ('anomaly', 'observed_change', 'hypothesis', 'forecast', 'to_watch') AND state IN ('current', 'replaced', 'settled'))");
        DB::statement("ALTER TABLE strategy_rival_outlooks ADD CONSTRAINT strategy_rival_outlooks_forecast_has_its_method CHECK ((kind = 'forecast') = (forecast IS NOT NULL) AND (state = 'settled') = (settled_on IS NOT NULL))");

        // What could be answered to something seen or expected, what was chosen, and how it went.
        Schema::create('strategy_rival_responses', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            $table->unsignedBigInteger('strategy_rival_change_id')->nullable();
            $table->unsignedBigInteger('strategy_rival_outlook_id')->nullable();
            $table->jsonb('effect');
            $table->char('effect_digest', 64);
            $table->string('chosen', 32);
            $table->text('because');
            $table->text('success')->nullable();
            $table->string('metric', 64)->nullable();
            $table->date('review_on');
            $table->string('state', 16)->default('chosen');
            $table->foreignId('chosen_by')->constrained('users')->restrictOnDelete();
            $table->date('carried_out_on')->nullable();
            $table->foreignId('carried_out_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('carried_out_note')->nullable();
            $table->date('looked_at_on')->nullable();
            $table->foreignId('looked_at_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('outcome')->nullable();
            $table->text('lesson')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state', 'review_on']);
            foreach (['strategy_party_id', 'strategy_rival_change_id', 'strategy_rival_outlook_id', 'chosen_by', 'carried_out_by', 'looked_at_by', 'profile_version_id'] as $column) {
                $table->index($column);
            }
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['strategy_rival_change_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_rival_changes')->restrictOnDelete();
            $table->foreign(['strategy_rival_outlook_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_rival_outlooks')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_rival_responses ADD CONSTRAINT strategy_rival_responses_state_known CHECK (state IN ('chosen', 'carried_out', 'looked_at', 'dropped'))");
        DB::statement('ALTER TABLE strategy_rival_responses ADD CONSTRAINT strategy_rival_responses_answer_one_thing CHECK (num_nonnulls(strategy_rival_change_id, strategy_rival_outlook_id) = 1)');
        // Nothing is said to have worked that nobody carried out.
        DB::statement("ALTER TABLE strategy_rival_responses ADD CONSTRAINT strategy_rival_responses_looked_at_after_it_was_done CHECK ((state NOT IN ('carried_out', 'looked_at') OR (carried_out_on IS NOT NULL AND carried_out_by IS NOT NULL)) AND (state = 'looked_at') = (looked_at_on IS NOT NULL))");
    }

    public function down(): void
    {
        foreach (['strategy_rival_responses', 'strategy_rival_outlooks', 'strategy_rival_changes', 'strategy_item_matches'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
