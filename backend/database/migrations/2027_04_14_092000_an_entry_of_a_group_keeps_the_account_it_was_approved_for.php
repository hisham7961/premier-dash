<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the account of a line was called when somebody wrote it, in both languages. A code alone does
 * not say which account was approved, because a later version of the accounts may use it for another.
 *
 * What is there already is named by the version that was in force when it was written, which is where
 * its code and its class came from. What takes an entry back is named like that entry. A line whose
 * version is not found stays without a name, and is then on no account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consolidation_adjustment_lines', function (Blueprint $table): void {
            $table->string('account_name', 160)->nullable()->after('account_class');
            $table->string('account_name_ar', 160)->nullable()->after('account_name');
        });

        DB::update(<<<'SQL'
            update consolidation_adjustment_lines as line
            set account_name = account.name, account_name_ar = account.name_ar
            from consolidation_adjustments as entry, consolidation_accounts as account
            where entry.id = line.consolidation_adjustment_id
              and account.code = line.account_code
              and account.class = line.account_class
              and account.consolidation_chart_id = (
                  select chart.id
                  from consolidation_charts as chart
                  where chart.consolidation_group_id = entry.consolidation_group_id
                    and chart.status = 'approved'
                    and chart.decided_at <= line.created_at
                    and chart.effective_from <= (line.created_at at time zone ?)::date
                  order by chart.effective_from desc, chart.version desc
                  limit 1
              )
        SQL, [(string) config('premier.business_timezone', 'Asia/Kuwait')]);

        DB::update(<<<'SQL'
            update consolidation_adjustment_lines as line
            set account_name = was.account_name, account_name_ar = was.account_name_ar
            from consolidation_adjustments as entry, consolidation_adjustment_lines as was
            where entry.id = line.consolidation_adjustment_id
              and was.consolidation_adjustment_id = entry.reverses_id
              and was.position = line.position
              and was.account_code = line.account_code
        SQL);
    }

    public function down(): void
    {
        Schema::table('consolidation_adjustment_lines', static fn (Blueprint $table) => $table->dropColumn(['account_name', 'account_name_ar']));
    }
};
