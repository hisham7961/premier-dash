<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * What was written to be kept cannot be deleted, and a close stays as it was signed.
 *
 * The database already refused to rewrite what happened to a tax liability, a decision about a register
 * and what a company said about its tax before. It did not refuse to delete them. One deleted event
 * takes a liability out of the statements, or puts one back, and leaves nothing to say so.
 *
 * Each version of a close, and what was accepted as missing from it, is written when it is signed or
 * asked about and once more when it ends.
 *
 * The rows go with the company or the legal entity they belong to, and with nothing else.
 */
return new class extends Migration
{
    private const KEPT = [
        'legal_tax_liability_events', 'legal_module_decisions', 'legal_entity_module_decisions',
        'company_tax_setting_versions', 'legal_closing_versions', 'legal_closing_exceptions',
    ];

    private const OF_A_CLOSE = ['legal_closing_versions', 'legal_closing_exceptions'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_a_kept_record_is_not_deleted() returns trigger as $$
            begin
                raise exception 'row % of % is kept and cannot be deleted', old.id, tg_table_name
                    using errcode = 'check_violation';
            end;
            $$ language plpgsql
        SQL);
        DB::unprepared(<<<'SQL'
            create or replace function premier_a_close_is_kept_as_it_was_signed() returns trigger as $$
            declare
                once text[] := array['accepted_at', 'ended_at', 'ended_because', 'ended_by', 'ended_note'];
                was jsonb := to_jsonb(old) - 'updated_at';
                now_is jsonb := to_jsonb(new) - 'updated_at';
                field text;
            begin
                for field in select jsonb_object_keys(now_is) loop
                    if now_is->field is distinct from was->field
                        and not (field = any(once) and was->field = 'null'::jsonb and old.ended_at is null) then
                        raise exception 'row % of % is kept as it was signed: % cannot change', old.id, tg_table_name, field
                            using errcode = 'check_violation';
                    end if;
                end loop;

                return new;
            end;
            $$ language plpgsql
        SQL);

        // The depth lets the keys do their own work: a row goes with its company, and loses the name of
        // an account that was closed.
        foreach (self::KEPT as $table) {
            DB::unprepared("create trigger {$table}_stay before delete on {$table}
                for each row when (pg_trigger_depth() = 0) execute function premier_a_kept_record_is_not_deleted()");
        }

        foreach (self::OF_A_CLOSE as $table) {
            DB::unprepared("create trigger {$table}_are_kept before update on {$table}
                for each row when (pg_trigger_depth() = 0) execute function premier_a_close_is_kept_as_it_was_signed()");
        }
    }

    public function down(): void
    {
        foreach (self::OF_A_CLOSE as $table) {
            DB::unprepared("drop trigger if exists {$table}_are_kept on {$table}");
        }

        foreach (self::KEPT as $table) {
            DB::unprepared("drop trigger if exists {$table}_stay on {$table}");
        }

        DB::unprepared('drop function if exists premier_a_close_is_kept_as_it_was_signed()');
        DB::unprepared('drop function if exists premier_a_kept_record_is_not_deleted()');
    }
};
