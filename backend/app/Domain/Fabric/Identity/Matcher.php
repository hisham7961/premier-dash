<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use App\Models\FabricEntity;
use App\Models\FabricEntityChange;
use App\Models\FabricEntityLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/**
 * Finds what is one inside one company: gives every key a source tells a thing to hang on, links what a rule is certain
 * of, and asks a person about everything else.
 *
 * Nothing it does reaches another company, whatever is equal there. What a person decided is stronger than any rule, and
 * a rule never puts two articles of one source or of one Odoo account on one thing. Run again, it changes nothing.
 */
final readonly class Matcher
{
    private const AT_ONCE = 1000;

    public function __construct(private Told $told, private Lapsed $lapsed, private Rules $rules, private Worth $worth) {}

    /**
     * @param  string  $kind  of `FabricEntity::KINDS`
     * @param  ?CarbonImmutable  $since  looks only at orders and customers that came in after it; the other kinds are few enough to be looked at whole
     */
    public function propose(int $company, string $kind, ?CarbonImmutable $since = null): Proposed
    {
        if (! in_array($kind, FabricEntity::KINDS, true)) {
            throw new InvalidArgumentException("There are no things of the kind '{$kind}'.");
        }

        $since = in_array($kind, ['order', 'customer'], true) ? $since : null;

        [$done, $moved, $left] = DB::transaction(function () use ($company, $kind, $since): array {
            Turn::forTheRules($company, $kind);
            $this->told->gather($company, $kind, $since);
            $left = $since === null ? $this->lapsed->letGo($company, $kind, self::now()) : [];
            $this->rules->compare($company, $kind);
            $moved = $this->link($company, $kind);
            $linked = $this->hang($company, $kind);
            // Hanging the keys on their things writes to every row of `things_told`, and what was counted of it before
            // that no longer holds. The questions below join it four times and are planned by those counts.
            DB::statement('analyze things_told');
            $withdrawn = $since === null ? $this->withdraw($company, $kind) : 0;

            return [new Proposed((int) DB::scalar('select count(*) from things_told'), $linked, count($moved), $this->ask($company, $kind), $withdrawn), $moved, $left];
        });

        if ($moved !== [] || $left !== [] || $done->linked > 0) {
            IdentityChanged::dispatch($company, $kind, array_values(array_unique([...$moved, ...$left])));
        }

        return $done;
    }

    /**
     * What the rules are certain of. Keys nobody hangs on a thing yet go to the thing of the other; two things that stand
     * become one, the older, unless that would put two of one origin together or somebody said they are not one.
     *
     * @return list<int> the things that went into another
     */
    private function link(int $company, string $kind): array
    {
        $pairs = DB::select("select s.id, s.a_id, s.b_id, a.entity_id as a_entity, b.entity_id as b_entity from things_alike s join things_told a on a.id = s.a_id join things_told b on b.id = s.b_id where s.sureness = 'certain' order by s.id");

        if ($pairs === []) {
            return [];
        }

        $sets = new Sets;
        $this->fill($sets, $company, $kind, $pairs);
        $doubted = $into = $said = $throughOne = [];

        foreach ($pairs as $pair) {
            match ($sets->join((int) $pair->a_id, (int) $pair->b_id)) {
                Sets::JOINED => $into[] = $said[] = (int) $pair->id,
                Sets::SAME => $said[] = (int) $pair->id,
                Sets::TWO_OF_ONE => $doubted['two_in_one_origin'][] = (int) $pair->id,
                Sets::KEPT_APART => $doubted['refused_before'][] = (int) $pair->id,
                Sets::TWO_PERSONS => $throughOne[] = (int) $pair->id,
                default => null,
            };
        }

        foreach ($doubted as $why => $some) {
            DB::update('update things_alike set sureness = \'likely\', against = against || ?::jsonb where id = any(?::bigint[])', [json_encode([['code' => $why]]), self::list($some)]);
        }

        // One record of the mirror carries what two customers are known by, whichever of them came first.
        DB::update('update things_alike set sureness = \'likely\', rule = \'same_record\', evidence = evidence || \'[{"code": "same_record"}]\' where id = any(?::bigint[])', [self::list($throughOne)]);

        return $this->carryOut($company, $kind, $sets, $into, $said);
    }

    /**
     * Who is in the sets already, and who may never be in one with whom.
     *
     * @param  list<object>  $pairs
     */
    private function fill(Sets $sets, int $company, string $kind, array $pairs): void
    {
        $ids = array_values(array_unique(array_merge(array_column($pairs, 'a_id'), array_column($pairs, 'b_id'))));
        $entities = array_values(array_unique(array_filter([...array_column($pairs, 'a_entity'), ...array_column($pairs, 'b_entity')])));

        foreach (array_chunk($ids, self::AT_ONCE * 10) as $some) {
            foreach (DB::select('select id, origin, key, is_loose, entity_id from things_told where id = any(?::bigint[])', [self::list($some)]) as $one) {
                $sets->key((int) $one->id, $one->origin.'|'.$one->key, $one->is_loose ? null : $one->origin, $one->entity_id === null ? null : (int) $one->entity_id, self::person($kind, $one));
            }
        }

        foreach (array_chunk($entities, self::AT_ONCE * 10) as $some) {
            foreach (DB::select("select l.fabric_entity_id, l.origin, l.key, coalesce(t.is_loose, l.key ~ '^[sb]:' and l.kind = 'product') as is_loose from fabric_entity_links l left join things_told t on t.link_id = l.id where l.fabric_entity_id = any(?::bigint[]) and l.state = 'linked' and l.valid_to is null", [self::list($some)]) as $one) {
                $sets->standing((int) $one->fabric_entity_id, $one->origin.'|'.$one->key, $one->is_loose ? null : $one->origin, self::person($kind, $one));
            }
        }

        foreach (DB::table('fabric_entity_links')->where('legal_entity_id', $company)->where('kind', $kind)->where('state', FabricEntityLink::REJECTED)->whereNull('valid_to')->select(['id', 'origin', 'key', 'told'])->lazyById(self::AT_ONCE) as $one) {
            $sets->keepApart($one->origin.'|'.$one->key, array_map(strval(...), array_keys(json_decode($one->told, true))));
        }
    }

    /**
     * @param  list<int>  $into  the pairs that brought two together
     * @param  list<int>  $said  those, and every other that says the same of two that are together already
     * @return list<int>
     */
    private function carryOut(int $company, string $kind, Sets $sets, array $into, array $said): array
    {
        $moved = $rows = [];

        foreach ($sets->all() as [$keys, $entities]) {
            sort($entities);

            // One key by itself is no set: a source's gets a thing of its own below, one of the mirror needs none.
            if (count($keys) + count($entities) < 2) {
                continue;
            }

            // One number for all of a set nothing hangs on yet: that of its first key, turned into a thing in `hang()`.
            $rows[] = ['keys' => $keys, 'entity' => $entities[0] ?? null];

            foreach (array_slice($entities, 1) as $goes) {
                $moved[$goes] = $entities[0];
            }
        }

        foreach (array_chunk($rows, self::AT_ONCE) as $some) {
            DB::update(<<<'SQL'
                with set_of as (select entity, keys from jsonb_to_recordset(?::jsonb) as s (entity bigint, keys jsonb)),
                named as (select keys, coalesce(entity, nextval('fabric_entities_id_seq')) as entity, entity is null as is_made from set_of)
                update things_told t set entity_id = n.entity, is_made = n.is_made from named n, jsonb_array_elements_text(n.keys) k where t.id = k::bigint and t.link_id is null
                SQL, [json_encode($some)]);
        }

        // Why each key hangs there: the first pair that brought it in.
        foreach (array_chunk($into, self::AT_ONCE * 10) as $some) {
            DB::update(<<<'SQL'
                update things_told t set way = p.way, rule = p.rule, sureness = p.sureness, evidence = p.evidence, against = p.against from (
                    select distinct on (k.id) k.id, s.way, s.rule, s.sureness, s.evidence, s.against from things_alike s join things_told k on k.id in (s.a_id, s.b_id) where s.id = any(?::bigint[]) and k.link_id is null order by k.id, s.id
                ) p where p.id = t.id and t.way is null
                SQL, [self::list($some)]);
        }

        // And everything it was found by, with what that said of itself: the link holds as long as one of these does,
        // whichever of them came first.
        foreach (array_chunk($said, self::AT_ONCE * 10) as $some) {
            DB::update(<<<'SQL'
                update things_told t set told = p.told from (
                    select k.id, jsonb_object_agg(o.origin || '|' || o.key, o.mark) as told from things_alike s cross join lateral (values (s.a_id, s.b_id), (s.b_id, s.a_id)) turn (one, other)
                    join things_told k on k.id = turn.one join things_told o on o.id = turn.other where s.id = any(?::bigint[]) and k.link_id is null group by k.id
                ) p where p.id = t.id
                SQL, [self::list($some)]);
        }

        foreach ($moved as $goes => $stays) {
            $this->joinByRule($company, $kind, $goes, $stays, $sets);
        }

        return array_keys($moved);
    }

    private function joinByRule(int $company, string $kind, int $goes, int $stays, Sets $sets): void
    {
        $why = DB::selectOne(<<<'SQL'
            select s.way, s.rule, s.sureness, s.evidence, s.against
            from things_alike s join things_told a on a.id = s.a_id join things_told b on b.id = s.b_id
            where s.sureness = 'certain' and (a.entity_id = ? or b.entity_id = ?) and a.entity_id is distinct from b.entity_id order by s.id limit 1
            SQL, [$goes, $goes]);
        $change = Hands::join($company, $kind, $goes, $stays, [
            'way' => $why->way ?? 'rule', 'rule' => $why->rule ?? 'first_told', 'rule_version' => Rules::VERSIONS[$why->rule ?? 'first_told'], 'sureness' => $why->sureness ?? FabricEntityLink::CERTAIN,
            'evidence' => $why->evidence ?? '[]', 'against' => $why->against ?? '[]',
        ], FabricEntityChange::JOIN, 'rule:'.($why->rule ?? 'first_told'), null);

        DB::update(<<<'SQL'
            update fabric_entity_links n set told = n.told || f.told from (
                select k.link_id, jsonb_object_agg(o.origin || '|' || o.key, o.mark) as told from things_alike s cross join lateral (values (s.a_id, s.b_id), (s.b_id, s.a_id)) turn (one, other)
                join things_told k on k.id = turn.one join things_told o on o.id = turn.other
                where s.sureness = 'certain' and k.entity_id = ? and o.entity_id is distinct from k.entity_id group by k.link_id
            ) f join fabric_entity_links w on w.id = f.link_id
            where n.id = any(?::bigint[]) and n.origin = w.origin and n.key = w.key and n.state = 'linked'
            SQL, [$goes, self::list($change->begun)]);

        // Its keys have other links from here on.
        DB::update("update things_told t set entity_id = ?, link_id = l.id from fabric_entity_links l where t.entity_id = ? and l.id = any(?::bigint[]) and l.state = 'linked' and l.origin = t.origin and l.key = t.key and t.link_id is not null", [$stays, $goes, self::list($change->begun)]);
        DB::update('update things_told set entity_id = ? where entity_id = ?', [$stays, $goes]);
    }

    /** Every key a source told hangs on a thing now, and what each says of itself is kept beside it. */
    private function hang(int $company, string $kind): int
    {
        // What only the mirror knows needs nothing here: it stands there.
        DB::statement("update things_told set entity_id = nextval('fabric_entities_id_seq'), is_made = true, way = 'number', rule = 'first_told', sureness = 'certain', evidence = '[]', against = '[]' where entity_id is null and source_id is not null");
        DB::insert(<<<'SQL'
            insert into fabric_entities (id, legal_entity_id, kind, name, state, lock_version, created_at, updated_at)
            select distinct on (entity_id) entity_id, ?::bigint, ?::varchar, case when ?::varchar = 'customer' or source_id is null then null else name end, 'stands', 1, ?::timestamptz, ?::timestamptz from things_told
            where is_made order by entity_id, source_id is null, name is null, is_loose, id
            SQL, [$company, $kind, $kind, self::now(), self::now()]);
        DB::update(<<<'SQL'
            update fabric_entities e set lock_version = lock_version + 1, updated_at = ? where e.id in (select entity_id from things_told where link_id is null and entity_id is not null and not is_made)
            SQL, [self::now()]);
        $hung = DB::affectingStatement(<<<'SQL'
            insert into fabric_entity_links (legal_entity_id, kind, fabric_entity_id, origin, connect_source_id, key, state, way, rule, rule_version, sureness, evidence, against, mark, told, valid_from)
            select ?::bigint, ?::varchar, t.entity_id, t.origin, t.source_id, t.key, 'linked', coalesce(t.way, 'number'), coalesce(t.rule, 'first_told'), coalesce((?::jsonb->>coalesce(t.rule, 'first_told'))::smallint, 1), coalesce(t.sureness, 'certain'), coalesce(t.evidence, '[]'), coalesce(t.against, '[]'), t.mark, t.told, ?::timestamptz
            from things_told t where t.link_id is null and t.entity_id is not null order by t.id
            SQL, [$company, $kind, json_encode(Rules::VERSIONS), self::now()]);
        DB::update('update fabric_entity_links l set mark = t.mark from things_told t where l.id = t.link_id and l.mark <> t.mark and not t.waits');
        // A thing goes by what its source calls it now. What Odoo calls it is read there, by whoever may.
        DB::update(<<<'SQL'
            update fabric_entities e set name = t.name, updated_at = ? from (
                select distinct on (t.entity_id) t.entity_id as id, t.name from things_told t where t.entity_id is not null and t.name is not null and t.source_id is not null order by t.entity_id, t.is_loose, t.id
            ) t where e.id = t.id and e.kind <> 'customer' and e.name is distinct from t.name
            SQL, [self::now()]);

        return $hung;
    }

    /** What nothing speaks for any more is no question any more. */
    private function withdraw(int $company, string $kind): int
    {
        return DB::update(<<<'SQL'
            update fabric_entity_links l set state = 'undone', valid_to = greatest(l.valid_from, ?::timestamptz), why = 'evidence_gone'
            where l.legal_entity_id = ? and l.kind = ? and l.state = 'proposed' and l.valid_to is null and (
                not exists (select 1 from things_told t where t.origin = l.origin and t.key = l.key and t.mark = l.mark)
                or exists (select 1 from things_told t where t.origin = l.origin and t.key = l.key and t.entity_id = l.fabric_entity_id)
                or exists (select 1 from jsonb_each_text(l.told) o left join things_told t on t.origin || '|' || t.key = o.key where t.mark is distinct from o.value))
            SQL, [self::now(), $company, $kind]);
    }

    /** What is likely and what is only possible is asked, each once, with the money that hangs on it. */
    private function ask(int $company, string $kind): int
    {
        DB::statement('drop table if exists pg_temp.things_to_ask');
        // What the thing says is `ours` and what the key says is `theirs`, whichever of the two a rule began with.
        $turned = static fn (string $said): string => "(select coalesce(jsonb_agg((e - 'ours' - 'theirs') || jsonb_strip_nulls(jsonb_build_object('ours', e -> 'theirs', 'theirs', e -> 'ours')) order by n), '[]') from jsonb_array_elements({$said}) with ordinality x (e, n))";
        DB::statement(<<<SQL
            create temporary table things_to_ask on commit drop as
            select distinct on (thing, k.origin, k.key) thing, k.id as told_id, k.origin, k.source_id, k.key, k.mark, k.entity_id as other_thing, o.id as other_id, o.origin || '|' || o.key as other_ref, o.mark as other_mark, s.way, s.rule, s.sureness,
                case when t.stays = s.a_id then s.evidence else {$turned('s.evidence')} end as evidence, case when t.stays = s.a_id then s.against else {$turned('s.against')} end as against
            from things_alike s join things_told a on a.id = s.a_id join things_told b on b.id = s.b_id
            -- The question hangs on the thing that has stood longer.
            cross join lateral (select case when b.entity_id is null or a.entity_id < b.entity_id then a.id else b.id end as stays) t
            join things_told o on o.id = t.stays join things_told k on k.id in (a.id, b.id) and k.id <> t.stays
            cross join lateral (select o.entity_id as thing) e
            where s.sureness <> 'certain' and thing is not null and k.entity_id is distinct from thing
            order by thing, k.origin, k.key, array_position(array['certain', 'likely', 'weak'], s.sureness::text), jsonb_array_length(s.against), s.id
            SQL);
        // One question for two things, by the surest of their keys.
        DB::statement(<<<'SQL'
            delete from things_to_ask q using (
                select ctid as at, row_number() over (partition by thing, coalesce(other_thing, -told_id) order by array_position(array['certain', 'likely', 'weak'], sureness::text), jsonb_array_length(against), told_id) as turn from things_to_ask
            ) t where t.at = q.ctid and t.turn > 1
            SQL);
        // It is asked already, by this key or by another one of the same two.
        DB::statement("delete from things_to_ask q using fabric_entity_links l where l.fabric_entity_id = q.thing and l.origin = q.origin and l.key = q.key and l.state = 'proposed' and l.valid_to is null");

        foreach ([['thing', 'other_thing'], ['other_thing', 'thing']] as [$one, $other]) {
            DB::delete(<<<SQL
                delete from things_to_ask q using fabric_entity_links l, fabric_entity_links h
                where l.fabric_entity_id = q.{$one} and l.state = 'proposed' and l.valid_to is null and h.legal_entity_id = l.legal_entity_id and h.kind = l.kind and h.origin = l.origin and h.key = l.key
                    and h.state = 'linked' and h.valid_to is null and h.fabric_entity_id = q.{$other}
                SQL);
        }

        if ((int) DB::scalar('select count(*) from things_to_ask') === 0) {
            $this->worth->again($company, $kind);

            return 0;
        }

        $asked = DB::affectingStatement(<<<'SQL'
            insert into fabric_entity_links (legal_entity_id, kind, fabric_entity_id, origin, connect_source_id, key, state, way, rule, rule_version, sureness, evidence, against, mark, told, valid_from)
            select ?::bigint, ?::varchar, q.thing, q.origin, q.source_id, q.key, 'proposed', q.way, q.rule, coalesce((?::jsonb->>q.rule)::smallint, 1), q.sureness, q.evidence, q.against, q.mark, jsonb_build_object(q.other_ref, q.other_mark), ?::timestamptz from things_to_ask q
            SQL, [$company, $kind, json_encode(Rules::VERSIONS), self::now()]);
        $this->worth->again($company, $kind);

        return $asked;
    }

    /** What a customer of a source is known by is its key. */
    private static function person(string $kind, stdClass $key): ?string
    {
        return $kind === 'customer' && str_starts_with($key->origin, 'source:') ? $key->key : null;
    }

    /** The moment of the application and never that of the database, so that both sides of a span are told by one clock. */
    private static function now(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.uP');
    }

    /** @param  list<int>  $ids */
    private static function list(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }
}
