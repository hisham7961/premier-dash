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
        Schema::create('strategy_parties', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('name', 255);
            $table->string('name_ar', 255)->nullable();
            $table->string('address', 2048)->nullable();
            $table->string('domain', 255)->nullable();
            $table->jsonb('aliases')->default('[]');
            // Public numbers by kind.
            $table->jsonb('identifiers')->default('{}');
            $table->jsonb('markets')->default('[]');
            $table->string('state', 16)->default('suggested');
            $table->unsignedBigInteger('merged_into_id')->nullable();
            $table->string('found_by', 32);
            $table->jsonb('confidence');
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state']);
            $table->index(['legal_entity_id', 'domain']);
            $table->index('merged_into_id');
            $table->index('profile_version_id');
            $table->index('decided_by');
            $table->foreign(['merged_into_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_parties ADD CONSTRAINT strategy_parties_state_known CHECK (state IN ('suggested', 'confirmed', 'excluded', 'rejected', 'merged'))");
        DB::statement("ALTER TABLE strategy_parties ADD CONSTRAINT strategy_parties_merged_into_another CHECK ((state = 'merged') = (merged_into_id IS NOT NULL) AND merged_into_id IS DISTINCT FROM id)");
        DB::statement("ALTER TABLE strategy_parties ADD CONSTRAINT strategy_parties_decided_by_somebody CHECK (state = 'suggested' OR (decided_by IS NOT NULL AND decided_at IS NOT NULL))");

        Schema::create('strategy_party_roles', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_party_id');
            $table->string('role', 16);
            // Where they are that, or nothing where it is everywhere.
            $table->char('market', 2)->nullable();
            $table->jsonb('why')->default('[]');
            $table->unsignedBigInteger('fit_score_id')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->index('legal_entity_id');
            $table->index('fit_score_id');
            $table->foreign(['strategy_party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->cascadeOnDelete();
            $table->foreign(['fit_score_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_scores')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE strategy_party_roles ADD CONSTRAINT strategy_party_roles_role_known CHECK (role IN ('competitor', 'supplier', 'manufacturer', 'distributor', 'partner', 'marketplace', 'reseller'))");
        DB::statement('ALTER TABLE strategy_party_roles ADD CONSTRAINT strategy_party_roles_once UNIQUE NULLS NOT DISTINCT (strategy_party_id, role, market)');
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_party_roles');
        Schema::dropIfExists('strategy_parties');
    }
};
