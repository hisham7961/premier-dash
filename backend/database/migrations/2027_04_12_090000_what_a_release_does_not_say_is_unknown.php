<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Room for what the release of an account does not say.
 *
 * Three columns took a value nobody gave where Odoo has no such field: a movement that moved nought, a
 * purchase without a discount, an account that was a current asset. A tax group of Odoo 16 and earlier
 * names no company and could not be kept at all. All four may be empty now.
 *
 * What was stored that way is emptied, and a dataset the release says in other words is read again from
 * its beginning, once. Nothing is deleted, and nothing is asked of Odoo here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_capabilities', function (Blueprint $table): void {
            // What this Odoo calls the model. Null where it is the present name.
            $table->string('odoo_name', 64)->nullable()->after('model');
        });

        Schema::table('currency_rates', function (Blueprint $table): void {
            // Odoo 14 gives a rate only against the currency whose rate is one. Kept, because `rate` is
            // worked out from it once the rates of the company's own currency have arrived.
            $table->decimal('rate_as_given', 28, 12)->nullable()->after('inverse_rate');
        });

        DB::statement('alter table accounting_accounts alter column account_type drop not null');
        DB::statement('alter table tax_groups alter column company_id drop not null');
        DB::statement('alter table inventory_movements alter column quantity drop not null, alter column quantity drop default');
        DB::statement('alter table purchase_order_items alter column discount drop not null, alter column discount drop default');

        // One word for a payment that was called off, whichever the release writes.
        DB::table('payments')->where('state', 'canceled')->update(['state' => 'cancel']);

        DB::table('inventory_movements')->whereIn('odoo_connection_id', $this->without('stock.move', 'quantity'))->update(['quantity' => null]);
        DB::table('purchase_order_items')->whereIn('odoo_connection_id', $this->without('purchase.order.line', 'discount'))->update(['discount' => null]);

        $this->readAgain('stock_moves', $this->without('stock.move', 'quantity'));
        $this->readAgain('stock_moves', $this->without('stock.move', 'product_uom'));
        $this->readAgain('purchase_order_lines', $this->without('purchase.order.line', 'product_uom', 'product_uom_id'));
        $this->readAgain('taxes', $this->without('account.tax', 'invoice_label'));
        $this->readAgain('currency_rates', $this->without('res.currency.rate', 'company_rate'));
        $this->readAgain('invoice_items', DB::table('odoo_capabilities')
            ->where('model', 'account.move.line')
            ->whereRaw("jsonb_exists(fields, 'exclude_from_invoice_tab')")
            ->select('odoo_connection_id'));

        // Refused until now for the want of a name. Nothing stands in their way, and the refusal would
        // have kept the scheduler from trying for the rest of the day.
        DB::table('sync_checkpoints')
            ->whereIn('step_key', ['accounts', 'tax_groups'])
            ->where('last_error_code', 'missing_required_fields')
            ->update(['consecutive_failures' => 0, 'last_failure_kind' => null, 'last_error_code' => null]);

        // Asked again at the next synchronisation: what is missing is judged by the fact and no longer
        // by the name, and an older Odoo has its batches under another one.
        DB::table('odoo_capabilities')
            ->whereIn('model', ['account.account', 'account.tax.group', 'account.tax', 'account.move.line', 'res.currency.rate', 'stock.lot', 'stock.move', 'purchase.order.line'])
            ->update(['probed_at' => null]);
    }

    public function down(): void
    {
        DB::table('accounting_accounts')->whereNull('account_type')->update(['account_type' => 'asset_current']);
        DB::table('tax_groups')->whereNull('company_id')->delete();
        DB::table('inventory_movements')->whereNull('quantity')->update(['quantity' => 0]);
        DB::table('purchase_order_items')->whereNull('discount')->update(['discount' => 0]);

        DB::statement('alter table accounting_accounts alter column account_type set not null');
        DB::statement('alter table tax_groups alter column company_id set not null');
        DB::statement('alter table inventory_movements alter column quantity set default 0, alter column quantity set not null');
        DB::statement('alter table purchase_order_items alter column discount set default 0, alter column discount set not null');

        Schema::table('currency_rates', static fn (Blueprint $table) => $table->dropColumn('rate_as_given'));
        Schema::table('odoo_capabilities', static fn (Blueprint $table) => $table->dropColumn('odoo_name'));
    }

    /** The accounts whose Odoo has the model and none of these fields. */
    private function without(string $model, string ...$fields): Builder
    {
        $accounts = DB::table('odoo_capabilities')
            ->where('model', $model)
            ->where('available', true)
            ->whereRaw("jsonb_typeof(fields) = 'object'")
            ->whereRaw("fields <> '{}'::jsonb")
            ->select('odoo_connection_id');

        foreach ($fields as $field) {
            $accounts->whereRaw('not jsonb_exists(fields, ?)', [$field]);
        }

        return $accounts;
    }

    private function readAgain(string $step, Builder $accounts): void
    {
        DB::table('sync_checkpoints')
            ->where('step_key', $step)
            ->whereIn('odoo_connection_id', $accounts)
            ->update([
                'cursor_write_date' => null,
                'backfill_complete' => false,
                'full_import_completed_at' => null,
                'full_import_provider' => null,
                'full_import_mode' => null,
            ]);
    }
};
