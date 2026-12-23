<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The index of the expenses whose kind Odoo does not say holds what was said of them here as well.
 *
 * Every profit figure asks for those that are still of no known kind, and the cost of sales for those
 * that were said to be one. Built beside the running installation under a name of its own, so that the
 * index in use until now goes only when the new one stands.
 */
return new class extends Migration
{
    /** `CREATE INDEX CONCURRENTLY` is refused inside a transaction. */
    public $withinTransaction = false;

    private const WHERE = "where account_type is null and internal_group = 'expense' and move_state = 'posted' and removed_at is null";

    public function up(): void
    {
        DB::statement('drop index concurrently if exists accounting_entry_lines_classified_kind_index');
        DB::statement('create index concurrently accounting_entry_lines_classified_kind_index
            on accounting_entry_lines (company_id, date) include (classified_kind) '.self::WHERE);
        DB::statement('drop index concurrently if exists accounting_entry_lines_unknown_kind_index');
    }

    public function down(): void
    {
        DB::statement('drop index concurrently if exists accounting_entry_lines_unknown_kind_index');
        DB::statement('create index concurrently accounting_entry_lines_unknown_kind_index
            on accounting_entry_lines (company_id, date) '.self::WHERE);
        DB::statement('drop index concurrently if exists accounting_entry_lines_classified_kind_index');
    }
};
