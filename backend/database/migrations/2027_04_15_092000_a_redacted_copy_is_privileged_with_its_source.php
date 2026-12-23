<?php

declare(strict_types=1);

use App\Models\LegalDocument;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A redacted copy is privileged for as long as nobody lifted it, whenever its source was marked.
 *
 * Those made from a paper that was marked later are marked here with its reason, day and hand, as the ones
 * made afterwards were. One that somebody lifted after its source was marked stays as they left it, and so
 * does what was made from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $lifted = <<<'SQL'
            select 1 from audit_logs act
            where act.action = 'legal.document.privilege_lifted' and act.subject_type = ?
                and act.context -> 'versions' @> to_jsonb(copy.id) and act.created_at at time zone 'UTC' >= source.privileged_at
        SQL;

        $marked = array_column(DB::select(<<<SQL
            with recursive with_its_source (id, privileged_at, privileged_by, privilege_reason, privileged_for_case_id) as (
                select copy.id, source.privileged_at, source.privileged_by, source.privilege_reason, source.privileged_for_case_id
                from legal_documents copy
                join legal_documents source on source.id = copy.redacted_from_id
                where source.privileged_at is not null and copy.privileged_at is null and not exists ({$lifted})
                union
                select copy.id, source.privileged_at, source.privileged_by, source.privilege_reason, source.privileged_for_case_id
                from legal_documents copy
                join with_its_source source on source.id in (copy.redacted_from_id, copy.supersedes_id, copy.superseded_by_id)
                where copy.privileged_at is null and not exists ({$lifted})
            )
            update legal_documents paper
            set privileged_at = found.privileged_at, privileged_by = found.privileged_by,
                privilege_reason = found.privilege_reason, privileged_for_case_id = found.privileged_for_case_id
            from (select distinct on (id) * from with_its_source order by id, privileged_at) found
            where paper.id = found.id
            returning paper.id
        SQL, [LegalDocument::class, LegalDocument::class]), 'id');

        foreach (array_chunk($marked, 1000) as $papers) {
            // What was read of it for a letter, and the notices of the day it ends, are for the same readers.
            $letters = static fn () => DB::table('legal_correspondence')->whereIn('legal_document_id', $papers);
            DB::table('legal_correspondence_requirements')->whereIn('legal_correspondence_id', $letters()->select('id'))
                ->whereNotNull('quote')->update(['quote' => null]);
            $letters()->whereNotNull('requested_action_confidence')->whereNull('requested_action_reviewed_at')
                ->update(['requested_action' => null, 'requested_action_citation' => null, 'requested_action_confidence' => null]);
            DB::table('notifications')->where('data->kind', 'document')->whereIn('data->record_id', array_map(strval(...), $papers))
                ->update(['also_requires' => json_encode(['legal.view_privileged'], JSON_THROW_ON_ERROR)]);
        }
    }

    /** Which of them were marked here is not told apart afterwards, and a paper is not opened by going back. */
    public function down(): void {}
};
