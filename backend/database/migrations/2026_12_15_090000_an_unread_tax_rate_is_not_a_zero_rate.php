<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `taxes.amount` gains the state the tax register needs: we were never told the rate.
 *
 * The column was `decimal(16,4) NOT NULL DEFAULT 0`, and `TaxMapper` filled it with
 * `OdooValue::decimal($record['amount'] ?? null)`, which answers '0' for both a missing key
 * and Odoo's `false`. `account.tax.amount` is optional in `ModelRegistry`, so an instance
 * that does not expose it still syncs — and every such tax recorded a confident zero.
 *
 * That matters because of what reads the column. The tax line register's recorded-rate column
 * renders a stored zero as `0%` through `TaxRate`, which is a statutory statement about a
 * zero-rated or exempt supply rather than an absence, in the one column built to name
 * absences. `TaxRate::percentage()` already answers `not_recorded` for a non-numeric rate, and
 * `TaxClassification::byRate()` already answers `unknown` for one; neither could ever be
 * reached while the storage could not hold the absence. The master prompt puts it in one line:
 * never mark unavailable data as zero.
 *
 * Rows written before this change are left as they are rather than cleared. Unlike
 * `payments.is_internal_transfer`, whose Odoo field no longer exists at all, `amount` is a
 * field Odoo 19 does serve, so a stored zero is far more likely to be a rate that was read
 * than a rate that was not — and clearing them would turn a genuine 0% export tax into an
 * absence. The mapper writes every tax on every sync, so the first sync after this migration
 * corrects whatever was recorded by the old default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxes', function (Blueprint $table) {
            $table->decimal('amount', 16, 4)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('taxes', function (Blueprint $table) {
            $table->decimal('amount', 16, 4)->default(0)->nullable(false)->change();
        });
    }
};
