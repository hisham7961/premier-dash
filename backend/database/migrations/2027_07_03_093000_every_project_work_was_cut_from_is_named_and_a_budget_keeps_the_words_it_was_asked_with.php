<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A piece of work may belong to another project than the whole it was cut from. The ledger and the purse name both, so
 * that the budget of each holds. A budget keeps the words it was asked with, and the yes is given to those.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table ai_spend drop constraint if exists ai_spend_work_is_of_an_office');
        Schema::table('ai_spend', static fn (Blueprint $table) => $table->jsonb('workforce_projects')->nullable());
        Schema::table('workforce_purses', static fn (Blueprint $table) => $table->jsonb('projects')->nullable());
        Schema::table('workforce_budgets', static fn (Blueprint $table) => $table->jsonb('words')->nullable());
        DB::statement('update ai_spend set workforce_projects = jsonb_build_array(workforce_project_id) where workforce_project_id is not null');
        DB::statement('update workforce_purses set projects = jsonb_build_array(project_id) where project_id is not null');
        DB::statement($this->ofAnOffice('workforce_project_id, workforce_projects'));
    }

    public function down(): void
    {
        DB::statement('alter table ai_spend drop constraint if exists ai_spend_work_is_of_an_office');
        Schema::table('ai_spend', static fn (Blueprint $table) => $table->dropColumn('workforce_projects'));
        Schema::table('workforce_purses', static fn (Blueprint $table) => $table->dropColumn('projects'));
        Schema::table('workforce_budgets', static fn (Blueprint $table) => $table->dropColumn('words'));
        DB::statement($this->ofAnOffice('workforce_project_id'));
    }

    private function ofAnOffice(string $projects): string
    {
        return "alter table ai_spend add constraint ai_spend_work_is_of_an_office check (workforce_office_id is not null or num_nonnulls(workforce_department_id, workforce_deployment_id, workforce_role, {$projects}, workforce_order_id, workforce_orders, workforce_run_id, workforce_purse_id, workforce_skill) = 0)";
    }
};
