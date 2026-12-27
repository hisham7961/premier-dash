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
        Schema::create('enterprise_supply_rules', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // `score`: how much each part of the score of a supplier counts. `dividing`: how a kind of bill is shared out
            // among articles. `store`: what a store holds, for how long goods should be there and how long they take to it.
            $table->string('kind', 8);
            // Empty for a score. A kind of bill, or one with the consignment it is about. A store by its source and number.
            $table->string('about', 250)->default('');
            $table->unsignedInteger('version');
            $table->jsonb('says');
            $table->string('why', 500);
            $table->string('state', 9)->default('proposed');
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('proposed_at', 6)->useCurrent();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at', 6)->nullable();

            $table->unique(['legal_entity_id', 'kind', 'about', 'version'], 'enterprise_supply_rules_version');
            $table->index('proposed_by');
            $table->index('approval_id');
            $table->index('decided_by');
            $table->index('ended_by');
        });
        DB::statement("ALTER TABLE enterprise_supply_rules
            ADD CONSTRAINT enterprise_supply_rules_kind_known CHECK (kind IN ('score', 'dividing', 'store') AND (kind = 'score') = (about = '')),
            ADD CONSTRAINT enterprise_supply_rules_says_something CHECK (jsonb_typeof(says) = 'object'),
            ADD CONSTRAINT enterprise_supply_rules_state_known CHECK (state IN ('proposed', 'holds', 'refused', 'withdrawn', 'ended')),
            ADD CONSTRAINT enterprise_supply_rules_said_by_somebody CHECK ((state IN ('holds', 'ended')) <= (decided_by IS NOT NULL AND decided_at IS NOT NULL)),
            ADD CONSTRAINT enterprise_supply_rules_two_people CHECK (state <> 'holds' OR kind = 'store' OR decided_by <> proposed_by)");

        foreach (['holds', 'proposed'] as $state) {
            DB::statement("CREATE UNIQUE INDEX enterprise_supply_rules_one_{$state} ON enterprise_supply_rules (legal_entity_id, kind, about) WHERE state = '{$state}'");
        }

        Schema::create('enterprise_stock_looks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('fabric_entity_id');
            $table->string('thing', 8)->default('product');
            // What stood on both sides when somebody looked. Another difference is asked about again.
            $table->decimal('counted', 20, 4);
            $table->decimal('in_books', 20, 4);
            $table->date('counted_on');
            $table->string('found', 12);
            $table->string('note', 500);
            $table->foreignId('looked_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('looked_at', 6)->useCurrent();

            $table->foreign(['fabric_entity_id', 'legal_entity_id', 'thing'], 'enterprise_stock_looks_article')->references(['id', 'legal_entity_id', 'kind'])->on('fabric_entities')->restrictOnDelete();
            $table->index(['fabric_entity_id', 'legal_entity_id', 'thing']);
            $table->index(['legal_entity_id', 'looked_at']);
            $table->index('looked_by');
        });
        DB::statement("ALTER TABLE enterprise_stock_looks ADD CONSTRAINT enterprise_stock_looks_found_known CHECK (found IN ('counted_wrong', 'booked_late', 'broken', 'gone', 'other_place', 'other') AND thing = 'product')");
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_stock_looks');
        Schema::dropIfExists('enterprise_supply_rules');
    }
};
