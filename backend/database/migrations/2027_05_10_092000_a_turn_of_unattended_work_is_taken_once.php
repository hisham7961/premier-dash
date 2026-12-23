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
        Schema::create('work_turns', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->cascadeOnDelete();
            $table->string('what', 96);
            // Less than the whole company: one brand, one watch. Empty where it is all of it.
            $table->string('about', 96)->default('');
            $table->string('slot', 64);
            $table->string('state', 16);
            $table->string('why', 96)->nullable();
            $table->smallInteger('takes')->default(1);
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('taken_at');
            $table->timestampTz('ended_at')->nullable();
            $table->jsonb('came_to')->nullable();
            $table->timestampsTz();

            $table->index(['legal_entity_id', 'what', 'taken_at']);
            $table->index(['company_id', 'what', 'taken_at']);
        });

        DB::statement('ALTER TABLE work_turns ADD CONSTRAINT work_turns_are_of_one CHECK (num_nonnulls(company_id, legal_entity_id) = 1)');
        DB::statement("ALTER TABLE work_turns ADD CONSTRAINT work_turns_state_known CHECK (state IN ('running', 'finished', 'failed', 'refused'))");
        DB::statement("ALTER TABLE work_turns ADD CONSTRAINT work_turns_ended_when_over CHECK ((state = 'running') = (ended_at IS NULL))");
        DB::statement('ALTER TABLE work_turns ADD CONSTRAINT work_turns_taken_once UNIQUE NULLS NOT DISTINCT (company_id, legal_entity_id, what, about, slot)');
    }

    public function down(): void
    {
        Schema::dropIfExists('work_turns');
    }
};
