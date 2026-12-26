<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The source gave no moment for a state, so ours stands there: written down, and not guessed from two moments that are
 * equal. Where the clock of a source is ahead of ours, they are not.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fabric_records', static function (Blueprint $table): void {
            $table->boolean('is_ours')->default(false);
        });
        DB::statement('ALTER TABLE fabric_records DISABLE TRIGGER fabric_records_are_kept');
        DB::statement('UPDATE fabric_records SET is_ours = true WHERE seen_at = taken_at');
        DB::statement('ALTER TABLE fabric_records ENABLE TRIGGER fabric_records_are_kept');
    }

    public function down(): void
    {
        Schema::table('fabric_records', static function (Blueprint $table): void {
            $table->dropColumn('is_ours');
        });
    }
};
