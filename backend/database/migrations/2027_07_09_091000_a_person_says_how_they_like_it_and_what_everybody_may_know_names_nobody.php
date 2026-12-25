<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The wishes of one person, for that person alone, and what is common to all offices because it is nobody's. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_preferences', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // One office, or none where it holds in every office of this person.
            $table->foreignId('office_id')->nullable()->constrained('workforce_offices')->restrictOnDelete();
            $table->string('kind', 12);
            $table->text('text');
            $table->timestampsTz();
            $table->index(['user_id', 'office_id']);
            $table->index('office_id');
        });
        DB::statement("ALTER TABLE workforce_preferences
            ADD CONSTRAINT workforce_preferences_kind_known CHECK (kind IN ('language', 'format', 'briefing', 'priority', 'working_rule', 'decision')),
            ADD CONSTRAINT workforce_preferences_says_something CHECK (btrim(text) <> ''),
            ADD CONSTRAINT workforce_preferences_a_language_is_one CHECK (kind <> 'language' OR text IN ('ar', 'en'))");
        DB::statement("CREATE UNIQUE INDEX workforce_preferences_one_of_these ON workforce_preferences (user_id, coalesce(office_id, 0), kind) WHERE kind IN ('language', 'format', 'briefing')");

        // It names no office, no company and no person, also not who proposed it: that stands on the trail.
        Schema::create('workforce_public_knowledge', static function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 12);
            $table->string('title_en', 200);
            $table->string('title_ar', 200);
            $table->text('text_en');
            $table->text('text_ar');
            $table->string('source_name', 200);
            $table->string('source_url', 500)->nullable();
            $table->date('as_of');
            $table->date('valid_until')->nullable();
            $table->string('state', 9)->default('proposed');
            $table->timestampTz('decided_at')->nullable();
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->text('folded');
            $table->char('digest', 64);
            $table->timestampsTz();
            $table->index(['state', 'kind']);
            $table->index('replaces_id');
            $table->foreign('replaces_id')->references('id')->on('workforce_public_knowledge')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_public_knowledge
            ADD CONSTRAINT workforce_public_knowledge_kind_known CHECK (kind IN ('law', 'concept', 'observation', 'template')),
            ADD CONSTRAINT workforce_public_knowledge_state_known CHECK (state IN ('proposed', 'approved', 'refused', 'withdrawn', 'replaced')),
            ADD CONSTRAINT workforce_public_knowledge_somebody_read_it CHECK (state = 'proposed' OR decided_at IS NOT NULL),
            ADD CONSTRAINT workforce_public_knowledge_not_itself CHECK (replaces_id <> id)");
        DB::statement("CREATE UNIQUE INDEX workforce_public_knowledge_said_once ON workforce_public_knowledge (digest) WHERE state IN ('proposed', 'approved')");
        DB::statement('CREATE INDEX workforce_public_knowledge_folded_trgm ON workforce_public_knowledge USING gin (folded gin_trgm_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_public_knowledge');
        Schema::dropIfExists('workforce_preferences');
    }
};
