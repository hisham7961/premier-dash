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
        Schema::create('strategy_score_proposals', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('model', 64);
            // The version it would take the place of. Once another holds, nothing comes of it.
            $table->unsignedInteger('instead_of');
            $table->jsonb('weights');
            $table->decimal('least_coverage', 5, 2);
            // What whoever is asked reads, in the language of whoever proposed it: the score, and each part that changes.
            $table->string('title', 255);
            $table->jsonb('changes');
            $table->text('because');
            $table->string('state', 16)->default('proposed');
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['legal_entity_id', 'model']);
            $table->index('proposed_by');
            $table->index('approval_id');
        });
        DB::statement("ALTER TABLE strategy_score_proposals ADD CONSTRAINT strategy_score_proposals_state_known CHECK (state IN ('proposed', 'adopted', 'refused', 'withdrawn'))");
        DB::statement('ALTER TABLE strategy_score_proposals ADD CONSTRAINT strategy_score_proposals_coverage CHECK (least_coverage BETWEEN 0 AND 100)');
        DB::statement("CREATE UNIQUE INDEX strategy_score_proposals_one_open ON strategy_score_proposals (legal_entity_id, model) WHERE state = 'proposed'");
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_score_proposals');
    }
};
