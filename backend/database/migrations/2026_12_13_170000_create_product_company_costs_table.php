<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One product's cost in one company.
 *
 * `standard_price` is company-dependent in Odoo: the same product has a different cost in
 * each company, and which value you get back depends on the company context the read was
 * made in. The sync asked for every company at once — `allowed_company_ids = [A, B]` — and
 * Odoo answers a company-dependent field from `allowed_company_ids[0]`, so company B's
 * products were mirrored with company A's cost. Cost is the input to gross margin, so one of
 * the two companies' margins was wrong with nothing to indicate it.
 *
 * One mirror row per product cannot hold two costs, which is why this table exists rather
 * than a corrected single column. `products.standard_price` stays as the single-company
 * answer and as the fallback for a deployment with one company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_company_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->decimal('standard_price', 20, 6)->nullable();
            $table->string('currency_code', 3)->nullable();

            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'company_id']);
            $table->index(['company_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_company_costs');
    }
};
