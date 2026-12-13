<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Discovered from res.company. Never hardcoded, never written back.
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('currency_code', 3);          // company base currency
            $table->unsignedBigInteger('parent_odoo_id')->nullable();
            $table->string('vat')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sequence')->default(0);

            // Local-only presentation overrides (never pushed to Odoo)
            $table->string('display_name_override')->nullable();
            $table->string('accent_color', 9)->nullable();

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index('is_active');
        });

        Schema::table('user_company_access', function (Blueprint $table) {
            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3)->unique();
            $table->unsignedBigInteger('odoo_id')->nullable();
            $table->string('name')->nullable();
            $table->string('name_ar')->nullable();
            $table->string('symbol', 12)->nullable();
            $table->unsignedTinyInteger('decimal_places')->default(2); // KWD/BHD/OMR = 3, JPY = 0
            $table->decimal('rounding', 20, 10)->default(0.01);
            $table->string('position', 6)->default('before');          // before | after
            $table->boolean('is_active')->default(true);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        // Mirrored from res.currency.rate. Odoo expresses rates relative to the company's
        // base currency: rate = units of `currency_code` per 1 unit of the company currency.
        Schema::create('currency_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id')->nullable();
            $table->string('currency_code', 3);
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('base_currency_code', 3);
            $table->date('rate_date');
            $table->decimal('rate', 28, 12);           // base -> currency
            $table->decimal('inverse_rate', 28, 12);   // currency -> base
            $table->string('source', 16)->default('odoo');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['currency_code', 'company_id', 'rate_date'], 'currency_rates_unique');
            $table->index(['currency_code', 'rate_date']);
            $table->index(['company_id', 'rate_date']);
        });
    }

    public function down(): void
    {
        Schema::table('user_company_access', fn (Blueprint $t) => $t->dropForeign(['company_id']));
        Schema::dropIfExists('currency_rates');
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('companies');
    }
};
