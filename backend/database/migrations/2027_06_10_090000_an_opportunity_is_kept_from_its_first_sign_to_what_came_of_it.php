<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a company could do next: each opportunity once, every sign of it, every step it took and who
 * answered for that, and what each look for new ones came to.
 *
 * A sign is only added to. A step waits for an answer or is made, and is not changed after that.
 */
return new class extends Migration
{
    private const STAGES = "'discover', 'qualify', 'research', 'evaluate', 'simulate', 'plan', 'awaiting_approval', 'approved', 'rejected', 'deferred', 'in_progress', 'completed', 'abandoned', 'outcome_review', 'learned'";

    public function up(): void
    {
        Schema::create('strategy_opportunities', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // One thing is one row, however often and by whomever it is found.
            $table->char('key', 64);
            $table->string('type', 32);
            $table->string('finder', 48)->nullable();
            $table->string('idea', 48)->nullable();
            $table->string('subject', 160)->nullable();
            $table->jsonb('titled');
            $table->string('scope', 24);
            $table->char('country', 2)->nullable();
            $table->jsonb('offer_keys')->default('[]');
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('stage', 24)->default('discover');
            $table->unsignedSmallInteger('round')->default(1);
            $table->jsonb('why_us')->default('[]');
            $table->jsonb('says')->default('{}');
            $table->jsonb('inputs')->default('{}');
            $table->jsonb('blockers')->default('[]');
            $table->jsonb('confidence');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('next_step')->nullable();
            $table->date('next_step_on')->nullable();
            $table->date('next_review_on')->nullable();
            $table->date('deferred_until')->nullable();
            $table->date('found_on');
            $table->date('last_seen_on');
            $table->date('started_on')->nullable();
            $table->unsignedInteger('seen_times')->default(1);
            $table->unsignedSmallInteger('reopened_times')->default(0);
            $table->timestampTz('closed_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->unsignedBigInteger('joined_to_id')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('worked_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'key']);
            $table->unique(['id', 'legal_entity_id']);
            $table->foreign(['party_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_parties')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
            $table->foreign(['joined_to_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_opportunities')->restrictOnDelete();
            $table->index(['legal_entity_id', 'stage', 'next_review_on']);
            $table->index('owner_id');
            $table->index('party_id');
            $table->index('profile_version_id');
            $table->index('joined_to_id');
            $table->index('started_by');
        });

        DB::statement('ALTER TABLE strategy_opportunities ADD CONSTRAINT strategy_opportunities_stage CHECK (stage IN ('.self::STAGES.'))');

        Schema::create('strategy_opportunity_signs', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('opportunity_id');
            $table->unsignedSmallInteger('round');
            $table->string('finder', 48);
            $table->char('digest', 64);
            $table->jsonb('titled');
            $table->jsonb('told');
            $table->jsonb('method')->nullable();
            $table->jsonb('figures')->default('{}');
            $table->decimal('size', 20, 4)->nullable();
            $table->string('strength', 16);
            $table->jsonb('limitations')->default('[]');
            $table->date('days_from')->nullable();
            $table->date('days_to')->nullable();
            $table->timestampTz('data_as_of')->nullable();
            $table->string('link', 255)->nullable();
            $table->boolean('is_material')->default(true);
            $table->date('seen_on');
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['opportunity_id', 'digest']);
            $table->foreign(['opportunity_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_opportunities')->restrictOnDelete();
            $table->index(['legal_entity_id', 'created_at']);
        });

        DB::unprepared('CREATE TRIGGER strategy_opportunity_signs_are_kept BEFORE UPDATE ON strategy_opportunity_signs FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');

        Schema::create('strategy_opportunity_looks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('slot', 32);
            $table->string('state', 16);
            // How often it ran out of time and was taken up again.
            $table->unsignedSmallInteger('parts')->default(0);
            $table->jsonb('checks')->default('[]');
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('started_at');
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'slot']);
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
            $table->index('profile_version_id');
            $table->index('asked_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_opportunity_looks');
        Schema::dropIfExists('strategy_opportunity_signs');
        Schema::dropIfExists('strategy_opportunities');
    }
};
