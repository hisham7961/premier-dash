<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a budget is going: what happened of the months that are over, and what the forecast or a person said of those to
 * come. Kept with its day beside the approved budget and never in its place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_outlooks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('budget_version_id');
            // The day of the company it was made on. A later one stands beside it and never takes its place.
            $table->date('made_on');
            $table->char('currency_code', 3);
            $table->string('why', 500)->nullable();
            $table->foreignId('made_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('made_at', 6)->useCurrent();

            $table->unique(['id', 'legal_entity_id'], 'budget_outlooks_whose');
            $table->foreign(['budget_version_id', 'legal_entity_id'], 'budget_outlooks_version')->references(['id', 'legal_entity_id'])->on('budget_versions')->cascadeOnDelete();
            $table->index(['budget_version_id', 'made_on']);
            $table->index('legal_entity_id');
            $table->index('made_by');
        });

        Schema::create('budget_outlook_periods', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('budget_outlook_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('kind', 8);
            $table->decimal('amount', 20, 6)->nullable();
            $table->decimal('low', 20, 6)->nullable();
            $table->decimal('high', 20, 6)->nullable();
            // Why there is no amount, in one of the words a missing figure has.
            $table->string('missing', 48)->nullable();
            $table->boolean('is_estimate')->default(false);

            $table->foreign(['budget_outlook_id', 'legal_entity_id'], 'budget_outlook_periods_outlook')->references(['id', 'legal_entity_id'])->on('budget_outlooks')->cascadeOnDelete();
            $table->unique(['budget_outlook_id', 'period_start'], 'budget_outlook_periods_once');
            $table->index('legal_entity_id');
        });
        DB::statement("ALTER TABLE budget_outlook_periods
            ADD CONSTRAINT budget_outlook_periods_kind_known CHECK (kind IN ('actual', 'forecast', 'by_hand', 'unknown')),
            ADD CONSTRAINT budget_outlook_periods_known_or_said CHECK ((kind = 'unknown') = (amount IS NULL) AND (amount IS NULL) = (missing IS NOT NULL)),
            ADD CONSTRAINT budget_outlook_periods_range CHECK (low IS NULL AND high IS NULL OR low <= amount AND amount <= high)");

        DB::unprepared("CREATE OR REPLACE FUNCTION budget_outlooks_stay() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'An outlook that was kept does not change. Keep another one.';
            END $$;
            CREATE TRIGGER budget_outlooks_stay BEFORE UPDATE ON budget_outlooks FOR EACH ROW EXECUTE FUNCTION budget_outlooks_stay();
            CREATE TRIGGER budget_outlook_periods_stay BEFORE UPDATE ON budget_outlook_periods FOR EACH ROW EXECUTE FUNCTION budget_outlooks_stay();");
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_outlook_periods');
        Schema::dropIfExists('budget_outlooks');
        DB::unprepared('DROP FUNCTION IF EXISTS budget_outlooks_stay();');
    }
};
