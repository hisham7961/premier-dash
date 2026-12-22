<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Legal work that gave up, one row for a kind of work and a day.
 *
 * It names no company, no legal entity and no record, because whoever keeps the platform running may be
 * given none of them. Which record it was is on the record itself, for its own readers, and in the queue's
 * own list of failed jobs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_work_failures', function (Blueprint $table): void {
            $table->id();
            // The class of the job, without its folder.
            $table->string('work', 64);
            $table->date('on_day');
            $table->unsignedInteger('times')->default(1);
            // What kind of fault it was, and never what the fault said.
            $table->string('because', 120)->nullable();
            // The number the queue's own list has it under.
            $table->uuid('last_job')->nullable();
            $table->timestampTz('first_at');
            $table->timestampTz('last_at');
            $table->timestamps();

            $table->unique(['work', 'on_day']);
            $table->index('last_at');
        });
        DB::statement('ALTER TABLE legal_work_failures ADD CONSTRAINT legal_work_failures_counted CHECK (times >= 1 AND last_at >= first_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_work_failures');
    }
};
