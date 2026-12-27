<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Intake;

use App\Domain\Fabric\Contracts\SourceScope;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Field;
use Illuminate\Support\Facades\DB;

/**
 * Writes a page of records and facts, each with one statement for all of its rows. The rows go to the database as one
 * document, so a page costs the same few statements whether it has one row or five hundred.
 *
 * @internal
 */
final readonly class Tables
{
    private const RECORD = ['legal_entity_id', 'connect_source_id', 'dataset', 'key', 'revision', 'seen_at', 'taken_at', 'digest', 'body', 'is_gone', 'is_ours', 'is_last', 'person', 'read_by', 'version', 'run', 'mode'];

    private const COMMON = ['legal_entity_id', 'connect_source_id', 'key', 'revision', 'fabric_record_id', 'seen_at', 'taken_at', 'gone_at', 'on_day'];

    /**
     * Whoever takes rows of this dataset in from this source waits here for whoever is doing it now. It ends with the
     * transaction. The unique keys hold what this could miss.
     *
     * What a page brings is looked for by its numbers. A plan that reads the whole table for them instead is the cheaper
     * one on a disk that has to turn, and grows with every page.
     */
    public function takeTurns(int $source, string $dataset): void
    {
        DB::select("select pg_advisory_xact_lock(hashtext(?), ?), set_config('random_page_cost', '1.1', true)", ['fabric:'.$dataset, $source]);
    }

    /** Whether the source still belongs to this company, and it goes on belonging to it until the page is in. */
    public function isGiven(SourceScope $source): bool
    {
        return DB::select("select 1 from connect_sources where id = ? and legal_entity_id = ? and state = 'given' for share", [$source->source, $source->company]) !== [];
    }

    /**
     * @param  list<string>  $keys
     * @return array<array-key, Standing> by key
     */
    public function standing(Dataset $set, SourceScope $source, array $keys): array
    {
        $rows = DB::select(<<<SQL
            select r.id, r.key, r.revision, r.digest, r.is_gone, r.person, f.id as fact, r.is_ours,
                case when r.is_gone then coalesce((select b.body from fabric_records b where b.connect_source_id = r.connect_source_id and b.legal_entity_id = r.legal_entity_id and b.dataset = r.dataset and b.key = r.key and not b.is_gone order by b.seen_at desc, b.revision desc limit 1), r.body) else r.body end as body,
                to_char(r.seen_at at time zone 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') as at,
                to_char(greatest(r.seen_at, f.seen_at) at time zone 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') as confirmed_at,
                (select max(m.revision) from fabric_records m where m.connect_source_id = r.connect_source_id and m.legal_entity_id = r.legal_entity_id and m.dataset = r.dataset and m.key = r.key) as top
            from fabric_records r
            left join {$set->table()} f on f.connect_source_id = r.connect_source_id and f.key = r.key
            where r.connect_source_id = ? and r.legal_entity_id = ? and r.dataset = ? and r.is_last and r.key = any (?::text[])
            SQL, [$source->source, $source->company, $set->key, self::array($keys)]);
        $standing = [];

        foreach ($rows as $row) {
            $standing[$row->key] = new Standing((int) $row->revision, (int) $row->top, $row->at, $row->confirmed_at, (bool) $row->is_ours, $row->digest,
                (array) json_decode($row->body, true), (bool) $row->is_gone, $row->person, (int) $row->id, $row->fact === null ? null : (int) $row->fact);
        }

        return $standing;
    }

    /** @return list<array{digest: string, body: array<string, mixed>, is_gone: bool, person: ?string, seen_at: string, revision: int}> the states of one thing in the order they were told, all of them or those of a moment */
    public function states(SourceScope $source, string $dataset, string $key, ?string $at): array
    {
        return array_map(
            static fn (object $row): array => ['digest' => $row->digest, 'body' => (array) json_decode($row->body, true), 'is_gone' => (bool) $row->is_gone, 'person' => $row->person, 'seen_at' => $row->at, 'revision' => (int) $row->revision],
            DB::select("select digest, body, is_gone, person, revision, to_char(seen_at at time zone 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') as at from fabric_records where connect_source_id = ? and legal_entity_id = ? and dataset = ? and key = ? and seen_at = coalesce(?::timestamptz, seen_at) order by revision",
                [$source->source, $source->company, $dataset, $key, $at]),
        );
    }

    /**
     * Earlier states with all they need to hold again. The words of a bank are only closed beside the fact, so those the
     * fact has now are told with them. Parts a state did not have are none.
     *
     * @param  array<array-key, int>  $revisions  by key
     * @return array<array-key, array{body: array<string, mixed>, words: array<string, ?string>, is_gone: bool}> by key
     */
    public function before(Dataset $set, SourceScope $source, array $revisions): array
    {
        $words = array_filter($set->fields, static fn (Field $field): bool => $field->type === 'private');
        $found = [];

        foreach ($revisions === [] ? [] : DB::select(<<<SQL
            select r.key, r.body, r.is_gone, n.body as now, n.is_gone as is_gone_now, to_jsonb(f) as fact
            from jsonb_each_text(?::jsonb) as w(key, revision)
            join fabric_records r on r.connect_source_id = ? and r.legal_entity_id = ? and r.dataset = ? and r.key = w.key and r.revision = w.revision::int
            left join {$set->table()} f on f.connect_source_id = r.connect_source_id and f.key = r.key
            left join fabric_records n on n.id = f.fabric_record_id
            SQL, [json_encode((object) $revisions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $source->source, $source->company, $set->key]) as $row) {
            [$body, $now, $fact] = [(array) json_decode($row->body, true), (array) json_decode($row->now ?? '[]', true), (array) json_decode($row->fact ?? '[]', true)];
            $parts = $row->is_gone_now === true ? $set->children : array_intersect_key($now, $set->children);
            $found[$row->key] = ['body' => $body + array_map(static fn (): array => [], $parts), 'words' => array_map(static fn (Field $field): ?string => $fact[$field->key] ?? null, $words), 'is_gone' => (bool) $row->is_gone];
        }

        return $found;
    }

    /**
     * @param  list<int>  $over  records of this source that held until now
     * @param  list<array<string, mixed>>  $records
     * @return array<string, int> their numbers, by key and revision
     */
    public function record(SourceScope $source, array $over, array $records): array
    {
        if ($over !== []) {
            DB::update('update fabric_records set is_last = false where id = any (?::bigint[]) and legal_entity_id = ?', [self::array($over), $source->company]);
        }

        $ids = [];

        foreach ($records === [] ? [] : DB::select(self::insert('fabric_records', self::RECORD).' returning id, key, revision', [self::json($records)]) as $row) {
            $ids[$row->key.'#'.$row->revision] = (int) $row->id;
        }

        return $ids;
    }

    /**
     * The texts that stand closed in these facts, as they are, by key.
     *
     * @param  list<string>  $keys
     * @param  list<string>  $fields
     * @return array<array-key, array<string, ?string>>
     */
    public function closed(Dataset $set, SourceScope $source, array $keys, array $fields): array
    {
        $rows = DB::select('select key, "'.implode('", "', $fields)."\" from {$set->table()} where connect_source_id = ? and legal_entity_id = ? and key = any (?::text[])", [$source->source, $source->company, self::array($keys)]);

        return array_map(static fn (object $row): array => array_diff_key((array) $row, ['key' => true]), array_column($rows, null, 'key'));
    }

    /** @param  list<string>  $keys @return list<string> those of them that stand here, gone or not */
    public function among(Dataset $set, SourceScope $source, array $keys): array
    {
        return array_column(DB::select("select key from {$set->table()} where connect_source_id = ? and legal_entity_id = ? and key = any (?::text[])", [$source->source, $source->company, self::array($keys)]), 'key');
    }

    /** The last state that was written, whosever it is. What comes later has a higher number. */
    public function last(): int
    {
        return (int) DB::scalar('select coalesce(max(id), 0) from fabric_records');
    }

    /**
     * Writes everything of these facts, with the parts that were told of them.
     *
     * @param  list<array<string, mixed>>  $facts
     * @param  array<string, array<array-key, list<array<string, mixed>>>>  $parts  by dataset of the part and key of the fact
     * @param  bool  $isNew  none of them stands here, asked since whoever else brings some waits. To look out for one that does costs a fifth of the writing
     * @return array<array-key, int> their numbers by key
     */
    public function write(Dataset $set, SourceScope $source, array $facts, array $parts, bool $isNew): array
    {
        $columns = array_values(array_unique([...self::COMMON, ...array_keys($set->fields)]));
        $ids = [];

        $over = $isNew ? '' : ' on conflict (connect_source_id, key) do update set '.self::fromNew($columns, ['connect_source_id', 'key', 'legal_entity_id']);

        foreach (DB::select(self::insert($set->table(), $columns).$over.' returning id, key', [self::json($facts)]) as $row) {
            $ids[$row->key] = (int) $row->id;
        }

        foreach ($parts as $name => $ofFacts) {
            $this->parts($set->children[$name], $source, array_intersect_key($ids, $ofFacts), $ofFacts);
        }

        return $ids;
    }

    /** @param  list<array<string, mixed>>  $facts  what is told of them besides their fields: their state, its moment and whether they are gone */
    public function touch(Dataset $set, SourceScope $source, array $facts): void
    {
        if ($facts !== []) {
            DB::update(<<<SQL
                update {$set->table()} f set revision = n.revision, fabric_record_id = n.fabric_record_id, seen_at = n.seen_at, taken_at = coalesce(n.taken_at, f.taken_at), gone_at = n.gone_at, on_day = coalesce(n.on_day, f.on_day)
                from jsonb_to_recordset(?::jsonb) as n(key text, revision int, fabric_record_id bigint, seen_at timestamptz, taken_at timestamptz, gone_at timestamptz, on_day date)
                where f.connect_source_id = ? and f.legal_entity_id = ? and f.key = n.key
                SQL, [self::json($facts), $source->source, $source->company]);
        }
    }

    /**
     * What stands in these days of the source and is not among the keys. Its days are those of its own clock, because it
     * was asked by them. What came in after the asking began could not be named, and nothing is said of it.
     *
     * @param  list<string>  $there
     * @param  ?string  $since  the moment the asking began
     * @param  ?int  $after  the last state there was then
     * @return list<string>
     */
    public function missing(Dataset $set, SourceScope $source, string $from, string $to, array $there, ?string $since, ?int $after): array
    {
        $field = $set->fields[$set->moment] ?? null;
        $moment = $field === null ? 'seen_at' : ($field->isRequired ? '"'.$field->key.'"' : 'coalesce("'.$field->key.'", seen_at)');
        // A day the source told is compared as told, a moment on the clock of the source.
        $day = $field?->type === 'day' ? $moment : "({$moment} at time zone ?)::date";

        return array_column(DB::select(
            "select key from {$set->table()} where connect_source_id = ? and legal_entity_id = ? and gone_at is null and {$day} between ?::date and ?::date and key <> all (?::text[]) and (?::timestamptz is null or taken_at < ?::timestamptz) and (?::bigint is null or fabric_record_id <= ?::bigint) order by key",
            [$source->source, $source->company, ...($field?->type === 'day' ? [] : [$source->zone]), $from, $to, self::array($there), $since, $since, $after, $after],
        ), 'key');
    }

    /**
     * @param  array<array-key, int>  $parents  number by key
     * @param  array<array-key, list<array<string, mixed>>>  $told  by key of the parent
     */
    private function parts(Dataset $part, SourceScope $source, array $parents, array $told): void
    {
        $columns = ['legal_entity_id', 'connect_source_id', 'parent_id', 'key', ...array_keys($part->fields)];
        $rows = [];

        foreach ($parents as $key => $id) {
            foreach ($told[$key] as $one) {
                $rows[] = ['legal_entity_id' => $source->company, 'connect_source_id' => $source->source, 'parent_id' => $id] + $one;
            }
        }

        DB::delete(
            "delete from {$part->table()} c where c.parent_id = any (?::bigint[]) and c.legal_entity_id = ? and not exists (select 1 from jsonb_to_recordset(?::jsonb) as n(parent_id bigint, key text) where n.parent_id = c.parent_id and n.key = c.key)",
            [self::array(array_values($parents)), $source->company, self::json(array_map(static fn (array $row): array => ['parent_id' => $row['parent_id'], 'key' => $row['key']], $rows))],
        );

        // One order can have a thousand lines.
        foreach (array_chunk($rows, 2000) as $some) {
            DB::insert(self::insert($part->table(), $columns).' on conflict (parent_id, key) do update set '.self::fromNew($columns, ['parent_id', 'key', 'legal_entity_id', 'connect_source_id']), [self::json($some)]);
        }
    }

    /** @param  list<string>  $columns */
    private static function insert(string $table, array $columns): string
    {
        $list = '"'.implode('", "', $columns).'"';

        return "insert into {$table} ({$list}) select {$list} from json_populate_recordset(null::{$table}, ?::json)";
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $but
     */
    private static function fromNew(array $columns, array $but): string
    {
        return implode(', ', array_map(static fn (string $column): string => "\"{$column}\" = excluded.\"{$column}\"", array_values(array_diff($columns, $but))));
    }

    /** @param  array<array-key, mixed>  $rows */
    private static function json(array $rows): string
    {
        return json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @param  list<int|string>  $values */
    private static function array(array $values): string
    {
        return '{'.implode(',', array_map(static fn (int|string $one): string => is_int($one) ? (string) $one : '"'.addcslashes($one, '"\\').'"', $values)).'}';
    }
}
