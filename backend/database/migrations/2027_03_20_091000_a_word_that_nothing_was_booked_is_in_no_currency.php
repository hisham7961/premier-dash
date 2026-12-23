<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Nothing was booked is said of months and not of money. A company may not have stated its currency yet. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_accounting_imports', function (Blueprint $table): void {
            $table->string('currency', 3)->nullable()->change();
        });

        DB::statement("ALTER TABLE legal_accounting_imports ADD CONSTRAINT legal_accounting_imports_entries_have_a_currency CHECK (kind = 'nothing_booked' OR currency IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_accounting_imports DROP CONSTRAINT IF EXISTS legal_accounting_imports_entries_have_a_currency');
        DB::statement("UPDATE legal_accounting_imports SET currency = 'XXX' WHERE currency IS NULL");

        Schema::table('legal_accounting_imports', function (Blueprint $table): void {
            $table->string('currency', 3)->nullable(false)->change();
        });
    }
};
