<?php

declare(strict_types=1);

use App\Domain\Platform\Upgrade\WorkSetAside;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where the records of this release wait that stand in tables an older one reads. V6 has such a table, and its own
 * upgrade brings back into its lists whatever lies there: so this release does not use that one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('set_aside_by_v7', static function (Blueprint $table): void {
            $table->id();
            // A record, a key between two tables, what a record said in a word of this release, or a job of a lane.
            $table->string('what', 12);
            // The table it stood in, or the lane.
            $table->string('kept_in', 64);
            $table->unsignedBigInteger('record_id')->nullable();
            $table->jsonb('record');
            // Which records pointed at it and were let go, and how the account stood whose right it is.
            $table->jsonb('links')->default('[]');
            $table->jsonb('stood')->nullable();
            $table->timestampTz('set_aside_at');
            $table->unique(['what', 'kept_in', 'record_id']);
        });
        DB::statement("alter table set_aside_by_v7 add constraint set_aside_by_v7_what_known check (what in ('record', 'key', 'words', 'job')),
            add constraint set_aside_by_v7_with_its_number check (what <> 'record' or record_id is not distinct from (record ->> 'id')::bigint)");
    }

    public function down(): void
    {
        // Whatever takes the table away finds everything where it was. The way back of the first migration decides on it.
        (new WorkSetAside)->bringBack();
        Schema::dropIfExists('set_aside_by_v7');
    }
};
