<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pieces of work about something outside the legal center, while an older release runs on this schema.
 *
 * That release opens the record behind every piece of work it lists and has no such records, so one of them
 * is enough for none of its lists to open. They are put where it does not look, whole and with their
 * numbers, and the upgrade that brings this release back puts them back.
 */
final class WorkSetAside
{
    private const TABLE = 'tasks_set_aside';

    public const TO_V5 = 'v5';

    public const TO_V4 = 'v4';

    /** The kinds that came after the legal ones carry the name of their module before a dot. */
    private const UNKNOWN_TO = [self::TO_V5 => "kind like 'workforce.%'", self::TO_V4 => "kind like '%.%'"];

    /** Older work an AI employee has. Neither release before knows of one, and lists it as nobody's. */
    private const WITH_AN_EMPLOYEE = 'assigned_deployment_id is not null and assigned_to is null and not (%s)';

    /** How many there are to be set aside. */
    public function found(string $to = self::TO_V5): int
    {
        return DB::table('tasks')->whereRaw(self::UNKNOWN_TO[$to])->count();
    }

    /** How much older work goes to the person who answers for it, because an employee has it. */
    public function handedOver(string $to = self::TO_V5): int
    {
        return DB::table('tasks')->whereRaw(sprintf(self::WITH_AN_EMPLOYEE, self::UNKNOWN_TO[$to]))->count();
    }

    /** How many wait to be brought back. */
    public function waiting(): int
    {
        return Schema::hasTable(self::TABLE) ? DB::table(self::TABLE)->count() : 0;
    }

    public function setAside(string $to = self::TO_V5): int
    {
        return DB::transaction(static function () use ($to): int {
            // The person whose rights it is done with has it from here on. What was asked for beside it follows by
            // itself once this release is back. An employee hands work on in the name of nobody, and the release before
            // asks who gave it: that is the same person.
            $person = 'coalesce((select coalesce(o.responsible_user_id, o.on_behalf_of) from workforce_orders o where o.task_id = tasks.id), tasks.assigned_by)';
            DB::statement("update tasks set assigned_to = {$person}, assigned_by = coalesce(assigned_by, {$person}), assigned_at = coalesce(assigned_at, now()),
                assigned_deployment_id = null, updated_at = now() where ".sprintf(self::WITH_AN_EMPLOYEE, self::UNKNOWN_TO[$to]));

            return DB::affectingStatement('with gone as (delete from tasks where '.self::UNKNOWN_TO[$to].' returning tasks.*)
                insert into '.self::TABLE.' (id, task, set_aside_at) select gone.id, to_jsonb(gone), now() from gone');
        });
    }

    public function bringBack(): int
    {
        return $this->waiting() === 0 ? 0 : DB::transaction(static fn (): int => DB::affectingStatement('with back as (delete from '.self::TABLE.' returning task)
            insert into tasks select it.* from back, jsonb_populate_record(null::tasks, back.task) it'));
    }
}
