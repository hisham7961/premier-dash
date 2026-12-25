<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A draft names two versions: the one it began from, which may be an old one, and the one that held then, so that
 * whoever publishes is told when somebody else was quicker. And an office remembers that its house could not follow
 * the registry, until it has.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workforce_layouts', static function (Blueprint $table): void {
            $table->unsignedInteger('seen_number')->nullable();
        });
        DB::statement("UPDATE workforce_layouts SET seen_number = from_number WHERE state = 'draft'");

        Schema::table('workforce_offices', static function (Blueprint $table): void {
            $table->timestampTz('house_failed_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workforce_offices', static function (Blueprint $table): void {
            $table->dropColumn('house_failed_at');
        });
        Schema::table('workforce_layouts', static function (Blueprint $table): void {
            $table->dropColumn('seen_number');
        });
    }
};
