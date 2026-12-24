<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a tax ever stood on an account of the chart, said on the account.
 *
 * Which permission a line of the ledger costs rests on it, and it was looked for over all taxes and all lines
 * each time a line was shown. Nothing stands for an account nobody has looked at. What is in the mirror
 * is looked at here, and the passes after a reading keep it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_accounts', static function (Blueprint $table): void {
            $table->boolean('carries_tax')->nullable();
        });

        DB::statement(<<<'SQL'
            update accounting_accounts
               set carries_tax = id in (
                   select carrier.accounting_account_id
                     from invoice_taxes as tax
                     join accounting_entry_lines as carrier
                       on carrier.odoo_connection_id = tax.odoo_connection_id
                      and carrier.odoo_id = tax.odoo_id
                    where carrier.accounting_account_id is not null
               )
            SQL);
    }

    public function down(): void
    {
        Schema::table('accounting_accounts', static function (Blueprint $table): void {
            $table->dropColumn('carries_tax');
        });
    }
};
