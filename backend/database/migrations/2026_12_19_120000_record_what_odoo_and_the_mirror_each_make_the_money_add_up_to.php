<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where V3 §31's financial reconciliation writes its answers down.
 *
 * The structural half of §31 — record counts, distinct ids, missing ids, unexpected local ids —
 * already has `sync_completeness_checks`. This is the other half: for one measure, one company, one
 * currency and one period, what Odoo adds up to and what the mirror adds up to. Two numbers and the
 * difference between them, kept as exact decimals, never as a verdict about which is right.
 *
 * ## Why a run table as well
 *
 * §31 asks for bounded, resumable operations that do not overload Odoo. A reconciliation of eight
 * measures across several companies, currencies and a year of months is hundreds of aggregate
 * reads, so it runs in passes: each pass does a bounded number of them, writes its rows, saves
 * where it stopped, and queues the next. `reconciliation_runs` holds that cursor, so a pass that
 * dies takes one pass's work with it and not the whole comparison.
 *
 * ## What is not here
 *
 * No score, no percentage, no "reconciled: true". A row says what each side reported and leaves the
 * reading of it to the Data Quality Center, which is also where the tolerance is explained. Nothing
 * in this schema can express a corrected figure, because §31 forbids changing either side to make
 * the comparison pass.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained('odoo_connections')->cascadeOnDelete();
            $table->uuid('batch_id');
            $table->string('state', 16)->default('running');
            $table->unsignedInteger('units_total')->default(0);
            $table->unsignedInteger('units_done')->default(0);
            $table->unsignedInteger('passes')->default(0);
            $table->unsignedInteger('source_reads')->default(0);
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->jsonb('cursor')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->unique('batch_id');
            $table->index(['odoo_connection_id', 'state']);
        });

        Schema::create('reconciliation_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained('odoo_connections')->cascadeOnDelete();
            $table->uuid('batch_id');
            $table->string('measure', 32);
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('currency_code', 8)->nullable();
            // An "as at" measure — a balance rather than a flow — stores the same date twice, so
            // the unique key below needs no nullable column and a period is always readable.
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 24);
            $table->decimal('source_value', 24, 6)->nullable();
            $table->decimal('local_value', 24, 6)->nullable();
            $table->decimal('difference', 24, 6)->nullable();
            $table->decimal('tolerance', 24, 6)->nullable();
            $table->unsignedBigInteger('source_records')->nullable();
            $table->unsignedBigInteger('local_records')->nullable();
            $table->text('note')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['batch_id', 'measure', 'company_id', 'currency_code', 'period_start'],
                'reconciliation_checks_unit_unique');
            $table->index(['odoo_connection_id', 'batch_id']);
            $table->index(['odoo_connection_id', 'measure', 'status']);
            $table->index(['company_id', 'measure']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_checks');
        Schema::dropIfExists('reconciliation_runs');
    }
};
