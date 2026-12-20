<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data completeness. Additive only: no column is dropped and no row is deleted or rewritten.
 *
 *  - `sync_checkpoints.full_import_*` records the last COMPLETE read of a model: an initial,
 *    backfill or reconcile pass that walked every page without a page limit, and from which
 *    provider. Existing rows are left NULL on purpose. Nothing recorded before this release
 *    can prove a full live read happened (a page-limited run, or a demo run before the switch
 *    to the live server, set the same flags), so the honest starting state is "not confirmed".
 *  - `sync_jobs` gains progress counters (pages, inserted, updated), whether the run was
 *    truncated by a page limit, a bounded sample of skipped Odoo ids, and the run it belongs
 *    to.
 *  - `sync_runs` is one owner-requested (or scheduled) cycle across many steps, so the
 *    control centre can show what is running, which model is current, and refuse a second,
 *    conflicting run.
 *  - `sync_completeness_checks` holds the result of the read-only source-to-mirror
 *    verification, per step and company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_checkpoints', function (Blueprint $table): void {
            $table->timestampTz('full_import_completed_at')->nullable();
            $table->string('full_import_provider', 16)->nullable();
            $table->string('full_import_mode', 16)->nullable();
        });

        Schema::create('sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained('odoo_connections')->cascadeOnDelete();
            $table->string('mode', 16);
            $table->string('scope', 16)->default('all');
            $table->json('steps')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 16)->nullable();
            $table->string('status', 16)->default('queued');
            $table->string('current_step', 48)->nullable();
            $table->unsignedInteger('steps_total')->default(0);
            $table->unsignedInteger('steps_done')->default(0);
            $table->unsignedInteger('steps_failed')->default(0);
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('heartbeat_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();
            $table->index(['odoo_connection_id', 'status']);
        });

        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->foreignId('sync_run_id')->nullable()->constrained('sync_runs')->nullOnDelete();
            $table->unsignedInteger('pages_processed')->default(0);
            $table->unsignedInteger('records_inserted')->default(0);
            $table->unsignedInteger('records_updated')->default(0);
            $table->unsignedInteger('page_limit')->nullable();
            $table->boolean('truncated')->default(false);
            $table->json('skipped_sample')->nullable();
            $table->timestampTz('progress_at')->nullable();
        });

        Schema::create('sync_completeness_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained('odoo_connections')->cascadeOnDelete();
            $table->uuid('batch_id');
            $table->string('step_key', 48);
            $table->string('model', 64);
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('status', 32);
            $table->unsignedBigInteger('source_count')->nullable();
            $table->unsignedBigInteger('local_count')->default(0);
            $table->unsignedBigInteger('demo_count')->default(0);
            $table->bigInteger('missing_count')->nullable();
            $table->bigInteger('unexpected_count')->nullable();
            $table->boolean('ids_compared')->default(false);
            $table->json('missing_sample')->nullable();
            $table->json('unexpected_sample')->nullable();
            $table->string('note', 300)->nullable();
            $table->timestampTz('checked_at');
            $table->timestamps();
            $table->index(['odoo_connection_id', 'batch_id']);
            $table->index(['odoo_connection_id', 'step_key', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_completeness_checks');

        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sync_run_id');
            $table->dropColumn(['pages_processed', 'records_inserted', 'records_updated', 'page_limit', 'truncated', 'skipped_sample', 'progress_at']);
        });

        Schema::dropIfExists('sync_runs');

        Schema::table('sync_checkpoints', function (Blueprint $table): void {
            $table->dropColumn(['full_import_completed_at', 'full_import_provider', 'full_import_mode']);
        });
    }
};
