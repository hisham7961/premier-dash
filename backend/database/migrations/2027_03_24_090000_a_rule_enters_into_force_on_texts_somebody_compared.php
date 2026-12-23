<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A rule enters into force on texts somebody compared with the official original, and nothing that is
 * in force today is switched off by asking for it.
 *
 * Every comparison is kept: which words, with what, on which day, by whom and how it came out. Where a
 * source is not an authority's own, the official place is named, because "compared" says nothing
 * without it. An accepted text stays as frozen as it was. How far it was checked is the one thing that
 * still moves on it, and only behind such a comparison.
 */
return new class extends Migration
{
    /** The trust of a source whose own publication is the original. */
    private const AUTHORITATIVE = "'official', 'semi_official'";

    public function up(): void
    {
        Schema::create('legal_text_comparisons', function (Blueprint $table): void {
            $table->id();
            // Goes with a text recorded by mistake, and only with it. The trigger refuses the rest.
            $table->foreignId('legal_source_version_id')->constrained('legal_source_versions')->cascadeOnDelete();
            // The words that were compared, so that a comparison of other words proves nothing of these.
            $table->char('content_digest', 64);
            $table->string('outcome', 16);
            // Where the original stands: a gazette and its number, or the authority's own page.
            $table->string('compared_with', 500)->nullable();
            $table->string('compared_with_url', 2048)->nullable();
            $table->date('compared_on');
            $table->foreignId('compared_by')->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['legal_source_version_id', 'id'], 'legal_text_comparisons_by_text');
            $table->index('compared_by');
        });

        foreach ([
            'outcome_known' => "outcome IN ('same', 'differs')",
            'digest_is_hex' => "content_digest ~ '^[0-9a-f]{64}$'",
            'a_place_is_named' => "compared_with IS NULL OR btrim(compared_with) <> ''",
            'an_address_belongs_to_a_place' => 'compared_with_url IS NULL OR compared_with IS NOT NULL',
            'what_differs_is_said' => "outcome <> 'differs' OR btrim(COALESCE(note, '')) <> ''",
            // One day of room, because the day is the reader's own and the clock is the server's.
            'the_day_has_come' => "compared_on <= (created_at AT TIME ZONE 'UTC')::date + 1",
        ] as $name => $rule) {
            DB::statement("ALTER TABLE legal_text_comparisons ADD CONSTRAINT legal_text_comparisons_{$name} CHECK ({$rule})");
        }

        $this->keepWhatWasCompared();
        $this->sayWhenATextIsVerified();
        $this->freezeVersions(true);
        $this->askBeforeARuleIsPutInForce(true);
        $this->askBeforeAPackIsPublished();
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS country_pack_versions_rest_on_compared_texts ON country_pack_versions');
        DB::statement('DROP FUNCTION IF EXISTS premier_pack_version_rests_on_compared_texts()');
        $this->askBeforeARuleIsPutInForce(false);
        $this->freezeVersions(false);
        DB::statement('DROP FUNCTION IF EXISTS premier_text_is_verified(bigint)');
        Schema::dropIfExists('legal_text_comparisons');
        DB::statement('DROP FUNCTION IF EXISTS premier_text_comparison_is_kept()');
    }

    private function keepWhatWasCompared(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_text_comparison_is_kept() returns trigger as $$
            begin
                if TG_OP = 'DELETE'
                    and not exists (select 1 from legal_source_versions where id = OLD.legal_source_version_id) then
                    return OLD;
                end if;

                raise exception 'Comparison % says what somebody read on a day. It is never changed or deleted; compare the text again.', OLD.id;
            end;
            $$ language plpgsql;
        SQL);
        DB::statement(<<<'SQL'
            create trigger legal_text_comparisons_are_kept
                before update or delete on legal_text_comparisons
                for each row execute function premier_text_comparison_is_kept()
        SQL);
    }

    /** The one definition. The registries, the lists and the triggers below all ask this. */
    private function sayWhenATextIsVerified(): void
    {
        $authoritative = self::AUTHORITATIVE;

        DB::unprepared(<<<SQL
            create or replace function premier_text_is_verified(asked bigint) returns boolean as \$\$
                select coalesce(bool_or(
                    text.verification_state = 'human_verified'
                    and (
                        source.trust_tier in ({$authoritative})
                        or exists (
                            select 1 from legal_text_comparisons as comparison
                            where comparison.legal_source_version_id = text.id
                              and comparison.content_digest = text.content_digest
                              and comparison.outcome = 'same'
                              and comparison.compared_with is not null
                        )
                    )
                ), false)
                from legal_source_versions as text
                join legal_sources as source on source.id = text.legal_source_id
                where text.id = asked
            \$\$ language sql stable;
        SQL);
    }

    private function freezeVersions(bool $aComparisonMovesHowFarItWasChecked): void
    {
        $checked = $aComparisonMovesHowFarItWasChecked
            ? <<<'SQL'
                IF NEW.verification_state IS DISTINCT FROM OLD.verification_state
                    OR NEW.confidence IS DISTINCT FROM OLD.confidence
                THEN
                    SELECT comparison.outcome INTO latest
                    FROM legal_text_comparisons AS comparison
                    WHERE comparison.legal_source_version_id = OLD.id
                      AND comparison.content_digest = OLD.content_digest
                    ORDER BY comparison.id DESC
                    LIMIT 1;

                    IF latest IS NULL OR NEW.confidence IS NOT NULL
                        OR NEW.verification_state <> (CASE latest WHEN 'same' THEN 'human_verified' ELSE 'disputed' END)
                    THEN
                        RAISE EXCEPTION
                            'legal_source_versions row % is accepted, and how far it was checked moves only '
                            'behind a comparison with the original', OLD.id
                            USING ERRCODE = 'integrity_constraint_violation';
                    END IF;
                END IF;
            SQL
            : <<<'SQL'
                IF NEW.verification_state IS DISTINCT FROM OLD.verification_state
                    OR NEW.confidence IS DISTINCT FROM OLD.confidence
                THEN
                    RAISE EXCEPTION
                        'legal_source_versions row % is accepted and its content cannot be changed; '
                        'record a new version that supersedes it', OLD.id
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;
            SQL;

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION premier_legal_source_version_is_immutable() RETURNS trigger AS \$\$
            DECLARE
                latest text;
            BEGIN
                IF NEW.legal_source_id IS DISTINCT FROM OLD.legal_source_id
                    OR NEW.version_label IS DISTINCT FROM OLD.version_label
                    OR NEW.document_identifier IS DISTINCT FROM OLD.document_identifier
                    OR NEW.article_section IS DISTINCT FROM OLD.article_section
                    OR NEW.original_text IS DISTINCT FROM OLD.original_text
                    OR NEW.evidence_reference IS DISTINCT FROM OLD.evidence_reference
                    OR NEW.content_digest IS DISTINCT FROM OLD.content_digest
                    OR NEW.normalised_digest IS DISTINCT FROM OLD.normalised_digest
                    OR NEW.original_language IS DISTINCT FROM OLD.original_language
                    OR NEW.translation IS DISTINCT FROM OLD.translation
                    OR NEW.translation_language IS DISTINCT FROM OLD.translation_language
                    OR NEW.interpretation IS DISTINCT FROM OLD.interpretation
                    OR NEW.published_on IS DISTINCT FROM OLD.published_on
                    OR NEW.effective_from IS DISTINCT FROM OLD.effective_from
                    OR NEW.effective_to IS DISTINCT FROM OLD.effective_to
                    OR NEW.retrieved_at IS DISTINCT FROM OLD.retrieved_at
                    OR NEW.applicability_note IS DISTINCT FROM OLD.applicability_note
                    OR NEW.exceptions_note IS DISTINCT FROM OLD.exceptions_note
                    OR NEW.reviewed_by IS DISTINCT FROM OLD.reviewed_by
                    OR NEW.reviewed_at IS DISTINCT FROM OLD.reviewed_at
                    OR NEW.supersedes_id IS DISTINCT FROM OLD.supersedes_id
                    OR NEW.change_kind IS DISTINCT FROM OLD.change_kind
                    OR NEW.approval_id IS DISTINCT FROM OLD.approval_id
                    OR NEW.recorded_by IS DISTINCT FROM OLD.recorded_by
                    OR NEW.recorded_at IS DISTINCT FROM OLD.recorded_at
                    OR NEW.legal_source_text_id IS DISTINCT FROM OLD.legal_source_text_id
                    OR NEW.text_came_from IS DISTINCT FROM OLD.text_came_from
                THEN
                    RAISE EXCEPTION
                        'legal_source_versions row % is accepted and its content cannot be changed; '
                        'record a new version that supersedes it', OLD.id
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

            {$checked}

                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;
        SQL);
    }

    /** Asked on the way in and never again, so what was in force before anybody asked stays in force. */
    private function askBeforeARuleIsPutInForce(bool $aboutItsTexts): void
    {
        $compared = $aboutItsTexts
            ? <<<'SQL'
                entering := TG_OP = 'INSERT';

                if TG_OP = 'UPDATE' then
                    entering := OLD.status is distinct from 'active';
                end if;

                if entering then
                    select s.legal_source_version_id into unread
                    from legal_rule_version_sources s
                    join legal_source_versions v on v.id = s.legal_source_version_id
                    where s.legal_rule_version_id = NEW.id
                      and v.status in ('accepted', 'superseded')
                      and not premier_text_is_verified(v.id)
                    order by s.legal_source_version_id
                    limit 1;

                    if unread is not null then
                        raise exception 'Rule version % cannot be activated: nobody has compared text % with the official original, or the place it was compared with is not named.', NEW.id, unread;
                    end if;
                end if;
            SQL
            : '';

        DB::unprepared(<<<SQL
            create or replace function premier_rule_version_cites_its_source() returns trigger as \$\$
            declare
                synthetic boolean;
                citations integer;
                accepted integer;
                entering boolean;
                unread bigint;
            begin
                select p.test_only into synthetic
                from legal_rules r
                join country_packs p on p.id = r.country_pack_id
                where r.id = NEW.legal_rule_id;

                -- A synthetic rule cites nothing by definition: a pack made for trying things out is
                -- how this platform is exercised without inventing a statute to cite.
                if synthetic then
                    return NEW;
                end if;

                select count(*) into citations
                from legal_rule_version_sources
                where legal_rule_version_id = NEW.id;

                if citations = 0 then
                    raise exception 'Rule version % cannot be activated: it cites no source. A statutory figure computed from an uncited rule is an assertion, not a calculation.', NEW.id;
                end if;

                select count(*) into accepted
                from legal_rule_version_sources s
                join legal_source_versions v on v.id = s.legal_source_version_id
                where s.legal_rule_version_id = NEW.id
                  and v.status in ('accepted', 'superseded');

                if accepted = 0 then
                    raise exception 'Rule version % cannot be activated: every source it cites is still a draft, under review, rejected or withdrawn. A rule may only rest on a text somebody accepted.', NEW.id;
                end if;

            {$compared}

                return NEW;
            end;
            \$\$ language plpgsql;
        SQL);
    }

    /** A rule approved before this was asked waits in its pack, and is asked for when the pack is published. */
    private function askBeforeAPackIsPublished(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_pack_version_rests_on_compared_texts() returns trigger as $$
            declare
                synthetic boolean;
                unread bigint;
            begin
                if TG_OP = 'UPDATE' then
                    if OLD.status = 'active' then
                        return NEW;
                    end if;
                end if;

                select test_only into synthetic from country_packs where id = NEW.country_pack_id;

                if synthetic then
                    return NEW;
                end if;

                select r.id into unread
                from legal_rule_versions r
                join legal_rule_version_sources s on s.legal_rule_version_id = r.id
                join legal_source_versions v on v.id = s.legal_source_version_id
                where r.country_pack_version_id = NEW.id
                  and r.status = 'active'
                  and v.status in ('accepted', 'superseded')
                  and not premier_text_is_verified(v.id)
                order by r.id
                limit 1;

                if unread is not null then
                    raise exception 'Pack version % cannot be published: rule version % rests on a text nobody has compared with the official original.', NEW.id, unread;
                end if;

                return NEW;
            end;
            $$ language plpgsql;
        SQL);
        DB::statement(<<<'SQL'
            create trigger country_pack_versions_rest_on_compared_texts
                before insert or update on country_pack_versions
                for each row
                when (NEW.status = 'active')
                execute function premier_pack_version_rests_on_compared_texts()
        SQL);
    }
};
