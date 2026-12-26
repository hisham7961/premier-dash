<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who is believed for which fact of a company and from which day on, where two do not agree, what changed in how a source
 * tells, what is expected of it, and what a report rested on when it was made.
 *
 * Nothing here holds a fact, and nothing here changes one.
 */
return new class extends Migration
{
    private const FACTS = "('order_state', 'order_amount', 'recognised_revenue', 'capture', 'processor_fee', 'settlement', 'bank_movement', 'delivery_state', 'stock', 'unit_cost', 'ad_spend', 'attributed_sales', 'subscription_state', 'service_cost')";

    private const DECIDED = "('proposed', 'stands', 'refused', 'withdrawn')";

    public function up(): void
    {
        Schema::create('fabric_authorities', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('fact', 24);
            $table->unsignedInteger('version');
            $table->date('from_day');
            // Empty is until something else is decided.
            $table->date('to_day')->nullable();
            // Nobody is named: on these days the usual ones speak again.
            $table->boolean('is_usual')->default(false);
            $table->string('state', 10)->default('proposed');
            $table->string('because', 1000);
            // What it changes in the month that was chosen to look at, as the proposer was shown it.
            $table->char('looked_at', 7)->nullable();
            $table->jsonb('compared')->default('[]');
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->timestampsTz(6);

            $table->unique(['legal_entity_id', 'fact', 'version']);
            $table->unique(['id', 'legal_entity_id'], 'fabric_authorities_whose');
            $table->index('proposed_by');
            $table->index('approval_id');
            $table->index('decided_by');
        });
        DB::statement('ALTER TABLE fabric_authorities
            ADD CONSTRAINT fabric_authorities_fact_known CHECK (fact IN '.self::FACTS.'),
            ADD CONSTRAINT fabric_authorities_state_known CHECK (state IN '.self::DECIDED."),
            ADD CONSTRAINT fabric_authorities_days_in_order CHECK (to_day IS NULL OR to_day >= from_day),
            ADD CONSTRAINT fabric_authorities_by_a_second CHECK (state <> 'stands' OR (decided_by IS NOT NULL AND decided_at IS NOT NULL AND decided_by <> proposed_by)),
            ADD CONSTRAINT fabric_authorities_shaped CHECK (jsonb_typeof(compared) = 'array')");
        DB::statement("CREATE UNIQUE INDEX fabric_authorities_one_question ON fabric_authorities (legal_entity_id, fact) WHERE state = 'proposed'");

        Schema::create('fabric_authority_voices', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('fabric_authority_id');
            $table->unsignedBigInteger('connect_source_id')->nullable();
            // The books of an account in the mirror.
            // The account that is believed, not one these rows are kept in: a voice is either a source or an account.
            // No key: what was decided once stays told after an account was taken away.
            $table->unsignedBigInteger('believed_account_id')->nullable();

            $table->foreign(['fabric_authority_id', 'legal_entity_id'], 'fabric_authority_voices_whose')->references(['id', 'legal_entity_id'])->on('fabric_authorities')->restrictOnDelete();
            $table->foreign(['connect_source_id', 'legal_entity_id'], 'fabric_authority_voices_of_its_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['fabric_authority_id', 'connect_source_id']);
            $table->unique(['fabric_authority_id', 'believed_account_id']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('believed_account_id');
        });
        DB::statement('ALTER TABLE fabric_authority_voices ADD CONSTRAINT fabric_authority_voices_one_origin CHECK ((connect_source_id IS NULL) <> (believed_account_id IS NULL))');

        Schema::create('fabric_trust_targets', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('dataset', 40);
            $table->unsignedInteger('version');
            // From this day on everything should be here. This is what the whole is measured against.
            $table->date('whole_from')->nullable();
            $table->decimal('whole_percent', 5, 2)->nullable();
            $table->unsignedInteger('fresh_minutes')->nullable();
            // Up to this much of an amount two sources may differ before it counts.
            $table->decimal('tolerance_percent', 5, 2)->nullable();
            $table->string('state', 10)->default('proposed');
            $table->string('because', 1000);
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->timestampsTz(6);

            $table->unique(['legal_entity_id', 'dataset', 'version']);
            $table->index('proposed_by');
            $table->index('approval_id');
            $table->index('decided_by');
        });
        DB::statement('ALTER TABLE fabric_trust_targets
            ADD CONSTRAINT fabric_trust_targets_state_known CHECK (state IN '.self::DECIDED."),
            ADD CONSTRAINT fabric_trust_targets_by_a_second CHECK (state <> 'stands' OR (decided_by IS NOT NULL AND decided_at IS NOT NULL AND decided_by <> proposed_by)),
            ADD CONSTRAINT fabric_trust_targets_in_range CHECK (coalesce(whole_percent, 1) > 0 AND coalesce(whole_percent, 1) <= 100 AND coalesce(tolerance_percent, 0) BETWEEN 0 AND 100 AND coalesce(fresh_minutes, 1) > 0),
            ADD CONSTRAINT fabric_trust_targets_say_something CHECK (whole_from IS NOT NULL OR fresh_minutes IS NOT NULL OR tolerance_percent IS NOT NULL),
            ADD CONSTRAINT fabric_trust_targets_percent_of_a_whole CHECK (whole_percent IS NULL OR whole_from IS NOT NULL)");
        DB::statement("CREATE UNIQUE INDEX fabric_trust_targets_one_question ON fabric_trust_targets (legal_entity_id, dataset) WHERE state = 'proposed'");

        Schema::create('fabric_conflicts', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->string('kind', 12);
            $table->string('dataset', 40);
            // What counts, and what is said beside it. With one source, the state that came later and the one before it.
            $table->unsignedBigInteger('connect_source_id');
            $table->string('key', 200);
            $table->unsignedBigInteger('record_id')->nullable();
            $table->timestampTz('seen_at', 6)->nullable();
            $table->unsignedBigInteger('other_source_id');
            $table->string('other_key', 200);
            $table->unsignedBigInteger('other_record_id')->nullable();
            $table->timestampTz('other_seen_at', 6)->nullable();
            // Field by field what the two say. Never one that tells of a person.
            $table->jsonb('said')->default('{}');
            $table->date('on_day')->nullable();
            // What hangs on it.
            $table->decimal('amount', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->boolean('is_material')->default(false);
            $table->string('state', 10)->default('open');
            $table->string('believed', 8)->nullable();
            $table->string('why', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at', 6)->nullable();
            $table->timestampsTz(6);

            $table->foreign(['connect_source_id', 'legal_entity_id'], 'fabric_conflicts_of_its_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->foreign(['other_source_id', 'legal_entity_id'], 'fabric_conflicts_other_of_its_company')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->index(['legal_entity_id', 'state', 'dataset', 'on_day']);
            $table->index(['legal_entity_id', 'updated_at']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index(['other_source_id', 'legal_entity_id']);
            $table->index('decided_by');
        });
        DB::statement("ALTER TABLE fabric_conflicts
            ADD CONSTRAINT fabric_conflicts_kind_known CHECK (kind IN ('itself', 'two_sources')),
            ADD CONSTRAINT fabric_conflicts_kind_fits CHECK ((kind = 'itself') = (connect_source_id = other_source_id)),
            ADD CONSTRAINT fabric_conflicts_state_known CHECK (state IN ('open', 'decided', 'agreed', 'overtaken', 'gone')),
            ADD CONSTRAINT fabric_conflicts_believed_known CHECK (believed IN ('counts', 'other', 'neither')),
            ADD CONSTRAINT fabric_conflicts_decided_by_somebody CHECK ((state = 'decided') = (decided_by IS NOT NULL) AND (state <> 'decided' OR (believed IS NOT NULL AND why IS NOT NULL))),
            ADD CONSTRAINT fabric_conflicts_over_says_when CHECK ((state = 'open') = (ended_at IS NULL)),
            ADD CONSTRAINT fabric_conflicts_shaped CHECK (jsonb_typeof(said) = 'object'),
            ADD CONSTRAINT fabric_conflicts_amount_in_a_currency CHECK (amount IS NULL OR currency ~ '^[A-Z]{3}$')");
        // The same two about the same thing are one question.
        DB::statement("CREATE UNIQUE INDEX fabric_conflicts_asked_once ON fabric_conflicts (legal_entity_id, dataset, connect_source_id, key, other_source_id, other_key) WHERE state IN ('open', 'decided')");

        Schema::create('fabric_drifts', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('connect_source_id');
            $table->string('dataset', 40);
            $table->string('kind', 8);
            // The field it is about; of a count, none.
            $table->string('field', 80)->default('');
            // The word nobody described, as a code.
            $table->string('word', 120)->default('');
            // The day the figures are in doubt from, and for a count the day itself.
            $table->date('from_day');
            $table->decimal('usual', 20, 6)->nullable();
            $table->decimal('found', 20, 6)->nullable();
            $table->unsignedBigInteger('connect_run_id')->nullable();
            $table->string('state', 8)->default('open');
            $table->string('why', 1000)->nullable();
            $table->foreignId('looked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('looked_at', 6)->nullable();
            $table->timestampTz('ended_at', 6)->nullable();
            $table->timestampsTz(6);

            $table->foreign(['connect_source_id', 'legal_entity_id'], 'fabric_drifts_of_its_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->index(['legal_entity_id', 'state', 'dataset']);
            $table->index(['legal_entity_id', 'updated_at']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index('looked_by');
        });
        DB::statement("ALTER TABLE fabric_drifts
            ADD CONSTRAINT fabric_drifts_kind_known CHECK (kind IN ('word', 'state', 'field', 'count', 'amount')),
            ADD CONSTRAINT fabric_drifts_state_known CHECK (state IN ('open', 'looked', 'mended')),
            ADD CONSTRAINT fabric_drifts_looked_by_somebody CHECK (state <> 'looked' OR (looked_by IS NOT NULL AND looked_at IS NOT NULL AND why IS NOT NULL)),
            ADD CONSTRAINT fabric_drifts_field_named CHECK (kind IN ('count', 'amount') OR field <> '')");
        // A word somebody looked at is known, and a field that is still gone is not told again.
        DB::statement("CREATE UNIQUE INDEX fabric_drifts_told_once ON fabric_drifts (connect_source_id, dataset, kind, field, word) WHERE state <> 'mended' AND kind IN ('word', 'state', 'field')");
        DB::statement("CREATE UNIQUE INDEX fabric_drifts_one_day_once ON fabric_drifts (connect_source_id, dataset, kind, from_day) WHERE kind IN ('count', 'amount')");

        Schema::create('fabric_told_figures', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // It goes with the file it is about.
            $table->foreignId('report_export_id')->constrained('report_exports')->cascadeOnDelete();
            $table->string('figure', 80);
            $table->string('figure_version', 16);
            $table->date('from_day');
            $table->date('to_day');
            $table->char('currency', 3)->nullable();
            $table->decimal('value', 38, 10)->nullable();
            // As it was told: with its state, its sentence and its currency.
            $table->jsonb('told');
            // Who was believed, in which version, and up to where each was read.
            $table->jsonb('spoke')->default('[]');
            // The last state of each dataset it could have seen.
            $table->jsonb('seen_to')->default('{}');
            $table->timestampTz('made_at', 6)->useCurrent();

            $table->unique(['report_export_id', 'legal_entity_id', 'figure', 'from_day', 'to_day', 'currency'], 'fabric_told_figures_once');
            $table->index(['legal_entity_id', 'made_at']);
        });
        DB::statement("ALTER TABLE fabric_told_figures ADD CONSTRAINT fabric_told_figures_shaped CHECK (jsonb_typeof(spoke) = 'array' AND jsonb_typeof(seen_to) = 'object')");
        // What came in since a report was made.
        DB::statement('CREATE INDEX IF NOT EXISTS fabric_records_since ON fabric_records (legal_entity_id, dataset, id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS fabric_records_since');

        foreach (['fabric_told_figures', 'fabric_drifts', 'fabric_conflicts', 'fabric_trust_targets', 'fabric_authority_voices', 'fabric_authorities'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
