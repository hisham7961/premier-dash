<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the books a look read were the entity's own.
 *
 * A look names the companies on Odoo it read. One over a company that is not there read its own entries
 * or nothing at all, and until now both were kept as "no company". What was looked at before stays as
 * it was kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_monitoring_runs', function (Blueprint $table): void {
            $table->boolean('read_own_entries')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('legal_monitoring_runs', fn (Blueprint $table) => $table->dropColumn('read_own_entries'));
    }
};
