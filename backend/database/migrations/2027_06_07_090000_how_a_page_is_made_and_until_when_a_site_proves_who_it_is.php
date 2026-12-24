<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the markup of a page says of itself, as it was last read, and the end of the certificate a site showed.
 * Both are public and shared, and neither says who looked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('research_pages', static function (Blueprint $table): void {
            $table->jsonb('build')->nullable();
        });
        Schema::table('research_hosts', static function (Blueprint $table): void {
            $table->timestampTz('certificate_until')->nullable();
            $table->timestampTz('certificate_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('research_hosts', static fn (Blueprint $table) => $table->dropColumn(['certificate_until', 'certificate_seen_at']));
        Schema::table('research_pages', static fn (Blueprint $table) => $table->dropColumn('build'));
    }
};
