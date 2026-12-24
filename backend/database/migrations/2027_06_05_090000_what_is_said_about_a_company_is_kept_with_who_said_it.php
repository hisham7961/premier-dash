<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each thing somebody or something said about a company, before and after a person decided on it.
 *
 * What was said is never changed. A decision, whether it may be named outside, and the day it was last
 * found to be so are written beside it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_profile_facts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('section', 16);
            $table->string('key', 96);
            // The country it is said of, or nothing where it is all of them.
            $table->char('market', 2)->nullable();
            // Nothing where somebody said that nobody knows.
            $table->jsonb('value')->nullable();
            $table->string('language', 5)->nullable();
            $table->string('standing', 24);
            $table->string('origin', 16);
            // How it was found, as a sentence.
            $table->jsonb('found_as')->nullable();
            $table->date('said_on');
            $table->date('last_found_on');
            $table->char('fingerprint', 64);
            // What it was said on. The same thing said on something new may be proposed again.
            $table->char('basis', 64);
            $table->string('state', 16)->default('proposed');
            $table->boolean('is_public')->default(false);
            $table->jsonb('needs')->default('[]');
            $table->foreignId('stated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            $table->unsignedBigInteger('superseded_by_id')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'section', 'key']);
            $table->index(['legal_entity_id', 'state']);
            $table->index('stated_by');
            $table->index('decided_by');
            $table->index('superseded_by_id');
            $table->foreign(['superseded_by_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_facts')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_profile_facts
            ADD CONSTRAINT strategy_profile_facts_state_known CHECK (state IN ('proposed', 'confirmed', 'refused', 'superseded', 'withdrawn')),
            ADD CONSTRAINT strategy_profile_facts_origin_known CHECK (origin IN ('books', 'register', 'derived', 'person', 'import', 'public', 'model')),
            ADD CONSTRAINT strategy_profile_facts_decided_by_somebody CHECK (state IN ('proposed', 'superseded') OR (decided_by IS NOT NULL AND decided_at IS NOT NULL)),
            ADD CONSTRAINT strategy_profile_facts_public_needs_nothing CHECK (NOT is_public OR needs = '[]'::jsonb),
            ADD CONSTRAINT strategy_profile_facts_nobody_knows CHECK (value IS NOT NULL OR standing = 'unknown')");

        // A reading of the books gives way to the next one without anybody. Whatever else ends, ends by a person.
        // One thing holds at one place, and the same thing waits once.
        DB::statement("CREATE UNIQUE INDEX strategy_profile_facts_one_holds ON strategy_profile_facts (legal_entity_id, section, key, coalesce(market, '')) WHERE state = 'confirmed'");
        DB::statement("CREATE UNIQUE INDEX strategy_profile_facts_waits_once ON strategy_profile_facts (legal_entity_id, section, key, coalesce(market, ''), fingerprint, basis) WHERE state = 'proposed'");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_strategy_fact_is_kept() RETURNS trigger AS $$
            DECLARE
                may_change text[] := ARRAY['state', 'is_public', 'needs', 'decided_by', 'decided_at', 'decided_because', 'superseded_by_id', 'last_found_on', 'updated_at'];
            BEGIN
                IF TG_OP = 'DELETE' OR (to_jsonb(NEW) - may_change) IS DISTINCT FROM (to_jsonb(OLD) - may_change)
                    OR (OLD.state <> 'proposed' AND NEW.state = 'proposed') THEN
                    RAISE EXCEPTION 'what was said about a company is not changed: say something new' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER strategy_profile_facts_are_kept BEFORE UPDATE OR DELETE ON strategy_profile_facts
                FOR EACH ROW EXECUTE FUNCTION premier_strategy_fact_is_kept();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_profile_facts');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_strategy_fact_is_kept()');
    }
};
