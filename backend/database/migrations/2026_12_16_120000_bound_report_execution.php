<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a long report needs in order to be watched, cancelled and trusted.
 *
 * A report of five years of invoice lines is not a request that finishes inside an HTTP
 * response, and pretending otherwise is how a dashboard produces a gateway timeout and a row
 * that says "running" for ever. These four columns are what the queue needs to say something
 * true about work in flight:
 *
 *   queued_at       when the job was handed to the queue, so time waiting is separable from
 *                   time working — a slow report and a busy worker look identical without it.
 *   progress_rows   how many rows have been written so far, updated as the file streams, so
 *                   the screen can show movement rather than a spinner.
 *   cancel_requested_at  the reader has asked for it to stop. The worker reads this between
 *                   chunks: cancellation cannot interrupt PostgreSQL mid-aggregate, so it is
 *                   honoured at the next boundary and never pretended to be instant.
 *   attempts        how many times it has been tried, so a retried job is visibly a retry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_exports', function (Blueprint $table): void {
            $table->timestamp('queued_at')->nullable()->after('started_at');
            $table->unsignedInteger('progress_rows')->nullable()->after('row_count');
            $table->timestamp('cancel_requested_at')->nullable()->after('queued_at');
            $table->unsignedSmallInteger('attempts')->default(0)->after('progress_rows');
        });
    }

    public function down(): void
    {
        Schema::table('report_exports', function (Blueprint $table): void {
            $table->dropColumn(['queued_at', 'progress_rows', 'cancel_requested_at', 'attempts']);
        });
    }
};
