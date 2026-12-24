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
        // Pages the sites named and this walk did not open. Null for a walk that was made before it was counted.
        Schema::table('legal_discoveries', function (Blueprint $table): void {
            $table->unsignedInteger('left_over')->nullable();
        });
        // From when on a source is read as somebody decided, and no longer because it was found by itself.
        Schema::table('legal_observed_sources', function (Blueprint $table): void {
            $table->timestampTz('reading_decided_at')->nullable();
        });
        DB::statement('update legal_observed_sources o set reading_decided_at = coalesce(s.reviewed_at, now()) from legal_sources s where s.id = o.legal_source_id and s.fetch_allowed');
    }

    public function down(): void
    {
        Schema::table('legal_observed_sources', fn (Blueprint $table) => $table->dropColumn('reading_decided_at'));
        Schema::table('legal_discoveries', fn (Blueprint $table) => $table->dropColumn('left_over'));
    }
};
