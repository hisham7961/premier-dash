<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The one ledger and the one table of limits learn whose work in which office something was paid for. */
return new class extends Migration
{
    private const BEFORE = "(scope in ('global', 'user') and num_nonnulls(legal_entity_id, module, watchlist_id, provider, research_budget_id, research_ceiling_id) = 0)
        or (scope in ('company', 'company_module') and legal_entity_id is not null and research_budget_id is not null and user_id is null)
        or (scope in ('module', 'group') and legal_entity_id is null and research_ceiling_id is not null and user_id is null)";

    public function up(): void
    {
        Schema::table('ai_spend', static function (Blueprint $table): void {
            $table->foreignId('workforce_office_id')->nullable()->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('workforce_department_id')->nullable();
            $table->unsignedBigInteger('workforce_deployment_id')->nullable();
            $table->string('workforce_role', 80)->nullable();
            $table->unsignedBigInteger('workforce_project_id')->nullable();
            $table->unsignedBigInteger('workforce_order_id')->nullable();
            // The order and every one above it, so that work cut in pieces stays under the limit of the whole.
            $table->jsonb('workforce_orders')->nullable();
            $table->unsignedBigInteger('workforce_run_id')->nullable();
            $table->unsignedBigInteger('workforce_purse_id')->nullable();
            $table->string('workforce_skill', 80)->nullable();
            $table->unsignedSmallInteger('calls')->nullable();
            // A bill that came after the call, and what it can be found by.
            $table->timestamp('billed_at')->nullable();
            $table->foreignId('billed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('receipt', 160)->nullable();

            $table->index(['workforce_office_id', 'state', 'reserved_at']);
            foreach (['workforce_department_id', 'workforce_deployment_id', 'workforce_project_id', 'workforce_order_id', 'workforce_run_id', 'workforce_purse_id', 'billed_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['workforce_department_id', 'workforce_office_id'], 'ai_spend_department_of_the_office')->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
            $table->foreign(['workforce_deployment_id', 'workforce_office_id'], 'ai_spend_deployment_of_the_office')->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['workforce_order_id', 'workforce_office_id'], 'ai_spend_order_of_the_office')->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['workforce_purse_id', 'workforce_office_id'], 'ai_spend_purse_of_the_office')->references(['id', 'office_id'])->on('workforce_purses')->restrictOnDelete();
        });
        DB::statement('create index ai_spend_workforce_orders on ai_spend using gin (workforce_orders jsonb_path_ops) where workforce_orders is not null');
        DB::statement('alter table ai_spend add constraint ai_spend_work_is_of_an_office check (workforce_office_id is not null or num_nonnulls(workforce_department_id, workforce_deployment_id, workforce_role, workforce_project_id, workforce_order_id, workforce_orders, workforce_run_id, workforce_purse_id, workforce_skill) = 0)');

        Schema::table('ai_budgets', static function (Blueprint $table): void {
            $table->foreignId('workforce_office_id')->nullable()->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('workforce_department_id')->nullable();
            $table->unsignedBigInteger('workforce_deployment_id')->nullable();
            $table->string('workforce_role', 80)->nullable();
            $table->unsignedBigInteger('workforce_project_id')->nullable();
            $table->unsignedBigInteger('workforce_budget_id')->nullable();
            $table->unsignedInteger('limit_calls')->nullable();
            // The last part of it, from `warn_at_fraction` on, is kept for urgent work.
            $table->boolean('rest_for_urgent')->default(false);

            $table->unique(['workforce_budget_id', 'period']);
            foreach (['workforce_office_id', 'workforce_department_id', 'workforce_deployment_id', 'workforce_project_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['workforce_budget_id', 'workforce_office_id'], 'ai_budgets_budget_of_the_office')->references(['id', 'office_id'])->on('workforce_budgets')->restrictOnDelete();
            $table->foreign(['workforce_department_id', 'workforce_office_id'], 'ai_budgets_department_of_the_office')->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
            $table->foreign(['workforce_deployment_id', 'workforce_office_id'], 'ai_budgets_deployment_of_the_office')->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });
        $this->scopes("(scope <> 'workforce' and num_nonnulls(workforce_office_id, workforce_department_id, workforce_deployment_id, workforce_role, workforce_project_id, workforce_budget_id) = 0 and (".self::BEFORE."))
            or (scope = 'workforce' and workforce_office_id is not null and workforce_budget_id is not null and num_nonnulls(user_id, legal_entity_id, module, watchlist_id, research_budget_id, research_ceiling_id) = 0)");
    }

    /** What was spent stays on record as money of the installation. Limits of offices go: the release before knows no office. */
    public function down(): void
    {
        DB::statement("delete from ai_budgets where scope = 'workforce'");
        $this->scopes(self::BEFORE);
        DB::statement('drop index if exists ai_spend_workforce_orders');
        DB::statement('alter table ai_spend drop constraint if exists ai_spend_work_is_of_an_office');

        Schema::table('ai_budgets', static function (Blueprint $table): void {
            $table->dropForeign('ai_budgets_budget_of_the_office');
            $table->dropForeign('ai_budgets_department_of_the_office');
            $table->dropForeign('ai_budgets_deployment_of_the_office');
            $table->dropConstrainedForeignId('workforce_office_id');
            $table->dropColumn(['workforce_department_id', 'workforce_deployment_id', 'workforce_role', 'workforce_project_id', 'workforce_budget_id', 'limit_calls', 'rest_for_urgent']);
        });
        Schema::table('ai_spend', static function (Blueprint $table): void {
            foreach (['department', 'deployment', 'order', 'purse'] as $of) {
                $table->dropForeign("ai_spend_{$of}_of_the_office");
            }
            $table->dropConstrainedForeignId('workforce_office_id');
            $table->dropConstrainedForeignId('billed_by');
            $table->dropColumn(['workforce_department_id', 'workforce_deployment_id', 'workforce_role', 'workforce_project_id', 'workforce_order_id', 'workforce_orders', 'workforce_run_id', 'workforce_purse_id', 'workforce_skill', 'calls', 'billed_at', 'receipt']);
        });
    }

    private function scopes(string $names): void
    {
        DB::statement('alter table ai_budgets drop constraint if exists ai_budgets_scope_names_its_own');
        DB::statement("alter table ai_budgets add constraint ai_budgets_scope_names_its_own check ({$names})");
    }
};
