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

    /** The kinds that came after the legal ones carry the name of their module before a dot. */
    private const UNKNOWN_BEFORE = "kind like '%.%'";

    /** How many there are to be set aside. */
    public function found(): int
    {
        return DB::table('tasks')->whereRaw(self::UNKNOWN_BEFORE)->count();
    }

    /** How many wait to be brought back. */
    public function waiting(): int
    {
        return Schema::hasTable(self::TABLE) ? DB::table(self::TABLE)->count() : 0;
    }

    public function setAside(): int
    {
        return DB::transaction(static fn (): int => DB::affectingStatement('with gone as (delete from tasks where '.self::UNKNOWN_BEFORE.' returning tasks.*)
            insert into '.self::TABLE.' (id, task, set_aside_at) select gone.id, to_jsonb(gone), now() from gone'));
    }

    public function bringBack(): int
    {
        return $this->waiting() === 0 ? 0 : DB::transaction(static fn (): int => DB::affectingStatement('with back as (delete from '.self::TABLE.' returning task)
            insert into tasks select it.* from back, jsonb_populate_record(null::tasks, back.task) it'));
    }
}
