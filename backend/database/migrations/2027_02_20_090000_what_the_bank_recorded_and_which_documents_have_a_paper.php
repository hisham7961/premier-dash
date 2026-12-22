<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The bank's side of the books, and which documents have a file hanging on them.
 *
 * Both are read from Odoo to be compared with what is already here, so each table holds what the
 * comparison needs and nothing else. A bank line in Odoo also names who paid, from which account and
 * with which words; an attachment also has a name, a type and its contents. None of that has a column
 * here, so none of it can be copied by a change to a mapper alone.
 */
return new class extends Migration
{
    private const TABLES = ['bank_statements', 'bank_statement_lines', 'document_papers'];

    public function up(): void
    {
        Schema::create('bank_statements', function (Blueprint $table): void {
            $this->identity($table);

            // Odoo takes the journal and the day from the lines, so a statement without any has neither.
            $table->unsignedBigInteger('journal_odoo_id')->nullable();
            $table->date('date')->nullable();

            // Odoo's own order. Several statements can end on one day, and only this says which came last.
            $table->string('order_key', 40)->nullable();

            // In the journal's currency: where it began, where it says it ended, and where its own
            // lines lead. The last two differ when a line is missing from it or is in it twice.
            $table->string('currency_code', 3)->nullable();
            $table->decimal('opening_balance', 20, 6);
            $table->decimal('stated_balance', 20, 6);
            $table->decimal('computed_balance', 20, 6)->nullable();

            $this->bookkeeping($table);
            $table->index(['company_id', 'journal_odoo_id', 'order_key'], 'bank_statements_in_order_index');
        });

        Schema::create('bank_statement_lines', function (Blueprint $table): void {
            $this->identity($table);

            $table->unsignedBigInteger('journal_odoo_id')->nullable();
            $table->unsignedBigInteger('statement_odoo_id')->nullable();

            // The entry the line made in the books. Whether it is posted is read there, because Odoo
            // does not touch the line when somebody sets its entry back to draft.
            $table->unsignedBigInteger('entry_odoo_id')->nullable();

            $table->date('date');
            $table->string('order_key', 40)->nullable();

            $table->string('currency_code', 3)->nullable();
            $table->decimal('amount', 20, 6);

            // Set together, where the payment was made in another currency than the account is kept in.
            $table->string('foreign_currency_code', 3)->nullable();
            $table->decimal('amount_currency', 20, 6)->nullable();

            // What Odoo still shows as open, in the foreign currency where there is one. Null is not known.
            $table->boolean('is_reconciled');
            $table->decimal('amount_residual', 20, 6)->nullable();

            $this->bookkeeping($table);
            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'journal_odoo_id', 'order_key'], 'bank_statement_lines_in_order_index');
            $table->index(['odoo_connection_id', 'entry_odoo_id']);
        });

        // One row for each file, so that how many a document has is a count, and a file that goes
        // from Odoo goes from here the way every other record does.
        Schema::create('document_papers', function (Blueprint $table): void {
            $this->identity($table);

            $table->unsignedBigInteger('document_odoo_id');
            $table->timestamp('kept_since')->nullable();

            $this->bookkeeping($table);
            $table->index(['odoo_connection_id', 'document_odoo_id']);
            $table->index('company_id');
        });

        foreach (self::TABLES as $table) {
            DB::statement("CREATE INDEX {$table}_removed_at_present_index ON {$table} (removed_at) WHERE removed_at IS NOT NULL");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function identity(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
        $table->unsignedBigInteger('odoo_id');
        $table->foreignId('company_id')->constrained()->cascadeOnDelete();
    }

    private function bookkeeping(Blueprint $table): void
    {
        $table->timestamp('odoo_write_date')->nullable();
        $table->timestamp('synced_at')->nullable();
        $table->timestampTz('removed_at')->nullable();
        $table->timestamps();
        $table->unique(['odoo_connection_id', 'odoo_id']);
    }
};
