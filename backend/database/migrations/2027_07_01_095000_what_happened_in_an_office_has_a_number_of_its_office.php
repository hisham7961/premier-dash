<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What happened, counted for each office by itself and written in the transaction of the change. Rows are only
 * added. They hold words by their key and numbers: no prompt, no name and no figure of the books.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_events', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('seq');
            $table->string('type', 32);
            $table->unsignedSmallInteger('version')->default(1);
            $table->timestampTz('at', 3);
            $table->string('actor_kind', 8);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            // Numbers of records whose tables come with their pieces.
            $table->unsignedBigInteger('run_id')->nullable();
            $table->unsignedBigInteger('meeting_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            // A colleague: the number in `workforce_people`.
            $table->unsignedBigInteger('person_id')->nullable();
            $table->jsonb('facts')->default('{}');
            $table->unique(['office_id', 'seq']);
            $table->index(['deployment_id', 'seq']);
            $table->index(['order_id', 'seq']);
            $table->index('department_id');
            $table->index('person_id');
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
            $table->foreign(['person_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_people')->restrictOnDelete();
        });
        // `person` is a user, `employee` a deployment, `platform` the schedule and the machine behind it.
        DB::statement("ALTER TABLE workforce_events
            ADD CONSTRAINT workforce_events_counted CHECK (seq > 0 AND version > 0),
            ADD CONSTRAINT workforce_events_actor_known CHECK ((actor_kind = 'platform' AND actor_id IS NULL) OR (actor_kind IN ('person', 'employee') AND actor_id IS NOT NULL))");
        DB::unprepared('CREATE TRIGGER workforce_events_are_kept BEFORE UPDATE OR DELETE ON workforce_events
            FOR EACH ROW EXECUTE FUNCTION premier_workforce_row_is_kept();');
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_events');
    }
};
