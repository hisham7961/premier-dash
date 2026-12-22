<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An approved figure recorded against the wrong period can be taken off the register.
 *
 * A revision keeps the period, the tax and the jurisdiction of what it revises, so an entry approved
 * with a mistyped year had no way off: nothing could replace it, and the correct year could not be
 * recorded beside it where the two shared a day.
 *
 * Releasing one is a third ending beside being superseded. The row keeps its figure, its basis and
 * who approved it, and gains who took it off and why. It stops being carried because it is no longer
 * `approved`, which is the one thing every reader and the exclusion constraints already ask.
 */
return new class extends Migration
{
    private const TABLES = ['legal_tax_provisions', 'legal_tax_credits', 'legal_tax_period_results'];

    public function up(): void
    {
        $this->freeze(<<<'SQL'
            movable constant text[] := array['superseded_by_id', 'proposed_by', 'decided_by', 'released_by', 'updated_at'];
            released constant text[] := array['status', 'released_by', 'released_at', 'release_note', 'updated_at'];
        SQL, <<<'SQL'
            -- The one change of state an approved entry may still undergo, and only while it is carried.
            if OLD.status = 'approved' and NEW.status = 'released' then
                if OLD.superseded_by_id is not null then
                    raise exception 'Entry % of % was superseded, and what is not carried cannot be released.', OLD.id, TG_TABLE_NAME
                        using errcode = 'check_violation';
                end if;

                if (to_jsonb(NEW) - released) is distinct from (to_jsonb(OLD) - released) then
                    raise exception 'Entry % of % is approved and cannot be changed by releasing it.', OLD.id, TG_TABLE_NAME
                        using errcode = 'check_violation';
                end if;

                return NEW;
            end if;

            if OLD.status = 'released' and NEW.released_by is not null and NEW.released_by is distinct from OLD.released_by then
                raise exception 'Entry % of % was released by the person it names, and cannot be attributed to somebody else.', OLD.id, TG_TABLE_NAME
                    using errcode = 'check_violation';
            end if;
        SQL);

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
                $blueprint->timestamp('released_at')->nullable();
                $blueprint->text('release_note')->nullable();
            });

            DB::statement("alter table {$table} drop constraint {$table}_status_known");
            DB::statement(<<<SQL
                alter table {$table}
                    add constraint {$table}_status_known
                        check (status in ('proposed', 'approved', 'rejected', 'withdrawn', 'released')),
                    add constraint {$table}_a_release_says_when_and_why
                        check ((status = 'released') = (released_at is not null)
                            and (status = 'released') = (release_note is not null)
                            and (released_by is null or status = 'released'))
            SQL);

            $this->guard($table, "in ('approved', 'released')");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("drop trigger if exists {$table}_approved_is_frozen on {$table}");
            DB::statement("alter table {$table} drop constraint {$table}_a_release_says_when_and_why");

            // The nearest thing the older vocabulary can say of an entry nobody carries.
            DB::table($table)->where('status', 'released')->update(['status' => 'withdrawn']);

            DB::statement("alter table {$table} drop constraint {$table}_status_known");
            DB::statement(<<<SQL
                alter table {$table}
                    add constraint {$table}_status_known
                        check (status in ('proposed', 'approved', 'rejected', 'withdrawn'))
            SQL);

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropConstrainedForeignId('released_by');
                $blueprint->dropColumn(['released_at', 'release_note']);
            });

            $this->guard($table, "= 'approved'");
        }

        $this->freeze(<<<'SQL'
            movable constant text[] := array['superseded_by_id', 'proposed_by', 'decided_by', 'updated_at'];
        SQL, '');
    }

    /** Both guards on one table, over the states named. */
    private function guard(string $table, string $states): void
    {
        DB::statement("drop trigger if exists {$table}_approved_is_frozen on {$table}");
        DB::statement("drop trigger if exists {$table}_approved_is_undeletable on {$table}");

        DB::statement(<<<SQL
            create trigger {$table}_approved_is_frozen
                before update on {$table}
                for each row
                when (OLD.status {$states})
                execute function premier_tax_ledger_entry_is_immutable()
        SQL);

        DB::statement(<<<SQL
            create trigger {$table}_approved_is_undeletable
                before delete on {$table}
                for each row
                when (OLD.status {$states} and pg_trigger_depth() = 0)
                execute function premier_tax_ledger_entry_is_undeletable()
        SQL);
    }

    /** `2027_01_31_092000` wrote this function; `$declares` and `$first` are what changes in it. */
    private function freeze(string $declares, string $first): void
    {
        DB::unprepared(<<<SQL
            create or replace function premier_tax_ledger_entry_is_immutable() returns trigger as \$\$
            declare
                {$declares}
            begin
                {$first}

                if (to_jsonb(NEW) - movable) is distinct from (to_jsonb(OLD) - movable) then
                    raise exception 'Entry % of % is approved and cannot be changed. Propose a revision that supersedes it; a figure somebody cited has to stay the figure they cited.', OLD.id, TG_TABLE_NAME
                        using errcode = 'check_violation';
                end if;

                if OLD.superseded_by_id is not null and NEW.superseded_by_id is distinct from OLD.superseded_by_id then
                    raise exception 'Entry % of % has already been superseded, and what superseded it cannot be rewritten.', OLD.id, TG_TABLE_NAME
                        using errcode = 'check_violation';
                end if;

                if (NEW.proposed_by is not null and NEW.proposed_by is distinct from OLD.proposed_by)
                    or (NEW.decided_by is not null and NEW.decided_by is distinct from OLD.decided_by)
                then
                    raise exception 'Entry % of % was proposed and decided by the people it names, and cannot be attributed to somebody else.', OLD.id, TG_TABLE_NAME
                        using errcode = 'check_violation';
                end if;

                return NEW;
            end;
            \$\$ language plpgsql;
        SQL);
    }
};
