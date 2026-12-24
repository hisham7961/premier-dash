<?php

declare(strict_types=1);

use App\Domain\Platform\Upgrade\WorkSetAside;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Where pieces of work wait while the release before this one runs, which has no name for what they are about. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks_set_aside', static function (Blueprint $table): void {
            // The number it has as a piece of work, so that whatever names it finds it again.
            $table->unsignedBigInteger('id')->primary();
            $table->jsonb('task');
            $table->timestampTz('set_aside_at');
        });
        DB::statement("alter table tasks_set_aside add constraint tasks_set_aside_are_whole check ((task ->> 'id')::bigint = id)");
    }

    public function down(): void
    {
        // Whatever takes the table away finds the work where it was. The way back of the kinds decides on it.
        (new WorkSetAside)->bringBack();
        Schema::dropIfExists('tasks_set_aside');
    }
};
