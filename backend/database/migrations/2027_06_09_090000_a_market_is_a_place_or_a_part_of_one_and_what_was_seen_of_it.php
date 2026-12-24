<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The markets one company looks at, and what somebody saw or said of each.
 *
 * A place comes from the register of places, and nothing about its law, its taxes or its fees is written here. A
 * fact is never changed: a later one takes its place and points at it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_markets', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('kind', 16);
            $table->char('country', 2)->nullable();
            // A part of a country is a row of the register. A country is one too as soon as somebody entered it there.
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 200)->nullable();
            $table->string('name_ar', 200)->nullable();
            // What is in it and what is not, for a segment, a niche or an online market.
            $table->text('about')->nullable();
            $table->string('buyers', 16)->nullable();
            // Where an online market reaches.
            $table->jsonb('countries')->default('[]');
            $table->jsonb('models')->default('[]');
            $table->jsonb('offer_keys')->default('[]');
            $table->string('state', 16)->default('suggested');
            $table->string('found_by', 16);
            $table->jsonb('because')->default('[]');
            $table->jsonb('has_to_hold')->default('[]');
            // The same place under the same name is one market of a company.
            $table->char('identity', 64);
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            // How the last reading of official statistics went.
            $table->string('look_state', 24)->nullable();
            $table->string('look_reason', 48)->nullable();
            $table->timestampTz('looked_at')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'identity']);
            $table->index(['legal_entity_id', 'state']);
            $table->index(['legal_entity_id', 'country']);
            foreach (['jurisdiction_id', 'parent_id', 'decided_by', 'profile_version_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['parent_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_markets')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_markets
            ADD CONSTRAINT strategy_markets_kind_known CHECK (kind IN ('country', 'area', 'segment', 'niche', 'online')),
            ADD CONSTRAINT strategy_markets_state_known CHECK (state IN ('suggested', 'followed', 'set_aside')),
            ADD CONSTRAINT strategy_markets_buyers_known CHECK (buyers IN ('consumers', 'businesses', 'both')),
            ADD CONSTRAINT strategy_markets_is_somewhere CHECK (CASE kind WHEN 'country' THEN country IS NOT NULL WHEN 'area' THEN country IS NOT NULL AND jurisdiction_id IS NOT NULL ELSE name IS NOT NULL END),
            ADD CONSTRAINT strategy_markets_not_its_own_part CHECK (parent_id IS NULL OR parent_id <> id),
            ADD CONSTRAINT strategy_markets_set_aside_by_somebody CHECK (state <> 'set_aside' OR (decided_by IS NOT NULL AND decided_because IS NOT NULL))");

        Schema::create('strategy_market_facts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_market_id');
            $table->string('topic', 24);
            // What can be laid beside another market has a lasting name.
            $table->string('measure', 32)->nullable();
            $table->string('offer_key', 160)->nullable();
            // What is counted, by whom and how. A size without it says nothing.
            $table->text('definition')->nullable();
            $table->text('text')->nullable();
            $table->string('language', 16)->nullable();
            // Segments, channels, things people ask for.
            $table->jsonb('names')->default('[]');
            $table->decimal('value', 30, 6)->nullable();
            // The upper end where it is a span.
            $table->decimal('value_to', 30, 6)->nullable();
            $table->string('unit', 24)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('basis', 16);
            $table->string('nature', 16);
            $table->date('about_from')->nullable();
            $table->date('about_to')->nullable();
            $table->date('published_on')->nullable();
            $table->date('seen_on');
            $table->string('source_name', 200)->nullable();
            $table->string('source_kind', 24)->nullable();
            $table->string('address', 2048)->nullable();
            $table->unsignedBigInteger('strategy_evidence_id');
            $table->unsignedBigInteger('supersedes_id')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('digest', 64);
            $table->jsonb('needs')->default('[]');
            $table->timestampTz('created_at');

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['strategy_market_id', 'digest']);
            $table->unique('supersedes_id');
            $table->index(['legal_entity_id', 'topic']);
            $table->index(['strategy_market_id', 'measure', 'about_to']);
            $table->index('strategy_evidence_id');
            $table->index('entered_by');
            $table->foreign(['strategy_market_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_markets')->restrictOnDelete();
            $table->foreign(['strategy_evidence_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_evidence')->restrictOnDelete();
            $table->foreign(['supersedes_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_market_facts')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_market_facts
            ADD CONSTRAINT strategy_market_facts_basis_known CHECK (basis IN ('observed', 'stated', 'quoted', 'verified', 'assumed')),
            ADD CONSTRAINT strategy_market_facts_nature_known CHECK (nature IN ('fact', 'statement', 'claim', 'opinion', 'measurement', 'estimate', 'relative')),
            ADD CONSTRAINT strategy_market_facts_says_something CHECK (value IS NOT NULL OR text IS NOT NULL OR jsonb_array_length(names) > 0),
            ADD CONSTRAINT strategy_market_facts_span_in_order CHECK (value_to IS NULL OR (value IS NOT NULL AND value_to >= value)),
            ADD CONSTRAINT strategy_market_facts_days_in_order CHECK (about_to >= about_from),
            ADD CONSTRAINT strategy_market_facts_number_is_of_something CHECK (value IS NULL OR unit IS NOT NULL),
            ADD CONSTRAINT strategy_market_facts_money_has_a_currency CHECK ((unit = 'money') = (currency IS NOT NULL) OR unit IS NULL AND currency IS NULL),
            ADD CONSTRAINT strategy_market_facts_size_is_defined CHECK (topic NOT IN ('size') OR (definition IS NOT NULL AND about_to IS NOT NULL))");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_strategy_market_rows_stay() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'what was written down of a market is not changed, a later row takes its place' USING ERRCODE = 'restrict_violation';
            END $$;
            CREATE TRIGGER strategy_market_facts_stay BEFORE UPDATE ON strategy_market_facts FOR EACH ROW EXECUTE FUNCTION premier_strategy_market_rows_stay();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_market_facts');
        Schema::dropIfExists('strategy_markets');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_strategy_market_rows_stay()');
    }
};
