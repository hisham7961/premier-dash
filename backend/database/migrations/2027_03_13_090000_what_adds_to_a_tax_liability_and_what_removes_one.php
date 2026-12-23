<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an authority added to a tax of one period, and how a liability left without being paid.
 *
 * A payment has its own register. This is for the rest: an assessment, a penalty, and a liability that
 * was reversed, cancelled or resolved in some other documented way. There is no other door by which an
 * amount somebody owes can stop being shown.
 *
 * Anything that sets or lowers what is owed names the paper that says so and stands only once somebody
 * else has approved it, and so does taking back something that added to it. The database holds a row to
 * both, so that no code written later can forget.
 */
return new class extends Migration
{
    private const TAXES = "'corporate_income', 'sales_tax', 'vat', 'gst', 'withholding', 'digital_services', 'customs', 'payroll'";

    public function up(): void
    {
        Schema::create('legal_tax_liability_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->restrictOnDelete();
            $table->string('tax_domain', 32);
            $table->date('period_from');
            $table->date('period_to');
            $table->string('kind', 16);
            $table->decimal('amount', 20, 6);
            $table->char('currency_code', 3);
            // The day it happened, which is the day it counts from. When it was written down is beside it.
            $table->date('happened_on');
            // By when an assessment or a penalty has to be paid, where the paper says.
            $table->date('due_on')->nullable();
            $table->string('reference', 160)->nullable();
            $table->text('reason');
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('correspondence_id')->nullable();
            $table->string('state', 12);
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            // A penalty or an assessment that was a mistake is taken back on a second approval.
            $table->foreignId('take_back_approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');
            $table->timestampTz('decided_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->text('withdrawal_reason')->nullable();
            $table->timestampsTz();

            // A paper is the entity's own, or it is no evidence of this.
            $table->foreign(['document_id', 'legal_entity_id'], 'legal_tax_liability_events_document_id_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents')->noActionOnDelete();
            $table->foreign(['correspondence_id', 'legal_entity_id'], 'legal_tax_liability_events_correspondence_id_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_correspondence')->noActionOnDelete();
            $table->index(['legal_entity_id', 'company_id', 'period_from'], 'legal_tax_liability_events_period_idx');
            $table->index('approval_id', 'legal_tax_liability_events_approval_idx');
        });

        DB::statement('alter table legal_tax_liability_events
            add constraint legal_tax_liability_events_tax_known check (tax_domain in ('.self::TAXES.")),
            add constraint legal_tax_liability_events_period_runs_forwards check (period_to >= period_from),
            add constraint legal_tax_liability_events_amount_is_something check (amount > 0),
            add constraint legal_tax_liability_events_kind_known check (kind in ('assessed', 'penalty', 'reversed', 'cancelled', 'resolved')),
            add constraint legal_tax_liability_events_state_known check (state in ('waiting', 'stands', 'refused', 'taken_back')),
            add constraint legal_tax_liability_events_says_why check (btrim(reason) <> ''),
            add constraint legal_tax_liability_events_an_exit_has_its_paper
                check (kind = 'penalty' or document_id is not null or correspondence_id is not null),
            add constraint legal_tax_liability_events_only_a_debt_falls_due
                check (due_on is null or kind in ('assessed', 'penalty')),
            add constraint legal_tax_liability_events_withdrawal_says_why
                check ((withdrawn_at is null) = (withdrawal_reason is null) and (withdrawn_at is null) = (state <> 'taken_back'))");

        // The same paper written down twice would take the amount off twice.
        DB::statement(<<<'SQL'
            create unique index legal_tax_liability_events_once on legal_tax_liability_events
                (company_id, jurisdiction_id, tax_domain, period_from, period_to, kind, happened_on, amount, currency_code,
                 coalesce(document_id, 0), coalesce(correspondence_id, 0), lower(btrim(coalesce(reference, ''))))
                where state in ('waiting', 'stands')
        SQL);

        $this->guards();
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_tax_liability_events');
        DB::unprepared('drop function if exists premier_tax_liability_event_is_kept()');
        DB::unprepared('drop function if exists premier_tax_liability_event_is_approved()');
    }

    private function guards(): void
    {
        // What happened stays as it was written. Where it stands moves one way, and nobody deletes one.
        DB::unprepared(<<<'SQL'
            create or replace function premier_tax_liability_event_is_kept() returns trigger as $$
            declare
                once text[] := array['approval_id', 'decided_at', 'withdrawn_at', 'withdrawal_reason'];
                free text[] := array['state', 'take_back_approval_id', 'recorded_by', 'withdrawn_by', 'updated_at'];
                was jsonb := to_jsonb(old);
                now_is jsonb := to_jsonb(new);
                field text;
            begin
                for field in select jsonb_object_keys(now_is) loop
                    if field = any(free) or was->field is not distinct from now_is->field then
                        continue;
                    end if;

                    if field = any(once) and was->field = 'null'::jsonb then
                        continue;
                    end if;

                    raise exception 'what happened to a tax liability is kept as it was recorded: % cannot change', field
                        using errcode = 'check_violation';
                end loop;

                if new.state <> old.state and not (
                    (old.state = 'waiting' and new.state in ('stands', 'refused', 'taken_back'))
                    or (old.state = 'stands' and new.state = 'taken_back')
                ) then
                    raise exception 'an event on a tax liability cannot go from % to %', old.state, new.state
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql
        SQL);
        DB::unprepared('create trigger legal_tax_liability_events_is_kept before update on legal_tax_liability_events
            for each row execute function premier_tax_liability_event_is_kept()');

        // Only a penalty stands on one person's word: it adds to what is owed. Everything else stands on
        // an approval of exactly this event at exactly this amount, given by somebody else. The same goes
        // for taking back what added to it, or a mistake admitted by one person would be the way out.
        DB::unprepared(<<<'SQL'
            create or replace function premier_tax_liability_event_is_approved() returns trigger as $$
            declare
                leaves boolean := new.state = 'taken_back';
            begin
                if not exists (
                    select 1 from approvals a
                    where a.id = case when leaves then new.take_back_approval_id else new.approval_id end
                      and a.operation = 'legal.tax_liability.resolve'
                      and a.status = 'approved'
                      and a.company_id = new.company_id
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
            $$ language plpgsql
        SQL);
        DB::unprepared("create trigger legal_tax_liability_events_starts_approved before insert on legal_tax_liability_events
            for each row when (new.state <> 'waiting' and new.kind <> 'penalty')
            execute function premier_tax_liability_event_is_approved()");
        DB::unprepared("create trigger legal_tax_liability_events_is_approved before update of state on legal_tax_liability_events
            for each row when (
                (new.state = 'stands' and old.state <> 'stands' and new.kind <> 'penalty')
                or (new.state = 'taken_back' and old.state = 'stands' and new.kind in ('penalty', 'assessed'))
            )
            execute function premier_tax_liability_event_is_approved()");
    }
};
