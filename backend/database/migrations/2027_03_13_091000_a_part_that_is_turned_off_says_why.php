<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every decision to turn a part of the centre on or off, one after another, with the reason given.
 *
 * The switches say how things are. What they said before was written over, so a register of taxes that
 * is off could not say since when, by whom or why, and the trail says that somebody did it without what
 * they wrote. A decision is a row here and is never changed.
 *
 * Two tables for the reason the switches are two: an entity's own decision is its record and stands
 * behind its scope, and a decision for everybody or for a place belongs to no entity.
 *
 * The decisions that hold today are copied in with no reason, because nobody was asked for one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_module_decisions', function (Blueprint $table): void {
            $table->id();
            $table->string('module', 32);
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            self::decision($table);
            $table->index(['module', 'jurisdiction_id', 'id']);
        });

        Schema::create('legal_entity_module_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('module', 32);
            self::decision($table);
            $table->index(['legal_entity_id', 'module', 'id']);
        });

        foreach (['legal_module_decisions' => ['legal_module_switches', 'jurisdiction_id'], 'legal_entity_module_decisions' => ['legal_entity_module_switches', 'legal_entity_id']] as $kept => [$switches, $whose]) {
            DB::statement("alter table {$kept}
                add constraint {$kept}_reason_is_said check (reason is null or btrim(reason) <> ''),
                add constraint {$kept}_only_off_stops_estimates check (not stops_estimates or is_on is false)");
            DB::statement("insert into {$kept} (module, {$whose}, is_on, decided_by, decided_at, created_at, updated_at)
                select module, {$whose}, is_on, decided_by, coalesce(updated_at, created_at, now()), now(), now() from {$switches} order by id");
        }

        // The person may go, and the row then says that somebody decided. Nothing else in it moves.
        DB::unprepared(<<<'SQL'
            create or replace function premier_module_decision_is_kept() returns trigger as $$
            begin
                if to_jsonb(new) - array['decided_by', 'updated_at'] is distinct from to_jsonb(old) - array['decided_by', 'updated_at'] then
                    raise exception 'a decision about a part of the centre is kept as it was taken (decision %)', old.id
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql
        SQL);
        DB::unprepared('create trigger legal_module_decisions_are_kept before update on legal_module_decisions
            for each row execute function premier_module_decision_is_kept()');
        DB::unprepared('create trigger legal_entity_module_decisions_are_kept before update on legal_entity_module_decisions
            for each row execute function premier_module_decision_is_kept()');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_entity_module_decisions');
        Schema::dropIfExists('legal_module_decisions');
        DB::unprepared('drop function if exists premier_module_decision_is_kept()');
    }

    private static function decision(Blueprint $table): void
    {
        // Empty where a decision was taken back and what holds above it holds again.
        $table->boolean('is_on')->nullable();
        $table->text('reason')->nullable();
        // For a register of taxes: whether estimates for periods after a registration ended stop as well.
        $table->boolean('stops_estimates')->default(false);
        $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampTz('decided_at');
        $table->timestampsTz();
    }
};
