<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The companies whose books were added together to find something out.
 *
 * That an entity has passed a limit is its turnover in one bit, so it is told to whoever may read the
 * turnover: somebody who holds every company in the list. An empty list asks for none.
 */
return new class extends Migration
{
    private const TABLES = ['legal_monitoring_findings', 'notifications'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->jsonb('needs_companies')->default('[]');
            });

            DB::statement("alter table {$name} add constraint {$name}_needs_companies_is_a_list
                check (coalesce(jsonb_typeof(needs_companies) = 'array', false))");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            DB::statement("alter table {$name} drop constraint if exists {$name}_needs_companies_is_a_list");

            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('needs_companies');
            });
        }
    }
};
