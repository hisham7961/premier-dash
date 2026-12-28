<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an older release has no word for, while that release runs on this schema.
 *
 * It opens the record behind every piece of work it lists, shows a request by the name of its operation and refuses to
 * save somebody who holds a right it does not know. So everything of that kind is put where it does not look, whole and
 * with its number, and the upgrade that brings this release back puts it back: but for a right whose account changed
 * meanwhile, and what hung on a record that was taken away.
 */
final class WorkSetAside
{
    /** Of this release alone. An older one brings back what lies in a table it knows, and would show it. */
    public const TABLE = 'set_aside_by_v7';

    /** Where V6 put its work away for the ones before it, in the same form. */
    public const OF_V6 = 'set_aside_for_an_older_release';

    /** Where V5 did. Its upgrade empties it, and so does this one. */
    private const OF_V5 = 'tasks_set_aside';

    /** The tables of the centers. While an older release runs, their keys into its lists are lifted. */
    private const OF_THE_CENTERS = '^(workforce|connect|fabric|enterprise)_';

    public const TO_V6 = 'v6';

    public const TO_V5 = 'v5';

    public const TO_V4 = 'v4';

    /** Older work an AI employee has. V5 and V4 know of no employee, and list it as nobody's. */
    private const WITH_AN_EMPLOYEE = 'assigned_deployment_id is not null and assigned_to is null and not %s';

    /** The person whose rights it is done with. */
    private const ITS_PERSON = '(select coalesce(o.responsible_user_id, o.on_behalf_of) from workforce_orders o where o.task_id = tasks.id order by o.id desc limit 1)';

    /** Older work that says something in a word of this release: who closed it, or where it came from. */
    private const SAYS_IT = "(completed_by_deployment_id is not null or origin = 'workforce') and not %s";

    /** How an account stands, for a right that waits: what the release before can take away or change. */
    private const STANDS = "select jsonb_build_object('role', role_id, 'active', is_active, 'owner', is_owner, 'gone', deleted_at is not null) from users where users.id = %s";

    private const WHY_ENDED = 'The account changed while an older release ran.';

    /** The table that is read just now. */
    private string $kept = self::TABLE;

    /** @return array<string, int> how many records there are to be set aside, by table */
    public function counts(string $to = self::TO_V6): array
    {
        $counts = [];

        foreach (WordsOfThisRelease::in($to) as $table => $which) {
            $counts[$table] = DB::table($table)->whereRaw($which)->count();
        }

        return $counts;
    }

    /** How many pieces of work are to be set aside. */
    public function found(string $to = self::TO_V6): int
    {
        return DB::table('tasks')->whereRaw(WordsOfThisRelease::in($to)['tasks'])->count();
    }

    /** How much older work goes to the person who answers for it, because an employee has it. */
    public function handedOver(string $to = self::TO_V6): int
    {
        return $to === self::TO_V6 ? 0 : DB::table('tasks')->whereRaw(sprintf(self::WITH_AN_EMPLOYEE, WordsOfThisRelease::in($to)['tasks']))->count();
    }

    /** How many records wait to be brought back. */
    public function waiting(): int
    {
        return array_sum(array_map(static fn (string $table): int => Schema::hasTable($table) ? DB::table($table)->when($table !== self::OF_V5, static fn ($rows) => $rows->where('what', 'record'))->count() : 0,
            [self::TABLE, self::OF_V6, self::OF_V5]));
    }

    /** @return list<string> the permissions that wait, which are therefore not missing */
    public function permissionsWaiting(): array
    {
        return array_merge(...array_map(static fn (string $table): array => Schema::hasTable($table)
            ? DB::table($table)->where('what', 'record')->where('kept_in', 'permissions')->selectRaw("record ->> 'key' as key")->pluck('key')->all() : [], [self::TABLE, self::OF_V6]));
    }

