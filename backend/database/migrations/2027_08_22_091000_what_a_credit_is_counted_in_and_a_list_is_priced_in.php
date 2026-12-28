<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An amount says whether tax is in it, and a price in which currency it is: neither is taken from what stands beside it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enterprise_term_credits', static function (Blueprint $table): void {
            $table->string('tax', 5)->nullable();
        });
        Schema::table('enterprise_term_prices', static function (Blueprint $table): void {
            $table->char('currency', 3)->nullable();
        });
        DB::statement("UPDATE enterprise_term_prices AS p SET currency = t.body->>'currency' FROM enterprise_terms AS t WHERE t.id = p.enterprise_term_id AND t.legal_entity_id = p.legal_entity_id");
        DB::statement("UPDATE enterprise_term_credits AS c SET tax = coalesce(t.body->>'tax', 'net') FROM enterprise_terms AS t WHERE t.id = c.enterprise_term_id AND t.legal_entity_id = c.legal_entity_id");
        // What came out of the books came with its tax. Beside a term that is reckoned before tax it is the amount before tax.
        DB::statement("UPDATE enterprise_term_credits AS c SET amount = abs(h.amount_untaxed) FROM invoices AS h
            WHERE c.tax = 'net' AND c.origin = 'odoo:' || h.odoo_connection_id AND c.origin_key = h.odoo_id::text AND abs(h.amount_untaxed) > 0");
        DB::statement('ALTER TABLE enterprise_term_credits ALTER COLUMN tax SET NOT NULL');
        DB::statement('ALTER TABLE enterprise_term_prices ALTER COLUMN currency SET NOT NULL');
        DB::statement("ALTER TABLE enterprise_term_credits ADD CONSTRAINT enterprise_term_credits_tax_known CHECK (tax IN ('net', 'gross'))");
        DB::statement("ALTER TABLE enterprise_term_prices ADD CONSTRAINT enterprise_term_prices_in_a_currency CHECK (currency ~ '^[A-Z]{3}$')");
    }

    public function down(): void
    {
        Schema::table('enterprise_term_credits', static fn (Blueprint $table) => $table->dropColumn('tax'));
        Schema::table('enterprise_term_prices', static fn (Blueprint $table) => $table->dropColumn('currency'));
    }
};
