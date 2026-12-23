<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When somebody last asked for a source to be read, and who.
 *
 * Whether it has been read since is told by the day of its last look, so nothing here has to be put
 * back when the reading is done.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_sources', function (Blueprint $table): void {
            $table->timestampTz('read_asked_at')->nullable();
            $table->foreignId('read_asked_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('legal_sources', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('read_asked_by');
            $table->dropColumn('read_asked_at');
        });
    }
};
