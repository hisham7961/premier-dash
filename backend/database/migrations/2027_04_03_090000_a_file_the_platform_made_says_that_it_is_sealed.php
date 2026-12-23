<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reports, returns, closing packages and evidence were written to the disk as they are.
 *
 * From here on each is sealed before it gets there. The marker is per row because the files that were
 * made before stay readable: null means "as it was made", `app_key` means encrypted with the key of the
 * application. `premier:seal-files` seals those that are left.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_exports', function (Blueprint $table): void {
            $table->string('encryption', 24)->nullable();
        });

        DB::statement("ALTER TABLE report_exports ADD CONSTRAINT report_exports_encryption_known CHECK (encryption IS NULL OR encryption = 'app_key')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE report_exports DROP CONSTRAINT IF EXISTS report_exports_encryption_known');

        Schema::table('report_exports', function (Blueprint $table): void {
            $table->dropColumn('encryption');
        });
    }
};
