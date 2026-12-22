<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two links nothing here could hold: from a decision to expand to the one thing it led to, and from
 * a company to the one that took it over.
 *
 * Neither changes a row at either end. A company that was absorbed keeps its record as it was, and
 * the link says where its business went.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_governance_outcomes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('legal_governance_act_id');
            $table->foreignId('planned_entity_id')->nullable()->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('legal_entity_establishment_id')->nullable();
            $table->unsignedBigInteger('legal_entity_registration_id')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->useCurrent();

            $table->unique('legal_governance_act_id', 'legal_governance_outcomes_one_each');
            $table->index('legal_entity_id');
            $table->index('planned_entity_id');
        });

        foreach ([
            'act' => ['legal_governance_act_id', 'legal_governance_acts'],
            'establishment' => ['legal_entity_establishment_id', 'legal_entity_establishments'],
            'registration' => ['legal_entity_registration_id', 'legal_entity_registrations'],
        ] as $name => [$column, $table]) {
            DB::statement("ALTER TABLE legal_governance_outcomes ADD CONSTRAINT legal_governance_outcomes_{$name}_foreign FOREIGN KEY ({$column}, legal_entity_id) REFERENCES {$table} (id, legal_entity_id) ON DELETE RESTRICT");
        }

        DB::statement('ALTER TABLE legal_governance_outcomes ADD CONSTRAINT legal_governance_outcomes_names_exactly_one CHECK (num_nonnulls(planned_entity_id, legal_entity_establishment_id, legal_entity_registration_id) = 1)');
        DB::statement('ALTER TABLE legal_governance_outcomes ADD CONSTRAINT legal_governance_outcomes_is_another_company CHECK (planned_entity_id IS NULL OR planned_entity_id <> legal_entity_id)');

        Schema::create('legal_entity_successions', function (Blueprint $table): void {
            $table->id();
            // The company whose business went. The link belongs to its record.
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('successor_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('structure', 24);
            $table->date('effective_on');
            // The decision can be either company's, so it is named with the company it belongs to.
            $table->unsignedBigInteger('legal_governance_act_id');
            $table->unsignedBigInteger('act_entity_id');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->useCurrent();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('withdrawal_reason')->nullable();

            $table->index('successor_id');
        });

        DB::statement('ALTER TABLE legal_entity_successions ADD CONSTRAINT legal_entity_successions_act_foreign FOREIGN KEY (legal_governance_act_id, act_entity_id) REFERENCES legal_governance_acts (id, legal_entity_id) ON DELETE RESTRICT');
        DB::statement('CREATE UNIQUE INDEX legal_entity_successions_once ON legal_entity_successions (legal_entity_id, successor_id, legal_governance_act_id) WHERE withdrawn_at IS NULL');
        DB::statement("ALTER TABLE legal_entity_successions ADD CONSTRAINT legal_entity_successions_structure_known CHECK (structure IN ('share_purchase', 'asset_purchase', 'merger_by_absorption'))");
        DB::statement('ALTER TABLE legal_entity_successions ADD CONSTRAINT legal_entity_successions_not_itself CHECK (legal_entity_id <> successor_id)');
        DB::statement('ALTER TABLE legal_entity_successions ADD CONSTRAINT legal_entity_successions_decided_by_one_of_them CHECK (act_entity_id IN (legal_entity_id, successor_id))');
        DB::statement("ALTER TABLE legal_entity_successions ADD CONSTRAINT legal_entity_successions_withdrawal_says_why CHECK (withdrawn_at IS NULL OR btrim(COALESCE(withdrawal_reason, '')) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_entity_successions');
        Schema::dropIfExists('legal_governance_outcomes');
    }
};
