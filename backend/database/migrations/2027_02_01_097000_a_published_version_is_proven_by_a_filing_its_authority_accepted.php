<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day an authority first accepted something made with a version of its form or its taxonomy.
 *
 * Only a day. Whose filing it was stays with the filing, because these tables are public knowledge.
 */
return new class extends Migration
{
    private const TABLES = ['legal_form_definitions', 'legal_taxonomies'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->date('proven_on')->nullable();
            });

            DB::statement("alter table {$name} add constraint {$name}_a_draft_is_not_proven check (proven_on is null or status <> 'draft')");
        }

        // What was accepted before there was anywhere to say so.
        DB::statement(<<<'SQL'
            update legal_form_definitions f
            set proven_on = accepted.first_on
            from (
                select g.form_definition_id, min(s.outcome_on) as first_on
                from legal_filing_submissions s
                join legal_filing_artifacts a on a.id = s.artifact_id
                join legal_filings g on g.id = s.legal_filing_id
                where s.outcome = 'accepted' and s.outcome_source = 'authority_evidence' and a.kind = 'form'
                group by g.form_definition_id
            ) accepted
            where accepted.form_definition_id = f.id and f.status <> 'draft'
        SQL);
        DB::statement(<<<'SQL'
            update legal_taxonomies t
            set proven_on = accepted.first_on
            from (
                select a.taxonomy_id, min(s.outcome_on) as first_on
                from legal_filing_submissions s
                join legal_filing_artifacts a on a.id = s.artifact_id
                where s.outcome = 'accepted' and s.outcome_source = 'authority_evidence' and a.validation ->> 'outcome' = 'valid'
                group by a.taxonomy_id
            ) accepted
            where accepted.taxonomy_id = t.id and t.status <> 'draft'
        SQL);
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            DB::statement("alter table {$name} drop constraint if exists {$name}_a_draft_is_not_proven");
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropColumn('proven_on');
            });
        }
    }
};
