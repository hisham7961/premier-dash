<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An index in which each currency a company's books were ever kept in is one look away.
 *
 * Every statement, and every tax that reads the ledger, first asks whether the books are in one
 * currency. The answer is almost always one, and finding it meant reading every line the company has:
 * 0.2 to 6 seconds a time over 1.6 million lines, ten times for one page of the cash forecast.
 *
 * The index holds posted lines that Odoo still has, which are the lines a statement reads. Built beside
 * the running installation, as the other indexes of this table are: 3 seconds and 11 MB for 1.6 million
 * lines. An interrupted build leaves an index the database does not use, so that one goes first.
 */
return new class extends Migration
{
    /** `CREATE INDEX CONCURRENTLY` is refused inside a transaction. */
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('drop index concurrently if exists accounting_entry_lines_currencies_index');
        DB::statement("create index concurrently accounting_entry_lines_currencies_index
            on accounting_entry_lines (company_id, company_currency_code, date)
            where move_state = 'posted' and removed_at is null");
    }

    public function down(): void
    {
        DB::statement('drop index concurrently if exists accounting_entry_lines_currencies_index');
    }
};
