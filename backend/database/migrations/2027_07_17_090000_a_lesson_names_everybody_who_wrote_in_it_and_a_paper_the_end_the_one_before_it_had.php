<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whoever wrote words of a lesson does not adopt it, so it names all of them. A paper that begins on a later day sets
 * the end of the one before it, and keeps the end that one had, for when it never comes to hold.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workforce_lessons', static fn (Blueprint $table) => $table->jsonb('written_by')->default('[]'));
        DB::statement('UPDATE workforce_lessons SET written_by = CASE WHEN reviewed_by IS NULL OR reviewed_by = made_by THEN jsonb_build_array(made_by) ELSE jsonb_build_array(made_by, reviewed_by) END');
        DB::statement("ALTER TABLE workforce_lessons ADD CONSTRAINT workforce_lessons_written_by_is_a_list CHECK (jsonb_typeof(written_by) = 'array')");
        Schema::table('workforce_materials', static fn (Blueprint $table) => $table->date('former_until')->nullable());
    }

    public function down(): void
    {
        Schema::table('workforce_materials', static fn (Blueprint $table) => $table->dropColumn('former_until'));
        Schema::table('workforce_lessons', static fn (Blueprint $table) => $table->dropColumn('written_by'));
    }
};
