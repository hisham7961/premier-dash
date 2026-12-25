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
        // One row for each version of a skill. The skill itself is a class; this says who looked at it and whether it may be used.
        Schema::create('workforce_skills', static function (Blueprint $table): void {
            $table->id();
            $table->string('skill_key', 64);
            $table->unsignedInteger('version');
            // Of the definition as it was reviewed. A version whose definition reads otherwise is not the one that was reviewed.
            $table->char('digest', 64);
            $table->string('effect', 12);
            $table->boolean('is_on')->default(false);
            $table->string('off_because', 1000)->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->jsonb('found')->default('[]');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->timestampsTz();
            $table->unique(['skill_key', 'version']);
            $table->index('reviewed_by');
        });
        DB::statement("ALTER TABLE workforce_skills
            ADD CONSTRAINT workforce_skills_counted CHECK (version > 0),
            ADD CONSTRAINT workforce_skills_effect_known CHECK (effect IN ('none', 'draft', 'task', 'notice')),
            ADD CONSTRAINT workforce_skills_reviewed_by_somebody CHECK ((reviewed_by IS NULL) = (reviewed_at IS NULL)),
            ADD CONSTRAINT workforce_skills_on_only_when_checked CHECK (NOT is_on OR (checked_at IS NOT NULL AND found = '[]'::jsonb)),
            ADD CONSTRAINT workforce_skills_off_with_a_reason CHECK (off_because IS NULL OR NOT is_on)");

        // Each use of a skill: which, for whom, how it ended and what it rested on. Never what was asked or answered.
        Schema::create('workforce_skill_uses', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('skill_key', 64);
            $table->unsignedInteger('version');
            $table->foreignId('on_behalf_of')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('state', 16);
            $table->string('why', 64)->nullable();
            $table->unsignedInteger('took_ms');
            // How many of each kind of source, what was made, which permissions: words of the program and whole numbers.
            $table->jsonb('sources')->default('{}');
            $table->jsonb('made')->default('[]');
            $table->jsonb('rests_on')->default('[]');
            $table->jsonb('coverage')->nullable();
            // Null where it is not known, nought only where nothing was paid.
            $table->decimal('cost', 14, 6)->nullable();
            $table->char('cost_currency', 3)->nullable();
            $table->timestampTz('used_at');
            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'skill_key', 'used_at']);
            $table->index(['office_id', 'used_at']);
            $table->index('used_at');
            foreach (['on_behalf_of', 'deployment_id', 'order_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_skill_uses
            ADD CONSTRAINT workforce_skill_uses_state_known CHECK (state IN ('done', 'nothing_found', 'needs_input', 'refused', 'failed')),
            ADD CONSTRAINT workforce_skill_uses_say_why_not CHECK (state = 'done' OR why IS NOT NULL),
            ADD CONSTRAINT workforce_skill_uses_cost_is_whole CHECK ((cost IS NULL OR cost >= 0) AND (cost IS NULL) = (cost_currency IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_skill_uses');
        Schema::dropIfExists('workforce_skills');
    }
};
