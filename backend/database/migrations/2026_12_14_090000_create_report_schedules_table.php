<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A report somebody wants delivered without asking for it.
 *
 * The row holds the same versioned configuration a saved report holds — a declared report
 * and the overrides it offers — plus when to produce it and in which format. It stores no
 * SQL, no result and no grant: every delivery re-resolves the owner's account, permissions
 * and company access before a file is written, so revoking access stops the deliveries
 * rather than merely hiding them.
 *
 * `last_slot` is what prevents a report being delivered twice. Each firing names the slot
 * it is for — "2026-12-14-08" — and a delivery claims its slot with a conditional update
 * before doing any work. Two schedulers racing on the same minute therefore produce one
 * file, not two, and a retry after a crash produces none at all rather than a duplicate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('name', 120);

            // Provenance only. The definition below is this schedule's own, so editing or
            // deleting the saved report it was created from never silently changes what is
            // delivered.
            $table->foreignId('saved_report_id')->nullable()
                ->constrained('saved_analyses')->nullOnDelete();

            $table->jsonb('definition');
            $table->unsignedSmallInteger('definition_version')->default(1);
            $table->string('format', 8);

            $table->string('cadence', 12);                       // daily | weekly | monthly
            $table->unsignedTinyInteger('hour')->default(7);     // business time, not UTC
            $table->unsignedTinyInteger('weekday')->nullable();  // 0 = Sunday, for weekly
            $table->unsignedTinyInteger('day_of_month')->nullable(); // 1-28, for monthly

            $table->boolean('enabled')->default(true);

            $table->string('last_slot', 32)->nullable();
            $table->foreignId('last_export_id')->nullable()
                ->constrained('report_exports')->nullOnDelete();
            $table->string('last_status', 24)->nullable();       // delivered | skipped | failed
            $table->string('last_reason', 500)->nullable();
            $table->timestamp('last_run_at')->nullable();

            $table->timestamps();

            // One person cannot have two schedules under the same name, so editing one by
            // name replaces it rather than quietly accumulating duplicates.
            $table->unique(['user_id', 'name']);
            // The scheduler reads this every hour and wants only the live rows.
            $table->index(['enabled', 'hour']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_schedules');
    }
};
