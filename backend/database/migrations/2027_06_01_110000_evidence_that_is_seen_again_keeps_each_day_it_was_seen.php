<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_evidence_sightings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_evidence_id');
            $table->timestampTz('observed_at');
            $table->date('fresh_until')->nullable();
            $table->timestampsTz();

            $table->index('legal_entity_id');
            $table->index(['strategy_evidence_id', 'observed_at']);
            $table->foreign(['strategy_evidence_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_evidence')->restrictOnDelete();
        });

        DB::unprepared('CREATE TRIGGER strategy_evidence_sightings_are_kept BEFORE UPDATE ON strategy_evidence_sightings FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_evidence_sightings');
    }
};
