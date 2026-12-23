<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A risk and a case are corrected while they are open, and what each said before stays readable.
 *
 * One row is one correction: which particulars it changed and from what to what, why, and who made it.
 * A sentence is named and not repeated. A case's row also carries the paper that moved a day, because
 * a hearing is put off by a court and not by whoever types the new date.
 *
 * Whoever is put in charge of either is told, so the row says when that was and who did it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_risk_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_risk_id');
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->jsonb('changes');
            $table->text('reason');
            // Read when the risk is closed: whoever took it out of what is critical does not close it.
            $table->boolean('left_critical')->default(false);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');

            $table->foreign(['legal_risk_id', 'legal_entity_id'], 'legal_risk_changes_risk_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_risks')->cascadeOnDelete();
            $table->index(['legal_risk_id', 'id'], 'legal_risk_changes_by_risk');
        });

        Schema::create('legal_case_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_case_id');
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->jsonb('changes');
            $table->text('reason');
            // What put a day off: a paper on file, a letter on file, or one named by whoever holds it.
            $table->unsignedBigInteger('document_id')->nullable();
            $table->unsignedBigInteger('correspondence_id')->nullable();
            $table->string('paper', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');

            $table->foreign(['legal_case_id', 'legal_entity_id'], 'legal_case_changes_case_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_cases')->cascadeOnDelete();
            $table->foreign(['document_id', 'legal_entity_id'], 'legal_case_changes_document_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents')->noActionOnDelete();
            $table->foreign(['correspondence_id', 'legal_entity_id'], 'legal_case_changes_correspondence_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_correspondence')->noActionOnDelete();
            $table->index(['legal_case_id', 'id'], 'legal_case_changes_by_case');
        });

        DB::statement("alter table legal_risk_changes
            add constraint legal_risk_changes_says_why check (btrim(reason) <> ''),
            add constraint legal_risk_changes_changes_something check (jsonb_typeof(changes) = 'object' and changes <> '{}'::jsonb)");

        DB::statement("alter table legal_case_changes
            add constraint legal_case_changes_says_why check (btrim(reason) <> ''),
            add constraint legal_case_changes_changes_something check (jsonb_typeof(changes) = 'object' and changes <> '{}'::jsonb),
            add constraint legal_case_changes_kind_known check (kind in ('adjourned', 'corrected')),
            add constraint legal_case_changes_an_adjournment_has_its_paper
                check (kind <> 'adjourned' or document_id is not null or correspondence_id is not null or btrim(coalesce(paper, '')) <> '')");

        // Both are history. Whoever wrote a row can leave the business, and nothing else about it changes.
        DB::unprepared(<<<'SQL'
            create or replace function premier_correction_is_kept() returns trigger as $$
            begin
                if to_jsonb(new) - 'recorded_by' is distinct from to_jsonb(old) - 'recorded_by'
                    or (new.recorded_by is distinct from old.recorded_by and new.recorded_by is not null) then
                    raise exception 'a correction is kept as it was written' using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql
        SQL);

        foreach (['legal_risk_changes', 'legal_case_changes'] as $table) {
            DB::unprepared("create trigger {$table}_is_kept before update on {$table} for each row execute function premier_correction_is_kept()");
        }

        foreach (['legal_risks', 'legal_cases'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->timestampTz('responsible_named_at')->nullable();
                $table->foreignId('responsible_named_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['legal_risks', 'legal_cases'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('responsible_named_by');
                $table->dropColumn('responsible_named_at');
            });
        }

        Schema::dropIfExists('legal_case_changes');
        Schema::dropIfExists('legal_risk_changes');
        DB::unprepared('drop function if exists premier_correction_is_kept()');
    }
};
