<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Which tax a cash plan is meant to pay, where somebody planned one by hand.
 *
 * The statement reads what is owed on each tax for itself. A plan for the same payment would be counted
 * beside it, and nothing in either says that the two are one. The person who enters the plan can.
 *
 * It names the tax as the statement does: the company, the place, the tax and the period. It is part of
 * what is approved, so like the amount it never changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table cash_flow_assumptions add column pays_for varchar(96)');
        DB::statement(<<<'SQL'
            alter table cash_flow_assumptions add constraint cash_flow_assumptions_pays_for_names_a_tax check (
                pays_for is null or (
                    direction = 'outflow'
                    and pays_for ~ '^[0-9]+:[0-9]+:[a-z_]+:[0-9]{4}-[0-9]{2}-[0-9]{2}:[0-9]{4}-[0-9]{2}-[0-9]{2}$'
                    and split_part(pays_for, ':', 1) = company_id::text
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('alter table cash_flow_assumptions drop constraint if exists cash_flow_assumptions_pays_for_names_a_tax');
        DB::statement('alter table cash_flow_assumptions drop column if exists pays_for');
    }
};
