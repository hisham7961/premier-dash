<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two things about advertising that no platform tells: what a creative is about, and what a company tried and saw. Both
 * are written by a person here, and nothing of them goes to a platform.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enterprise_creative_themes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('connect_source_id');
            $table->string('creative_key', 190);
            $table->string('theme', 60);
            $table->foreignId('said_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz(6);

            $table->unique(['connect_source_id', 'creative_key']);
            $table->index(['legal_entity_id', 'theme']);
            $table->index('said_by');
            // The pair, so that a theme never stands with another company than the source it is about.
            $table->foreign(['connect_source_id', 'legal_entity_id'], 'enterprise_creative_themes_whose')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
        });

        Schema::create('enterprise_experiments', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('title', 160);
            $table->string('question', 1000);
            // What would show it, said before anybody looked.
            $table->string('expected', 1000);
            $table->string('changed', 1000);
            $table->string('place', 300)->nullable();
            $table->string('language', 2);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('control', 10);
            // Who was left out, and how it was decided who.
            $table->string('control_how', 1000)->nullable();
            // Out of a hundred, how many were to be left out. A draw that came out far from it did not hold.
            $table->unsignedSmallInteger('left_out_percent')->nullable();
            $table->string('measure', 64);
            $table->string('state', 10)->default('drafted');
            $table->jsonb('groups')->default('[]');
            $table->jsonb('measured')->nullable();
            $table->string('result', 10)->nullable();
            $table->string('verdict', 16)->nullable();
            $table->string('conclusion', 2000)->nullable();
            $table->string('limits', 2000)->nullable();
            $table->foreignId('decision_id')->nullable()->constrained('strategy_decisions')->restrictOnDelete();
            $table->foreignId('written_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('read_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('read_at', 6)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz(6);

            $table->index(['legal_entity_id', 'state']);
            $table->index('decision_id');
            $table->index('written_by');
            $table->index('read_by');
        });
        DB::statement("ALTER TABLE enterprise_experiments
            ADD CONSTRAINT enterprise_experiments_state_known CHECK (state IN ('drafted', 'running', 'ended', 'read')),
            ADD CONSTRAINT enterprise_experiments_control_known CHECK (control IN ('none', 'before', 'chosen', 'chance')),
            ADD CONSTRAINT enterprise_experiments_result_known CHECK (result IN ('randomised', 'observed')),
            ADD CONSTRAINT enterprise_experiments_verdict_known CHECK (verdict IN ('more', 'less', 'no_difference', 'too_little', 'not_compared')),
            ADD CONSTRAINT enterprise_experiments_read_has_a_result CHECK ((state = 'read') = (result IS NOT NULL AND verdict IS NOT NULL AND read_at IS NOT NULL AND read_by IS NOT NULL)),
            ADD CONSTRAINT enterprise_experiments_chance_says_how CHECK (result IS DISTINCT FROM 'randomised' OR (control = 'chance' AND coalesce(btrim(control_how), '') <> '')),
            ADD CONSTRAINT enterprise_experiments_days_in_order CHECK (ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on),
            ADD CONSTRAINT enterprise_experiments_left_out_is_a_part CHECK (left_out_percent IS NULL OR left_out_percent BETWEEN 1 AND 99)");
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_experiments');
        Schema::dropIfExists('enterprise_creative_themes');
    }
};
