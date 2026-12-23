<?php

declare(strict_types=1);

use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationStructure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whoever wrote any of what a group rests on does not approve it.
 *
 * The row said who wrote in it last, so somebody could write a policy, have a colleague change one word
 * of it and then approve their own. The others are taken from the trail, which has an entry for every
 * draft and every change.
 */
return new class extends Migration
{
    private const PAPERS = [
        'consolidation_structures' => ConsolidationStructure::class,
        'consolidation_policies' => ConsolidationPolicy::class,
        'consolidation_charts' => ConsolidationChart::class,
        'consolidation_adjustments' => ConsolidationAdjustment::class,
    ];

    public function up(): void
    {
        foreach (self::PAPERS as $papers => $model) {
            Schema::table($papers, static function (Blueprint $table): void {
                // User ids. A closed account stays here as it stays on the trail.
                $table->jsonb('written_by')->default('[]');
            });

            DB::statement("alter table {$papers} add constraint {$papers}_written_by_a_list_of_people check (jsonb_typeof(written_by) = 'array')");

            DB::statement(<<<SQL
                update {$papers}
                set written_by = coalesce((
                    select jsonb_agg(distinct hands.who order by hands.who)
                    from (
                        select {$papers}.prepared_by as who
                        union all
                        select wrote.user_id from audit_logs wrote
                        where wrote.subject_type = ? and wrote.subject_id = {$papers}.id::text
                            and wrote.action in ('finance.consolidation.paper_drafted', 'finance.consolidation.paper_changed')
                    ) hands
                    where hands.who is not null
                ), '[]'::jsonb)
            SQL, [$model]);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::PAPERS) as $papers) {
            Schema::table($papers, static function (Blueprint $table): void {
                $table->dropColumn('written_by');
            });
        }
    }
};
