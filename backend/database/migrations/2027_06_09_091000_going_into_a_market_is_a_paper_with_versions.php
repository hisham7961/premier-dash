<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What it would take to go into a market, what is missing there, and who could help.
 *
 * A version of a paper holds the plan and the figures exactly as they were worked out. Law is read when the paper is
 * read; a version keeps only which law it was written against.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_market_entries', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_market_id');
            $table->string('name', 200);
            $table->string('state', 16)->default('draft');
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state']);
            foreach (['strategy_market_id', 'started_by', 'decided_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['strategy_market_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_markets')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_market_entries
            ADD CONSTRAINT strategy_market_entries_state_known CHECK (state IN ('draft', 'ready', 'set_aside')),
            ADD CONSTRAINT strategy_market_entries_set_aside_by_somebody CHECK (state <> 'set_aside' OR (decided_by IS NOT NULL AND decided_because IS NOT NULL))");

        Schema::create('strategy_market_entry_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_market_entry_id');
            $table->unsignedInteger('version');
            $table->string('activity', 200)->nullable();
            $table->jsonb('offer_keys')->default('[]');
            $table->jsonb('plan');
            $table->char('plan_digest', 64);
            // What each line of the plan is for: goods, people, customs and so on.
            $table->jsonb('what_for')->default('{}');
            $table->jsonb('figures');
            $table->string('engine_version', 16);
            // What it takes beside money, and how far each is settled.
            $table->jsonb('asks')->default('[]');
            // What would end it, in the words of whoever wrote it.
            $table->jsonb('stops')->default('[]');
            $table->text('note')->nullable();
            // Which law it was written against, without saying what it says.
            $table->char('law_digest', 64)->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampTz('created_at');

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['strategy_market_entry_id', 'version']);
            $table->index('legal_entity_id');
            $table->index('profile_version_id');
            $table->index('made_by');
            $table->foreign(['strategy_market_entry_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_market_entries')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::unprepared('CREATE TRIGGER strategy_market_entry_versions_stay BEFORE UPDATE ON strategy_market_entry_versions FOR EACH ROW EXECUTE FUNCTION premier_strategy_market_rows_stay();');

        Schema::create('strategy_market_gaps', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_market_id')->nullable();
            $table->string('kind', 24);
            $table->string('subject', 300);
            $table->string('subject_ar', 300)->nullable();
            // Which offer of ours could answer it.
            $table->string('offer_key', 160)->nullable();
            $table->string('offer_name', 300)->nullable();
            $table->jsonb('asked')->default('[]');
            $table->jsonb('offered')->default('[]');
            $table->jsonb('could')->default('[]');
            $table->jsonb('against')->default('[]');
            $table->text('note')->nullable();
            $table->string('language', 16)->nullable();
            $table->string('state', 16)->default('suggested');
            $table->string('found_by', 16);
            $table->jsonb('confidence');
            $table->char('identity', 64);
            $table->date('first_seen_on');
            $table->date('last_seen_on');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'identity']);
            $table->index(['legal_entity_id', 'state']);
            foreach (['strategy_market_id', 'decided_by', 'profile_version_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['strategy_market_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_markets')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_market_gaps
            ADD CONSTRAINT strategy_market_gaps_kind_known CHECK (kind IN ('asked_for', 'not_sold_there', 'sold_out_elsewhere', 'not_delivered', 'complaint', 'price_band', 'service', 'plan_for_the_place', 'nearby')),
            ADD CONSTRAINT strategy_market_gaps_state_known CHECK (state IN ('suggested', 'confirmed', 'set_aside')),
            ADD CONSTRAINT strategy_market_gaps_set_aside_by_somebody CHECK (state <> 'set_aside' OR (decided_by IS NOT NULL AND decided_because IS NOT NULL)),
            ADD CONSTRAINT strategy_market_gaps_days_in_order CHECK (last_seen_on >= first_seen_on)");

        // Who a partner is stands in the book of everybody outside. This is what a company wants to know before it speaks to them.
        Schema::create('strategy_partners', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            // What they handle and where, in their own public words or in those of whoever wrote it down.
            $table->jsonb('handles')->default('[]');
            $table->jsonb('channels')->default('[]');
            $table->text('capacity')->nullable();
            $table->jsonb('risks')->default('[]');
            $table->text('note')->nullable();
            // The contact a business shows the public as its own, and where it was shown.
            $table->string('contact_kind', 16)->nullable();
            $table->string('contact', 300)->nullable();
            $table->string('contact_page', 2048)->nullable();
            $table->date('contact_seen_on')->nullable();
            $table->unsignedBigInteger('score_id')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique('strategy_party_id');
            $table->index('legal_entity_id');
            $table->index('score_id');
            $table->index('changed_by');
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['score_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_scores')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_partners
            ADD CONSTRAINT strategy_partners_contact_known CHECK (contact_kind IN ('form', 'email', 'phone', 'page')),
            ADD CONSTRAINT strategy_partners_contact_was_public CHECK (num_nonnulls(contact_kind, contact, contact_page, contact_seen_on) IN (0, 4))");

        Schema::create('strategy_partner_checks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            $table->string('point', 24);
            $table->string('answer', 8);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('strategy_evidence_id')->nullable();
            $table->date('valid_until')->nullable();
            $table->foreignId('answered_by')->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['strategy_party_id', 'point']);
            $table->index('legal_entity_id');
            $table->index('strategy_evidence_id');
            $table->index('answered_by');
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['strategy_evidence_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_evidence')->restrictOnDelete();
        });
        // Nobody is authorised, exclusive, vetted or under contract because somebody says so.
        DB::statement("ALTER TABLE strategy_partner_checks
            ADD CONSTRAINT strategy_partner_checks_answer_known CHECK (answer IN ('yes', 'no', 'unknown')),
            ADD CONSTRAINT strategy_partner_checks_proven CHECK (answer <> 'yes' OR strategy_evidence_id IS NOT NULL OR point NOT IN ('registered', 'authority', 'exclusivity', 'vetted', 'agreement'))");
    }

    public function down(): void
    {
        foreach (['strategy_partner_checks', 'strategy_partners', 'strategy_market_gaps', 'strategy_market_entry_versions', 'strategy_market_entries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
