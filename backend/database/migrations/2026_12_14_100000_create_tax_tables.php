<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tax facts Odoo actually recorded.
 *
 * Until now the mirror held two tax numbers — `amount_untaxed` and `amount_tax` on an
 * invoice — and nothing about *which* tax produced them. That is enough to show a total and
 * nothing else: no rate, no group, no jurisdiction, no distinction between a sale that was
 * zero-rated and one that was never taxable. The brief's rule for this area is blunt:
 * *do not assume a fixed VAT rate; do not hardcode a country as permanently taxable or
 * permanently tax-free; do not calculate historical tax by applying a current rate; use
 * actual Odoo-recorded tax information as the accounting source of truth.* None of that is
 * possible without these tables.
 *
 * Four of them, and one rule each:
 *
 * `tax_groups` and `taxes` mirror `account.tax.group` and `account.tax` as Odoo defines
 * them, field for field. Nothing is inferred here except `classification`, which is
 * deliberately coarse — see the column's own note.
 *
 * `fiscal_positions` mirrors `account.fiscal.position`, which is how Odoo records *why* a
 * document was taxed the way it was: an export, a different jurisdiction, a VAT-registered
 * counterparty. A tax figure without its fiscal position cannot be explained to an auditor.
 *
 * `invoice_taxes` is the one that matters most. Odoo writes a journal item per tax per
 * document, carrying the tax's own base and amount, and those lines *are* the accounting
 * record. Deriving tax by subtracting a subtotal from a total would produce a number that
 * usually agrees and sometimes does not — rounding per line versus per document, several
 * taxes on one line, a tax that affects the base of the next. This table copies what Odoo
 * posted instead of recomputing it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            // The jurisdiction the group belongs to, as Odoo resolved it. Null means Odoo
            // itself did not say; it does not mean "domestic".
            $table->string('country_code', 2)->nullable();
            $table->integer('sequence')->default(0);
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestampTz('removed_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'sequence']);
        });

        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('name');
            $table->string('invoice_label')->nullable();

            // Odoo's own selections, stored verbatim so a future Odoo value we have never
            // seen arrives as itself rather than as a guess.
            $table->string('type_tax_use', 16);      // sale | purchase | none
            $table->string('amount_type', 16);       // percent | fixed | group | division
            $table->string('tax_scope', 16)->nullable(); // service | consu

            // Odoo keeps four decimals here. A rate is not money: it is never converted and
            // never summed, only grouped by.
            $table->decimal('amount', 16, 4)->default(0);

            // Tri-state on purpose. Odoo 19 computes `price_include` from the tax's own
            // override and the company default, and an instance that does not serve the
            // field leaves this null — which is "not known", not "excluded".
            $table->boolean('price_include')->nullable();
            $table->string('price_include_override', 16)->nullable();
            $table->boolean('include_base_amount')->default(false);

            $table->foreignId('tax_group_id')->nullable()->constrained('tax_groups')->nullOnDelete();
            $table->unsignedBigInteger('tax_group_odoo_id')->nullable();

            $table->string('country_code', 2)->nullable();
            $table->integer('sequence')->default(0);
            $table->boolean('active')->default(true);

            /*
             * A coarse, defensible reading of what Odoo recorded — never the owner's
             * reporting category.
             *
             * Odoo has no field that says "standard" or "exempt". Those distinctions live
             * in how a business names and groups its taxes, which differs by country and by
             * accountant. So this column carries only what the recorded numbers can prove:
             *
             *   rated            a percentage above zero was applied
             *   zero_or_exempt   a percentage of exactly zero was applied — and Odoo does
             *                    not distinguish a zero-rated supply from an exempt one, so
             *                    neither does this column
             *   fixed            a fixed amount per unit, not a rate
             *   group            a container for other taxes
             *   unknown          the instance did not serve enough to say
             *
             * The brief's eleven reporting categories (standard, reduced, zero-rated,
             * exempt, out of scope, no tax, recoverable, non-recoverable, reverse charge,
             * withholding, unknown) are the owner's mapping on top of this, kept in local
             * settings. Until a tax is mapped, a report shows the ambiguity rather than
             * resolving it in the owner's favour.
             */
            $table->string('classification', 24)->default('unknown');

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestampTz('removed_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'type_tax_use']);
            $table->index(['company_id', 'classification']);
            $table->index('tax_group_id');
        });

        Schema::create('fiscal_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('country_code', 2)->nullable();
            // The company's tax registration in the mapped region, when Odoo holds one. It
            // is the evidence behind "this company is registered there", and it is the only
            // such evidence the mirror has.
            $table->string('foreign_vat', 64)->nullable();
            $table->boolean('auto_apply')->default(false);
            $table->boolean('vat_required')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestampTz('removed_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'country_code']);
        });

        Schema::create('invoice_taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            // The journal item Odoo posted for this tax on this document.
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('move_odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->foreignId('tax_id')->nullable()->constrained('taxes')->nullOnDelete();
            $table->unsignedBigInteger('tax_odoo_id')->nullable();
            $table->foreignId('tax_group_id')->nullable()->constrained('tax_groups')->nullOnDelete();
            $table->unsignedBigInteger('tax_group_odoo_id')->nullable();

            $table->text('name')->nullable();

            // Odoo keeps the base in company currency and the posted amount in both. All
            // three are stored: a report in the document's currency and a report in the
            // company's currency must not be made from the same column.
            $table->decimal('base_amount_company', 20, 6)->default(0);
            $table->decimal('tax_amount_company', 20, 6)->default(0);
            $table->decimal('tax_amount', 20, 6)->default(0);
            $table->string('currency_code', 3);
            $table->string('company_currency_code', 3)->nullable();

            $table->string('move_type', 24);
            $table->string('move_state', 16);
            $table->date('invoice_date')->nullable();
            // +1 invoice, -1 credit note. Odoo stores a credit note's amounts positive and
            // tells them apart by move_type; every aggregate downstream reads this instead.
            $table->decimal('sign', 3, 0)->default(1);

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestampTz('removed_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'invoice_date']);
            $table->index(['tax_id', 'invoice_date']);
            $table->index(['tax_group_id', 'invoice_date']);
            $table->index('invoice_id');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('fiscal_position_id')->nullable()->after('journal_odoo_id')
                ->constrained('fiscal_positions')->nullOnDelete();
            $table->unsignedBigInteger('fiscal_position_odoo_id')->nullable()->after('fiscal_position_id');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            // Which taxes Odoo applied to this line, by Odoo id, exactly as the many2many
            // arrived. A line can carry several, and apportioning one line's tax between
            // them is Odoo's arithmetic, not ours — so this says which taxes applied and
            // `invoice_taxes` says how much each one came to.
            //
            // Null and `[]` are different answers: null is "the instance did not serve
            // tax_ids", `[]` is "Odoo applied no tax to this line". Never read either as a
            // zero-rated supply.
            $table->json('tax_odoo_ids')->nullable()->after('account_odoo_id');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn('tax_odoo_ids');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fiscal_position_id');
            $table->dropColumn('fiscal_position_odoo_id');
        });

        Schema::dropIfExists('invoice_taxes');
        Schema::dropIfExists('fiscal_positions');
        Schema::dropIfExists('taxes');
        Schema::dropIfExists('tax_groups');
    }
};
