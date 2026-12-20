<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `payments.is_internal_transfer` gains a third state: we were never told.
 *
 * The column was NOT NULL DEFAULT false, and the mapper filled it from Odoo's
 * `is_internal_transfer` — a field Odoo removed in 18.0. Against an Odoo 18 or 19 database
 * there is no such field to read, so every row recorded a confident `false` that nobody
 * had asked anybody about, and a company's own cash sweeps were counted as money collected
 * from customers. That is cycle-1 FIN-02, arrived at from the other end.
 *
 * Nullable is the honest shape. Null means Odoo did not say, and every collections query
 * matches `is_internal_transfer = false`, which in Postgres excludes null — so an unknown
 * payment is counted nowhere rather than counted as a receipt.
 *
 * Existing values are cleared because none of them can be told apart from the default: a
 * stored `false` may have been read from an Odoo 17 or invented by `?? false`, and there is
 * nothing in the row to say which. The next reconciliation pass reads the model whole and
 * writes back whatever the connected database actually knows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->boolean('is_internal_transfer')->nullable()->default(null)->change();
        });

        DB::statement('UPDATE payments SET is_internal_transfer = NULL');
    }

    public function down(): void
    {
        // Going back means answering the question again, and false is the only answer the
        // old shape could hold.
        DB::statement('UPDATE payments SET is_internal_transfer = false WHERE is_internal_transfer IS NULL');

        Schema::table('payments', function (Blueprint $table) {
            $table->boolean('is_internal_transfer')->default(false)->nullable(false)->change();
        });
    }
};
