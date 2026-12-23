<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What stopped an account keeps the name of the failure beside the sentence.
 *
 * The sentence is Odoo's own or this platform's and comes in English. The name is what the catalogue
 * of failures answers in both languages, with what to do about it.
 *
 * And no account is called healthy because the demonstration data answered. An account without a
 * server's answer on record goes back to what it is, which is not asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->string('last_error_code', 48)->nullable();
        });

        DB::table('odoo_connections')
            ->where('provider', 'mock')
            ->whereNull('capability_ladder')
            ->update(['health_state' => 'unknown', 'last_health_check_at' => null, 'last_error' => null, 'consecutive_failures' => 0]);
    }

    public function down(): void
    {
        Schema::table('odoo_connections', static fn (Blueprint $table) => $table->dropColumn('last_error_code'));
    }
};
