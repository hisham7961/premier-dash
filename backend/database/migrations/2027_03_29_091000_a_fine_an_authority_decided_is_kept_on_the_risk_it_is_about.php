<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an authority decided about a fine: how much, on which day, by which paper.
 *
 * One row is one decision, and its amount is all of what is asked for from that day on. The risk carries
 * the amount that stands. What the risk said before, an estimate or an earlier decision, is on the row,
 * so that an estimate can still be read as the estimate it was.
 *
 * A fine on a tax is owed on the register of that tax. The row names the event there, so that one fine
 * is never two amounts. Any other fine is owed here, and what was paid of it is a cost that names it.
 *
 * Anything that lowers what is asked for waits for a second person, as it does on a tax.
 */
return new class extends Migration
{
    private const KEPT = ['legal_risk_fines', 'legal_risk_changes', 'legal_case_changes'];

    public function up(): void
    {
        Schema::table('legal_tax_liability_events', function (Blueprint $table): void {
            $table->unique(['id', 'legal_entity_id'], 'legal_tax_liability_events_of_entity');
        });

        Schema::create('legal_risk_fines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_risk_id');
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            // The case whose decision it was, where there was one.
            $table->unsignedBigInteger('legal_case_id')->nullable();
            // Nought is a fine nobody asks for any more.
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->date('decided_on');
            // By when it has to be paid, where the paper says.
            $table->date('due_on')->nullable();
            $table->string('reference', 160)->nullable();
            $table->text('reason');
            // A paper on file, a letter on file, or one named by whoever holds it.
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('correspondence_id')->nullable();
            $table->string('paper', 255)->nullable();
            $table->jsonb('was');
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->boolean('lowers')->default(false);
            $table->boolean('on_tax_register')->default(false);
            $table->unsignedBigInteger('legal_tax_liability_event_id')->nullable()->unique();
            $table->string('state', 12);
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id'], 'legal_risk_fines_of_entity');
            $table->foreign(['legal_risk_id', 'legal_entity_id'], 'legal_risk_fines_risk_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_risks')->cascadeOnDelete();
            $table->foreign(['legal_case_id', 'legal_entity_id'], 'legal_risk_fines_case_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_cases')->noActionOnDelete();
            $table->foreign(['document_id', 'legal_entity_id'], 'legal_risk_fines_document_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents')->noActionOnDelete();
            $table->foreign(['correspondence_id', 'legal_entity_id'], 'legal_risk_fines_correspondence_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_correspondence')->noActionOnDelete();
            $table->foreign(['legal_tax_liability_event_id', 'legal_entity_id'], 'legal_risk_fines_event_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_tax_liability_events')->noActionOnDelete();
            $table->index(['legal_risk_id', 'id'], 'legal_risk_fines_by_risk');
            $table->index('legal_case_id', 'legal_risk_fines_by_case');
        });

        Schema::table('legal_risk_fines', function (Blueprint $table): void {
            $table->foreign(['replaces_id', 'legal_entity_id'], 'legal_risk_fines_replaces_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_risk_fines')->noActionOnDelete();
        });

        DB::statement("alter table legal_risk_fines
            add constraint legal_risk_fines_amount_is_not_below_nought check (amount >= 0),
            add constraint legal_risk_fines_nought_is_a_later_decision check (amount > 0 or lowers),
            add constraint legal_risk_fines_state_known check (state in ('waiting', 'stands', 'replaced', 'refused', 'taken_back')),
            add constraint legal_risk_fines_says_why check (btrim(reason) <> ''),
            add constraint legal_risk_fines_has_its_paper
                check (document_id is not null or correspondence_id is not null or btrim(coalesce(paper, '')) <> ''),
            add constraint legal_risk_fines_days_are_ordered check (due_on is null or due_on >= decided_on),
            add constraint legal_risk_fines_an_event_is_on_the_register check (legal_tax_liability_event_id is null or on_tax_register),
            add constraint legal_risk_fines_says_what_was check (jsonb_typeof(was) = 'object')");

        // One amount at a time is what is asked for, and one change of it at a time is waited for.
        DB::statement("create unique index legal_risk_fines_one_stands on legal_risk_fines (legal_risk_id) where state = 'stands'");
        DB::statement("create unique index legal_risk_fines_one_waits on legal_risk_fines (legal_risk_id) where state = 'waiting'");

        // An imposed amount is converted at the rate of the day it was decided.
        Schema::table('legal_risks', function (Blueprint $table): void {
            $table->date('penalty_imposed_on')->nullable();
        });
        DB::statement("alter table legal_risks add constraint legal_risks_only_an_imposed_penalty_has_its_day
            check (penalty_imposed_on is null or penalty_basis = 'actual')");

        // What was paid of it, on the one register of what the law cost.
        Schema::table('legal_costs', function (Blueprint $table): void {
            $table->unsignedBigInteger('legal_risk_fine_id')->nullable();
            $table->foreign(['legal_risk_fine_id', 'legal_entity_id'], 'legal_costs_fine_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_risk_fines')->noActionOnDelete();
            $table->index('legal_risk_fine_id', 'legal_costs_by_fine');
        });
        DB::statement("alter table legal_costs add constraint legal_costs_only_a_penalty_pays_a_fine
            check (legal_risk_fine_id is null or category = 'penalty_paid')");

        $this->guards();
    }

    public function down(): void
    {
        foreach (self::KEPT as $table) {
            DB::unprepared("drop trigger if exists {$table}_stay on {$table}");
        }

        DB::statement('alter table legal_costs drop constraint if exists legal_costs_only_a_penalty_pays_a_fine');
        Schema::table('legal_costs', function (Blueprint $table): void {
            $table->dropForeign('legal_costs_fine_foreign');
            $table->dropColumn('legal_risk_fine_id');
        });

        DB::statement('alter table legal_risks drop constraint if exists legal_risks_only_an_imposed_penalty_has_its_day');
        Schema::table('legal_risks', function (Blueprint $table): void {
            $table->dropColumn('penalty_imposed_on');
        });

        Schema::dropIfExists('legal_risk_fines');
        DB::unprepared('drop function if exists premier_fine_is_kept()');
        DB::unprepared('drop function if exists premier_fine_is_lowered_by_two()');

        Schema::table('legal_tax_liability_events', function (Blueprint $table): void {
            $table->dropUnique('legal_tax_liability_events_of_entity');
        });
    }

    private function guards(): void
    {
        // What was decided stays as it was written. A decision a later one took over from stands again
        // where the later one turns out not to have been made. A fine that turns out to be on a tax goes
        // to the register of that tax, with the event it is there, and does not come back.
        DB::unprepared(<<<'SQL'
            create or replace function premier_fine_is_kept() returns trigger as $$
            declare
                once text[] := array['approval_id', 'decided_at', 'legal_tax_liability_event_id'];
                free text[] := array['state', 'recorded_by', 'updated_at'];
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

                    if field = 'on_tax_register' and new.on_tax_register and new.legal_tax_liability_event_id is not null then
                        continue;
                    end if;

                    raise exception 'what was decided about a fine is kept as it was recorded: % cannot change', field
                        using errcode = 'check_violation';
                end loop;

                if new.state <> old.state and not (
                    (old.state = 'waiting' and new.state in ('stands', 'refused', 'taken_back'))
                    or (old.state = 'stands' and new.state in ('replaced', 'taken_back'))
                    or (old.state = 'replaced' and new.state = 'stands')
                ) then
                    raise exception 'a decision about a fine cannot go from % to %', old.state, new.state
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql
        SQL);
        DB::unprepared('create trigger legal_risk_fines_is_kept before update on legal_risk_fines
            for each row execute function premier_fine_is_kept()');

        // Less is asked for only once somebody else agreed: to exactly this row, or to the event on the
        // register of the tax that this row stands for.
        DB::unprepared(<<<'SQL'
            create or replace function premier_fine_is_lowered_by_two() returns trigger as $$
            begin
                if not exists (
                    select 1 from approvals a
                    where a.id = new.approval_id
                      and a.operation = 'legal.risk_fine.lower'
                      and a.status = 'approved'
                      and a.requested_by is distinct from a.decided_by
                      and a.payload->>'fine_id' = new.id::text
                ) and not exists (
                    select 1 from legal_tax_liability_events e
                    where e.id = new.legal_tax_liability_event_id
                      and e.state = 'stands'
                      and e.kind in ('reversed', 'cancelled', 'resolved')
                ) then
                    raise exception 'a fine is lowered only when a second person agreed (row %)', new.id
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql
        SQL);
        DB::unprepared("create trigger legal_risk_fines_starts_agreed before insert on legal_risk_fines
            for each row when (new.lowers and new.state <> 'waiting') execute function premier_fine_is_lowered_by_two()");
        DB::unprepared("create trigger legal_risk_fines_is_agreed before update of state on legal_risk_fines
            for each row when (new.lowers and new.state = 'stands' and old.state <> 'stands') execute function premier_fine_is_lowered_by_two()");

        foreach (self::KEPT as $table) {
            DB::unprepared("create trigger {$table}_stay before delete on {$table}
                for each row when (pg_trigger_depth() = 0) execute function premier_a_kept_record_is_not_deleted()");
        }
    }
};