    /** @return array<string, int> how many records were set aside, by table */
    public function setAside(string $to = self::TO_V6): array
    {
        return DB::transaction(function () use ($to): array {
            $rules = WordsOfThisRelease::in($to);
            $to === self::TO_V6 || $this->saysItInOlderWords($rules['tasks']);
            $this->judgesInOlderWords();
            (new MattersInOlderWords($this->kept))->say();
            $moved = [];

            foreach ($rules as $table => $which) {
                $number = in_array($table, WordsOfThisRelease::BETWEEN, true) ? 'null' : "{$table}.id";
                $moved[$table] = DB::affectingStatement('insert into '.$this->kept." (what, kept_in, record_id, record, set_aside_at)
                    select 'record', '{$table}', {$number}, to_jsonb({$table}), now() from {$table} where {$which}");
            }

            $tables = array_keys(array_filter($moved));
            $this->liftTheKeysInto($tables);

            foreach (array_diff(array_reverse($tables), WordsOfThisRelease::BETWEEN) as $table) {
                $this->rememberWhatPointsAt($table);
                in_array($table, WordsOfThisRelease::OF_A_PERSON, true) && $this->rememberTheAccount($table);
                self::pastHistory($table, fn (): int => DB::delete('delete from '.$table.' where id in (select record_id from '.$this->kept." where what = 'record' and kept_in = ?)", [$table]));
            }

            return $moved;
        });
    }

    /**
     * Takes away for good what an older schema has no word for. The way back of the first migration of a release calls
     * it, when the tables of its center are gone and nothing points at these records any more. V6 did so without a word.
     */
    public static function letGo(string $to = self::TO_V5): void
    {
        $ids = [];

        // All of them are named before the first goes, because what is behind a record is found by it.
        foreach (array_diff_key(WordsOfThisRelease::in($to), array_flip(WordsOfThisRelease::BETWEEN)) as $table => $which) {
            $ids[$table] = DB::table($table)->whereRaw($which)->pluck('id')->all();
        }

        foreach (array_reverse($ids) as $table => $these) {
            foreach (array_chunk($these, 1000) as $some) {
                self::pastHistory($table, static fn (): int => DB::table($table)->whereIn('id', $some)->delete());
            }
        }
    }

    /** @return array{records: array<string, int>, left: int} what came back, by table, and how many rights stay away because their account changed */
    public function bringBack(): array
    {
        return DB::transaction(function (): array {
            $records = ['tasks' => Schema::hasTable(self::OF_V5) ? DB::affectingStatement('with back as (delete from '.self::OF_V5.' returning task)
                insert into tasks select it.* from back, jsonb_populate_record(null::tasks, back.task) it') : 0];
            $left = 0;

            // What went last comes back first.
            foreach ([self::OF_V6, self::TABLE] as $this->kept) {
                if (! Schema::hasTable($this->kept) || DB::table($this->kept)->doesntExist()) {
                    continue;
                }

                $matters = new MattersInOlderWords($this->kept);
                $twice = $matters->foundAgainMeanwhile();

                foreach (array_keys(WordsOfThisRelease::in(self::TO_V4)) as $table) {
                    $this->withoutWhatIsGone($table);
                    $left += in_array($table, WordsOfThisRelease::OF_A_PERSON, true) ? $this->withoutRightsOfAnotherAccount($table) : 0;
                    $records[$table] = ($records[$table] ?? 0) + DB::affectingStatement("insert into {$table} select it.* from (select record from {$this->kept} where what = 'record' and kept_in = ? order by record_id) one,
                        jsonb_populate_record(null::{$table}, one.record) it", [$table]);
                    $this->pointAgainAt($table);
                    $table === 'strategy_incidents' && $matters->makeOneOf($twice);
                }

                $this->saysItAsBefore();
                $matters->sayAsBefore();

                foreach (DB::table($this->kept)->where('what', 'key')->orderBy('id')->pluck('record') as $key) {
                    $key = json_decode((string) $key, true, flags: JSON_THROW_ON_ERROR);
                    DB::statement("alter table {$key['of']} add constraint {$key['name']} {$key['says']}");
                }

                DB::table($this->kept)->where('what', '<>', 'job')->delete();
            }

            return ['records' => array_filter($records), 'left' => $left];
        });
    }

    /**
     * Older work that an employee has goes to the person whose rights it is done with, for good: what was asked for beside
     * it follows by itself once this release is back. An employee hands work on in the name of nobody, and the release
     * before asks who gave it: that is the same person. Who closed something, and where it came from, is said by a person
     * and a schedule while that release runs, and as it was afterwards.
     */
    private function saysItInOlderWords(string $gone): void
    {
        // An order says whose rights those are. Without one it is whoever answers for the employee, or gave the work.
        $person = 'coalesce('.self::ITS_PERSON.', tasks.assigned_by, (select d.responsible_user_id from workforce_deployments d where d.id = tasks.assigned_deployment_id),
            tasks.created_by, (select u.id from users u order by u.is_owner desc, u.id limit 1))';
        DB::statement("update tasks set assigned_to = {$person}, assigned_by = coalesce(assigned_by, {$person}), assigned_at = coalesce(assigned_at, now()),
            assigned_deployment_id = null, updated_at = now() where ".sprintf(self::WITH_AN_EMPLOYEE, $gone));

        $closed = 'coalesce(tasks.completed_by, '.self::ITS_PERSON.', tasks.assigned_by, (select d.responsible_user_id from workforce_deployments d where d.id = tasks.completed_by_deployment_id),
            tasks.created_by, (select u.id from users u order by u.is_owner desc, u.id limit 1))';
        DB::statement('insert into '.$this->kept." (what, kept_in, record_id, record, set_aside_at) select 'words', 'tasks', id, jsonb_build_object(
            'was', jsonb_build_object('origin', origin, 'completed_by', completed_by, 'completed_by_deployment_id', completed_by_deployment_id),
            'became', jsonb_build_object('origin', case origin when 'workforce' then 'schedule' else origin end, 'completed_by', case when completed_by_deployment_id is null then completed_by else {$closed} end, 'state', state)), now()
            from tasks where ".sprintf(self::SAYS_IT, $gone).' on conflict do nothing');
        DB::statement("update tasks set origin = said.record -> 'became' ->> 'origin', completed_by = (said.record -> 'became' ->> 'completed_by')::bigint, completed_by_deployment_id = null
            from ".$this->kept." said where said.what = 'words' and said.kept_in = 'tasks' and said.record_id = tasks.id and ".sprintf(self::SAYS_IT, $gone));
    }

    /** An older release knows no matter that was not worth it. Known already is the nearest: it was no error, and nobody hears of it again. */
    private function judgesInOlderWords(): void
    {
        DB::statement('insert into '.$this->kept." (what, kept_in, record_id, record, set_aside_at) select 'words', 'strategy_incidents', id, '{}', now() from strategy_incidents where verdict = 'not_worth_it' on conflict do nothing");
        DB::statement("update strategy_incidents set verdict = 'known' where verdict = 'not_worth_it'");
    }

    /** What somebody closed or opened again meanwhile stays as they left it. */
    private function saysItAsBefore(): void
    {
        DB::statement("update strategy_incidents set verdict = 'not_worth_it' from ".$this->kept." said where said.what = 'words' and said.kept_in = 'strategy_incidents' and said.record_id = strategy_incidents.id and verdict = 'known'");
        DB::statement("update tasks set origin = said.record -> 'was' ->> 'origin' from ".$this->kept." said
            where said.what = 'words' and said.kept_in = 'tasks' and said.record_id = tasks.id and tasks.origin = said.record -> 'became' ->> 'origin'");
        DB::statement("update tasks set completed_by = (said.record -> 'was' ->> 'completed_by')::bigint, completed_by_deployment_id = (said.record -> 'was' ->> 'completed_by_deployment_id')::bigint from ".$this->kept." said
            where said.what = 'words' and said.kept_in = 'tasks' and said.record_id = tasks.id and said.record -> 'was' ->> 'completed_by_deployment_id' is not null
              and tasks.state = said.record -> 'became' ->> 'state' and tasks.completed_by = (said.record -> 'became' ->> 'completed_by')::bigint");
    }

    /**
     * A table of a center holds the number of a request, and the database would not let the request go. An older release
     * takes away nothing those tables point at, so the key is lifted while it runs, and set again over the same records.
     *
     * @param  list<string>  $tables
     */
    private function liftTheKeysInto(array $tables): void
    {
        foreach ($tables as $table) {
            foreach (DB::select("select conrelid::regclass::text as of, quote_ident(conname) as name, pg_get_constraintdef(oid) as says from pg_constraint
                where contype = 'f' and confrelid = ?::regclass and conrelid::regclass::text ~ ?", [$table, self::OF_THE_CENTERS]) as $key) {
                DB::table($this->kept)->insert(['what' => 'key', 'kept_in' => $key->of, 'record' => json_encode($key, JSON_THROW_ON_ERROR), 'set_aside_at' => now()]);
                DB::statement("alter table {$key->of} drop constraint {$key->name}");
            }
        }
    }

    /** Whatever points at a record that goes is let go by the database, and says so here, to be tied again. */
    private function rememberWhatPointsAt(string $table): void
    {
        foreach ($this->keys('confrelid', $table, ['n']) as $key) {
            DB::statement('update '.$this->kept." aside set links = links || jsonb_build_array(jsonb_build_object('table', '{$key->of}', 'column', '{$key->by}', 'ids', points.ids))
                from (select {$key->by} as at, jsonb_agg(id) as ids from {$key->of} where {$key->by} is not null group by 1) points
                where aside.what = 'record' and aside.kept_in = ? and aside.record_id = points.at", [$table]);
        }
    }

    private function pointAgainAt(string $table): void
    {
        $links = DB::table($this->kept)->where('what', 'record')->where('kept_in', $table)->whereRaw("links <> '[]'")->get(['record_id', 'links']);

        foreach ($links as $one) {
            foreach (json_decode((string) $one->links, true, flags: JSON_THROW_ON_ERROR) as $link) {
                DB::table($link['table'])->whereIn('id', $link['ids'])->whereNull($link['column'])->update([$link['column'] => $one->record_id]);
            }
        }
    }

    /** What pointed at a record that is gone since points at nothing, and what hung on one is gone with it. */
    private function withoutWhatIsGone(string $table): void
    {
        foreach ($this->keys('conrelid', $table, ['n', 'c']) as $key) {
            $gone = "what = 'record' and kept_in = ? and record ->> '{$key->by}' is not null and not exists (select 1 from {$key->to} there where there.id = (record ->> '{$key->by}')::bigint)"
                .($key->to === $table ? ' and not exists (select 1 from '.$this->kept." too where too.what = 'record' and too.kept_in = '{$table}' and too.record_id = (".$this->kept.".record ->> '{$key->by}')::bigint)" : '');
            DB::statement($key->does === 'c' ? 'delete from '.$this->kept." where {$gone}" : 'update '.$this->kept." set record = jsonb_set(record, '{{$key->by}}', 'null') where {$gone}", [$table]);
        }
    }

    private function rememberTheAccount(string $table): void
    {
        DB::statement('update '.$this->kept.' aside set stood = ('.sprintf(self::STANDS, "(record ->> 'user_id')::bigint").') || jsonb_build_object(\'enters\', '.$this->enters($table).")
            where what = 'record' and kept_in = ?", [$table]);
    }

    /** One that names its beginning and its end is history, and comes back ended. */
    private function withoutRightsOfAnotherAccount(string $table): int
    {
        $changed = "what = 'record' and kept_in = ? and stood is not null and (stood - 'enters' is distinct from (".sprintf(self::STANDS, "(record ->> 'user_id')::bigint").")
            or ((stood ->> 'enters')::boolean and not ".$this->enters($table).'))';

        return $table === 'permission_user'
            ? DB::delete('delete from '.$this->kept." aside where {$changed}", [$table])
            : DB::update('update '.$this->kept." aside set record = record || jsonb_build_object('revoked_at', now()::timestamp(0), 'revoked_by', null, 'revoked_reason', ?::text)
                where {$changed} and record ->> 'revoked_at' is null", [self::WHY_ENDED, $table]);
    }

    /** Whether the person is let into the company the right is for. */
    private function enters(string $table): string
    {
        return match ($table) {
            'user_company_permissions' => "exists (select 1 from user_company_access a where a.user_id = (record ->> 'user_id')::bigint and a.company_id = (record ->> 'company_id')::bigint)",
            'user_entity_permissions' => "exists (select 1 from user_legal_entity_access a where a.user_id = (record ->> 'user_id')::bigint and a.legal_entity_id = (record ->> 'legal_entity_id')::bigint and a.revoked_at is null)",
            default => 'true',
        };
    }

    /**
     * The keys of one column from or into a table, but for those of the centers, which wait lifted.
     *
     * @param  list<string>  $does
     * @return list<object{of: string, to: string, by: string, does: string}>
     */
    private function keys(string $side, string $table, array $does): array
    {
        return DB::select("select conrelid::regclass::text as of, confrelid::regclass::text as to, a.attname as by, confdeltype::text as does from pg_constraint c
            join pg_attribute a on a.attrelid = c.conrelid and a.attnum = c.conkey[1]
            where contype = 'f' and {$side} = ?::regclass and array_length(conkey, 1) = 1 and confdeltype::text = any (?) and conrelid::regclass::text !~ ?", [$table, '{'.implode(',', $does).'}', self::OF_THE_CENTERS]);
    }

    /** @param  Closure(): int  $move */
    public static function pastHistory(string $table, Closure $move): void
    {
        $guard = WordsOfThisRelease::HISTORY[$table] ?? null;

        if ($guard === null) {
            $move();

            return;
        }

        DB::statement("alter table {$table} disable trigger {$guard}");
        $move();
        DB::statement('set constraints all immediate');
        DB::statement("alter table {$table} enable trigger {$guard}");
    }
}
