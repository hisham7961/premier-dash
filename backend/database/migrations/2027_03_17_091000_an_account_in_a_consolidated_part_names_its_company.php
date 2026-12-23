<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The number of an account means something only with the company whose books it is in.
 *
 * Two accounts of Odoo number their charts alike. A part of a run that sets companies against each
 * other belongs to none of them and names no account; one that names an account says whose it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table consolidation_run_parts add constraint consolidation_run_parts_account_of_a_company'
            .' check (account_odoo_id is null or company_id is not null)');
    }

    public function down(): void
    {
        DB::statement('alter table consolidation_run_parts drop constraint if exists consolidation_run_parts_account_of_a_company');
    }
};
