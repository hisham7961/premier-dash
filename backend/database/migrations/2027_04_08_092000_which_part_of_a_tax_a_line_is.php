<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which part of a tax a posted line is.
 *
 * Odoo posts a tax that is shared out between accounts, or that the buyer owes and recovers, in several
 * parts, and writes the whole base on each of them. The base is added up from one part only, so the line
 * has to say which one it is. And up to Odoo 18 a base is written the right way round already, which the
 * copy turned once more.
 *
 * Tax lines are read again from the beginning, once, for the accounts where one or the other can be: those
 * with more than one line of a tax on a document, and those whose Odoo is that old. Nothing is deleted, and
 * nothing is asked of Odoo here.
 */
return new class extends Migration
{
    /** On a posted line, only up to Odoo 18 and only up to Odoo 15. */
    private const OF_AN_OLDER_ODOO = ['tax_tag_invert', 'exclude_from_invoice_tab'];

    public function up(): void
    {
        Schema::table('invoice_taxes', function (Blueprint $table): void {
            // Null where the line was copied before this was asked for, or Odoo does not say it.
            $table->unsignedBigInteger('tax_part_odoo_id')->nullable()->after('tax_odoo_id');
        });

        $inParts = DB::table('invoice_taxes')
            ->whereNull('removed_at')
            ->whereNotNull('tax_odoo_id')
            ->groupBy('odoo_connection_id', 'invoice_id', 'tax_odoo_id')
            ->havingRaw('count(*) > 1')
            ->select('odoo_connection_id');

        $older = DB::table('odoo_capabilities')
            ->where('model', 'account.move.line')
            ->whereRaw("jsonb_typeof(fields) = 'object'")
            ->where(static function (Builder $either): void {
                foreach (self::OF_AN_OLDER_ODOO as $field) {
                    $either->orWhereRaw('jsonb_exists(fields, ?)', [$field]);
                }
            })
            ->select('odoo_connection_id');

        DB::table('sync_checkpoints')
            ->where('step_key', 'invoice_taxes')
            ->where(static fn (Builder $either): Builder => $either
                ->whereIn('odoo_connection_id', $inParts)
                ->orWhereIn('odoo_connection_id', $older))
            ->update([
                'cursor_write_date' => null,
                'backfill_complete' => false,
                'full_import_completed_at' => null,
                'full_import_provider' => null,
                'full_import_mode' => null,
            ]);
    }

    public function down(): void
    {
        Schema::table('invoice_taxes', static fn (Blueprint $table) => $table->dropColumn('tax_part_odoo_id'));
    }
};
