<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the owner says about tax, kept apart from what Odoo recorded.
 *
 * These are LOCAL settings. Nothing here is ever written to Odoo, and — the rule that shapes
 * the whole design — nothing here may overwrite what Odoo recorded either. The brief is
 * explicit: *a local setting that identifies a company as non-tax-registered must not
 * silently erase tax amounts actually recorded in Odoo; flag inconsistencies for review.*
 *
 * So a setting is a *presentation and reporting* decision, plus the owner's own statement of
 * the facts. Where the two disagree, `TaxConsistency` says so and both are shown. The figures
 * stay as Odoo posted them, always.
 *
 * Two tables:
 *
 * `company_tax_settings` is one row per company: whether it is registered and from when, how
 * tax should be presented by default, which currency a tax report is read in, and whether
 * the tax surface appears at all for that company.
 *
 * `tax_category_assignments` is the owner's mapping from a tax Odoo holds to one of the
 * reporting categories a return is filed under. Odoo has no field for that distinction —
 * "standard" and "reduced" are the same `percent` tax to it — and inferring it from a tax's
 * name is how a report ends up authoritative and wrong. Until a tax is mapped, a report
 * shows the ambiguity instead of resolving it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_tax_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();

            // registered | not_registered | unknown. The default is `unknown`, which is the
            // truth before the owner has said anything, and is never treated as either
            // answer.
            $table->string('registration_state', 16)->default('unknown');
            $table->date('registered_from')->nullable();
            $table->date('registered_until')->nullable();
            // The owner's own record of the number. Checked against the registrations Odoo
            // holds on its fiscal positions; a disagreement is reported, not resolved.
            $table->string('registration_number', 64)->nullable();

            // excluding | including | tax_only | breakdown
            $table->string('presentation', 16)->default('excluding');
            // Whether this company's prices are quoted tax-inclusive. Null means the owner
            // has not said and the taxes' own `price_include` is left to answer.
            $table->boolean('prices_include_tax')->nullable();
            $table->boolean('show_tax_columns')->default(true);
            $table->string('reporting_currency', 3)->nullable();

            // Which reporting categories this company files under, so a return does not
            // offer a line the business never has.
            $table->json('enabled_categories')->nullable();
            $table->boolean('reports_visible')->default(true);

            $table->text('note')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tax_category_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_id')->constrained('taxes')->cascadeOnDelete();
            // One of TaxCategory::ALL. The owner's statement, not a derivation.
            $table->string('category', 24);
            $table->text('note')->nullable();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('tax_id');
            $table->index(['company_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_category_assignments');
        Schema::dropIfExists('company_tax_settings');
    }
};
