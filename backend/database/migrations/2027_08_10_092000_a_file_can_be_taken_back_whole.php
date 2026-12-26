<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which state of a thing each file told, and for which moment: what holds after a file was taken back is what those that are left say. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connect_import_rows', static function (Blueprint $table): void {
            // The number of the state in `fabric_records` that says what the row said.
            $table->unsignedInteger('revision')->nullable();
            $table->timestampTz('said_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('connect_import_rows', static fn (Blueprint $table) => $table->dropColumn(['revision', 'said_at']));
    }
};
