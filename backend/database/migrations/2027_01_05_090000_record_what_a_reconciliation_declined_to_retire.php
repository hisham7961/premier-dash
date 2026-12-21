<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a reconciliation pass declined to retire, kept apart from what it retired.
 *
 * `sync_jobs.records_removed` says how many mirrored records a pass marked as gone from the source.
 * A pass that refuses a removal too large to believe without authorisation writes nought there —
 * truthfully, it removed nothing — and an owner reading that column alone cannot tell it from a
 * pass with nothing to remove. The two are opposite situations: one means the mirror agrees with
 * Odoo and the other means it may not, and nobody has decided.
 *
 * So the refusal gets a column of its own rather than a flag or a sentence in the error summary.
 * A figure here means the mirror still holds those records, the figures still count them, and the
 * removal is waiting on a person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->unsignedInteger('records_removal_refused')->default(0)->after('records_restored');
        });
    }

    public function down(): void
    {
        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->dropColumn('records_removal_refused');
        });
    }
};
