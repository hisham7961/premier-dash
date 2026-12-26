<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * A link a rule made holds as long as what it was found by. Where a code, an address or a number is another one now, and
 * nothing else keeps the two together, the key is let go and the rules look at it again like at any other.
 *
 * What a person decided stays, and so does what nothing is said about any more: silence is no other answer.
 *
 * @internal of `Matcher`, which has filled `things_told` with everything of the kind
 */
final readonly class Lapsed
{
    /** The kinds a rule links by something that can become another one. */
    private const KINDS = ['product', 'customer', 'order'];

    private const AT_ONCE = 1000;

    /** @return list<int> the things a key was taken from */
    public function letGo(int $company, string $kind, string $now): array
    {
        if (! in_array($kind, self::KINDS, true)) {
            return [];
        }

        $moved = [];

        // Also where a code stands on another article of its source now, though the one it was on said so long ago.
        $things = array_column(DB::select(<<<'SQL'
            select t.entity_id as id from things_told t join fabric_entity_links l on l.id = t.link_id where l.legal_entity_id = ? and l.mark <> t.mark
            union select t.entity_id from things_told t join things_told c on c.origin = t.origin and c.code = t.code and not c.is_loose and c.entity_id is distinct from t.entity_id
            where t.is_loose and t.article is null and t.entity_id is not null
            SQL, [$company]), 'id');

        foreach (array_chunk($things, self::AT_ONCE) as $some) {
            $gone = [];
            $rows = DB::select(<<<'SQL'
                select l.id as link, l.fabric_entity_id as thing, l.origin || '|' || l.key as ref, l.told, l.decided_by, t.id, t.origin, t.key, t.source_id, coalesce(t.is_loose, false) as is_loose, t.article, t.code, t.other_code,
                    exists (select 1 from things_told c where c.origin = t.origin and c.id <> t.id and not c.is_loose and ((t.code is not null and c.code = t.code) or (t.code is null and c.other_code = t.other_code)) and (t.article is null or c.article = t.article)) as is_carried
                from fabric_entity_links l left join things_told t on t.link_id = l.id
                where l.legal_entity_id = ? and l.fabric_entity_id = any(?::bigint[]) and l.state = 'linked' and l.valid_to is null order by l.id
                SQL, [$company, '{'.implode(',', $some).'}']);
            $of = [];

            foreach ($rows as $row) {
                $of[(int) $row->thing][] = $row;
            }

            foreach ($of as $thing => $its) {
                if (($these = self::apart($its)) !== []) {
                    $gone = [...$gone, ...$these];
                    $moved[] = $thing;
                }
            }

            $list = '{'.implode(',', $gone).'}';
            DB::update("update fabric_entity_links set state = 'undone', valid_to = greatest(valid_from, ?::timestamptz), why = 'evidence_gone' where legal_entity_id = ? and id = any(?::bigint[])", [$now, $company, $list]);
            DB::update('update things_told set entity_id = null, link_id = null, is_new = true where link_id = any(?::bigint[])', [$list]);
        }

        array_map(Hands::moved(...), $moved);

        return $moved;
    }

    /**
     * @param  non-empty-list<stdClass>  $its  every key of one thing
     * @return list<int> the links that nothing holds to the rest any more
     */
    private static function apart(array $its): array
    {
        $byRef = array_column($its, null, 'ref');
        $group = array_combine(array_keys($byRef), array_keys($byRef));
        $join = static function (string $one, string $other) use (&$group): void {
            [$from, $to] = [$group[$one], $group[$other]];
            $group = array_map(static fn (string $in): string => $in === $from ? $to : $in, $group);
        };
        $root = (array_find($its, static fn (stdClass $one): bool => $one->source_id !== null && ! $one->is_loose) ?? $its[0])->ref;
        $foundBy = [];

        foreach ($its as $one) {
            foreach (array_keys((array) json_decode($one->told, true)) as $ref) {
                if (isset($byRef[$ref])) {
                    $foundBy[$one->ref] = $foundBy[$ref] = true;
                    self::says($one, $byRef[$ref], $its) === false || $join($one->ref, (string) $ref);
                }
            }
        }

        foreach ($its as $at => $one) {
            // Nobody wrote down what it was found by, or a person said so.
            if ($one->decided_by !== null || ! isset($foundBy[$one->ref])) {
                $join($one->ref, $root);
            }

            foreach (array_slice($its, $at + 1) as $other) {
                self::says($one, $other, $its) === true && $join($one->ref, $other->ref);
            }
        }

        return array_values(array_map(static fn (stdClass $one): int => (int) $one->link, array_filter($its, static fn (stdClass $one): bool => $one->id !== null && $group[$one->ref] !== $group[$root])));
    }

    /**
     * Whether two keys say the same of themselves now: yes, no, or nothing.
     *
     * @param  list<stdClass>  $its
     */
    private static function says(stdClass $one, stdClass $other, array $its): ?bool
    {
        if ($one->id === null || $other->id === null) {
            return null;
        }

        if ($one->origin === $other->origin && $one->is_loose !== $other->is_loose) {
            [$loose, $article] = $one->is_loose ? [$one, $other] : [$other, $one];
            $isIt = ($loose->code !== null && $loose->code === $article->code) || ($loose->code === null && $loose->other_code !== null && $loose->other_code === $article->other_code);

            // An article that got another code was sold under the old one, until another article carries that.
            return $isIt ? true : ($loose->is_carried ? false : null);
        }

        foreach ([$one, $other] as $loose) {
            if ($loose->is_loose && array_any($its, static fn (stdClass $own): bool => $own->origin === $loose->origin && ! $own->is_loose && $own->code !== null && $loose->code !== null && $own->code !== $loose->code)) {
                return false;
            }
        }

        $pairs = [[$one->code, $other->code], [$one->other_code, $other->other_code], ...self::named($one, $other), ...self::named($other, $one)];
        $told = array_filter($pairs, static fn (array $two): bool => $two[0] !== null && $two[1] !== null);

        return $told === [] ? null : array_any($told, static fn (array $two): bool => $two[0] === $two[1]);
    }

    /** @return list<array{?string, ?string}> the number one order names and what the other goes by, where both are of sources */
    private static function named(stdClass $one, stdClass $other): array
    {
        return $one->source_id === null || $other->source_id === null ? [] : [[$one->other_code, $other->code], [$one->other_code, mb_strtolower($other->key)]];
    }
}
