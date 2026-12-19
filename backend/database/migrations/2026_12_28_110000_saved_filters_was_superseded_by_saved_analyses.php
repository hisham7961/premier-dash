<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drop `saved_filters`, which `saved_analyses` replaced.
 *
 * The table was created by the first migration batch for the web's "saved views", with a model
 * and a docblock promising "a named filter set the user can recall from the web tables". Nothing
 * was ever built on it: no controller, no route, no resource, no screen, no factory — the only
 * occurrences of the name in the whole tree were the migration that created it and the model
 * itself. `saved_analyses` (`2026_12_13_230000`) is the live feature, with its own controller,
 * routes, sharing rules and report schedules hanging off it.
 *
 * It is an empty table, so dropping it loses nothing. The cost it was imposing was to the next
 * engineer reading the schema, who found two saved-view tables, one of them with a model and a
 * promise, and had to work out which was the real one. `App\Models\SavedFilter` is deleted in the
 * same change, and `tests/Architecture/DeadClassTest` is what stops the next one surviving a year.
 *
 * `down()` recreates the table exactly as `2026_01_01_000900_create_ops_tables` declared it, so
 * the previous schema is reachable. It does not restore the model: a table with no reader does
 * not need one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('saved_filters');
    }

    public function down(): void
    {
        if (Schema::hasTable('saved_filters')) {
            return;
        }

        Schema::create('saved_filters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('module', 48);
            $table->string('name');
            $table->jsonb('filters');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'module']);
        });
    }
};
