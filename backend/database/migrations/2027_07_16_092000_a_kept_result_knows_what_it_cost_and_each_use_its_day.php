<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A result that was paid for says what it had cost, and every time it is given again stands with its day, so that a
 * month can say what it saved and from what that is known. And the answer of a paid call stands beside its bill
 * until the step it was asked for is written down: a worker that dies between the two is followed by one that has
 * the answer and does not pay for it again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workforce_kept_results', static function (Blueprint $table): void {
            // Null where nothing on the ledger says it.
            $table->decimal('charged_usd', 14, 6)->nullable();
            $table->decimal('estimated_usd', 14, 6)->nullable();
            $table->unsignedBigInteger('run_id')->nullable();
            // The last entry of the ledger that is counted in it, so that the next result of the same run begins behind it.
            $table->unsignedBigInteger('up_to_entry')->nullable();
            $table->index(['run_id', 'skill_key']);
        });

        Schema::create('workforce_result_uses', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->foreignId('kept_result_id')->nullable()->constrained('workforce_kept_results')->nullOnDelete();
            $table->foreignId('deployment_id')->nullable()->constrained('workforce_deployments')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('workforce_orders')->nullOnDelete();
            $table->string('skill_key', 80);
            // By the clock of the office.
            $table->date('on_day');
            $table->timestampTz('used_at');
            $table->decimal('charged_usd', 14, 6)->nullable();
            $table->decimal('estimated_usd', 14, 6)->nullable();
            $table->index(['office_id', 'on_day']);
        });
        DB::statement('alter table workforce_result_uses add constraint workforce_result_uses_known_whole check ((charged_usd is null) = (estimated_usd is null))');

        Schema::create('workforce_paid_answers', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->foreignId('run_id')->constrained('workforce_runs')->cascadeOnDelete();
            // Of every word that was sent, whichever model it was sent to.
            $table->char('digest', 64);
            $table->string('model', 160);
            // As text: an answer may hold signs a document of the database does not take.
            $table->text('answer');
            $table->timestampTz('paid_at');
            $table->unique(['run_id', 'digest']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_paid_answers');
        Schema::dropIfExists('workforce_result_uses');
        Schema::table('workforce_kept_results', static function (Blueprint $table): void {
            $table->dropIndex(['run_id', 'skill_key']);
            $table->dropColumn(['charged_usd', 'estimated_usd', 'run_id', 'up_to_entry']);
        });
    }
};
