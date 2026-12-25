<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an office keeps to make employees with: templates of its own, by version; who approves those whose mistakes weigh
 * most; and what somebody answered to a proposal. An employee remembers what it was begun from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_templates', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            // The role of the catalogue it goes back to, where there is one.
            $table->string('role_key', 64)->nullable();
            $table->string('department_key', 24)->nullable();
            foreach (['title' => 160, 'about' => 1000] as $words => $most) {
                $table->string($words.'_en', $most)->nullable();
                $table->string($words.'_ar', $most)->nullable();
            }
            // The number of the version it goes by.
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'archived_at']);
            $table->index('made_by');
        });
        DB::statement('ALTER TABLE workforce_templates ADD CONSTRAINT workforce_templates_has_a_title CHECK (title_en IS NOT NULL AND title_ar IS NOT NULL)');

        // Only added to: what an employee was begun from stays readable.
        Schema::create('workforce_template_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('template_id');
            $table->unsignedInteger('number');
            $table->jsonb('terms');
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['template_id', 'number']);
            $table->index('office_id');
            $table->index('made_by');
            $table->foreign(['template_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_templates')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE workforce_template_versions ADD CONSTRAINT workforce_template_versions_counted_from_one CHECK (number > 0)');

        Schema::create('workforce_approvers', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('field', 8);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('because');
            $table->foreignId('named_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('named_at');
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();

            foreach (['user_id', 'named_by', 'ended_by'] as $points) {
                $table->index($points);
            }
        });
        DB::statement("ALTER TABLE workforce_approvers
            ADD CONSTRAINT workforce_approvers_field_known CHECK (field IN ('law', 'audit', 'finance')),
            ADD CONSTRAINT workforce_approvers_ended_by_somebody CHECK ((ended_at IS NULL) = (ended_by IS NULL))");
        DB::statement('CREATE UNIQUE INDEX workforce_approvers_named_once ON workforce_approvers (office_id, field, user_id) WHERE ended_at IS NULL');

        // A proposal is worked out anew at each reading. Kept is what somebody answered, with what was said to them then.
        Schema::create('workforce_staffing_proposals', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('key', 120);
            $table->string('answer', 12);
            // Which reasons there were. Another one brings it back.
            $table->jsonb('reasons');
            $table->jsonb('said');
            $table->text('because')->nullable();
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->foreignId('answered_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('answered_at');
            $table->foreignId('taken_back_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('taken_back_at')->nullable();

            $table->index(['office_id', 'answered_at']);
            foreach (['deployment_id', 'answered_by', 'taken_back_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_staffing_proposals
            ADD CONSTRAINT workforce_staffing_proposals_answer_known CHECK (answer IN ('put_aside', 'taken_up')),
            ADD CONSTRAINT workforce_staffing_proposals_put_aside_with_a_reason CHECK (answer <> 'put_aside' OR because IS NOT NULL),
            ADD CONSTRAINT workforce_staffing_proposals_taken_up_by_an_employee CHECK (answer <> 'taken_up' OR deployment_id IS NOT NULL),
            ADD CONSTRAINT workforce_staffing_proposals_taken_back_by_somebody CHECK ((taken_back_at IS NULL) = (taken_back_by IS NULL))");
        DB::statement("CREATE UNIQUE INDEX workforce_staffing_proposals_put_aside_once ON workforce_staffing_proposals (office_id, key) WHERE taken_back_at IS NULL AND answer = 'put_aside'");

        Schema::table('workforce_deployments', static function (Blueprint $table): void {
            // `what`: role, template, copy, shared or own, with the number and the version of it. Null: made before it was kept.
            $table->jsonb('begun_from')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workforce_deployments', static fn (Blueprint $table) => $table->dropColumn('begun_from'));

        foreach (['workforce_staffing_proposals', 'workforce_approvers', 'workforce_template_versions', 'workforce_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
