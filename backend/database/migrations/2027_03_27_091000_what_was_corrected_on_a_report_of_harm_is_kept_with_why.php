<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a report of harm says about the harm is put right while the report is open, with why.
 *
 * How serious it was is often not known on the day it comes in, and neither is the country. Both decide
 * which law asks for something, so each has to be sayable later, and what was said before stays readable.
 * The reason is kept as the person's details are: it is where somebody explains what happened to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_adverse_events', function (Blueprint $table): void {
            $table->unique(['id', 'legal_entity_id'], 'product_adverse_events_id_entity_unique');
        });

        Schema::create('product_adverse_event_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_adverse_event_id');
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->jsonb('changes');
            $table->text('reason');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');

            $table->foreign(['product_adverse_event_id', 'legal_entity_id'], 'product_adverse_event_changes_report_foreign')
                ->references(['id', 'legal_entity_id'])->on('product_adverse_events')->cascadeOnDelete();
            $table->index(['product_adverse_event_id', 'id'], 'product_adverse_event_changes_by_report');
            $table->index('legal_entity_id');
        });

        DB::statement("alter table product_adverse_event_changes
            add constraint product_adverse_event_changes_says_why check (btrim(reason) <> ''),
            add constraint product_adverse_event_changes_changes_something check (jsonb_typeof(changes) = 'object' and changes <> '{}'::jsonb)");

        // Whoever wrote a row can leave the business, and nothing else about it changes.
        DB::unprepared(<<<'SQL'
            create or replace function premier_report_correction_is_kept() returns trigger as $$
            begin
                if to_jsonb(new) - 'recorded_by' is distinct from to_jsonb(old) - 'recorded_by'
                    or (new.recorded_by is distinct from old.recorded_by and new.recorded_by is not null) then
                    raise exception 'a correction is kept as it was written' using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql
        SQL);

        DB::unprepared('create trigger product_adverse_event_changes_are_kept before update on product_adverse_event_changes for each row execute function premier_report_correction_is_kept()');
    }

    public function down(): void
    {
        Schema::dropIfExists('product_adverse_event_changes');
        DB::unprepared('drop function if exists premier_report_correction_is_kept()');

        Schema::table('product_adverse_events', function (Blueprint $table): void {
            $table->dropUnique('product_adverse_events_id_entity_unique');
        });
    }
};
