<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use App\Models\FabricEntity;
use App\Models\FabricEntityChange;
use App\Models\FabricEntityLink;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Writes what was decided, always the same way: a link is ended and another one begun, and the change remembers which.
 * So every change can be turned round exactly. Called inside a transaction, with the things locked.
 *
 * @internal of `Things` and `Matcher`
 */
final class Hands
{
    private const STANDS = ' and valid_to is null';

    /**
     * Everything of one thing goes over to another.
     *
     * @param  array<string, mixed>  $how  why a key that was only told until now belongs there
     * @param  list<int>  $settled  questions this answers
     */
    public static function join(int $company, string $kind, int $goes, int $stays, array $how, string $act, string $why, ?User $by, array $settled = []): FabricEntityChange
    {
        $rows = self::rows('fabric_entity_id = ? and state = \'linked\'', [$goes]);
        $open = self::rows('fabric_entity_id = ? and state = \'proposed\'', [$goes]);
        self::end([...self::ids($rows), ...self::ids($open), ...$settled]);
        $begun = self::begin(array_map(static fn (stdClass $row): array => ['fabric_entity_id' => $stays, ...($row->rule === 'first_told' ? $how : [])] + (array) $row, $rows), $by, $why);
        $begun = [...$begun, ...self::askAgain(array_map(static fn (stdClass $row): array => ['fabric_entity_id' => $stays] + (array) $row, $open))];
        $ended = [...self::ids($rows), ...self::ids($open), ...$settled, ...self::settle($stays)];
        DB::table('fabric_entities')->where('joined_into_id', $goes)->update(['joined_into_id' => $stays, 'updated_at' => now()]);
        DB::table('fabric_entities')->where('id', $goes)->update(['state' => FabricEntity::JOINED, 'joined_into_id' => $stays, 'updated_at' => now(), 'lock_version' => DB::raw('lock_version + 1')]);
        self::moved($stays);

        return self::remember($company, $kind, $stays, $goes, $act, $ended, $begun, $why, $by);
    }

    /** @param  list<int>  $ids */
    public static function end(array $ids, ?string $as = null): void
    {
        foreach (array_chunk($ids, 1000) as $some) {
            DB::table('fabric_entity_links')->whereIn('id', $some)->whereNull('valid_to')->update(['valid_to' => DB::raw("greatest(valid_from, '".self::moment()."'::timestamptz)")] + ($as === null ? [] : ['state' => $as]));
        }
    }

    /**
     * Links that hold from now on, or refusals.
     *
     * @param  list<array<string, mixed>>  $rows  as they were, with what is another now
     * @return list<int>
     */
    public static function begin(array $rows, ?User $by, ?string $why): array
    {
        $who = $by === null ? [] : ['decided_by' => $by->id, 'decided_at' => self::moment(), 'why' => $why];

        return array_map(static fn (array $row): int => (int) DB::table('fabric_entity_links')->insertGetId(['valid_from' => self::moment(), 'valid_to' => null] + $who + array_diff_key($row, ['id' => 1])), $rows);
    }

    /**
     * Questions that go on, where nobody asks the same already.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<int>
     */
    public static function askAgain(array $rows): array
    {
        return self::begin(array_values(array_filter($rows, static fn (array $row): bool => ! DB::table('fabric_entity_links')
            ->where('legal_entity_id', $row['legal_entity_id'])->where('kind', $row['kind'])->where('origin', $row['origin'])->where('key', $row['key'])->where('fabric_entity_id', $row['fabric_entity_id'])
            ->whereNull('valid_to')->exists())), null, null);
    }

    /**
     * Questions about a thing that are answered by what hangs on it now.
     *
     * @return list<int>
     */
    public static function settle(int $thing): array
    {
        $answered = self::ids(DB::select(<<<'SQL'
            select q.id from fabric_entity_links q where q.fabric_entity_id = ? and q.state = 'proposed' and q.valid_to is null
                and exists (select 1 from fabric_entity_links h where h.fabric_entity_id = q.fabric_entity_id and h.origin = q.origin and h.key = q.key and h.state = 'linked' and h.valid_to is null)
            SQL, [$thing]));
        self::end($answered);

        return $answered;
    }

    public static function moved(int $thing): void
    {
        DB::table('fabric_entities')->where('id', $thing)->update(['lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
    }

    private static function moment(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.uP');
    }

    /**
     * @param  list<int>  $ended
     * @param  list<int>  $begun
     */
    public static function remember(int $company, string $kind, int $thing, ?int $other, string $act, array $ended, array $begun, string $why, ?User $by): FabricEntityChange
    {
        return FabricEntityChange::query()->create([
            'legal_entity_id' => $company, 'kind' => $kind, 'fabric_entity_id' => $thing, 'other_entity_id' => $other, 'act' => $act,
            'ended' => array_values(array_unique($ended)), 'begun' => $begun, 'why' => $why, 'made_by' => $by?->id, 'made_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    /**
     * The links as they stand in the table, their lists as text.
     *
     * @param  list<mixed>  $with
     * @return list<stdClass>
     */
    public static function rows(string $where, array $with, bool $standing = true): array
    {
        return DB::select('select * from fabric_entity_links where '.$where.($standing ? self::STANDS : '').' order by id', $with);
    }

    /**
     * What every key of a thing says of itself now, for a decision that holds as long as they do.
     *
     * @param  list<stdClass>  $rows
     */
    public static function toldBy(array $rows): string
    {
        return json_encode((object) array_column(array_map(static fn (stdClass $row): array => ['ref' => $row->origin.'|'.$row->key, 'mark' => $row->mark], $rows), 'mark', 'ref'), JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<stdClass>  $rows
     * @return list<int>
     */
    public static function ids(array $rows): array
    {
        return array_map(static fn (stdClass $row): int => (int) $row->id, array_values($rows));
    }

    /** @return array<string, mixed> what a link carries that a person made */
    public static function byHand(string $evidence = '[]'): array
    {
        return ['way' => 'person', 'rule' => 'by_hand', 'rule_version' => Rules::VERSIONS['by_hand'], 'sureness' => FabricEntityLink::CERTAIN, 'evidence' => $evidence, 'against' => '[]'];
    }
}
