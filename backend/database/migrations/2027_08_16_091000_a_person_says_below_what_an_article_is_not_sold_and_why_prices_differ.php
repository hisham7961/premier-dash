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
        Schema::create('enterprise_price_rules', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // `floor`: the least it is sold for. `differs`: a store has another price, and somebody says why.
            $table->string('kind', 8);
            // An article, or all of them. A store, or all of them.
            $table->unsignedBigInteger('fabric_entity_id')->nullable();
            $table->string('thing', 8)->default('product');
            $table->unsignedBigInteger('connect_source_id')->nullable();
            $table->unsignedInteger('version');
            // The floor, always without tax.
            $table->decimal('amount', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            // By how much of a hundred a price may differ from the others.
            $table->decimal('percent', 7, 4)->nullable();
            $table->string('reason', 12);
            $table->string('why', 500);
            $table->date('until')->nullable();
            $table->string('state', 9)->default('proposed');
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('proposed_at', 6)->useCurrent();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at', 6)->nullable();

            $table->unique(['id', 'legal_entity_id'], 'enterprise_price_rules_whose');
            $table->foreign(['fabric_entity_id', 'legal_entity_id', 'thing'], 'enterprise_price_rules_article')->references(['id', 'legal_entity_id', 'kind'])->on('fabric_entities')->restrictOnDelete();
            $table->foreign(['connect_source_id', 'legal_entity_id'], 'enterprise_price_rules_store')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->index(['fabric_entity_id', 'legal_entity_id', 'thing']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index('proposed_by');
            $table->index('approval_id');
            $table->index('decided_by');
            $table->index('ended_by');
        });
        DB::statement("ALTER TABLE enterprise_price_rules
            ADD CONSTRAINT enterprise_price_rules_kind_known CHECK (kind IN ('floor', 'differs') AND thing = 'product'),
            ADD CONSTRAINT enterprise_price_rules_reason_known CHECK (reason IN ('cost', 'agreement', 'channel', 'country', 'promotion', 'clearing', 'other')),
            ADD CONSTRAINT enterprise_price_rules_state_known CHECK (state IN ('proposed', 'holds', 'refused', 'withdrawn', 'ended')),
            ADD CONSTRAINT enterprise_price_rules_says_what CHECK (CASE kind WHEN 'floor' THEN amount > 0 AND currency ~ '^[A-Z]{3}$' AND percent IS NULL AND fabric_entity_id IS NOT NULL
                ELSE amount IS NULL AND currency IS NULL AND percent > 0 AND percent <= 100 AND (fabric_entity_id IS NOT NULL OR connect_source_id IS NOT NULL) END),
            ADD CONSTRAINT enterprise_price_rules_said_by_somebody CHECK ((state IN ('holds', 'ended')) <= (decided_by IS NOT NULL AND decided_at IS NOT NULL)),
            ADD CONSTRAINT enterprise_price_rules_two_people CHECK (state <> 'holds' OR decided_by <> proposed_by)");

        foreach (['holds', 'proposed'] as $state) {
            DB::statement("CREATE UNIQUE INDEX enterprise_price_rules_one_{$state} ON enterprise_price_rules (legal_entity_id, kind, coalesce(fabric_entity_id, 0), coalesce(connect_source_id, 0)) WHERE state = '{$state}'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_price_rules');
    }
};
