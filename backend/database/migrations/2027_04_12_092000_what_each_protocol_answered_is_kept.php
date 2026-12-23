<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each protocol answered when an account's server was asked which ones it speaks.
 *
 * Only the one that answered was kept, so an account that none of them let in had nothing to show but
 * that nothing was found, and whoever set it up could not see which of them wanted what.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->jsonb('protocol_answers')->nullable()->after('protocol_detected_at');
        });
    }

    public function down(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->dropColumn('protocol_answers');
        });
    }
};
