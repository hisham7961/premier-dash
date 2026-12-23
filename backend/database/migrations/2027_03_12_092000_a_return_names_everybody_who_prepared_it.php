<?php

declare(strict_types=1);

use App\Models\LegalFiling;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whoever opened a return, wrote in it or made a document of it does not review or approve it.
 *
 * Until now the row said only who opened it. The others are taken from the documents and from the
 * trail, as far back as the trail goes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_filings', static function (Blueprint $table): void {
            // User ids. A closed account stays here as it stays on the trail.
            $table->jsonb('prepared_by')->default('[]');
        });

        DB::statement("alter table legal_filings add constraint legal_filings_prepared_by_a_list_of_people check (jsonb_typeof(prepared_by) = 'array')");

        DB::statement(<<<'SQL'
            update legal_filings
            set prepared_by = coalesce((
                select jsonb_agg(distinct hands.who order by hands.who)
                from (
                    select legal_filings.created_by as who
                    union all
                    select made.created_by from legal_filing_artifacts made where made.legal_filing_id = legal_filings.id
                    union all
                    select wrote.user_id from audit_logs wrote
                    where wrote.subject_type = ? and wrote.subject_id = legal_filings.id::text
                        and wrote.action in ('legal.filing_answered', 'legal.filing_form_changed')
                ) hands
                where hands.who is not null
            ), '[]'::jsonb)
        SQL, [LegalFiling::class]);
    }

    public function down(): void
    {
        Schema::table('legal_filings', static function (Blueprint $table): void {
            $table->dropColumn('prepared_by');
        });
    }
};
