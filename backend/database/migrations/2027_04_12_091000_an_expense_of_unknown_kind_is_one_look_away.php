<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An index that holds only the expenses whose kind Odoo does not say.
 *
 * Every profit figure asks how many there are in its period. Nearly every ledger has none, and finding
 * that out must not mean reading all its expenses once more for each figure.
 *
 * Built beside the running installation. An interrupted build leaves an index the database does not
 * use, so that one goes first.
 */
return new class extends Migration
{
    /** `CREATE INDEX CONCURRENTLY` is refused inside a transaction. */
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('drop index concurrently if exists accounting_entry_lines_unknown_kind_index');
        DB::statement("create index concurrently accounting_entry_lines_unknown_kind_index
            on accounting_entry_lines (company_id, date)
            where account_type is null and internal_group = 'expense' and move_state = 'posted' and removed_at is null");
    }

    public function down(): void
    {
        DB::statement('drop index concurrently if exists accounting_entry_lines_unknown_kind_index');
    }
};
