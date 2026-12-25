<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whoever wrote the words of a template does not approve an employee begun from it. Each version names everybody whose
 * words it holds: whoever made it, and whoever wrote what it goes on from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workforce_template_versions', static fn (Blueprint $table) => $table->jsonb('written_by')->default('[]'));
        DB::statement('UPDATE workforce_template_versions one SET written_by = (SELECT jsonb_agg(DISTINCT made_by) FROM workforce_template_versions before WHERE before.template_id = one.template_id AND before.number <= one.number)');
        DB::statement("ALTER TABLE workforce_template_versions ADD CONSTRAINT workforce_template_versions_written_by_is_a_list CHECK (jsonb_typeof(written_by) = 'array')");
    }

    public function down(): void
    {
        Schema::table('workforce_template_versions', static fn (Blueprint $table) => $table->dropColumn('written_by'));
    }
};
