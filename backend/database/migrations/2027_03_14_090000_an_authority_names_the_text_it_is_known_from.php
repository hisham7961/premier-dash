<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which text says that an authority exists and what it is for.
 *
 * Without it an authority is somebody's word: nothing on its row told a reader whether a law names it
 * or a person typed it in. The text is held as long as an authority rests on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_authorities', function (Blueprint $table): void {
            $table->foreignId('legal_source_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();
            $table->string('source_locator')->nullable();
        });

        DB::statement(
            'ALTER TABLE legal_authorities ADD CONSTRAINT legal_authorities_locator_is_in_a_text '
            .'CHECK (source_locator IS NULL OR legal_source_version_id IS NOT NULL)'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_authorities DROP CONSTRAINT IF EXISTS legal_authorities_locator_is_in_a_text');

        Schema::table('legal_authorities', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('legal_source_version_id');
            $table->dropColumn('source_locator');
        });
    }
};
