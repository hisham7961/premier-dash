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
        // Beside the event, which holds codes and numbers only. An event without a row here was given no reason.
        Schema::create('workforce_event_reasons', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('seq');
            $table->unsignedBigInteger('deployment_id');
            $table->text('said');
            $table->timestampTz('created_at');
            $table->unique(['office_id', 'seq']);
            $table->index(['deployment_id', 'seq']);
            $table->foreign(['office_id', 'seq'])->references(['office_id', 'seq'])->on('workforce_events')->restrictOnDelete();
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_event_reasons ADD CONSTRAINT workforce_event_reasons_said CHECK (btrim(said) <> '')");
        DB::unprepared('CREATE TRIGGER workforce_event_reasons_are_kept BEFORE UPDATE OR DELETE ON workforce_event_reasons FOR EACH ROW EXECUTE FUNCTION premier_workforce_row_is_kept();');
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_event_reasons');
    }
};
