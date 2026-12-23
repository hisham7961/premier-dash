<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A close, a return, a tax payment and what is worked out for one of them can be of the own books of
 * a company that is not on Odoo.
 *
 * Such a row names no company. A close and a calculation had no other owner, so they name the legal
 * entity instead and exactly one of the two: a row that names neither belongs to nobody, and the
 * database refuses it. The other tables always named the entity, and now need no company beside it.
 *
 * A part of a record is of the same books as the record. The keys that say so carry the company and
 * are not asked where it is empty, so each gets a second one that carries the entity.
 *
 * Going back leaves all of this where a record of an entity's own books is there, so every statement here
 * can also run over what stayed.
 */
return new class extends Migration
{
    /** Everything a close is made of, each hanging from its period. */
    private const PARTS_OF_A_CLOSE = ['versions', 'checklist_items', 'blockers', 'documents', 'exceptions', 'explanations', 'packages'];

    /** Records that always name their entity, and now need no company beside it. */
    private const OF_AN_ENTITY = [
        'legal_filings', 'legal_filing_artifacts', 'legal_filing_submissions', 'legal_tax_payments',
        'legal_tax_liability_events', 'legal_tax_refund_claims', 'legal_tax_refund_steps', 'legal_tax_adjustments',
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            alter table legal_closing_periods
                drop constraint if exists legal_closing_periods_of_one_book,
                drop constraint if exists legal_closing_periods_id_entity_unique cascade;

            alter table legal_closing_periods
                alter column company_id drop not null,
                add column if not exists legal_entity_id bigint references legal_entities (id) on delete restrict,
                add constraint legal_closing_periods_of_one_book check (num_nonnulls(company_id, legal_entity_id) = 1),
                add constraint legal_closing_periods_id_entity_unique unique (id, legal_entity_id);

            create unique index if not exists legal_closing_periods_own_span on legal_closing_periods (legal_entity_id, scope, period_start) where company_id is null;
            create index if not exists legal_closing_periods_own_status on legal_closing_periods (legal_entity_id, status) where company_id is null;

            alter table calculation_artifacts
                drop constraint if exists calculation_artifacts_of_one_book,
                alter column company_id drop not null,
                add column if not exists legal_entity_id bigint references legal_entities (id) on delete cascade,
                add constraint calculation_artifacts_of_one_book check (num_nonnulls(company_id, legal_entity_id) = 1);

            create unique index if not exists calculation_artifacts_own_one_per_answer on calculation_artifacts (legal_entity_id, artifact_key, payload_digest) where company_id is null;
            create index if not exists calculation_artifacts_own_subject on calculation_artifacts (legal_entity_id, subject, id) where company_id is null;
            SQL);

        foreach (self::PARTS_OF_A_CLOSE as $part) {
            $table = 'legal_closing_'.$part;

            DB::unprepared(<<<SQL
                alter table {$table}
                    drop constraint if exists {$table}_of_one_book,
                    drop constraint if exists {$table}_own_period_foreign,
                    alter column company_id drop not null,
                    add column if not exists legal_entity_id bigint,
                    add constraint {$table}_of_one_book check (num_nonnulls(company_id, legal_entity_id) = 1),
                    add constraint {$table}_own_period_foreign foreign key (closing_period_id, legal_entity_id)
                        references legal_closing_periods (id, legal_entity_id) on delete cascade;

                create index if not exists {$table}_own_period on {$table} (legal_entity_id, closing_period_id) where company_id is null;
                SQL);
        }

        foreach (self::OF_AN_ENTITY as $table) {
            DB::unprepared("alter table {$table} alter column company_id drop not null");
        }

        DB::unprepared(<<<'SQL'
            alter table legal_filings
                drop constraint if exists legal_filings_id_entity_unique cascade,
                add constraint legal_filings_id_entity_unique unique (id, legal_entity_id),
                drop constraint legal_filings_one_row_per_version,
                add constraint legal_filings_one_row_per_version unique nulls not distinct (legal_obligation_id, company_id, period_from, period_to, version);

            alter table legal_filing_artifacts add constraint legal_filing_artifacts_own_filing_foreign
                foreign key (legal_filing_id, legal_entity_id) references legal_filings (id, legal_entity_id) on delete cascade;
            alter table legal_filing_submissions add constraint legal_filing_submissions_own_filing_foreign
                foreign key (legal_filing_id, legal_entity_id) references legal_filings (id, legal_entity_id) on delete cascade;

            alter table legal_tax_refund_claims
                drop constraint if exists legal_tax_refund_claims_id_entity_unique cascade,
                add constraint legal_tax_refund_claims_id_entity_unique unique (id, legal_entity_id);
            alter table legal_tax_refund_steps add constraint legal_tax_refund_steps_own_claim_foreign
                foreign key (claim_id, legal_entity_id) references legal_tax_refund_claims (id, legal_entity_id) on delete cascade;

            create unique index if not exists legal_tax_payments_once_in_own_books on legal_tax_payments
                (legal_entity_id, jurisdiction_id, tax_domain, period_from, period_to, lower(btrim(reference)), paid_on, amount, currency_code)
                where withdrawn_at is null and company_id is null;
            create unique index if not exists legal_tax_liability_events_once_in_own_books on legal_tax_liability_events
                (legal_entity_id, jurisdiction_id, tax_domain, period_from, period_to, kind, happened_on, amount, currency_code,
                 coalesce(document_id, 0::bigint), coalesce(correspondence_id, 0::bigint), lower(btrim(coalesce(reference, ''))))
                where state in ('waiting', 'stands') and company_id is null;

            -- The entity key above lets a part name no company under a record that names one.
            create or replace function premier_a_part_is_of_the_same_books() returns trigger language plpgsql as $$
                declare
                    company bigint;
                begin
                    execute format('select company_id from %I where id = ($1).%I', tg_argv[0], tg_argv[1]) into company using new;

                    if company is not null then
                        raise exception 'row % of % names no company, and what it belongs to does', new.id, tg_table_name
                            using errcode = 'foreign_key_violation';
                    end if;

                    return new;
                end;
            $$;

            create or replace trigger legal_filing_artifacts_same_books before insert or update of company_id on legal_filing_artifacts
                for each row when (new.company_id is null) execute function premier_a_part_is_of_the_same_books('legal_filings', 'legal_filing_id');
            create or replace trigger legal_filing_submissions_same_books before insert or update of company_id on legal_filing_submissions
                for each row when (new.company_id is null) execute function premier_a_part_is_of_the_same_books('legal_filings', 'legal_filing_id');
            create or replace trigger legal_tax_refund_steps_same_books before insert or update of company_id on legal_tax_refund_steps
                for each row when (new.company_id is null) execute function premier_a_part_is_of_the_same_books('legal_tax_refund_claims', 'claim_id');
            SQL);

        $this->askTheApprovalAt('(a.company_id is not distinct from new.company_id and (new.company_id is not null or a.legal_entity_id = new.legal_entity_id))');
    }

    public function down(): void
    {
        // A record of an entity's own books has no company to go back to, and going back is not worth losing
        // one. Refusing would leave the schema half way back, so where there is one all of this stays. It goes
        // with the tables where those are taken back as well.
        foreach ([...self::OF_AN_ENTITY, 'legal_closing_periods', 'calculation_artifacts', ...array_map(static fn (string $part): string => 'legal_closing_'.$part, self::PARTS_OF_A_CLOSE)] as $table) {
            if (DB::table($table)->whereNull('company_id')->exists()) {
                return;
            }
        }

        $this->askTheApprovalAt('a.company_id = new.company_id');

        DB::unprepared(<<<'SQL'
            drop trigger legal_filing_artifacts_same_books on legal_filing_artifacts;
            drop trigger legal_filing_submissions_same_books on legal_filing_submissions;
            drop trigger legal_tax_refund_steps_same_books on legal_tax_refund_steps;
            drop function premier_a_part_is_of_the_same_books();
            drop index legal_tax_payments_once_in_own_books;
            drop index legal_tax_liability_events_once_in_own_books;
            alter table legal_tax_refund_steps drop constraint legal_tax_refund_steps_own_claim_foreign;
            alter table legal_tax_refund_claims drop constraint legal_tax_refund_claims_id_entity_unique;
            alter table legal_filing_submissions drop constraint legal_filing_submissions_own_filing_foreign;
            alter table legal_filing_artifacts drop constraint legal_filing_artifacts_own_filing_foreign;
            alter table legal_filings
                drop constraint legal_filings_id_entity_unique,
                drop constraint legal_filings_one_row_per_version,
                add constraint legal_filings_one_row_per_version unique (legal_obligation_id, company_id, period_from, period_to, version);
            SQL);

        foreach (self::PARTS_OF_A_CLOSE as $part) {
            DB::unprepared("alter table legal_closing_{$part} drop column legal_entity_id, alter column company_id set not null");
        }

        DB::unprepared(<<<'SQL'
            alter table calculation_artifacts drop column legal_entity_id, alter column company_id set not null;
            alter table legal_closing_periods drop column legal_entity_id, alter column company_id set not null;
            SQL);

        foreach (self::OF_AN_ENTITY as $table) {
            DB::unprepared("alter table {$table} alter column company_id set not null");
        }
    }

    /** The same question as before, asked at the company or at the entity the event is of. */
    private function askTheApprovalAt(string $whose): void
    {
        DB::unprepared(<<<SQL
            create or replace function premier_tax_liability_event_is_approved() returns trigger language plpgsql as \$\$
                declare
                    leaves boolean := new.state = 'taken_back';
                begin
                    if not exists (
                        select 1 from approvals a
                        where a.id = case when leaves then new.take_back_approval_id else new.approval_id end
                          and a.operation = 'legal.tax_liability.resolve'
                          and a.status = 'approved'
                          and {$whose}
                          and a.requested_by is distinct from a.decided_by
                          and a.payload->>'act' = case when leaves then 'take_back' else 'record' end
                          and a.payload->>'event_id' = new.id::text
                          and (a.payload->>'amount')::numeric = new.amount
                          and a.payload->>'currency' = new.currency_code
                          and a.payload->>'kind' = new.kind
                    ) then
                        raise exception 'a tax liability is changed only by an approved event (event %)', new.id
                            using errcode = 'check_violation';
                    end if;

                    return new;
                end;
            \$\$;
            SQL);
    }
};
