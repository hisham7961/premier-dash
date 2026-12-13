<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A question somebody wants to ask again.
 *
 * What is stored is a question, never an answer and never SQL: a set of identifiers from
 * the metric and dimension registries, a period, a grain, filters, a tax presentation and
 * a sort. `App\Domain\Intelligence\AnalyticsQuery` validates it on every execution against
 * the reader who is executing it, so a saved analysis carries no authority of its own — the
 * companies and metrics a reader may see are decided when they run it, not when it was
 * saved. That is why `definition` holds no company grant and no permission.
 *
 * `definition_version` is the shape of the stored configuration, not the user's revision
 * count. It exists so a later change to the configuration format can migrate old rows
 * rather than silently misread them.
 *
 * `shared` means other readers may run it. It shares the question, not its results: each
 * reader's own permissions and company access decide what comes back, which is why nothing
 * here caches a row of data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_analyses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->string('description', 500)->nullable();
            // 'analysis' is a Data Explorer question; 'report' is a Reports Center definition.
            $table->string('kind', 20)->default('analysis');

            $table->jsonb('definition');
            $table->unsignedSmallInteger('definition_version')->default(1);

            $table->boolean('shared')->default(false);
            $table->timestamp('last_run_at')->nullable();

            $table->timestamps();

            // One reader cannot have two saved questions under the same name and kind, so a
            // re-save overwrites rather than quietly accumulating duplicates.
            $table->unique(['user_id', 'kind', 'name']);
            $table->index(['kind', 'shared']);
            $table->index(['user_id', 'kind', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_analyses');
    }
};
