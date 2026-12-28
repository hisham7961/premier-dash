<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Keep;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\HoldsFacts;
use App\Domain\Fabric\Contracts\SaysHowLongToKeep;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\FabricKeepRule;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * How long what a source told stays with a company, and taking away what is past it.
 *
 * Nothing is taken away before somebody with the right chose for how long. A rule of somebody else that is longer holds
 * instead. A dated fact goes with every state it had. A thing that stands, as an offer, goes only once the source no
 * longer has it; until then only states nobody can ask about any more go. One that lasts, as a subscription or a dispute,
 * stays while it goes on and is as old as its end. What an open case, an improvement or a closed
 * period rests on stays, whatever the rule says.
 */
final readonly class Retention
{
    public const LEAST_DAYS = 30;

    /** How many at a time, each slice in a transaction of its own. */
    private const SLICE = 500;

    /**
     * @param  iterable<SaysHowLongToKeep>  $others
     * @param  iterable<HoldsFacts>  $holders
     */
    public function __construct(private LegalEntityContext $entities, private EntityClock $clock, private AuditLogger $audit, private iterable $others = [], private iterable $holders = []) {}

    /** @param  ?int  $days  null to keep it without an end again */
    public function choose(LegalEntity $company, string $dataset, ?int $days, string $why, User $by): FabricKeepRule
    {
        $set = Datasets::get($dataset);

        if (! $by->hasPermission(P::ENTERPRISE_ADMINISTER) || ! $this->entities->allows((int) $company->id)) {
            throw new AuthorizationException;
        }

        if (($days !== null && $days < self::LEAST_DAYS) || trim($why) === '') {
            throw new InvalidArgumentException('How long is said in days, from thirty on, with a reason.');
        }

        return DB::transaction(function () use ($company, $set, $days, $why, $by): FabricKeepRule {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->value('id');
            $before = $this->rule((int) $company->id, $set->key);
            $rule = FabricKeepRule::query()->create([
                'legal_entity_id' => $company->id, 'dataset' => $set->key, 'version' => ($before?->version ?? 0) + 1,
                'days' => $days, 'why' => mb_substr(trim($why), 0, 300), 'set_by' => $by->id, 'set_at' => now(),
            ]);
            $this->audit->log('enterprise.facts.keeping_chosen', $rule, ['days' => ['from' => $before?->days, 'to' => $days]], ['legal_entity_id' => (int) $company->id, 'dataset' => $set->key], $by);

            return $rule;
        });
    }

    /** @return list<Limit> how long each dataset stays with a company of the scope */
    public function limits(int $company): array
    {
        return array_values(array_map(fn (Dataset $set): Limit => $this->limit($company, $set->key), Datasets::all()));
    }

    public function limit(int $company, string $dataset): Limit
    {
        $rule = $this->rule($company, $dataset);

        if ($rule?->days === null) {
            return new Limit($dataset, version: $rule?->version, setBy: $rule?->setBy?->name, setAt: $rule?->set_at);
        }

        [$days, $whose] = [$rule->days, 'company'];

        foreach ($this->others as $other) {
            if (($its = $other->days($company, $dataset)) !== null && $its > $days) {
                [$days, $whose] = [$its, $other->whose()];
            }
        }

        return new Limit($dataset, $days, $whose, $rule->days, $rule->version, $rule->setBy?->name, $rule->set_at);
    }

    /** The first day that is still kept, or null where everything is. What is older is not taken in again either. */
    public function keptFrom(int $company, string $dataset): ?string
    {
        $days = $this->limit($company, $dataset)->days;

        return $days === null || Datasets::get($dataset)->isStanding() ? null : $this->clock->today(LegalEntity::query()->findOrFail($company))->subDays($days)->toDateString();
    }

    /** @return array<string, array{facts: int, records: int, held: int}> what went, by dataset; nothing for one without a rule */
    public function clear(LegalEntity $company): array
    {
        return $this->entities->runOnly((int) $company->id, function () use ($company): array {
            $done = [];

            foreach (Datasets::all() as $set) {
                $limit = $this->limit((int) $company->id, $set->key);

                if ($limit->days === null) {
                    continue;
                }

                $before = $this->clock->today($company)->subDays($limit->days)->toDateString();
                $went = $this->clearOne($company, $set, $before, $limit);

                if ($went['facts'] + $went['records'] > 0) {
                    $done[$set->key] = $went;
                }
            }

            return $done;
        });
    }

    /** @return array{facts: int, records: int, held: int} */
    private function clearOne(LegalEntity $company, Dataset $set, string $before, Limit $limit): array
    {
        $went = ['facts' => 0, 'records' => 0, 'held' => 0];
        [$heldBy, $after] = [[], 0];
        // The day of the company, for a thing that stands and only now is gone.
        $past = $set->isStanding() ? 'gone_at is not null and gone_at < ?::timestamptz' : 'on_day < ?::date'.$this->isOver($company, $set, $before);
        $until = $set->isStanding() ? $this->clock->today($company)->subDays($limit->days)->utc()->format('c') : $before;

        do {
            $facts = DB::select("select id, connect_source_id, key, on_day from {$set->table()} where legal_entity_id = ? and id > ? and {$past} order by id limit ".self::SLICE, [$company->id, $after, $until]);

            if ($facts === []) {
                break;
            }

            $after = (int) $facts[count($facts) - 1]->id;
            $rows = array_map(static fn (object $fact): array => ['id' => (int) $fact->id, 'source' => (int) $fact->connect_source_id, 'key' => (string) $fact->key, 'day' => (string) $fact->on_day], $facts);
            $held = $this->held((int) $company->id, $set->key, $rows, $heldBy);
            $went['held'] += count($held);
            $free = array_values(array_filter($rows, static fn (array $row): bool => ! isset($held[$row['id']])));

            DB::transaction(function () use ($company, $set, $free, &$went): void {
                $ids = '{'.implode(',', array_column($free, 'id')).'}';
                DB::statement("set local premier.fabric_clears = 'yes'");
                $went['records'] += DB::delete("delete from fabric_records r using {$set->table()} f where f.id = any (?::bigint[]) and f.legal_entity_id = ? and r.legal_entity_id = f.legal_entity_id and r.connect_source_id = f.connect_source_id and r.dataset = ? and r.key = f.key", [$ids, $company->id, $set->key]);
                $went['facts'] += DB::delete("delete from {$set->table()} where id = any (?::bigint[]) and legal_entity_id = ?", [$ids, $company->id]);
                DB::statement('set local premier.fabric_clears to default');
            });
        } while (count($facts) === self::SLICE);

        $went['records'] += $this->clearStates($company, $set, $this->clock->today($company)->subDays($limit->days)->utc()->format('c'), $heldBy);

        if ($went['facts'] + $went['records'] > 0) {
            $this->audit->log('enterprise.facts.cleared', $company, [], [
                'legal_entity_id' => (int) $company->id, 'dataset' => $set->key, 'before' => $before, 'days' => $limit->days, 'whose' => $limit->whose, 'rule' => $limit->version,
                'held_by' => $heldBy,
            ] + $went);
        }

        return $went;
    }

    /** Where a thing lasts: that it is over, or no longer at its source, since before that day. Without a word of when, since it was last told. */
    private function isOver(LegalEntity $company, Dataset $set, string $before): string
    {
        if ($set->goesOn === null) {
            return '';
        }

        // Every word in it is one of ours: the fields and states of a dataset, a day and the zone of the company.
        $zone = DB::escape($this->clock->zoneOf($company)['zone']);
        $day = static fn (string $field, string $type): string => $type === 'day' ? $field : "({$field} at time zone {$zone})::date";
        $ends = implode(', ', array_map(static fn (string $field): string => $day($field, $set->fields[$field]->type), $set->goesOn->ends));
        $on = implode(', ', array_map(DB::escape(...), $set->goesOn->states));

        // Null is not over: it goes on and is still there.
        return " and (case when {$set->goesOn->field} in ({$on}) then {$day('gone_at', 'moment')} else coalesce({$ends}, {$day('seen_at', 'moment')}) end) < ".DB::escape($before).'::date';
    }

    /**
     * States of things that stand which were over before the first day that is kept, and what is only remembered as gone.
     * The one that held on that day stays: without it nobody could say what a price was then.
     *
     * @param  array<string, int>  $heldBy
     */
    private function clearStates(LegalEntity $company, Dataset $set, string $until, array &$heldBy): int
    {
        [$went, $after] = [0, 0];

        do {
            $over = $set->isStanding()
                ? '(not r.is_last and exists (select 1 from fabric_records n where n.legal_entity_id = r.legal_entity_id and n.connect_source_id = r.connect_source_id and n.dataset = r.dataset and n.key = r.key and n.seen_at > r.seen_at and n.seen_at < ?::timestamptz))'
                : '(false and ?::timestamptz is null)';
            $records = DB::select(<<<SQL
                select r.id, r.connect_source_id, r.key, f.id as fact, f.on_day from fabric_records r
                left join {$set->table()} f on f.connect_source_id = r.connect_source_id and f.key = r.key
                where r.legal_entity_id = ? and r.dataset = ? and r.id > ? and r.seen_at < ?::timestamptz and (f.id is null or {$over})
                order by r.id limit
                SQL.' '.self::SLICE, [$company->id, $set->key, $after, $until, $until]);

            if ($records === []) {
                break;
            }

            $after = (int) $records[count($records) - 1]->id;
            $facts = array_values(array_filter($records, static fn (object $record): bool => $record->fact !== null));
            $held = $this->held((int) $company->id, $set->key, array_map(static fn (object $record): array => ['id' => (int) $record->fact, 'source' => (int) $record->connect_source_id, 'key' => (string) $record->key, 'day' => (string) $record->on_day], $facts), $heldBy);
            $free = array_map(static fn (object $record): int => (int) $record->id, array_filter($records, static fn (object $record): bool => ! isset($held[(int) $record->fact])));

            $went += DB::transaction(static function () use ($company, $free): int {
                DB::statement("set local premier.fabric_clears = 'yes'");
                $gone = DB::delete('delete from fabric_records where id = any (?::bigint[]) and legal_entity_id = ?', ['{'.implode(',', $free).'}', $company->id]);
                DB::statement('set local premier.fabric_clears to default');

                return $gone;
            });
        } while (count($records) === self::SLICE);

        return $went;
    }

    /**
     * @param  list<array{id: int, source: int, key: string, day: string}>  $facts
     * @param  array<string, int>  $heldBy
     * @return array<int, true>
     */
    private function held(int $company, string $dataset, array $facts, array &$heldBy): array
    {
        $held = [];

        foreach ($facts === [] ? [] : $this->holders as $holder) {
            $its = $holder->among($company, $dataset, $facts);
            $held += array_fill_keys($its, true);

            if ($its !== []) {
                $heldBy[$holder->why()] = ($heldBy[$holder->why()] ?? 0) + count($its);
            }
        }

        return $held;
    }

    private function rule(int $company, string $dataset): ?FabricKeepRule
    {
        return FabricKeepRule::query()->with('setBy')->where('legal_entity_id', $company)->where('dataset', $dataset)->orderByDesc('version')->first();
    }
}
