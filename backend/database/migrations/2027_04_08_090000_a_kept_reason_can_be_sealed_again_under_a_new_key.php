<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Why a report of harm was corrected can be brought under a new key.
 *
 * The reason can speak of the person, so it is encrypted, and the row is kept as it was written. That
 * also refused the same words under another key: a key somebody had seen went on opening them, and with
 * the key gone nobody could read them any more. The work that seals again says so for the length of its
 * own transaction. Every other change is refused as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->keep(<<<'SQL'
            to_jsonb(new) - 'recorded_by' - 'reason' is distinct from to_jsonb(old) - 'recorded_by' - 'reason'
                    or (new.reason is distinct from old.reason and current_setting('premier.sealing_again', true) is distinct from 'yes')
            SQL);
    }

    public function down(): void
    {
        $this->keep("to_jsonb(new) - 'recorded_by' is distinct from to_jsonb(old) - 'recorded_by'");
    }

    private function keep(string $changed): void
    {
        DB::unprepared(<<<SQL
            create or replace function premier_report_correction_is_kept() returns trigger as \$\$
            begin
                if {$changed}
                    or (new.recorded_by is distinct from old.recorded_by and new.recorded_by is not null) then
                        raise exception 'a correction is kept as it was written' using errcode = 'check_violation';
                end if;

                return new;
            end;
            \$\$ language plpgsql
            SQL);
    }
};
